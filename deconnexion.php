<?php

require_once __DIR__ . '/session.php';
demarrerSession();

// 1. Effacer la session sur le serveur.
$_SESSION = [];
session_destroy();

// 2. Indiquer au navigateur que le cookie a expiré.
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 1,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

// 3. Revenir à l'accueil en tant que visiteur.
header("Location: client.php");
exit;

?>
