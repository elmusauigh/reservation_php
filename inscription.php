<?php

session_start();

require_once "BD_sql/connexion.php";

$message = "";
$type_message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // 1. Récupérer les informations du formulaire
    $nom = trim($_POST["nom"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $mot_de_passe = $_POST["mot_de_passe"] ?? "";
    $confirmation = $_POST["confirmation"] ?? "";

    // 2. Vérifier les champs obligatoires
    if ($nom === "" || $email === "" || $mot_de_passe === "" || $confirmation === "") {
        $message = "Veuillez remplir tous les champs.";
        $type_message = "error";

    } elseif (mb_strlen($nom) > 100) {
        $message = "Le nom complet ne doit pas dépasser 100 caractères.";
        $type_message = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $message = "Veuillez saisir une adresse e-mail valide.";
        $type_message = "error";

    } elseif (strlen($mot_de_passe) < 8) {
        $message = "Le mot de passe doit contenir au moins 8 caractères.";
        $type_message = "error";

    } elseif ($mot_de_passe !== $confirmation) {
        $message = "Les deux mots de passe ne correspondent pas.";
        $type_message = "error";

    } else {

        // 3. Vérifier si l'adresse e-mail existe déjà
        $sql = "SELECT id FROM users WHERE email = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $message = "Cette adresse e-mail est déjà utilisée.";
            $type_message = "error";

        } else {

            // 4. Hacher le mot de passe avant son enregistrement
            $mot_de_passe_hash = password_hash($mot_de_passe, PASSWORD_DEFAULT);

            // 5. Enregistrer le nouvel utilisateur
            $sql = "INSERT INTO users (nom, email, mot_de_passe)
                    VALUES (?, ?, ?)";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $nom,
                $email,
                $mot_de_passe_hash
            ]);

            $message = "Votre compte a été créé avec succès ! Vous pouvez maintenant vous connecter.";
            $type_message = "success";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roomly - Inscription</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <main class="success-page">

        <div class="success-card">

            <div class="success-logo">
                Room<span>ly</span>
            </div>

            <h1>Créer un compte</h1>

            <p>Inscrivez-vous pour accéder à votre espace Roomly.</p>

            <?php if ($message !== ""): ?>
                <div class="notice <?= htmlspecialchars($type_message, ENT_QUOTES, "UTF-8") ?>" role="alert">
                    <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="inscription.php">

                <div class="field">
                    <label>Nom complet *</label>
                    <input
                        type="text"
                        name="nom"
                        placeholder="Votre nom complet"
                        value="<?= $type_message === "error" ? htmlspecialchars($nom ?? "", ENT_QUOTES, "UTF-8") : "" ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label>Adresse e-mail *</label>
                    <input
                        type="email"
                        name="email"
                        placeholder="nom@exemple.com"
                        value="<?= $type_message === "error" ? htmlspecialchars($email ?? "", ENT_QUOTES, "UTF-8") : "" ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label>Mot de passe *</label>
                    <input
                        type="password"
                        name="mot_de_passe"
                        placeholder="Minimum 8 caractères"
                        minlength="8"
                        required
                    >
                </div>

                <div class="field">
                    <label>Confirmer le mot de passe *</label>
                    <input
                        type="password"
                        name="confirmation"
                        placeholder="Confirmez votre mot de passe"
                        required
                    >
                </div>

                <button class="btn" type="submit">
                    Créer mon compte
                </button>

            </form>

            <p>
                Vous avez déjà un compte ?
                <a href="connexion.php">Se connecter</a>
            </p>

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
