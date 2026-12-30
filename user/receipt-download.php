<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_user();
$reference = strtoupper(trim((string) ($_GET['reference'] ?? '')));
$transaction = $reference === '' ? null : db()->first('SELECT t.*, s.name AS service_name FROM transactions t INNER JOIN services s ON s.id=t.service_id WHERE t.reference=:reference AND t.user_id=:user_id LIMIT 1', ['reference'=>$reference, 'user_id'=>(int)$user['id']]);
if (!$transaction || strtolower((string)$transaction['status']) !== 'successful') { http_response_code(404); exit('Final receipt is not available.'); }
$receipt = transaction_receipt_context($transaction);
$svg = render_receipt_svg($transaction, $receipt, [], true);
$filename = 'gemdata-receipt-' . (preg_replace('/[^A-Z0-9_-]/', '', $reference) ?: 'receipt') . '.pdf';

require_once dirname(__DIR__) . '/vendor/autoload.php';
$svgDataUri = 'data:image/svg+xml;base64,' . base64_encode($svg);
$html = '<!doctype html><html><head><style>@page{margin:0;}html,body{margin:0;padding:0;background:#F3F4F6;}</style></head><body><img src="' . $svgDataUri . '" width="420" height="640" style="display:block;width:420px;height:640px;"></body></html>';

$dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true]);
$dompdf->loadHtml($html);
// 420px x 640px at 96dpi equals 315pt x 480pt in PDF points (72/96 = 0.75).
$dompdf->setPaper([0, 0, 315, 480], 'portrait');
$dompdf->render();
$pdf = $dompdf->output();

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $pdf;
