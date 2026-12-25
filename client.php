<?php
require_once __DIR__ . '/session.php';
demarrerSession();
require_once __DIR__ . '/commun.php';

// Un seul appel donne les jours et les horaires libres du mois choisi.
if (isset($_GET['horaires'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        exit;
    }
    $mois = texte($_GET, 'mois');
    $premier = $mois . '-01';
    $salle = texte($_GET, 'salle');
    $sallesActives = array_column(listeSalles($pdo, true), 'nom');
    if (!dateValide($premier) || !in_array($salle, $sallesActives, true)) {
        exit('{}');
    }
    $dernier = date('Y-m-t', strtotime($premier));
    $edit = (int) texte($_GET, 'edit');

    // Lors d'une modification, le client peut garder sa propre réservation.
    $sql = "SELECT date_reservation, heure_debut, heure_fin FROM reservations
            WHERE salle = ? AND date_reservation BETWEEN ? AND ?
              AND statut IN ('En attente', 'Confirmée')
              AND NOT (id = ? AND user_id = ?)
            ORDER BY heure_debut";
    $agenda = requete($pdo, $sql, [$salle, $premier, $dernier, $edit, $_SESSION['user_id']]);
    $occupe = [];
    foreach ($agenda as $r) {
        $occupe[$r['date_reservation']][] = [substr($r['heure_debut'], 0, 5), substr($r['heure_fin'], 0, 5)];
    }

    $joursLibres = [];
    $aujourdhui = date('Y-m-d');
    $nombreJours = (int) substr($dernier, 8, 2);
    for ($numero = 1; $numero <= $nombreJours; $numero++) {
        $jour = sprintf('%s-%02d', $mois, $numero);
        if ($jour < $aujourdhui) {
            continue;
        }
        $plages = libres($occupe[$jour] ?? [], $jour);
        if ($plages) {
            $joursLibres[$jour] = $plages;
        }
    }
    echo json_encode($joursLibres);
    exit;
}

// 1. Informations du visiteur et messages de la page précédente.
$connecte = isset($_SESSION['user_id']);
$nom = $_SESSION['user_nom'] ?? '';
$email = $_SESSION['user_email'] ?? '';
$info = $_SESSION['info'] ?? '';
$reservation_error = $_SESSION['reservation_error'] ?? '';
$formulaire = $_SESSION['reservation_data'] ?? [];
unset($_SESSION['info'], $_SESSION['reservation_error'], $_SESSION['reservation_data']);

// 2. Le formulaire d'annulation est le seul POST envoyé à cette page.
if ($connecte && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJeton();
    $id = (int) texte($_POST, 'annuler');
    $sql = "UPDATE reservations SET statut = 'Annulée'
            WHERE id = ? AND user_id = ?
              AND statut IN ('Confirmée', 'En attente')
              AND TIMESTAMP(date_reservation, heure_debut) > ?";
    $annulation = requete($pdo, $sql, [$id, $_SESSION['user_id'], date('Y-m-d H:i:s')]);
    $_SESSION['info'] = $annulation->rowCount()
        ? 'Réservation annulée. Le créneau est libéré.'
        : 'Annulation impossible.';
    header('Location: client.php#compte', true, 303);
    exit;
}

// 3. Charger les demandes du client et les valeurs à afficher dans le formulaire.
$edit = 0;
$preuve = false;
$demandes = [];
if ($connecte) {
    $sql = 'SELECT r.*, j.reservation_id AS preuve, s.tarif_15min AS tarif_salle,
                   TIME_TO_SEC(TIMEDIFF(r.heure_fin, r.heure_debut)) DIV 900 AS tranches
            FROM reservations r
            LEFT JOIN salles s ON s.nom = r.salle
            LEFT JOIN justificatifs j ON j.reservation_id = r.id
            WHERE r.user_id = ? ORDER BY r.id DESC';
    $demandes = requete($pdo, $sql, [$_SESSION['user_id']])->fetchAll();

    $idChoisi = (int) texte($_GET, 'edit');
    foreach ($demandes as $demande) {
        if ((int) $demande['id'] !== $idChoisi || !modifiable($demande)) {
            continue;
        }
        $edit = $idChoisi;
        $preuve = (bool) $demande['preuve'];
        $demande['equipment'] = explode(', ', $demande['equipements'] ?? '');
        $demande['heure_debut'] = substr($demande['heure_debut'], 0, 5);
        $demande['heure_fin'] = substr($demande['heure_fin'], 0, 5);

        // Après une erreur, préserver en priorité ce que le client vient de saisir.
        $formulaire = array_replace($demande, $formulaire);
        break;
    }

    if (!$formulaire) {
        // Un clic dans le calendrier propose une nouvelle réservation.
        foreach (['date_reservation', 'heure_debut', 'heure_fin', 'participants', 'salle'] as $champ) {
            $formulaire[$champ] = texte($_GET, $champ);
        }
    }
}
$choix = $formulaire['equipment'] ?? [];
if (!is_array($choix)) {
    $choix = [];
}

// 4. Trouver les trous entre des réunions déjà classées par heure de début.
function libres(array $intervalles, string $jour): array
{
    $prochainDebut = '00:00';
    if ($jour === date('Y-m-d')) {
        if (date('H:i') >= '23:45') {
            return [];
        }
        // Un quart d'heure dure 900 secondes.
        $quartSuivant = intdiv(time(), 900) + 1;
        $prochainDebut = date('H:i', $quartSuivant * 900);
    }

    $plages = [];
    foreach ($intervalles as [$debut, $fin]) {
        if ($debut > $prochainDebut) {
            $plages[] = [$prochainDebut, $debut];
        }
        $prochainDebut = max($prochainDebut, $fin);
    }
    if ($prochainDebut < '23:45') {
        $plages[] = [$prochainDebut, '23:45'];
    }
    return $plages;
}

// 5. Lire les filtres du calendrier.
$filtresEnvoyes = isset($_GET['jour']) || isset($_GET['places']) || isset($_GET['outil']);
$date_min = date('Y-m-d');
$jour = texte($_GET, 'jour');
if (!dateValide($jour) || $jour < $date_min) {
    $jour = $date_min;
}
$places = max(1, (int) texte($_GET, 'places'));
$outil = texte($_GET, 'outil');
if (!in_array($outil, EQUIPEMENTS, true)) {
    $outil = '';
}

$sql = "SELECT salle, heure_debut, heure_fin FROM reservations
        WHERE date_reservation = ? AND statut IN ('En attente', 'Confirmée')
        ORDER BY heure_debut";
$agenda = requete($pdo, $sql, [$jour]);
$occupe = [];
foreach ($agenda as $reunion) {
    $debut = substr($reunion['heure_debut'], 0, 5);
    $fin = substr($reunion['heure_fin'], 0, 5);
    $occupe[$reunion['salle']][] = [$debut, $fin];
}

// Le formulaire propose toutes les salles actives. Les cartes respectent les filtres.
$salles = listeSalles($pdo, true);
$visibles = [];
foreach ($salles as $salle) {
    $equipements = explode(' · ', $salle['equipements']);
    $assezDePlaces = $salle['capacite'] >= $places;
    $outilDisponible = $outil === '' || in_array($outil, $equipements, true);
    if ($assezDePlaces && $outilDisponible) {
        $salle['plages'] = libres($occupe[$salle['nom']] ?? [], $jour);
        $visibles[] = $salle;
    }
}

$nomsJours = ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'];
$semaine = [];
for ($i = 0; $i < 7; $i++) {
    $instant = strtotime("+$i days", strtotime($jour));
    $filtres = ['jour' => date('Y-m-d', $instant), 'places' => $places, 'outil' => $outil];
    $semaine[] = [
        'nom' => $nomsJours[date('w', $instant)],
        'date' => date('d/m', $instant),
        'url' => http_build_query($filtres),
    ];
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roomly - Nos espaces</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <?php if ($connecte): ?>
        <script defer src="equipements.js?v=<?= filemtime(__DIR__ . '/equipements.js') ?>"></script>
        <script defer src="reservation.js?v=<?= filemtime(__DIR__ . '/reservation.js') ?>"></script>
    <?php endif; ?>
</head>

<body>
    <!-- Barre de navigation -->
    <header class="navbar">
        <div class="container nav-inner">
            <a class="logo" href="client.php">
                Room<span>ly</span>
            </a>
            <nav class="nav-links">
                <?php if (proprietaire($pdo)): ?>
                    <a href="owner.php">Administration</a>
                <?php endif; ?>
                <a href="#accueil">Accueil</a>
                <a href="#espaces">Nos espaces</a>
                <?php if ($connecte): ?>
                    <a href="#compte">Mon compte</a>
                    <a href="#reservation">Réserver</a>
                <?php endif; ?>
            </nav>
            <?php if ($connecte): ?>
                <a class="btn secondary" href="deconnexion.php">
                    Déconnexion
                </a>
            <?php else: ?>
                <a class="btn" href="connexion.php">
                    Se connecter
                </a>
            <?php endif; ?>
        </div>
    </header>
    <!-- Présentation principale -->
    <section class="hero" id="accueil">
        <div class="container hero-grid">
            <div>
                <div class="eyebrow">
                    Réservation simple et rapide
                </div>
                <?php if ($connecte): ?>
                    <h1>
                        Bienvenue, <?= e($nom) ?> !
                    </h1>
                <?php else: ?>
                    <h1>
                        Trouvez l'espace idéal pour votre réunion.
                    </h1>
                <?php endif; ?>
                <p>
                    Découvrez nos salles, choisissez votre espace
                    et organisez vos réunions en toute simplicité.
                </p>
                <a class="btn" href="#espaces">
                    Découvrir nos espaces
                </a>
                <?php if (!$connecte): ?>
                    <a class="btn secondary" href="inscription.php">
                        Créer un compte
                    </a>
                <?php endif; ?>
            </div>
            <div class="hero-art">
                <div class="window"></div>
                <strong>Un espace adapté à chaque idée.</strong>
            </div>
        </div>
    </section>
    <main class="container">
        <!-- Informations du compte : uniquement pour les utilisateurs connectés -->
        <?php if ($connecte): ?>
            <section class="section" id="compte">
                <div class="panel">
                    <div class="eyebrow">Espace personnel</div>
                    <h2>Mes informations</h2>
                    <div class="room-row">
                        <div>
                            <strong>Nom complet</strong>
                            <small><?= e($nom) ?></small>
                        </div>
                    </div>
                    <div class="room-row">
                        <div>
                            <strong>Adresse e-mail</strong>
                            <small><?= e($email) ?></small>
                        </div>
                    </div>
                    <h2>Mes réservations</h2>
                    <?php if ($info !== ''): ?>
                        <p role="status"><?= e($info) ?></p>
                    <?php endif; ?>
                    <?php foreach ($demandes as $r): ?>
                        <div class="room-row reservation-row">
                            <div><?= e($r['salle']) ?><small><?= e($r['date_reservation']) ?> · <?= substr($r['heure_debut'],0,5) ?> – <?= substr($r['heure_fin'],0,5) ?></small></div>
                            <div><strong><?= e($r['statut']) ?></strong>
                                <?php if ($r['motif_refus']): ?>
                                    <small><?= e($r['motif_refus']) ?></small>
                                <?php endif; ?>
                            </div>
                            <div class="total-reservation">
                                <small><?= $r['statut'] === 'En attente' ? 'Total estimé' : 'Total' ?></small>
                                <strong><?= totalReservation($r) ?></strong>
                            </div>
                            <?php if ($r['statut'] === 'Confirmée'): ?>
                                <a class="btn secondary" href="confirmation.php?id=<?= $r['id'] ?>">Télécharger <?= $r['tarif_15min'] === null ? 'la confirmation' : 'la facture' ?> (PDF)</a>
                            <?php endif; ?>
                            <?php if (modifiable($r)): ?>
                                <a class="btn secondary edit-booking" href="?edit=<?= $r['id'] ?>#reservation">Modifier</a>
                                <details><summary>Annuler</summary>
                                    <form method="post" action="client.php">
                                        <input type="hidden" name="csrf" value="<?= jeton() ?>">
                                        <button class="btn declined" name="annuler" value="<?= $r['id'] ?>">Confirmer l’annulation</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$demandes): ?>
                        <p>Aucune demande enregistrée.</p>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
        <!-- Présentation des salles -->
        <section class="section" id="espaces">
            <div class="section-head">
                <div class="eyebrow">Nos espaces</div>
                <h2>Choisissez votre salle</h2>
                <p>
                    Découvrez nos espaces et choisissez celui
                    qui correspond à vos besoins.
                </p>
            </div>
            <form action="client.php#espaces" class="filters panel">
                <label class="field">Date<input type="date" required name="jour" min="<?= $date_min ?>" value="<?= e($jour) ?>"></label>
                <label class="field">Places minimum<input type="number" name="places" min="1" value="<?= $places ?>"></label>
                <label class="field">Équipement<select name="outil"><option value="">Tous</option>
                    <?php foreach (EQUIPEMENTS as $item): ?>
                        <option <?= $outil === $item ? 'selected' : '' ?>><?= e($item) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <button class="btn" type="submit">Voir les disponibilités</button>
                <?php if ($filtresEnvoyes): ?>
                    <!-- Recharger les salles sans les filtres présents dans l'URL. -->
                    <a class="btn secondary" href="client.php#espaces">Réinitialiser</a>
                <?php else: ?>
                    <!-- Effacer les saisies en cours sans quitter la page. -->
                    <button class="btn secondary" type="reset">Réinitialiser</button>
                <?php endif; ?>
            </form>
            <nav class="days" aria-label="Calendrier des disponibilités">
                <?php foreach ($semaine as $index => $journee): ?>
                    <a href="?<?= e($journee['url']) ?>#espaces" <?= $index === 0 ? 'aria-current="date"' : '' ?>>
                        <?= $journee['nom'] ?>
                        <strong><?= $journee['date'] ?></strong>
                    </a>
                <?php endforeach; ?>
            </nav>
            <p class="note">Plages libres à Casablanca · Sélectionnez une plage pour proposer une réunion d’une heure maximum par défaut. Vous pourrez ajuster les horaires.</p>
            <div class="cards">
                <?php if (!$visibles): ?>
                    <p>Aucune salle disponible pour le moment.</p>
                <?php endif; ?>
                <?php foreach ($visibles as $room): ?>
                    <article class="card">
                        <?php if ($room['photo']): ?>
                            <img class="room-img" alt="<?= e($room['nom']) ?>" src="photo.php?id=<?= $room['id'] ?>">
                        <?php else: ?>
                            <div class="room-img empty-photo">Photo à venir</div>
                        <?php endif; ?>
                        <?php if ($room['plages']): ?>
                            <span class="status available">Créneaux libres</span>
                        <?php else: ?>
                            <span class="status declined">Aucun créneau</span>
                        <?php endif; ?>
                        <h3><?= e($room['nom']) ?></h3>
                        <strong><?= tarifSalle($room) ?></strong>
                        <p><?= e($room['description']) ?></p>
                        <div class="meta">
                            👥 <?= $room['capacite'] ?> personnes
                            <?= $room['equipements'] ? ' · ' . e($room['equipements']) : '' ?>
                        </div>
                        <div class="slots">
                            <?php foreach ($room['plages'] as [$debut, $fin]): ?>
                                <?php
                                // Proposer au maximum une heure dans la plage disponible.
                                $heureSuivante = (int) substr($debut, 0, 2) + 1;
                                $finProposee = sprintf('%02d:%s', $heureSuivante, substr($debut, 3));
                                $url = http_build_query([
                                    'salle' => $room['nom'],
                                    'date_reservation' => $jour,
                                    'heure_debut' => $debut,
                                    'heure_fin' => min($fin, $finProposee),
                                    'participants' => $places,
                                ]);
                                $lien = $connecte ? '?' . $url . '#reservation' : 'connexion.php';
                                ?>
                                <a href="<?= e($lien) ?>"><?= $debut ?> – <?= $fin ?></a>
                            <?php endforeach; ?>
                        </div>
                        <?php if (!$connecte): ?>
                            <a class="btn secondary" href="connexion.php">Se connecter pour réserver</a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <!-- Formulaire de réservation : uniquement pour les utilisateurs connectés -->
        <?php if ($connecte): ?>
            <section class="section" id="reservation">
                <div class="section-head">
                    <div class="eyebrow">Votre demande</div>
                    <h2>Demande de réservation</h2>
                    <p>
                        Complétez les informations ci-dessous pour envoyer
                        votre demande à notre équipe.
                    </p>
                </div>
                <div class="booking">
                    <!-- Instructions pour aider le client -->
                    <aside class="info">
                        <h2 style="color: white">
                            Comment réserver ?
                        </h2>
                        <p>
                            Suivez ces étapes pour envoyer votre demande.
                        </p>
                        <ol>
                            <li>Choisissez la salle souhaitée.</li>
                            <li>Indiquez la date de votre réunion.</li>
                            <li>Choisissez les heures de début et de fin.</li>
                            <li>Indiquez le nombre de participants.</li>
                            <li>Sélectionnez les équipements nécessaires.</li>
                            <li>Indiquez votre numéro de carte d’identité et joignez une copie lisible.</li>
                        </ol>
                        <p>
                            Votre demande sera ensuite examinée
                            par notre équipe.
                        </p>
                    </aside>
                    <!-- Formulaire -->
                    <form class="form-card"
                          action="enregistrer_reservation.php"
                          method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf" value="<?= jeton() ?>">
                        <?php if ($reservation_error !== ""): ?>
                            <div class="notice error" role="alert">
                                <?= e($reservation_error) ?>
                            </div>
                        <?php endif; ?>
                        <div class="form-grid">
                            <input type="hidden" name="edit" value="<?= $edit ?>">
                            <?php if ($edit): ?>
                                <div class="field full notice edit-notice">
                                    <span>Modification de la réservation #<?= $edit ?>. Après envoi, la demande devra être validée à nouveau.</span>
                                    <a class="btn secondary" href="client.php#compte">Quitter</a>
                                </div>
                            <?php endif; ?>
                            <!-- Informations du client -->
                            <div class="field">
                                <label for="nom">Nom complet *</label>
                                <input
                                    type="text"
                                    id="nom"
                                    name="nom"
                                    value="<?= e($nom) ?>"
                                    readonly
                                    required
                                >
                            </div>
                            <div class="field">
                                <label for="email">Adresse e-mail *</label>
                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    value="<?= e($email) ?>"
                                    readonly
                                    required
                                >
                            </div>
                            <label class="field full">Téléphone (facultatif)
                                <input name="telephone" type="tel" autocomplete="tel" maxlength="25" placeholder="+212 6 12 34 56 78" value="<?= e($formulaire['telephone'] ?? '') ?>">
                            </label>
                            <fieldset class="field full identity">
                                <legend>Justificatif d’identité</legend>
                                <?php if ($preuve): ?>
                                    <p>Votre justificatif est enregistré. Laissez les deux champs vides pour le conserver ou remplissez les deux pour le remplacer.</p>
                                <?php else: ?>
                                    <p>Pour vérifier votre identité, le propriétaire doit pouvoir lire le numéro et le nom sur la copie de votre carte.</p>
                                <?php endif; ?>
                                <label for="id_carte">Numéro de carte d’identité <?= $preuve ? '' : '*' ?></label>
                                <input id="id_carte" name="id_carte" autocomplete="off" maxlength="50" placeholder="Ex. AB123456" value="<?= e($formulaire['id_carte'] ?? '') ?>" <?= $preuve ? '' : 'required' ?>>
                                <small>Recopiez le numéro inscrit sur votre carte nationale d’identité.</small>
                                <label for="fichier">Joindre un document <?= $preuve ? '' : '*' ?></label>
                                <input type="file" id="fichier" name="fichier" accept="image/jpeg,image/png,application/pdf" aria-describedby="formats" <?= $preuve ? '' : 'required' ?>>
                                <small id="formats">Choisissez une photo nette ou un scan du recto de votre carte. Un seul fichier PDF, JPG ou PNG, 5 Mo maximum. Après une erreur, sélectionnez à nouveau le fichier.</small>
                            </fieldset>
                            <div class="field">
                                <label for="objet">
                                    Objet de la réunion *
                                </label>
                                <input
                                    type="text"
                                    id="objet"
                                    name="objet"
                                    placeholder="Exemple : Réunion de projet"
                                    value="<?= e($formulaire['objet'] ?? '') ?>"
                                    required
                                >
                            </div>
                            <div class="field">
                                <label for="salle">Salle souhaitée *</label>
                                <select id="salle" name="salle" required>
                                    <option value="">
                                        Choisir une salle
                                    </option>
                                    <?php foreach ($salles as $room): ?>
                                        <option value="<?= e($room['nom']) ?>"
                                                data-capacite="<?= (int) $room['capacite'] ?>"
                                                data-tarif="<?= e($room['tarif_15min']) ?>"
                                                data-equipements="<?= e($room['equipements']) ?>"
                                                <?= ($formulaire['salle'] ?? '') === $room['nom'] ? 'selected' : '' ?>>
                                            <?= e($room['nom']) ?> (<?= $room['capacite'] ?> places) · <?= tarifSalle($room) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="participants">
                                    Nombre de participants *
                                </label>
                                <input
                                    type="number"
                                    id="participants"
                                    name="participants"
                                    min="1"
                                    placeholder="Exemple : 5"
                                    value="<?= e($formulaire['participants'] ?? '') ?>"
                                    required
                                >
                                <small id="aide-places">
                                    Maximum selon la capacité de la salle choisie.
                                </small>
                            </div>
                            <div id="champ-mois" hidden>
                                <label for="mois">Mois de réservation *</label>
                                <input type="month" id="mois" min="<?= substr($date_min, 0, 7) ?>" placeholder="AAAA-MM">
                                <small>Changez le mois pour voir d’autres dates.</small>
                            </div>
                            <div class="field full">
                                <label for="date_reservation">
                                    Date de réservation *
                                </label>
                                <input
                                    type="date"
                                    id="date_reservation"
                                    name="date_reservation"
                                    min="<?= e($date_min) ?>"
                                    value="<?= e($formulaire['date_reservation'] ?? '') ?>"
                                    required
                                >
                                <small id="aide-date" role="status">
                                    Choisissez aujourd'hui ou une date future.
                                </small>
                            </div>
                            <!-- Équipements -->
                            <div class="field full" role="group" aria-labelledby="titre-equipements">
                                <div class="equipment-heading">
                                    <strong id="titre-equipements">Équipements souhaités</strong>
                                    <label class="equipment-all" hidden>
                                        <input type="checkbox" id="tous-equipements">
                                        Tous
                                    </label>
                                </div>
                                <small id="aide-equipements">
                                    Vous pouvez sélectionner plusieurs équipements.
                                </small>
                                <div class="equipment-options">
                                    <?php foreach (EQUIPEMENTS as $item): ?>
                                    <label>
                                        <input type="checkbox" name="equipment[]" value="<?= e($item) ?>" <?= in_array($item, $choix, true) ? "checked" : "" ?>>
                                        <?= e($item) ?>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <!-- Horaires -->
                            <div class="field">
                                <label for="heure_debut">
                                    Heure de début *
                                </label>
                                <select id="heure_debut" name="heure_debut" required>
                                    <option value="">Choisir une heure</option>
                                    <?php optionsHeures($formulaire['heure_debut'] ?? ''); ?>
                                </select>
                                <small id="aide-debut" role="status">Format 24h — Exemple : 09:00.</small>
                            </div>
                            <div class="field">
                                <label for="heure_fin">
                                    Heure de fin *
                                </label>
                                <select id="heure_fin" name="heure_fin" required>
                                    <option value="">Choisir une heure</option>
                                    <?php optionsHeures($formulaire['heure_fin'] ?? ''); ?>
                                </select>
                                <small id="aide-fin">L'heure de fin doit être après l'heure de début.</small>
                            </div>
                            <output id="prix-reservation" for="salle heure_debut heure_fin" hidden aria-live="polite">
                                <span>Total estimé
                                    <small id="detail-prix"></small>
                                </span>
                                <strong id="prix-total"></strong>
                            </output>
                            <!-- Informations complémentaires -->
                            <div class="field full">
                                <label for="informations">
                                    Informations complémentaires
                                </label>
                                <textarea
                                    id="informations"
                                    name="informations"
                                    placeholder="Décrivez vos besoins particuliers..."
                                ><?= e($formulaire['informations'] ?? '') ?></textarea>
                            </div>
                        </div>
                        <p class="note">
                            * Champs obligatoires.
                            Vérifiez vos informations avant d'envoyer
                            votre demande.
                        </p>
                        <button class="btn" type="submit">
                            Envoyer ma demande →
                        </button>
                    </form>
                </div>
            </section>
        <?php else: ?>
            <!-- Message destiné aux visiteurs non connectés -->
            <section class="section">
                <div class="panel">
                    <h2>Vous souhaitez réserver une salle ?</h2>
                    <p>
                        Connectez-vous à votre compte ou créez-en un
                        pour envoyer une demande de réservation.
                    </p>
                    <a class="btn" href="connexion.php">
                        Se connecter
                    </a>
                    <a class="btn secondary" href="inscription.php">
                        Créer un compte
                    </a>
                </div>
            </section>
        <?php endif; ?>
    </main>
    <!-- Pied de page -->
    <footer class="footer">
        <div class="container">
            © 2026 Roomly — Réservation d'espaces et de salles de réunion.
        </div>
    </footer>

</body>
</html>
