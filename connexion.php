<?php
require_once __DIR__ . '/session.php';
demarrerSession();
require_once __DIR__ . '/commun.php';
$message = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJeton();
    // 1. Lire les identifiants sans modifier le mot de passe.
    $email = mb_strtolower(trim(texte($_POST, 'email')));
    $motDePasse = texte($_POST, 'mot_de_passe');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    $cle = "connexion|$ip|$email";
    if ($email === '' || $motDePasse === '') {
        $message = 'Veuillez remplir tous les champs.';
    } elseif (tropDeTentatives($cle)) {
        $message = 'Trop de tentatives de connexion. Réessayez dans quelques minutes.';
    } else {
        // 2. Vérifier le mot de passe, même si le compte est introuvable.
        $sql = 'SELECT id, nom, email, mot_de_passe, is_owner FROM users WHERE email = ?';
        $user = requete($pdo, $sql, [$email])->fetch();
        $hashDeSecours = '$2y$10$NZv3KwJ6plvry6hEp8Oz9uQQHVLgJNyAsWm1m8CFhCAc/WThu8blm';
        $valide = password_verify($motDePasse, $user['mot_de_passe'] ?? $hashDeSecours);
        // 3. Une réussite ouvre la session. Un échec ajoute une tentative.
        if ($user && $valide) {
            reinitialiserTentatives($cle);
            session_regenerate_id(true);
            $_SESSION = [
                'user_id' => $user['id'],
                'user_nom' => $user['nom'],
                'user_email' => $user['email'],
            ];
            $page = $user['is_owner'] ? 'owner.php' : 'client.php';
            header('Location: ' . $page);
            exit;
        }
        noterTentative($cle);
        $message = 'Adresse e-mail ou mot de passe incorrect.';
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
                    <?= e($message) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="connexion.php">
                <input type="hidden" name="csrf" value="<?= jeton() ?>">

                <div class="field">
                    <label for="email">Adresse e-mail *</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        autocomplete="email"
                        placeholder="nom@exemple.com"
                        value="<?= e($email ?? "") ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="mot_de_passe">Mot de passe *</label>
                    <input
                        type="password"
                        id="mot_de_passe"
                        name="mot_de_passe"
                        autocomplete="current-password"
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
