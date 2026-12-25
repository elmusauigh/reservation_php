<?php
require_once __DIR__ . '/session.php';
demarrerSession();
require_once __DIR__ . '/commun.php';

// 1. Le PDF appartient au client et sa réservation doit être confirmée.
$id = (int) texte($_GET, 'id');
$client = $_SESSION['user_id'] ?? 0;
$sql = "SELECT *, TIME_TO_SEC(TIMEDIFF(heure_fin, heure_debut)) DIV 900 AS tranches
        FROM reservations WHERE id = ? AND user_id = ? AND statut = 'Confirmée'";
$reservation = requete($pdo, $sql, [$id, $client])->fetch();
if (!$reservation) {
    http_response_code(404);
    exit;
}

// 2. Préparer les lignes qui seront imprimées.
$date = date('d/m/Y', strtotime($reservation['date_reservation']));
$debut = substr($reservation['heure_debut'], 0, 5);
$fin = substr($reservation['heure_fin'], 0, 5);
$salle = $reservation['salle_facturee'] ?? $reservation['salle'];
$facture = $reservation['tarif_15min'] !== null;
$titre = $facture ? "Facture n° R-$id" : "Confirmation de réservation";

// 3. Depuis xampp/htdocs/reserveee, remonter de deux dossiers pour trouver XAMPP.
$cheminXampp = dirname(__DIR__, 2) . '/phpMyAdmin/vendor/tecnickcom/tcpdf/tcpdf.php';
$tcpdf = getenv('ROOMLY_TCPDF') ?: $cheminXampp;
if (!is_file($tcpdf) || !is_readable($tcpdf)) {
    error_log('Roomly : TCPDF introuvable ou illisible dans ' . $tcpdf);
    http_response_code(503);
    exit('Le téléchargement du PDF est temporairement indisponible.');
}
require_once $tcpdf;

$pdf = new TCPDF();
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetTitle($titre);
$pdf->SetAuthor('Roomly');
$pdf->SetMargins(20, 18, 20);
$pdf->AddPage();

$pdf->SetFont('dejavusans', 'B', 24);
$pdf->SetTextColor(37, 99, 235);
$pdf->Cell(80, 16, 'Roomly');
$pdf->SetFont('dejavusans', '', 10);
$pdf->Cell(0, 16, "Réservation confirmée  #$id", 0, 1, 'R');
$pdf->SetDrawColor(211, 224, 245);
$pdf->Line(20, $pdf->GetY(), 190, $pdf->GetY());
$pdf->Ln(8);
$pdf->SetTextColor(20, 36, 58);
$pdf->SetFont('dejavusans', 'B', 20);
$pdf->MultiCell(0, 12, $titre, 0, 'L');
$pdf->SetFont('dejavusans', '', 11);
if ($facture) {
    $pdf->MultiCell(0, 9, 'Émise le ' . date('d/m/Y', strtotime($reservation['date_facture'])), 0, 'L');
}
$pdf->Ln(5);
$pdf->MultiCell(0, 8, 'Client : ' . $reservation['nom'], 0, 'L');
$pdf->MultiCell(0, 8, 'Salle : ' . $salle, 0, 'L');
$pdf->MultiCell(0, 8, "$date   ·   $debut – $fin (Casablanca)", 0, 'L');
$pdf->Ln(7);

if ($facture) {
    $tranches = $reservation['tranches'];
    $total = totalReservation($reservation);
    $pdf->SetFillColor(235, 242, 255);
    $pdf->Cell(84, 12, '  Tranches de 15 minutes', 0, 0, 'L', true);
    $pdf->Cell(86, 12, 'Tarif unitaire  ', 0, 1, 'R', true);
    $pdf->Cell(84, 14, '  ' . $tranches);
    $pdf->Cell(86, 14, tarifSalle($reservation) . '  ', 0, 1, 'R');
    $pdf->SetFillColor(37, 99, 235);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('dejavusans', 'B', 13);
    $pdf->Cell(60, 15, '  Total', 0, 0, 'L', true);
    $pdf->Cell(110, 15, $total . '  ', 0, 1, 'R', true);
    $pdf->Ln(10);
}

$pdf->SetTextColor(20, 36, 58);
$pdf->SetFont('dejavusans', 'B', 12);
$pdf->MultiCell(0, 10, 'Détails de la réservation', 0, 'L');
$pdf->SetFont('dejavusans', '', 10);
$pdf->MultiCell(0, 7, 'Objet : ' . $reservation['objet'], 0, 'L');
$pdf->MultiCell(0, 7, 'Participants : ' . $reservation['participants'], 0, 'L');
if ($reservation['equipements']) {
    $pdf->MultiCell(0, 7, 'Équipements : ' . $reservation['equipements'], 0, 'L');
}
$nomFichier = $facture ? "Roomly-facture-$id.pdf" : "Roomly-confirmation-$id.pdf";
$pdf->Output($nomFichier, 'D');
