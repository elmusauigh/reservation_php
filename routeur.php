<?php
// Ce routeur sert uniquement au serveur de développement php -S.
// Avec XAMPP, Apache applique les règles des fichiers .htaccess.
$chemin = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
if ($chemin === '/') {
    header('Location: client.php');
    exit;
}

$pagesAutorisees = [
    '/client.php',
    '/owner.php',
    '/connexion.php',
    '/inscription.php',
    '/deconnexion.php',
    '/enregistrer_reservation.php',
    '/confirmation.php',
    '/photo.php',
    '/justificatif.php',
    '/justificatif.js',
    '/style.css',
    '/reservation.js',
    '/equipements.js',
];

if (!in_array($chemin, $pagesAutorisees, true)) {
    http_response_code(404);
    exit;
}

// Laisser le serveur traiter le fichier demandé.
return false;
