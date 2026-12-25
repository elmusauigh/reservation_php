<?php
require_once __DIR__ . '/session.php';
demarrerSession();
require_once __DIR__ . '/commun.php';

// 1. Accepter uniquement le formulaire d'un client connecté.
if (!isset($_SESSION['user_id'])) {
    header('Location: connexion.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Requête invalide.');
}
verifierJeton();
foreach ($_POST as $champ => $valeur) {
    if ($champ !== 'equipment' && !is_string($valeur)) {
        http_response_code(400);
        exit('Formulaire invalide.');
    }
}

// 2. Lire le formulaire. Un identifiant égal à 0 signifie une nouvelle demande.
$userId = (int) $_SESSION['user_id'];
$edit = filter_var($_POST['edit'] ?? 0, FILTER_VALIDATE_INT);
$carte = trim($_POST['id_carte'] ?? '');
$erreurFichier = $_FILES['fichier']['error'] ?? UPLOAD_ERR_NO_FILE;
$nouveauFichier = $erreurFichier !== UPLOAD_ERR_NO_FILE;
$telephone = trim($_POST['telephone'] ?? '');
$objet = trim($_POST['objet'] ?? '');
$salle = trim($_POST['salle'] ?? '');
$participants = filter_var($_POST['participants'] ?? '', FILTER_VALIDATE_INT);
$date = $_POST['date_reservation'] ?? '';
$debut = $_POST['heure_debut'] ?? '';
$fin = $_POST['heure_fin'] ?? '';
$informations = trim($_POST['informations'] ?? '');

try {
    // 3. Le nom et l'adresse viennent du compte connecté.
    $client = requete($pdo, 'SELECT nom, email FROM users WHERE id = ?', [$userId])->fetch();
    if (!$client) {
        throw new DomainException('Votre compte utilisateur est introuvable. Veuillez vous reconnecter.');
    }
    if ($edit === false || $edit < 0) {
        throw new DomainException('Demande invalide.');
    }

    // En modification, laisser les deux champs vides conserve la pièce existante.
    if (!$edit || $nouveauFichier || $carte !== '') {
        if (!$carte || mb_strlen($carte) > 50) {
            throw new DomainException('Indiquez votre numéro de carte d’identité (50 caractères maximum).');
        }
        [$mime, $contenu] = lireFichier('fichier', true);
    }
    if ($telephone !== '') {
        $numero = str_replace([' ', '-', '.', '(', ')'], '', $telephone);
        if (strlen($telephone) > 25 || !preg_match('/^\+?[0-9]{7,15}$/D', $numero)) {
            throw new DomainException('Veuillez indiquer un numéro de téléphone valide.');
        }
    }

    // 4. Vérifier la réunion, la salle et les horaires.
    $horaireIncomplet = $date === '' || $debut === '' || $fin === '';
    if ($objet === '' || $salle === '' || $participants === false || $participants < 1 || $horaireIncomplet) {
        throw new DomainException('Veuillez remplir correctement tous les champs obligatoires.');
    }
    if (mb_strlen($objet) > 255) {
        throw new DomainException("L'objet de la réunion ne doit pas dépasser 255 caractères.");
    }
    if (mb_strlen($informations) > 5000) {
        throw new DomainException('Les informations complémentaires ne doivent pas dépasser 5000 caractères.');
    }

    // Employer le nom exact enregistré en base pour identifier la salle.
    $sql = 'SELECT nom FROM salles WHERE nom = ? AND active = 1';
    $salle = requete($pdo, $sql, [$salle])->fetchColumn();
    if ($salle === false) {
        throw new DomainException('Cette salle est indisponible.');
    }
    if (!dateValide($date)) {
        throw new DomainException('La date de réservation est invalide.');
    }
    $aujourdhui = date('Y-m-d');
    if ($date < $aujourdhui) {
        throw new DomainException("La date de réservation ne peut pas être antérieure à aujourd'hui.");
    }
    $quartHeure = '/^(?:[01]\d|2[0-3]):(?:00|15|30|45)$/D';
    if (!preg_match($quartHeure, $debut) || !preg_match($quartHeure, $fin)) {
        throw new DomainException('Veuillez saisir des horaires valides par tranches de 15 minutes.');
    }
    if ($fin <= $debut) {
        throw new DomainException("L'heure de fin doit être postérieure à l'heure de début. Exemple : 09:00 à 11:00.");
    }
    if ($date === $aujourdhui && $debut <= date('H:i')) {
        throw new DomainException("L'heure de début doit être postérieure à l'heure actuelle.");
    }
    $choix = equipementsChoisis();
    $equipements = implode(', ', $choix);

    // 5. Un seul client à la fois peut vérifier et réserver cette salle pour ce jour.
    $verrou = 'room_' . substr(hash('sha256', $salle . '_' . $date), 0, 59);
    $obtenu = requete($pdo, 'SELECT GET_LOCK(?, 10)', [$verrou])->fetchColumn();
    if ((int) $obtenu !== 1) {
        throw new DomainException('Impossible de vérifier la disponibilité de la salle. Veuillez réessayer.');
    }

    try {
        $pdo->beginTransaction();
        $sql = 'SELECT capacite, equipements FROM salles WHERE nom = ? AND active = 1 LOCK IN SHARE MODE';
        $piece = requete($pdo, $sql, [$salle])->fetch();
        if (!$piece || $participants > $piece['capacite']) {
            throw new DomainException('Salle indisponible ou capacité dépassée.');
        }
        $disponibles = explode(' · ', $piece['equipements']);
        if (array_diff($choix, $disponibles)) {
            throw new DomainException('Un équipement choisi n’est pas disponible dans cette salle.');
        }

        if ($edit) {
            $sql = 'SELECT statut, date_reservation, heure_debut FROM reservations
                    WHERE id = ? AND user_id = ? FOR UPDATE';
            $ancienne = requete($pdo, $sql, [$edit, $userId])->fetch();
            if (!$ancienne || !modifiable($ancienne)) {
                throw new DomainException('Cette réservation ne peut plus être modifiée.');
            }
        }

        // Une réunion finissant à 10h laisse la place à une autre commençant à 10h.
        // En modification, on exclut la réservation en cours.
        $sql = "SELECT COUNT(*) FROM reservations
                WHERE salle = ? AND date_reservation = ? AND id <> ?
                  AND statut IN ('En attente', 'Confirmée')
                  AND heure_debut < ? AND heure_fin > ?";
        $conflits = requete($pdo, $sql, [$salle, $date, $edit, $fin, $debut])->fetchColumn();
        if ($conflits > 0) {
            throw new DomainException("Cette salle est déjà réservée ou fait l'objet d'une demande pour ce créneau. Veuillez choisir un autre horaire.");
        }

        // 6. Enregistrer la réservation et son justificatif dans la même transaction.
        $champs = 'user_id = ?, nom = ?, email = ?, objet = ?, salle = ?, participants = ?,
                   date_reservation = ?, heure_debut = ?, heure_fin = ?,
                   equipements = ?, informations = ?, telephone = ?';
        $valeurs = [
            $userId, $client['nom'], $client['email'], $objet, $salle, $participants,
            $date, $debut, $fin, $equipements, $informations, $telephone
        ];
        if ($edit) {
            $sql = "UPDATE reservations SET $champs, statut = 'En attente', motif_refus = NULL,
                    tarif_15min = NULL, salle_facturee = NULL, date_facture = NULL
                    WHERE id = ? AND user_id = ?";
            $valeurs[] = $edit;
            $valeurs[] = $userId;
            requete($pdo, $sql, $valeurs);
            $reservationId = $edit;
        } else {
            requete($pdo, "INSERT INTO reservations SET $champs", $valeurs);
            $reservationId = (int) $pdo->lastInsertId();
        }

        if ($nouveauFichier) {
            $sql = "INSERT INTO justificatifs (reservation_id, id_carte, mime, contenu)
                    VALUES (?, ?, ?, '')
                    ON DUPLICATE KEY UPDATE id_carte = VALUES(id_carte), mime = VALUES(mime)";
            requete($pdo, $sql, [$reservationId, $carte, $mime]);
            contenuFichier($pdo, 'justificatifs', $reservationId, $contenu);
        } else {
            $sql = 'SELECT 1 FROM justificatifs WHERE reservation_id = ?';
            if (!requete($pdo, $sql, [$reservationId])->fetchColumn()) {
                throw new DomainException('Ajoutez votre numéro de carte et votre justificatif.');
            }
        }
        $pdo->commit();
    } finally {
        // Si une étape a échoué, annuler les changements avant de rendre la salle disponible.
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        requete($pdo, 'SELECT RELEASE_LOCK(?)', [$verrou]);
    }

    $succes = true;
} catch (DomainException $erreur) {
    // Le navigateur demandera au client de sélectionner à nouveau le fichier.
    $champsFormulaire = [
        'edit', 'id_carte', 'telephone', 'objet', 'salle', 'participants',
        'date_reservation', 'heure_debut', 'heure_fin', 'equipment', 'informations'
    ];
    $_SESSION['reservation_error'] = $erreur->getMessage();
    $_SESSION['reservation_data'] = [];
    foreach ($champsFormulaire as $champ) {
        $_SESSION['reservation_data'][$champ] = $_POST[$champ] ?? '';
    }
    header('Location: client.php?edit=' . (int) $edit . '#reservation', true, 303);
    exit;
} catch (Throwable $erreur) {
    error_log($erreur->getMessage());
    http_response_code(500);
    $succes = false;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roomly - <?= $succes ? 'Confirmation' : 'Erreur' ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="success-page">
        <div class="success-card">
            <div class="success-logo">Room<span>ly</span></div>
            <?php if ($succes): ?>
                <div class="success-icon">&#10003;</div>
                <h1>Demande envoyée avec succès !</h1>
                <p>Merci pour votre confiance. Votre demande de réservation a bien été enregistrée.</p>
                <div class="success-info">Votre demande est actuellement en attente de validation par notre équipe.</div>
                <a href="client.php" class="success-btn">Retour à l'accueil</a>
                <div class="success-footer">© 2026 Roomly - Tous droits réservés.</div>
            <?php else: ?>
                <h1>Une erreur est survenue</h1>
                <p>Nous n'avons pas pu enregistrer votre demande. Veuillez réessayer ultérieurement.</p>
                <a href="client.php#reservation" class="success-btn">Retour au formulaire</a>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
