<?php

session_start();

require_once "BD_sql/connexion.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // 1. Récupérer les informations saisies
    $email = trim($_POST["email"] ?? "");
    $mot_de_passe = $_POST["mot_de_passe"] ?? "";

    // 2. Vérifier que les champs sont remplis
    if ($email === "" || $mot_de_passe === "") {

        $message = "Veuillez remplir tous les champs.";

    } else {

        // 3. Rechercher l'utilisateur dans la base de données
        $sql = "SELECT id, nom, email, mot_de_passe
                FROM users
                WHERE email = ?";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$email]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // 4. Vérifier le mot de passe
        if ($user && password_verify($mot_de_passe, $user["mot_de_passe"])) {

            // 5. Régénérer l'identifiant de session
            session_regenerate_id(true);

            // 6. Enregistrer les informations de l'utilisateur connecté
            $_SESSION["user_id"] = $user["id"];
            $_SESSION["user_nom"] = $user["nom"];
            $_SESSION["user_email"] = $user["email"];

            // 7. Rediriger vers l'espace utilisateur
            header("Location: client.php");
            exit;

        } else {

            $message = "Adresse e-mail ou mot de passe incorrect.";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roomly - Connexion</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <main class="success-page">

        <div class="success-card">

            <div class="success-logo">
                Room<span>ly</span>
            </div>

            <h1>Connexion</h1>

            <p>
                Connectez-vous à votre compte pour accéder à votre espace Roomly.
            </p>

            <?php if ($message !== ""): ?>
                <div class="notice">
                    <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="connexion.php">

                <div class="field">
                    <label>Adresse e-mail *</label>
                    <input
                        type="email"
                        name="email"
                        placeholder="nom@exemple.com"
                        value="<?= htmlspecialchars($email ?? "", ENT_QUOTES, "UTF-8") ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label>Mot de passe *</label>
                    <input
                        type="password"
                        name="mot_de_passe"
                        placeholder="Votre mot de passe"
                        required
                    >
                </div>

                <button class="btn" type="submit">
                    Se connecter
                </button>

            </form>

            <p>
                Vous n'avez pas encore de compte ?
                <a href="inscription.php">Créer un compte</a>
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
