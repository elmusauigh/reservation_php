<?php

session_start();

// Détruire toutes les données de la session
$_SESSION = [];

// Détruire la session
session_destroy();

// Rediriger l'utilisateur vers la page d'accueil
header("Location: client.php");
exit;

?>
