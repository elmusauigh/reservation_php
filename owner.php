<?php
require_once __DIR__ . '/session.php';
demarrerSession();
require_once __DIR__ . '/commun.php';

// 1. Seul un propriétaire connecté peut ouvrir cette page.
if (!isset($_SESSION['user_id'])) {
    header('Location: connexion.php');
    exit;
}
if (!proprietaire($pdo)) {
    http_response_code(403);
    exit('Accès réservé au propriétaire.');
}

const PAR_PAGE = 25;
const COULEURS_STATUT = [
    'En attente' => 'pending',
    'Confirmée' => 'available',
    'Refusée' => 'declined',
    'Annulée' => 'declined',
];

// Les formulaires envoient tous un jeton et le numéro de la salle ou de la demande.
function champs(int $id): string
{
    $jeton = jeton();
    return "<input type=\"hidden\" name=\"csrf\" value=\"$jeton\">
            <input type=\"hidden\" name=\"id\" value=\"$id\">";
}

// Conserver le tarif et le nom de la salle au moment de la facturation.
function facturer(PDO $pdo, string $salle): void
{
    $sql = "UPDATE reservations r JOIN salles s ON s.nom = r.salle
            SET r.tarif_15min = s.tarif_15min, r.salle_facturee = s.nom, r.date_facture = ?
            WHERE s.nom = ? AND s.tarif_15min IS NOT NULL
              AND r.statut = 'Confirmée' AND r.tarif_15min IS NULL";
    requete($pdo, $sql, [date('Y-m-d'), $salle]);
}

function enregistrerSalle(PDO $pdo, int $id): void
{
    $nom = trim(texte($_POST, 'nom'));
    $capacite = filter_var($_POST['capacite'] ?? '', FILTER_VALIDATE_INT);
    $active = texte($_POST, 'active');
    $description = $_POST['description'] ?? '';
    $tarif = str_replace(',', '.', trim(texte($_POST, 'tarif_15min')));
    if ($tarif !== '' && !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $tarif)) {
        throw new DomainException('Indiquez un tarif positif ou nul avec deux décimales maximum.');
    }

    if ($nom === '' || mb_strlen($nom) > 100) {
        throw new DomainException('Indiquez un nom de salle de 100 caractères maximum.');
    }
    if ($capacite === false || $capacite < 1 || $capacite > 2147483647) {
        throw new DomainException('Vérifiez la capacité de la salle.');
    }
    if (!in_array($active, ['0', '1'], true) || !is_string($description) || mb_strlen($description) > 2000) {
        throw new DomainException('Vérifiez la disponibilité et la description de la salle.');
    }

    $equipements = implode(' · ', equipementsChoisis());
    $champs = 'nom = ?, capacite = ?, active = ?, equipements = ?, description = ?, tarif_15min = ?';
    $valeurs = [$nom, $capacite, $active, $equipements, trim($description), $tarif === '' ? null : $tarif];
    if ($id === 0) {
        requete($pdo, "INSERT INTO salles SET $champs", $valeurs);
        return;
    }

    // Les réservations utilisent le nom de la salle. Les mettre à jour ensemble.
    $pdo->beginTransaction();
    $ancienNom = requete($pdo, 'SELECT nom FROM salles WHERE id = ? FOR UPDATE', [$id])->fetchColumn();
    if ($ancienNom === false) {
        throw new DomainException('Salle introuvable.');
    }
    $valeurs[] = $id;
    requete($pdo, "UPDATE salles SET $champs WHERE id = ?", $valeurs);
    if ($ancienNom !== $nom) {
        requete($pdo, 'UPDATE reservations SET salle = ? WHERE salle = ?', [$nom, $ancienNom]);
    }
    facturer($pdo, $nom);
    $pdo->commit();
}

function enregistrerPhoto(PDO $pdo, int $id): void
{
    [$mime, $image] = lireFichier('photo');
    $pdo->beginTransaction();
    $sql = "INSERT INTO photos_salles (salle_id, mime, contenu) VALUES (?, ?, '')
            ON DUPLICATE KEY UPDATE mime = VALUES(mime)";
    requete($pdo, $sql, [$id, $mime]);
    contenuFichier($pdo, 'photos_salles', $id, $image);
    $pdo->commit();
}

function deciderReservation(PDO $pdo, int $id, string $action): string
{
    $statut = 'Confirmée';
    $motif = null;
    $message = 'Réservation confirmée.';
    if ($action === 'reject') {
        $statut = 'Refusée';
        $motif = trim(texte($_POST, 'motif'));
        $message = 'Réservation refusée.';
        if (mb_strlen($motif) > 300) {
            throw new DomainException('Motif trop long.');
        }
    }

    // Si le client a modifié la demande depuis l'affichage, la version a changé.
    $version = texte($_POST, 'version');
    $pdo->beginTransaction();
    $sql = "UPDATE reservations SET statut = ?, motif_refus = ?
            WHERE id = ? AND statut = 'En attente' AND date_modification = ?";
    $decision = requete($pdo, $sql, [$statut, $motif, $id, $version]);
    if (!$decision->rowCount()) {
        $pdo->rollBack();
        return 'Aucun changement. Vérifiez le statut actuel.';
    }
    $reservation = requete($pdo, 'SELECT * FROM reservations WHERE id = ?', [$id])->fetch();
    if ($action === 'approve') {
        facturer($pdo, $reservation['salle']);
    }
    $pdo->commit();

    if (!notifier($reservation)) {
        $message .= ' E-mail non envoyé.';
    }
    return $message;
}

// 2. Le bouton cliqué donne le nom de l'action.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJeton();
    $action = texte($_POST, 'action');
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $decisionId = null;
    try {
        if ($action !== 'add' && ($id === false || $id < 1)) {
            throw new DomainException('Identifiant invalide.');
        }

        switch ($action) {
            case 'add':
                enregistrerSalle($pdo, 0);
                $message = 'Salle ajoutée.';
                break;
            case 'edit':
                enregistrerSalle($pdo, $id);
                $message = 'Salle mise à jour.';
                break;
            case 'photo':
                enregistrerPhoto($pdo, $id);
                $message = 'Photo enregistrée.';
                break;
            case 'open':
            case 'close':
                $active = (int) ($action === 'open');
                $resultat = requete($pdo, 'UPDATE salles SET active = ? WHERE id = ?', [$active, $id]);
                $message = $resultat->rowCount()
                    ? 'Disponibilité mise à jour.'
                    : 'Aucun changement. Vérifiez le statut actuel.';
                break;
            case 'approve':
            case 'reject':
                $decisionId = $id;
                $message = deciderReservation($pdo, $id, $action);
                break;
            default:
                throw new DomainException('Action invalide.');
        }
    } catch (DomainException $erreur) {
        $message = $erreur->getMessage();
    } catch (PDOException $erreur) {
        error_log($erreur->getMessage());
        $doublon = ($erreur->errorInfo[1] ?? null) === 1062;
        $message = $doublon ? 'Ce nom de salle existe déjà.' : 'Enregistrement impossible.';
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    // Après une décision, revenir sur la bonne ligne même si la liste a plusieurs pages.
    $_SESSION['owner_message'] = $message;
    $_SESSION['decision_id'] = $decisionId;
    $cible = 'owner.php';
    if (!$decisionId) {
        $cible .= '#salles';
    }
    if ($decisionId) {
        $sql = 'SELECT COUNT(*) FROM reservations WHERE id > ?';
        $avant = requete($pdo, $sql, [$decisionId])->fetchColumn();
        $pageDecision = intdiv((int) $avant, PAR_PAGE) + 1;
        $cible .= "?page=$pageDecision#reservation-$decisionId";
    }
    header('Location: ' . $cible, true, 303);
    exit;
}

// 3. Résumé des salles et des six derniers mois.
$message = $_SESSION['owner_message'] ?? '';
$decisionId = $_SESSION['decision_id'] ?? null;
unset($_SESSION['owner_message'], $_SESSION['decision_id']);
$salles = listeSalles($pdo, false);
$idSalle = (int) texte($_GET, 'modifier');
$salleEditee = array_column($salles, null, 'id')[$idSalle] ?? null;
$choix = explode(' · ', $salleEditee['equipements'] ?? '');
$ouvertes = array_sum(array_column($salles, 'active'));
$pending = (int) $pdo->query("SELECT COUNT(*) FROM reservations WHERE statut = 'En attente'")->fetchColumn();

// Toutes les dates, au tarif enregistré sur chaque facture. Une tranche dure 900 secondes.
$sql = "SELECT salle, COUNT(*) - COUNT(tarif_15min) AS sans_tarif,
               COALESCE(SUM((TIME_TO_SEC(TIMEDIFF(heure_fin, heure_debut)) DIV 900)
                            * tarif_15min * 100), 0) AS centimes
        FROM reservations
        WHERE statut = 'Confirmée'
        GROUP BY salle
        ORDER BY centimes DESC, salle";
$revenus = array_column($pdo->query($sql)->fetchAll(), null, 'salle');
foreach ($salles as $salle) {
    // Afficher aussi les salles sans réservation confirmée.
    $revenus[$salle['nom']] ??= ['centimes' => 0, 'sans_tarif' => 0];
}
$revenuTotal = array_sum(array_column($revenus, 'centimes'));
$sansTarif = array_sum(array_column($revenus, 'sans_tarif'));

function montantMAD(int $centimes): string
{
    return number_format($centimes / 100, 2, ',', ' ') . ' MAD';
}

$sql = "SELECT DATE_FORMAT(date_reservation, '%Y-%m') AS mois,
               COUNT(*) AS total, SUM(statut = 'Confirmée') AS confirmees
        FROM reservations
        WHERE date_reservation >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
        GROUP BY mois";
$totaux = [];
foreach ($pdo->query($sql) as $ligne) {
    $totaux[$ligne['mois']] = $ligne;
}

$moisAffiches = [];
$maximum = 1;
for ($i = 5; $i >= 0; $i--) {
    $date = strtotime("first day of -$i months");
    $cle = date('Y-m', $date);
    $total = (int) ($totaux[$cle]['total'] ?? 0);
    $confirmees = (int) ($totaux[$cle]['confirmees'] ?? 0);
    $moisAffiches[date('m/Y', $date)] = [$total, $confirmees];
    $maximum = max($maximum, $total);
}

// 4. Ajouter uniquement les filtres que le propriétaire a renseignés.
$filtresEnvoyes = isset($_GET['q']) || isset($_GET['statut']) || isset($_GET['date']) || isset($_GET['page']);
$search = trim(texte($_GET, 'q'));
$status = texte($_GET, 'statut');
$dateFilter = texte($_GET, 'date');
if (!isset(COULEURS_STATUT[$status])) {
    $status = '';
}
if (!dateValide($dateFilter)) {
    $dateFilter = '';
}

$conditions = [];
$parametres = [];
if ($status !== '') {
    $conditions[] = 'r.statut = ?';
    $parametres[] = $status;
}
if ($dateFilter !== '') {
    $conditions[] = 'r.date_reservation = ?';
    $parametres[] = $dateFilter;
}
if ($search !== '') {
    $mot = '%' . addcslashes($search, '\\%_') . '%';
    $colonnes = [];
    foreach (['nom', 'email', 'salle', 'objet', 'telephone'] as $colonne) {
        $colonnes[] = "r.$colonne LIKE ?";
        $parametres[] = $mot;
    }
    $conditions[] = '(' . implode(' OR ', $colonnes) . ')';
}
$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

// 5. Compter les résultats, puis charger seulement la page demandée.
$sql = "SELECT COUNT(*) FROM reservations r $where";
$totalDemandes = (int) requete($pdo, $sql, $parametres)->fetchColumn();
$pages = max(1, (int) ceil($totalDemandes / PAR_PAGE));
$page = min($pages, max(1, (int) texte($_GET, 'page')));
$decalage = ($page - 1) * PAR_PAGE;
$limite = PAR_PAGE;
$sql = "SELECT r.*, j.id_carte, j.mime, s.tarif_15min AS tarif_salle,
               TIME_TO_SEC(TIMEDIFF(r.heure_fin, r.heure_debut)) DIV 900 AS tranches
        FROM reservations r
        LEFT JOIN salles s ON s.nom = r.salle
        LEFT JOIN justificatifs j ON j.reservation_id = r.id
        $where ORDER BY r.id DESC LIMIT $limite OFFSET $decalage";
$requests = requete($pdo, $sql, $parametres)->fetchAll();
if (!in_array($decisionId, array_column($requests, 'id'))) {
    $decisionId = null;
}

$filtres = ['q' => $search, 'statut' => $status, 'date' => $dateFilter];
$precedente = http_build_query($filtres + ['page' => $page - 1]);
$suivante = http_build_query($filtres + ['page' => $page + 1]);
?>
<!doctype html>
<html lang="fr">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Roomly - Espace propriétaire</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>" />
    <script defer src="equipements.js?v=<?= filemtime(__DIR__ . '/equipements.js') ?>"></script>
    <script defer src="justificatif.js?v=<?= filemtime(__DIR__ . '/justificatif.js') ?>"></script>
  </head>
  <body>
    <header class="navbar">
      <div class="container nav-inner">
        <a class="logo" href="owner.php">
          Room<span>ly</span>
          <small style="font-size: 0.7rem; color: #64748b">PROPRIÉTAIRE</small>
        </a>
        <nav class="nav-links">
          <a href="#dashboard">Tableau de bord</a>
          <a href="#salles">Mes salles</a>
          <a href="owner.php#ajouter">Ajouter une salle</a>
          <a href="#demandes">Demandes</a>
          <a href="deconnexion.php">Déconnexion</a>
        </nav>
        <a class="btn secondary" href="client.php">Voir le site client ↗</a>
      </div>
    </header>
    <main class="container">
      <section class="admin-hero" id="dashboard">
        <div class="eyebrow">Espace privé propriétaire</div>
        <h1>Gérez vos salles et vos réservations.</h1>
        <p>Bienvenue, <?= e($_SESSION['user_nom']) ?>. Consultez les demandes et gérez les disponibilités.</p>
      </section>
      <section class="stats">
        <div class="panel"><strong><?= count($salles) ?></strong>Salles enregistrées</div>
        <div class="panel"><strong><?= $pending ?></strong>Demandes à traiter</div>
        <div class="panel"><strong><?= $ouvertes ?></strong>Salles ouvertes à la réservation</div>
      </section>
      <section class="panel revenue" aria-labelledby="titre-revenus">
        <div class="revenue-total">
          <h2 id="titre-revenus">Revenus totaux</h2>
          <strong><?= montantMAD($revenuTotal) ?></strong>
          <p>Réservations confirmées, toutes dates confondues.</p>
          <?php if ($sansTarif): ?>
            <small><?= $sansTarif ?> <?= $sansTarif == 1 ? 'réservation sans tarif exclue' : 'réservations sans tarif exclues' ?> du total.</small>
          <?php endif; ?>
        </div>
        <div>
          <h3>Revenus par salle</h3>
          <?php foreach ($revenus as $nom => $revenu): ?>
            <?php $part = $revenuTotal > 0 ? 100 * $revenu['centimes'] / $revenuTotal : 0; ?>
            <div class="revenue-row">
              <span><?= e($nom) ?>
                <?php if ($revenu['sans_tarif']): ?>
                  <small><?= $revenu['sans_tarif'] ?> sans tarif</small>
                <?php endif; ?>
              </span>
              <strong><?= montantMAD($revenu['centimes']) ?></strong>
              <div aria-hidden="true"><i style="width:<?= $part ?>%"></i></div>
            </div>
          <?php endforeach; ?>
          <?php if (!$revenus): ?>
            <p>Aucune salle enregistrée.</p>
          <?php endif; ?>
        </div>
      </section>
      <section class="panel metrics">
        <h2>Réservations par mois</h2>
        <p>Confirmées / demandes totales · selon la date de réunion</p>
        <?php foreach ($moisAffiches as $mois => [$total, $confirmees]): ?>
          <?php
          $largeur = 100 * $total / $maximum;
          $pourcentage = $total > 0 ? 100 * $confirmees / $total : 0;
          ?>
          <div>
            <time><?= $mois ?></time>
            <span>
              <i style="width:<?= $largeur ?>%">
                <b style="width:<?= $pourcentage ?>%"></b>
              </i>
            </span>
            <strong><?= $confirmees ?> / <?= $total ?></strong>
          </div>
        <?php endforeach; ?>
      </section>
      <section class="admin-grid section">
        <div class="panel" id="salles">
          <h2>Mes salles</h2>
          <?php if ($message && !$decisionId): ?>
            <p class="notice" role="status"><?= e($message) ?></p>
          <?php endif; ?>
          <?php foreach ($salles as $room): ?>
            <div class="room-row">
              <div>
                <strong><?= e($room['nom']) ?></strong>
                <small><?= $room['capacite'] ?> places <?= $room['equipements'] ? ' · '.e($room['equipements']) : '' ?></small>
                <small><?= tarifSalle($room) ?></small>
                <span class="status <?= $room['active'] ? 'available' : 'declined' ?>"><?= $room['active'] ? 'Active' : 'Indisponible' ?></span>
              </div>
              <a class="btn secondary" href="owner.php?modifier=<?= $room['id'] ?>#ajouter">Modifier</a>
              <form method="post" enctype="multipart/form-data" class="field photo-form">
                <?= champs($room['id']) ?>
                <?php if ($room['photo']): ?>
                    <img src="photo.php?id=<?= $room['id'] ?>" alt="<?= e($room['nom']) ?>" width="110">
                <?php endif; ?>
                <label>Photo JPG ou PNG · 5 Mo maximum
                    <input type="file" accept="image/jpeg,image/png" name="photo" required>
                </label>
                <button class="btn secondary" name="action" value="photo">Enregistrer la photo</button>
              </form>
              <form method="post">
                <?= champs($room['id']) ?>
                <button class="btn secondary" name="action" value="<?= $room['active'] ? 'close' : 'open' ?>"><?= $room['active'] ? 'Désactiver' : 'Activer' ?></button>
              </form>
            </div>
          <?php endforeach; ?>
          <p class="note">Désactiver une salle bloque les nouvelles demandes et conserve les réservations existantes.</p>
        </div>
        <div class="panel" id="ajouter">
          <h2><?= $salleEditee ? 'Modifier la salle' : 'Ajouter une salle' ?></h2>
          <form method="post">
            <?= champs($salleEditee['id'] ?? 0) ?>
            <input type="hidden" name="action" value="<?= $salleEditee ? 'edit' : 'add' ?>">
            <div class="form-grid">
              <label class="field full">Nom de la salle *
                <input name="nom" required maxlength="100" placeholder="Ex. Salle Lumière" value="<?= e($salleEditee['nom'] ?? '') ?>">
              </label>
              <label class="field">Capacité *
                <input type="number" name="capacite" min="1" max="2147483647" required placeholder="Ex. 10" value="<?= e($salleEditee['capacite'] ?? '') ?>">
              </label>
              <label class="field">Disponibilité *
                <select name="active" required>
                  <option value="1">Disponible</option>
                  <option value="0" <?= ($salleEditee['active'] ?? 1) ? '' : 'selected' ?>>Indisponible</option>
                </select>
              </label>
              <label class="field full">Tarif par tranche de 15 minutes (MAD)
                <input type="number" name="tarif_15min" step="0.01" min="0" max="99999999.99" placeholder="Non défini" value="<?= e($salleEditee['tarif_15min'] ?? '') ?>">
                <small>Sans tarif, le client reçoit une confirmation. Le premier tarif s’applique aussi aux réservations confirmées sans facture. Les factures déjà émises gardent leur tarif.</small>
              </label>
              <div class="field full" role="group" aria-labelledby="titre-equipements">
                <div class="equipment-heading">
                  <strong id="titre-equipements">Équipements</strong>
                  <label class="equipment-all" hidden>
                    <input type="checkbox" id="tous-equipements"> Tous
                  </label>
                </div>
                <div class="equipment-options">
                  <?php foreach (EQUIPEMENTS as $item): ?>
                    <label><input type="checkbox" name="equipment[]" value="<?= e($item) ?>" <?= in_array($item, $choix, true) ? 'checked' : '' ?>><?= e($item) ?></label>
                  <?php endforeach; ?>
                </div>
              </div>
              <label class="field full">Description
                <textarea name="description" maxlength="2000" placeholder="Décrivez la salle..."><?= e($salleEditee['description'] ?? '') ?></textarea>
              </label>
            </div>
            <p class="note">* Champs obligatoires</p>
            <button class="btn" type="submit"><?= $salleEditee ? 'Enregistrer les modifications' : 'Ajouter la salle +' ?></button>
            <?php if ($salleEditee): ?>
              <a class="btn secondary" href="owner.php#salles">Annuler</a>
            <?php endif; ?>
          </form>
        </div>
      </section>
      <section class="section" id="demandes">
        <div class="panel">
          <h2>Demandes de réservation reçues</h2>
          <form action="owner.php#demandes" class="filters">
              <label class="field">Recherche<input type="search" name="q" placeholder="Client, salle, objet…" value="<?= e($search) ?>"></label>
              <label class="field">Statut<select name="statut"><option value="">Tous</option>
                  <?php foreach (array_keys(COULEURS_STATUT) as $option): ?>
                      <option <?= $option === $status ? 'selected' : '' ?>><?= $option ?></option>
                  <?php endforeach; ?>
              </select></label>
              <label class="field">Date<input type="date" name="date" value="<?= e($dateFilter) ?>"></label>
              <button class="btn" type="submit">Filtrer</button>
              <?php if ($filtresEnvoyes): ?>
                  <a class="btn secondary" href="owner.php#demandes">Réinitialiser</a>
              <?php else: ?>
                  <button class="btn secondary" type="reset">Réinitialiser</button>
              <?php endif; ?>
          </form>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Client</th>
                  <th>Salle</th>
                  <th>Date</th>
                  <th>Horaire</th>
                  <th>Total</th>
                  <th>Statut</th><th>Décision</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!$requests): ?>
                    <tr><td colspan="7">Aucune demande reçue.</td></tr>
                <?php endif; ?>
                <?php foreach ($requests as $r): ?>
                  <tr id="reservation-<?= (int)$r['id'] ?>">
                    <td>
                      <?= e($r['nom']) ?>
                      <small><?= e($r['email']) ?></small>
                      <small><?= e($r['telephone'] ?? '') ?></small>
                      <?php if ($r['mime']): ?>
                        <a class="btn secondary voir-justificatif" aria-haspopup="dialog"
                           href="justificatif.php?id=<?= (int) $r['id'] ?>&amp;apercu=1"
                           data-type="<?= e($r['mime']) ?>" data-carte="<?= e($r['id_carte']) ?>"
                           data-client="<?= e($r['nom']) ?>">Voir le justificatif</a>
                      <?php endif; ?>
                    </td>
                    <td><?= e($r['salle']) ?><small><?= $r['participants'] ?> pers.</small>
                      <details><summary>Détails</summary>
                        <?= e($r['objet']) ?><br><?= e($r['equipements']) ?><br><?= e($r['informations']) ?>
                      </details>
                    </td>
                    <td><?= date('d/m/Y', strtotime($r['date_reservation'])) ?></td>
                    <td><?= substr($r['heure_debut'],0,5) ?>–<?= substr($r['heure_fin'],0,5) ?></td>
                    <td class="total-reservation">
                      <strong><?= totalReservation($r) ?></strong>
                      <?php if ($r['statut'] === 'En attente' && $r['tarif_salle'] !== null): ?>
                        <small>Estimation</small>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="status <?= COULEURS_STATUT[$r['statut']] ?? '' ?>">
                        <?= e($r['statut']) ?>
                      </span>
                      <small><?= e($r['motif_refus'] ?? '') ?></small>
                    </td>
                    <td>
                      <?php if ($decisionId === (int)$r['id']): ?>
                        <span role="status"><?= e($message) ?></span>
                      <?php endif; ?>
                      <?php if ($r['statut'] === 'En attente'): ?>
                        <form method="post" class="decisions">
                          <?= champs($r['id']) ?>
                          <input type="hidden" name="version" value="<?= e($r['date_modification']) ?>">
                          <input name="motif" aria-label="Motif du refus" placeholder="Motif du refus (facultatif)" maxlength="300">
                          <button class="btn" name="action" value="approve">Confirmer</button>
                          <button class="btn declined" name="action" value="reject">Refuser</button>
                        </form>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if ($pages > 1): ?>
          <nav class="filters" aria-label="Pagination des demandes">
            <?php if ($page > 1): ?>
                <a href="?<?= e($precedente) ?>#demandes">← Page précédente</a>
            <?php endif; ?>
            <span>Page <?= $page ?> / <?= $pages ?> — <?= $totalDemandes ?> demande(s)</span>
            <?php if ($page < $pages): ?>
                <a href="?<?= e($suivante) ?>#demandes">Page suivante →</a>
            <?php endif; ?>
          </nav>
          <?php endif; ?>
        </div>
      </section>
      <dialog id="justificatif" aria-labelledby="titre-justificatif">
        <header>
          <div>
            <h2 id="titre-justificatif">Justificatif d’identité</h2>
            <span id="identite-client"></span>
          </div>
          <form method="dialog">
            <button class="btn secondary" autofocus>Fermer</button>
          </form>
        </header>
        <div id="apercu-document"></div>
        <a id="copie-document">Télécharger la copie</a>
      </dialog>
    </main>
    <footer class="footer">
      <div class="container">Roomly — Administration propriétaire.</div>
    </footer>
  </body>
</html>
