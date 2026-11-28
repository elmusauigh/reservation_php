<?php

$host = "localhost";
$dbname = "roomly";
$user = "root";
$password = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $password
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (PDOException $e) {
    error_log("Erreur de connexion PDO : " . $e->getMessage());
    die("Erreur de connexion à la base de données.");
}

?>