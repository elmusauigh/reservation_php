<?php
require_once __DIR__ . '/session.php';
demarrerSession();
require_once __DIR__ . '/commun.php';
$message = '';
$type_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierJeton();
    // 1. Chaque envoi du formulaire compte pour cette adresse IP.
    $cle = 'inscription|' . ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    $limiteAtteinte = tropDeTentatives($cle);
    if (!$limiteAtteinte) {
        noterTentative($cle);
    }
    // 2. Lire les champs et afficher seulement la première erreur.
    $nom = trim(texte($_POST, 'nom'));
    $email = mb_strtolower(trim(texte($_POST, 'email')));
    $motDePasse = texte($_POST, 'mot_de_passe');
    $confirmation = texte($_POST, 'confirmation');
    $type_message = 'error';
    $emailUtilise = 'Cette adresse e-mail est déjà utilisée.';
    if ($limiteAtteinte) {
        $message = 'Trop de tentatives. Réessayez dans quelques minutes.';
    } elseif ($nom === '' || $email === '' || $motDePasse === '' || $confirmation === '') {
        $message = 'Veuillez remplir tous les champs.';
    } elseif (mb_strlen($nom) > 100) {
        $message = 'Le nom complet ne doit pas dépasser 100 caractères.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $message = 'Veuillez saisir une adresse e-mail valide.';
    } elseif (strlen($motDePasse) < 8) {
        $message = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif (strlen($motDePasse) > 72) {
        $message = 'Le mot de passe ne doit pas dépasser 72 caractères.';
    } elseif ($motDePasse !== $confirmation) {
        $message = 'Les deux mots de passe ne correspondent pas.';
    } elseif (requete($pdo, 'SELECT id FROM users WHERE email = ?', [$email])->fetchColumn()) {
        $message = $emailUtilise;
    } else {
        // 3. Seul le hachage du mot de passe est conservé dans la base.
        $hash = password_hash($motDePasse, PASSWORD_DEFAULT);
        $sql = 'INSERT INTO users (nom, email, mot_de_passe) VALUES (?, ?, ?)';
        try {
            requete($pdo, $sql, [$nom, $email, $hash]);
            $type_message = 'success';
            $message = 'Votre compte a été créé avec succès ! Vous pouvez maintenant vous connecter.';
        } catch (PDOException $erreur) {
            // Deux inscriptions simultanées peuvent utiliser la même adresse.
            $doublon = ($erreur->errorInfo[1] ?? null) === 1062;
            $message = $doublon ? $emailUtilise : 'Enregistrement impossible. Réessayez ultérieurement.';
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
                <div class="notice <?= e($type_message) ?>" role="alert">
                    <?= e($message) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="inscription.php">
                <input type="hidden" name="csrf" value="<?= jeton() ?>">

                <div class="field">
                    <label for="nom">Nom complet *</label>
                    <input
                        type="text"
                        id="nom"
                        name="nom"
                        autocomplete="name"
                        placeholder="Votre nom complet"
                        value="<?= $type_message === "error" ? e($nom ?? "") : "" ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="email">Adresse e-mail *</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        autocomplete="email"
                        placeholder="nom@exemple.com"
                        value="<?= $type_message === "error" ? e($email ?? "") : "" ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="mot_de_passe">Mot de passe *</label>
                    <input
                        type="password"
                        id="mot_de_passe"
                        name="mot_de_passe"
                        autocomplete="new-password"
                        placeholder="Minimum 8 caractères"
                        minlength="8"
                        required
                    >
                </div>

                <div class="field">
                    <label for="confirmation">Confirmer le mot de passe *</label>
                    <input
                        type="password"
                        id="confirmation"
                        name="confirmation"
                        autocomplete="new-password"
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
