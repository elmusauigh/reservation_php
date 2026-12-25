<?php
require_once __DIR__ . '/commun.php';

// La carte d'une salle appelle cette page avec le numéro de la salle.
$salleId = (int) texte($_GET, 'id');
$sql = 'SELECT mime FROM photos_salles WHERE salle_id = ?';
$mime = requete($pdo, $sql, [$salleId])->fetchColumn();
if (!$mime) {
    http_response_code(404);
    exit;
}

// Le navigateur affiche les images JPG et PNG et peut les garder une heure.
if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
    $mime = 'application/octet-stream';
}
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
header('Content-Type: ' . $mime);
echo contenuFichier($pdo, 'photos_salles', $salleId);
