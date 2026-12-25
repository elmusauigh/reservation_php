<?php
require_once __DIR__ . '/session.php';
demarrerSession();
require_once __DIR__ . '/commun.php';

// Seul le propriétaire peut consulter ou télécharger une pièce d'identité.
if (!proprietaire($pdo)) {
    http_response_code(403);
    exit;
}

$reservationId = (int) texte($_GET, 'id');
$sql = 'SELECT mime FROM justificatifs WHERE reservation_id = ?';
$mime = requete($pdo, $sql, [$reservationId])->fetchColumn();
if (!$mime) {
    http_response_code(404);
    exit;
}

$extensions = [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
];
$extension = $extensions[$mime] ?? 'bin';

header('Cache-Control: private, no-store');
header('Cross-Origin-Resource-Policy: same-origin');
$contenu = contenuFichier($pdo, 'justificatifs', $reservationId);
if (texte($_GET, 'apercu') === '1') {
    $inspecteur = new finfo(FILEINFO_MIME_TYPE);
    if (!isset($extensions[$mime]) || $inspecteur->buffer($contenu) !== $mime) {
        http_response_code(415);
        exit('Aperçu indisponible pour ce fichier.');
    }
    // Seul le lecteur PDF de notre site doit pouvoir afficher ce document dans un cadre.
    if ($mime === 'application/pdf') {
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: frame-ancestors 'self'; script-src 'none'; base-uri 'none'; form-action 'none'");
    }
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="justificatif.' . $extension . '"');
} else {
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="justificatif.' . $extension . '"');
}
echo $contenu;
