<?php
session_start();

// Vérifier si l'utilisateur est connecté
$connecte = isset($_SESSION["user_id"]);

$nom = $_SESSION["user_nom"] ?? "";
$email = $_SESSION["user_email"] ?? "";

// Date minimale pour une réservation
$date_min = date("Y-m-d");

// Récupérer les erreurs de réservation (si retour du formulaire)
$reservation_error = "";
$reservation_data = [];
if (isset($_SESSION["reservation_error"])) {
    $reservation_error = $_SESSION["reservation_error"];
    unset($_SESSION["reservation_error"]);
}
if (isset($_SESSION["reservation_data"])) {
    $reservation_data = $_SESSION["reservation_data"];
    unset($_SESSION["reservation_data"]);
}

// Fonction pour afficher les textes sans risque HTML
function e($valeur) {
    return htmlspecialchars((string) $valeur, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roomly - Nos espaces</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <!-- Barre de navigation -->
    <header class="navbar">
        <div class="container nav-inner">

            <a class="logo" href="client.php">
                Room<span>ly</span>
            </a>

            <nav class="nav-links">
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


            <div class="cards">


                <!-- Salle Atlas -->
                <article class="card">

                    <div class="room-img"></div>

                    <span class="status available">
                        Disponible
                    </span>

                    <h3>Salle Atlas</h3>

                    <p>
                        Une salle confortable pour les réunions d'équipe.
                    </p>

                    <div class="meta">
                        👥 8 personnes · Écran · Wi-Fi
                    </div>

                    <?php if ($connecte): ?>
                        <a class="btn secondary" href="?salle=Salle+Atlas#reservation">
                            Choisir cette salle
                        </a>
                    <?php else: ?>
                        <a class="btn secondary" href="connexion.php">
                            Se connecter pour réserver
                        </a>
                    <?php endif; ?>

                </article>


                <!-- Salle Horizon -->
                <article class="card">

                    <div class="room-img two"></div>

                    <span class="status available">
                        Disponible
                    </span>

                    <h3>Salle Horizon</h3>

                    <p>
                        Un espace spacieux pour les présentations.
                    </p>

                    <div class="meta">
                        👥 14 personnes · Vidéoprojecteur · Wi-Fi
                    </div>

                    <?php if ($connecte): ?>
                        <a class="btn secondary" href="?salle=Salle+Horizon#reservation">
                            Choisir cette salle
                        </a>
                    <?php else: ?>
                        <a class="btn secondary" href="connexion.php">
                            Se connecter pour réserver
                        </a>
                    <?php endif; ?>

                </article>


                <!-- Espace Créatif -->
                <article class="card">

                    <div class="room-img three"></div>

                    <span class="status available">
                        Disponible
                    </span>

                    <h3>Espace Créatif</h3>

                    <p>
                        Un cadre flexible pour les ateliers collaboratifs.
                    </p>

                    <div class="meta">
                        👥 6 personnes · Tableau blanc · Wi-Fi
                    </div>

                    <?php if ($connecte): ?>
                        <a class="btn secondary" href="?salle=Espace+Cr%C3%A9atif#reservation">
                            Choisir cette salle
                        </a>
                    <?php else: ?>
                        <a class="btn secondary" href="connexion.php">
                            Se connecter pour réserver
                        </a>
                    <?php endif; ?>

                </article>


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
                            <li>Joignez votre document puis envoyez la demande.</li>
                        </ol>

                        <p>
                            Votre demande sera ensuite examinée
                            par notre équipe.
                        </p>

                    </aside>


                    <!-- Formulaire -->
                    <form class="form-card"
                          action="enregistrer_reservation.php"
                          method="POST"
                          enctype="multipart/form-data">

                        <input type="hidden" name="_source" value="client.php">

                        <?php if ($reservation_error !== ""): ?>
                            <div class="notice error" role="alert">
                                <?= e($reservation_error) ?>
                            </div>
                        <?php endif; ?>

                        <?php
                        $val_id_carte = $reservation_data["id_carte"] ?? "";
                        $val_objet = $reservation_data["objet"] ?? "";
                        $val_salle = $reservation_data["salle"] ?? ($_GET["salle"] ?? "");
                        $val_participants = $reservation_data["participants"] ?? "";
                        $val_date = $reservation_data["date_reservation"] ?? "";
                        $val_debut = $reservation_data["heure_debut"] ?? "";
                        $val_fin = $reservation_data["heure_fin"] ?? "";
                        $val_equipment = is_array($reservation_data["equipment"] ?? null) ? $reservation_data["equipment"] : [];
                        $val_informations = $reservation_data["informations"] ?? "";
                        ?>

                        <div class="form-grid">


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


                            <!-- Informations de réservation -->
                            <div class="field">

                                <label for="id_carte">
                                    Numéro de carte d'identité *
                                </label>

                                <input
                                    type="text"
                                    id="id_carte"
                                    name="id_carte"
                                    placeholder="Exemple : AB123456"
                                    value="<?= e($val_id_carte) ?>"
                                    required
                                >

                                <small>
                                    Indiquez le numéro de votre pièce d'identité.
                                </small>

                            </div>


                            <div class="field">

                                <label for="objet">
                                    Objet de la réunion *
                                </label>

                                <input
                                    type="text"
                                    id="objet"
                                    name="objet"
                                    placeholder="Exemple : Réunion de projet"
                                    value="<?= e($val_objet) ?>"
                                    required
                                >

                            </div>


                            <div class="field">

                                <label for="salle">Salle souhaitée *</label>

                                <select id="salle" name="salle" required>

                                    <option value="">
                                        Choisir une salle
                                    </option>

                                    <option value="Salle Atlas" <?= $val_salle === "Salle Atlas" ? "selected" : "" ?>>
                                        Salle Atlas
                                    </option>

                                    <option value="Salle Horizon" <?= $val_salle === "Salle Horizon" ? "selected" : "" ?>>
                                        Salle Horizon
                                    </option>

                                    <option value="Espace Créatif" <?= $val_salle === "Espace Créatif" ? "selected" : "" ?>>
                                        Espace Créatif
                                    </option>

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
                                    value="<?= e($val_participants) ?>"
                                    required
                                >

                                <small>
                                    Maximum selon la capacité de la salle choisie.
                                </small>

                            </div>


                            <div class="field">

                                <label for="date_reservation">
                                    Date de réservation *
                                </label>

                                <input
                                    type="date"
                                    id="date_reservation"
                                    name="date_reservation"
                                    min="<?= e($date_min) ?>"
                                    value="<?= e($val_date) ?>"
                                    required
                                >

                                <small>
                                    Choisissez aujourd'hui ou une date future.
                                </small>

                            </div>


                            <!-- Équipements -->
                            <div class="field full">

                                <label>Équipements souhaités</label>

                                <small>
                                    Vous pouvez sélectionner plusieurs équipements.
                                </small>

                                <div class="equipment-options">

                                    <label>
                                        <input
                                            type="checkbox"
                                            name="equipment[]"
                                            value="Wi-Fi"
                                            <?= in_array("Wi-Fi", $val_equipment, true) ? "checked" : "" ?>
                                        >
                                        Wi-Fi
                                    </label>

                                    <label>
                                        <input
                                            type="checkbox"
                                            name="equipment[]"
                                            value="Écran"
                                            <?= in_array("Écran", $val_equipment, true) ? "checked" : "" ?>
                                        >
                                        Écran
                                    </label>

                                    <label>
                                        <input
                                            type="checkbox"
                                            name="equipment[]"
                                            value="Vidéoprojecteur"
                                            <?= in_array("Vidéoprojecteur", $val_equipment, true) ? "checked" : "" ?>
                                        >
                                        Vidéoprojecteur
                                    </label>

                                    <label>
                                        <input
                                            type="checkbox"
                                            name="equipment[]"
                                            value="Tableau blanc"
                                            <?= in_array("Tableau blanc", $val_equipment, true) ? "checked" : "" ?>
                                        >
                                        Tableau blanc
                                    </label>

                                    <label>
                                        <input
                                            type="checkbox"
                                            name="equipment[]"
                                            value="Visioconférence"
                                            <?= in_array("Visioconférence", $val_equipment, true) ? "checked" : "" ?>
                                        >
                                        Visioconférence
                                    </label>

                                </div>

                            </div>


                            <!-- Horaires -->
                            <div class="field">

                                <label for="heure_debut">
                                    Heure de début *
                                </label>

                                <select id="heure_debut" name="heure_debut" required>
                                    <option value="">Choisir une heure</option>
                                    <?php for ($h = 0; $h < 24; $h++): ?>
                                        <?php foreach (["00", "15", "30", "45"] as $m): ?>
                                            <?php $heure = sprintf("%02d:%s", $h, $m); ?>
                                            <option value="<?= $heure ?>" <?= $val_debut === $heure ? "selected" : "" ?>>
                                                <?= $heure ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endfor; ?>
                                </select>

                                <small>
                                    Format 24h — Exemple : 09:00.
                                </small>

                            </div>


                            <div class="field">

                                <label for="heure_fin">
                                    Heure de fin *
                                </label>

                                <select id="heure_fin" name="heure_fin" required>
                                    <option value="">Choisir une heure</option>
                                    <?php for ($h = 0; $h < 24; $h++): ?>
                                        <?php foreach (["00", "15", "30", "45"] as $m): ?>
                                            <?php $heure = sprintf("%02d:%s", $h, $m); ?>
                                            <option value="<?= $heure ?>" <?= $val_fin === $heure ? "selected" : "" ?>>
                                                <?= $heure ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endfor; ?>
                                </select>

                                <small>
                                    L'heure de fin doit être après l'heure de début.
                                    Exemple : 11:00.
                                </small>

                            </div>


                            <!-- Document -->
                            <div class="field full">

                                <label for="fichier">
                                    Joindre un document *
                                </label>

                                <input
                                    type="file"
                                    id="fichier"
                                    name="fichier"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    required
                                >

                                <small>
                                    Formats acceptés : PDF, JPG ou PNG.
                                    Taille maximale : 5 Mo.
                                </small>

                            </div>


                            <!-- Informations complémentaires -->
                            <div class="field full">

                                <label for="informations">
                                    Informations complémentaires
                                </label>

                                <textarea
                                    id="informations"
                                    name="informations"
                                    placeholder="Décrivez vos besoins particuliers..."
                                ><?= e($val_informations) ?></textarea>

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
