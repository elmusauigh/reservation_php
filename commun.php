<?php
// Les pages chargent ce fichier avec require_once.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// 1. Connexion à MySQL. XAMPP peut fournir ses propres paramètres.
date_default_timezone_set('Africa/Casablanca');

$host = getenv('ROOMLY_DB_HOST') ?: 'localhost';
$port = getenv('ROOMLY_DB_PORT') ?: '3306';
$base = getenv('ROOMLY_DB_NAME') ?: 'roomly';
$utilisateur = getenv('ROOMLY_DB_USER') ?: 'root';
$motDePasse = (string) getenv('ROOMLY_DB_PASSWORD');
$adresse = "mysql:host=$host;port=$port;dbname=$base;charset=utf8mb4";

try {
    $pdo = new PDO($adresse, $utilisateur, $motDePasse, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $erreur) {
    error_log($erreur->getMessage());
    http_response_code(503);
    exit('Erreur de connexion à la base de données.');
}

// Chaque ? du SQL reçoit une valeur du tableau, dans le même ordre.
function requete(PDO $pdo, string $sql, array $valeurs = []): PDOStatement
{
    $requete = $pdo->prepare($sql);
    $requete->execute($valeurs);
    return $requete;
}

// 2. Formulaires et affichage
const EQUIPEMENTS = ['Wi-Fi', 'Écran', 'Vidéoprojecteur', 'Tableau blanc', 'Visioconférence'];

// Exemple : texte($_POST, 'email') renvoie '' si le champ manque.
function texte(array $source, string $champ): string
{
    $valeur = $source[$champ] ?? '';
    return is_string($valeur) ? $valeur : '';
}

// Afficher un texte dans le HTML sans interpréter ses balises.
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Un seul jeton par session, partagé par les formulaires.
function jeton(): string
{
    if (!isset($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verifierJeton(): void
{
    $recu = texte($_POST, 'csrf');
    if (!hash_equals(jeton(), $recu)) {
        http_response_code(403);
        exit('Formulaire expiré. Rechargez la page.');
    }
}

function proprietaire(PDO $pdo): bool
{
    if (!isset($_SESSION['user_id'])) {
        return false;
    }

    $sql = 'SELECT is_owner FROM users WHERE id = ?';
    $role = requete($pdo, $sql, [$_SESSION['user_id']])->fetchColumn();
    return (bool) $role;
}

// 3. Salles et réservations
function tarifSalle(array $salle): string
{
    if ($salle['tarif_15min'] === null) {
        return 'Tarif non défini';
    }
    return number_format($salle['tarif_15min'], 2, ',', ' ') . ' MAD / 15 min';
}

// Le client, le propriétaire et la facture utilisent le même calcul.
function totalReservation(array $r): string
{
    if ($r['statut'] === 'En attente') {
        $tarif = $r['tarif_salle'];
    } elseif ($r['statut'] === 'Confirmée') {
        $tarif = $r['tarif_15min'];
    } else {
        return '—';
    }
    if ($tarif === null) {
        return 'Tarif non défini';
    }

    // Le tarif en base a deux décimales. Multiplier en centimes.
    $centimes = (int) str_replace('.', '', $tarif);
    return number_format($r['tranches'] * $centimes / 100, 2, ',', ' ') . ' MAD';
}

function listeSalles(PDO $pdo, bool $activesSeulement): array
{
    $sql = 'SELECT s.*, p.salle_id AS photo
            FROM salles s
            LEFT JOIN photos_salles p ON p.salle_id = s.id';
    if ($activesSeulement) {
        $sql .= ' WHERE s.active = 1';
    }
    return $pdo->query($sql . ' ORDER BY s.id')->fetchAll();
}

// Comparer le résultat avec la saisie évite d'accepter le 30 février.
function dateValide(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
        return false;
    }
    $jour = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $jour !== false && $jour->format('Y-m-d') === $date;
}

function modifiable(array $r): bool
{
    $statutValide = in_array($r['statut'], ['En attente', 'Confirmée'], true);
    $debut = $r['date_reservation'] . ' ' . $r['heure_debut'];
    return $statutValide && $debut > date('Y-m-d H:i:s');
}

// Les formulaires client et propriétaire utilisent les mêmes cases à cocher.
function equipementsChoisis(): array
{
    $choix = $_POST['equipment'] ?? [];
    if (!is_array($choix)) {
        throw new DomainException('La sélection des équipements est invalide.');
    }
    foreach ($choix as $item) {
        if (!in_array($item, EQUIPEMENTS, true)) {
            throw new DomainException('Un ou plusieurs équipements sélectionnés ne sont pas valides.');
        }
    }
    return array_unique($choix);
}

function optionsHeures(string $selectionnee = ''): void
{
    for ($heure = 0; $heure < 24; $heure++) {
        foreach (['00', '15', '30', '45'] as $minute) {
            $valeur = sprintf('%02d:%s', $heure, $minute);
            $selection = $valeur === $selectionnee ? ' selected' : '';
            echo "<option value=\"$valeur\"$selection>$valeur</option>";
        }
    }
}

// L'envoi se fait après l'enregistrement de la décision du propriétaire.
function notifier(array $r): bool
{
    $expediteur = getenv('ROOMLY_FROM');
    if (!filter_var($expediteur, FILTER_VALIDATE_EMAIL) || !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $debut = substr($r['heure_debut'], 0, 5);
    $fin = substr($r['heure_fin'], 0, 5);
    $message = "Bonjour {$r['nom']},\n\n";
    $message .= "Réservation n°{$r['id']} — {$r['statut']}\n";
    $message .= "{$r['salle']} · {$r['date_reservation']} · $debut – $fin";
    if ($r['motif_refus']) {
        $message .= "\nMotif : " . $r['motif_refus'];
    }

    $entetes = ['From' => $expediteur, 'Content-Type' => 'text/plain; charset=UTF-8'];
    return @mail($r['email'], 'Roomly - Votre reservation', $message, $entetes);
}

// 4. Photos et justificatifs. Les deux restent dans MySQL.
const TAILLE_MAX_FICHIER = 5 * 1024 * 1024;
const TAILLE_BLOC = 256 * 1024;

// Retourne le type et le contenu. Seul le justificatif accepte aussi le PDF.
function lireFichier(string $champ, bool $pdf = false): array
{
    $fichier = $_FILES[$champ] ?? [];
    $chemin = $fichier['tmp_name'] ?? '';
    $taille = $fichier['size'] ?? 0;
    $recu = ($fichier['error'] ?? null) === UPLOAD_ERR_OK;
    $tailleValide = is_int($taille) && $taille > 0 && $taille <= TAILLE_MAX_FICHIER;

    if (!$recu || !$tailleValide || !is_string($fichier['name'] ?? null)
        || !is_string($chemin) || !is_uploaded_file($chemin)) {
        throw new DomainException('Joignez un fichier de 5 Mo maximum. Vérifiez aussi la limite PHP.');
    }

    $inspecteur = new finfo(FILEINFO_MIME_TYPE);
    $mime = $inspecteur->file($chemin);
    $estImage = in_array($mime, ['image/jpeg', 'image/png'], true) && @getimagesize($chemin);
    $estPdfAutorise = $pdf && $mime === 'application/pdf';
    if (!$estImage && !$estPdfAutorise) {
        throw new DomainException($pdf ? 'Formats acceptés : PDF, JPG ou PNG.' : 'Photo JPG ou PNG uniquement.');
    }

    $contenu = file_get_contents($chemin);
    if ($contenu === false) {
        throw new DomainException('Impossible de lire le fichier envoyé.');
    }
    return [$mime, $contenu];
}

// Avec $data on écrit. Sans $data on reconstitue le fichier pour le navigateur.
function contenuFichier(PDO $pdo, string $table, int $id, ?string $data = null): string
{
    $cles = ['justificatifs' => 'reservation_id', 'photos_salles' => 'salle_id'];
    if (!isset($cles[$table])) {
        throw new InvalidArgumentException('Table de fichier non autorisée.');
    }
    $cle = $cles[$table];
    $blocs = $table . '_blocs';

    if ($data !== null) {
        // La première partie va dans la ligne principale. Le reste est numéroté à partir de 0.
        $premierePartie = substr($data, 0, TAILLE_BLOC);
        $suite = substr($data, TAILLE_BLOC);
        requete($pdo, "UPDATE $table SET contenu = ? WHERE $cle = ?", [$premierePartie, $id]);
        requete($pdo, "DELETE FROM $blocs WHERE $cle = ?", [$id]);

        $sql = "INSERT INTO $blocs ($cle, position_bloc, contenu) VALUES (?, ?, ?)";
        $ajout = $pdo->prepare($sql);
        foreach (str_split($suite, TAILLE_BLOC) as $position => $partie) {
            $ajout->execute([$id, $position, $partie]);
        }
        return '';
    }

    // La position -1 place la première partie avant les blocs 0, 1, 2...
    $sql = "SELECT contenu, -1 AS position_bloc FROM $table WHERE $cle = ?
            UNION ALL
            SELECT contenu, position_bloc FROM $blocs WHERE $cle = ?
            ORDER BY position_bloc";
    $parties = requete($pdo, $sql, [$id, $id])->fetchAll(PDO::FETCH_COLUMN);
    return implode('', $parties);
}

// 5. Connexion et inscription. Une clé correspond à une liste de dates en secondes.
function fichierTentatives(): string
{
    $dossier = getenv('ROOMLY_TMP') ?: sys_get_temp_dir();
    return $dossier . '/roomly-tentatives.json';
}

function lireTentatives(): array
{
    $contenu = @file_get_contents(fichierTentatives());
    if ($contenu === false) {
        return [];
    }
    $donnees = json_decode($contenu, true);
    return is_array($donnees) ? $donnees : [];
}

function ecrireTentatives(array $donnees): void
{
    file_put_contents(fichierTentatives(), json_encode($donnees), LOCK_EX);
}

// 900 secondes = 15 minutes. On ignore les tentatives plus anciennes.
function tentativesRecentes(string $cle, int $fenetre, ?array $donnees = null): array
{
    if ($donnees === null) {
        $donnees = lireTentatives();
    }
    $limite = time() - $fenetre;
    $recentes = [];
    foreach ((array) ($donnees[$cle] ?? []) as $instant) {
        if (is_int($instant) && $instant >= $limite) {
            $recentes[] = $instant;
        }
    }
    return $recentes;
}

function tropDeTentatives(string $cle, int $max = 5, int $fenetre = 900): bool
{
    return count(tentativesRecentes($cle, $fenetre)) >= $max;
}

function noterTentative(string $cle, int $fenetre = 900): void
{
    $donnees = lireTentatives();
    $aGarder = [];
    foreach (array_keys($donnees) as $nom) {
        $recentes = tentativesRecentes($nom, $fenetre, $donnees);
        if ($recentes) {
            $aGarder[$nom] = $recentes;
        }
    }
    $aGarder[$cle][] = time();
    ecrireTentatives($aGarder);
}

function reinitialiserTentatives(string $cle): void
{
    $donnees = lireTentatives();
    unset($donnees[$cle]);
    ecrireTentatives($donnees);
}
