<?php

session_start();

require_once "BD_sql/connexion.php";

// Vérifier que l'utilisateur est connecté
if (!isset($_SESSION["user_id"])) {
    header("Location: connexion.php");
    exit;
}

// Accepter uniquement les requêtes POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Requête invalide.");
}

// Fonction pour afficher les messages sans risque HTML
function e($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, "UTF-8");
}

try {

    // 1. Récupérer l'identifiant du compte connecté
    $user_id = (int) $_SESSION["user_id"];

    // Récupérer le vrai nom et le vrai e-mail depuis la base de données
    $user_stmt = $pdo->prepare(
        "SELECT nom, email FROM users WHERE id = ?"
    );

    $user_stmt->execute([$user_id]);
    $user = $user_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        throw new DomainException("Votre compte utilisateur est introuvable. Veuillez vous reconnecter.");
    }

    $nom = $user["nom"];
    $email = $user["email"];

    // 2. Récupérer les informations du formulaire
    $id_carte = trim($_POST["id_carte"] ?? "");
    $objet = trim($_POST["objet"] ?? "");
    $salle = trim($_POST["salle"] ?? "");
    $participants = filter_var(
        $_POST["participants"] ?? null,
        FILTER_VALIDATE_INT
    );

    $date = $_POST["date_reservation"] ?? "";
    $debut = $_POST["heure_debut"] ?? "";
    $fin = $_POST["heure_fin"] ?? "";
    $informations = trim($_POST["informations"] ?? "");

    // 3. Vérifier les champs obligatoires
    if (
        $id_carte === "" ||
        $objet === "" ||
        $salle === "" ||
        $participants === false ||
        $participants === null ||
        $participants < 1 ||
        !is_string($date) ||
        !is_string($debut) ||
        !is_string($fin) ||
        $date === "" ||
        $debut === "" ||
        $fin === ""
    ) {
        throw new DomainException(
            "Veuillez remplir correctement tous les champs obligatoires."
        );
    }

    if (mb_strlen($id_carte) > 50) {
        throw new DomainException(
            "Le numéro de carte d'identité ne doit pas dépasser 50 caractères."
        );
    }

    if (mb_strlen($objet) > 255) {
        throw new DomainException(
            "L'objet de la réunion ne doit pas dépasser 255 caractères."
        );
    }

    // 4. Vérifier les salles et leurs capacités
    $salles_autorisees = [
        "Salle Atlas" => 8,
        "Salle Horizon" => 14,
        "Espace Créatif" => 6
    ];

    if (!isset($salles_autorisees[$salle])) {
        throw new DomainException(
            "La salle sélectionnée n'existe pas."
        );
    }

    if ($participants > $salles_autorisees[$salle]) {
        throw new DomainException(
            "Le nombre de participants dépasse la capacité de cette salle. Capacité maximale : "
            . $salles_autorisees[$salle] . " personnes."
        );
    }

    // 5. Vérifier la date
    $date_obj = DateTimeImmutable::createFromFormat("!Y-m-d", $date);
    $aujourd_hui = new DateTimeImmutable("today");

    if (
        !$date_obj ||
        $date_obj->format("Y-m-d") !== $date
    ) {
        throw new DomainException(
            "La date de réservation est invalide."
        );
    }

    if ($date_obj < $aujourd_hui) {
        throw new DomainException(
            "La date de réservation ne peut pas être antérieure à aujourd'hui."
        );
    }

    // 6. Vérifier les horaires
    // Format autorisé : de 00:00 à 23:59
    $format_heure = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';

    if (
        !preg_match($format_heure, $debut) ||
        !preg_match($format_heure, $fin)
    ) {
        throw new DomainException(
            "Veuillez saisir des horaires valides au format HH:MM."
        );
    }

    if ($fin <= $debut) {
        throw new DomainException(
            "L'heure de fin doit être postérieure à l'heure de début. Exemple : 09:00 à 11:00."
        );
    }

    // Empêcher une réservation dans le passé le jour même
    if (
        $date === date("Y-m-d") &&
        $debut <= date("H:i")
    ) {
        throw new DomainException(
            "L'heure de début doit être postérieure à l'heure actuelle."
        );
    }

    // 7. Vérifier les équipements sélectionnés
    $equipment = $_POST["equipment"] ?? [];

    if (!is_array($equipment)) {
        throw new DomainException(
            "La sélection des équipements est invalide."
        );
    }

    $equipements_autorises = [
        "Wi-Fi",
        "Écran",
        "Vidéoprojecteur",
        "Tableau blanc",
        "Visioconférence"
    ];

    foreach ($equipment as $item) {
        if (
            !is_string($item) ||
            !in_array($item, $equipements_autorises, true)
        ) {
            throw new DomainException(
                "Un ou plusieurs équipements sélectionnés ne sont pas valides."
            );
        }
    }

    $equipements = implode(", ", array_unique($equipment));

    // 8. Vérifier les conflits de réservation
    // Une demande en attente ou acceptée bloque le créneau.
    // Une réservation refusée ne bloque pas le créneau.

    // Le nom du verrou ne dépasse pas 64 caractères
    $lock_name = "room_" . substr(
        hash("sha256", $salle . "_" . $date),
        0,
        59
    );

    $lock_obtenu = false;
    $fichier_deplace = false;
    $filename = null;

    try {

        $lock_stmt = $pdo->prepare(
            "SELECT GET_LOCK(?, 10)"
        );

        $lock_stmt->execute([$lock_name]);

        if ((int) $lock_stmt->fetchColumn() !== 1) {
            throw new DomainException(
                "Impossible de vérifier la disponibilité de la salle. Veuillez réessayer."
            );
        }

        $lock_obtenu = true;

        // Rechercher les réservations qui chevauchent le créneau
        $check_sql = "
            SELECT COUNT(*)
            FROM reservations
            WHERE salle = ?
              AND date_reservation = ?
              AND statut <> 'Refusée'
              AND heure_debut < ?
              AND heure_fin > ?
        ";

        $check_stmt = $pdo->prepare($check_sql);

        $check_stmt->execute([
            $salle,
            $date,
            $fin,
            $debut
        ]);

        $conflits = (int) $check_stmt->fetchColumn();

        if ($conflits > 0) {
            throw new DomainException(
                "Cette salle est déjà réservée ou fait l'objet d'une demande pour ce créneau. Veuillez choisir un autre horaire."
            );
        }

        // 9. Vérifier le document envoyé
        if (!isset($_FILES["fichier"])) {
            throw new DomainException(
                "Veuillez joindre un document."
            );
        }

        $file = $_FILES["fichier"];

        if ($file["error"] === UPLOAD_ERR_NO_FILE) {
            throw new DomainException(
                "Veuillez sélectionner un document."
            );
        }

        if ($file["error"] !== UPLOAD_ERR_OK) {
            throw new DomainException(
                "Une erreur est survenue pendant l'envoi du document. Veuillez réessayer."
            );
        }

        // Vérifier la taille maximale : 5 Mo
        if (
            $file["size"] <= 0 ||
            $file["size"] > 5 * 1024 * 1024
        ) {
            throw new DomainException(
                "Le document doit avoir une taille comprise entre 1 octet et 5 Mo."
            );
        }

        // Vérifier qu'il s'agit bien d'un fichier envoyé
        if (!is_uploaded_file($file["tmp_name"])) {
            throw new DomainException(
                "Le document envoyé n'est pas valide."
            );
        }

        // 10. Vérifier le véritable format du document
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file["tmp_name"]);

        $types_autorises = [
            "application/pdf" => "pdf",
            "image/jpeg" => "jpg",
            "image/png" => "png"
        ];

        if (!isset($types_autorises[$mime])) {
            throw new DomainException(
                "Seuls les fichiers PDF, JPG et PNG sont acceptés."
            );
        }

        // 11. Créer un nom de fichier sécurisé
        $filename = bin2hex(random_bytes(16))
                  . "." . $types_autorises[$mime];

        $dossier_upload = __DIR__ . "/uploads/";

        if (!is_dir($dossier_upload)) {
            if (!mkdir($dossier_upload, 0750, true)) {
                throw new RuntimeException(
                    "Impossible de créer le dossier uploads."
                );
            }
        }

        if (!is_writable($dossier_upload)) {
            throw new RuntimeException(
                "Le dossier uploads n'est pas accessible en écriture."
            );
        }

        $destination = $dossier_upload . $filename;

        if (!move_uploaded_file($file["tmp_name"], $destination)) {
            throw new RuntimeException(
                "Impossible de déplacer le document envoyé."
            );
        }

        $fichier_deplace = true;

        // 12. Enregistrer la réservation dans la base de données
        $sql = "
            INSERT INTO reservations
            (
                user_id,
                nom,
                email,
                objet,
                salle,
                participants,
                date_reservation,
                heure_debut,
                heure_fin,
                id_carte,
                fichier,
                equipements,
                informations
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            $user_id,
            $nom,
            $email,
            $objet,
            $salle,
            $participants,
            $date,
            $debut,
            $fin,
            $id_carte,
            $filename,
            $equipements,
            $informations
        ]);

    } catch (Throwable $e) {

        // Supprimer le document si l'enregistrement échoue
        if ($fichier_deplace && $filename !== null) {
            $chemin = __DIR__ . "/uploads/" . $filename;

            if (is_file($chemin)) {
                unlink($chemin);
            }
        }

        throw $e;

    } finally {

        // Libérer le verrou après la vérification
        if ($lock_obtenu) {
            $release_stmt = $pdo->prepare(
                "SELECT RELEASE_LOCK(?)"
            );

            $release_stmt->execute([$lock_name]);
        }
    }

    // 13. Afficher la confirmation
    ?>

    <!DOCTYPE html>
    <html lang="fr">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Roomly - Confirmation</title>
        <link rel="stylesheet" href="style.css">
    </head>

    <body>

        <main class="success-page">

            <div class="success-card">

                <div class="success-logo">
                    Room<span>ly</span>
                </div>

                <div class="success-icon">&#10003;</div>

                <h1>Demande envoyée avec succès !</h1>

                <p>
                    Merci pour votre confiance.
                    Votre demande de réservation a bien été enregistrée.
                </p>

                <div class="success-info">
                    Votre demande est actuellement en attente
                    de validation par notre équipe.
                </div>

                <a href="client.php" class="success-btn">
                    Retour à l'accueil
                </a>

                <div class="success-footer">
                    © 2026 Roomly - Tous droits réservés.
                </div>

            </div>

        </main>

    </body>
    </html>

    <?php

} catch (DomainException $e) {

    // Stocker l'erreur et les saisies en session puis rediriger vers le formulaire
    $_SESSION["reservation_error"] = $e->getMessage();
    $_SESSION["reservation_data"] = [
        "id_carte" => $_POST["id_carte"] ?? "",
        "objet" => $_POST["objet"] ?? "",
        "salle" => $_POST["salle"] ?? "",
        "participants" => $_POST["participants"] ?? "",
        "date_reservation" => $_POST["date_reservation"] ?? "",
        "heure_debut" => $_POST["heure_debut"] ?? "",
        "heure_fin" => $_POST["heure_fin"] ?? "",
        "equipment" => is_array($_POST["equipment"] ?? null) ? $_POST["equipment"] : [],
        "informations" => $_POST["informations"] ?? "",
    ];

    $source = in_array($_POST["_source"] ?? "", ["client.php", "espace_utilisateur.php"], true)
        ? $_POST["_source"]
        : "client.php";

    header("Location: " . $source . "#reservation");
    exit;

} catch (Throwable $e) {

    // Enregistrer les détails techniques dans le journal du serveur
    error_log($e->getMessage());

    http_response_code(500);

    ?>

    <!DOCTYPE html>
    <html lang="fr">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Roomly - Erreur</title>
        <link rel="stylesheet" href="style.css">
    </head>

    <body>

        <main class="success-page">

            <div class="success-card">

                <div class="success-logo">
                    Room<span>ly</span>
                </div>

                <h1>Une erreur est survenue</h1>

                <p>
                    Nous n'avons pas pu enregistrer votre demande.
                    Veuillez réessayer ultérieurement.
                </p>

                <a href="client.php#reservation" class="success-btn">
                    Retour au formulaire
                </a>

            </div>

        </main>

    </body>
    </html>

    <?php
}

?>
