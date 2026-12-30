<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_user();
$reference = strtoupper(trim((string) ($_GET['reference'] ?? '')));
$transaction = $reference === '' ? null : db()->first('SELECT t.*, s.name AS service_name FROM transactions t INNER JOIN services s ON s.id=t.service_id WHERE t.reference=:reference AND t.user_id=:user_id LIMIT 1', ['reference'=>$reference, 'user_id'=>(int)$user['id']]);
if (!$transaction || strtolower((string)$transaction['status']) !== 'successful') { http_response_code(404); exit('Final receipt is not available.'); }
$receipt = transaction_receipt_context($transaction);
$filename = 'gemdata-receipt-' . (preg_replace('/[^A-Z0-9_-]/', '', $reference) ?: 'receipt') . '.pdf';
$autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
$pdf = null;

if (is_file($autoloadPath)) {
    require_once $autoloadPath;
    if (class_exists(\Dompdf\Dompdf::class)) {
        $svg = render_receipt_svg($transaction, $receipt, [], true);
        $svgDataUri = 'data:image/svg+xml;base64,' . base64_encode($svg);
        $html = '<!doctype html><html><head><style>@page{margin:0;}html,body{margin:0;padding:0;background:#F3F4F6;}</style></head><body><img src="' . $svgDataUri . '" width="420" height="640" style="display:block;width:420px;height:640px;"></body></html>';

        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true]);
        $dompdf->loadHtml($html);
        // 420px x 640px at 96dpi equals 315pt x 480pt in PDF points (72/96 = 0.75).
        $dompdf->setPaper([0, 0, 315, 480], 'portrait');
        $dompdf->render();
        $pdf = $dompdf->output();
    }
}

if ($pdf === null) {
    $pdf = build_receipt_pdf_fallback($transaction, $receipt);
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $pdf;
exit;

function build_receipt_pdf_fallback(array $transaction, array $receipt): string
{
    $reference = strtoupper(trim((string) ($transaction['reference'] ?? '')));
    $status = ucfirst(strtolower((string) ($receipt['status'] ?? $transaction['status'] ?? 'pending')));
    $amount = money((float) ($transaction['amount'] ?? 0));
    $date = (string) ($receipt['display_time'] ?? '');
    $service = (string) ($transaction['service_name'] ?? 'Service');
    $recipient = (string) ($receipt['recipient'] ?? 'N/A');

    $esc = static fn(string $v): string => str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $v);
    $textWidth = static function (string $text, float $size, bool $bold = false): float {
        $factor = $bold ? 0.56 : 0.52;
        $narrow = substr_count($text, 'i') + substr_count($text, 'l') + substr_count($text, 'I') + substr_count($text, '.') + substr_count($text, ',') + substr_count($text, ':') + substr_count($text, ' ');
        $wide = substr_count($text, 'W') + substr_count($text, 'M') + substr_count($text, 'G') + substr_count($text, 'N');
        $effectiveLen = strlen($text) - ($narrow * 0.42) + ($wide * 0.18);
        return max(0.0, $effectiveLen * $size * $factor);
    };
    $pdfText = static function (float $x, float $y, string $text, string $font, float $size, string $rgb) use ($esc): string {
        return "BT\n{$rgb} rg\n/{$font} {$size} Tf 1 0 0 1 {$x} {$y} Tm (" . $esc($text) . ") Tj\nET\n";
    };
    $pdfCircle = static function (float $cx, float $cy, float $r, string $rgb): string {
        $k = 0.5522847498 * $r;
        $x0 = $cx - $r; $x1 = $cx + $r; $y0 = $cy - $r; $y1 = $cy + $r;
        return sprintf(
            "q\n%s rg\n%.2F %.2F m\n%.2F %.2F %.2F %.2F %.2F %.2F c\n%.2F %.2F %.2F %.2F %.2F %.2F c\n%.2F %.2F %.2F %.2F %.2F %.2F c\n%.2F %.2F %.2F %.2F %.2F %.2F c\nh f\nQ\n",
            $rgb,
            $cx, $y1,
            $cx + $k, $y1, $x1, $cy + $k, $x1, $cy,
            $x1, $cy - $k, $cx + $k, $y0, $cx, $y0,
            $cx - $k, $y0, $x0, $cy - $k, $x0, $cy,
            $x0, $cy + $k, $cx - $k, $y1, $cx, $y1
        );
    };

    $content = "q\n0.953 0.957 0.965 rg\n0 0 315 480 re f\nQ\n";
    $content .= "q\n1 1 1 rg\n15 15 285 450 re f\nQ\n";

    // Header gradient (#3B00FF -> #5A2DFF)
    $steps = 24;
    $sliceW = 285 / $steps;
    for ($i = 0; $i < $steps; $i++) {
        $ratio = $i / ($steps - 1);
        $r = (59 + (90 - 59) * $ratio) / 255;
        $g = (0 + (45 - 0) * $ratio) / 255;
        $x = 15 + ($i * $sliceW);
        $content .= sprintf("q\n%.3F %.3F 1.000 rg\n%.2F 402 %.2F 63 re f\nQ\n", $r, $g, $x, $sliceW + 0.6);
    }
    // Green accent bar
    $content .= "q\n0.000 0.722 0.486 rg\n15 402 285 3 re f\nQ\n";

    // Diamond logo at (33, 448.5)
    $content .= "q\n1 1 1 rg\n45 448.5 m 57 439.5 l 45 423 l 33 439.5 l h f\nQ\n";
    $content .= "q\n0.780 0.824 0.996 rg\n45 448.5 m 51 439.5 l 45 423 l 39 439.5 l h f\nQ\n";

    // Header text
    $content .= $pdfText(66, 434.25, 'GemData', 'F2', 16.5, '1 1 1');
    $content .= $pdfText(66, 422.25, 'TRUST IN DATA', 'F2', 7.5, '0.878 0.906 1');
    $titleW = $textWidth('Transaction Receipt', 9, false);
    $content .= $pdfText(282 - $titleW, 431.25, 'Transaction Receipt', 'F1', 9, '0.90 0.90 1');

    // Checkmark circle
    $content .= $pdfCircle(157.5, 364.5, 21, '0.902 0.973 0.949');
    $content .= $pdfCircle(157.5, 364.5, 15.75, '0.000 0.722 0.486');
    $content .= "q\n1 1 1 RG\n2.4 w 1 J 1 j\n150.75 364.1 m 155.25 359.6 l 164.25 369.4 l S\nQ\n";

    // Amount & Status
    $amtW = $textWidth($amount, 25.5, true);
    $content .= $pdfText(157.5 - ($amtW / 2), 318, $amount, 'F2', 25.5, '0.067 0.094 0.153');
    $content .= "q\n0.902 0.973 0.949 rg\n111 288 93 19.5 re f\nQ\n";
    $stW = $textWidth($status, 9, true);
    $content .= $pdfText(157.5 - ($stW / 2), 294.75, $status, 'F2', 9, '0.000 0.541 0.361');

    // Dashed divider + notches
    $content .= "q\n0.898 0.906 0.922 RG\n1.1 w [4.5 4.5] 0 d\n33 265.5 m 282 265.5 l S\nQ\n";
    $content .= $pdfCircle(15, 265.5, 7.5, '0.953 0.957 0.965');
    $content .= $pdfCircle(300, 265.5, 7.5, '0.953 0.957 0.965');

    // Details
    $content .= $pdfText(33, 240, 'Transaction Details', 'F2', 9.75, '0.067 0.094 0.153');
    $rows = [
        ['Reference', $reference, 213.0, '0.067 0.094 0.153', 9.75, true],
        ['Date & Time', $date, 184.5, '0.067 0.094 0.153', 9.75, true],
        ['Service', $service, 156.0, '0.067 0.094 0.153', 9.75, true],
        ['Recipient', $recipient, 127.5, '0.067 0.094 0.153', 9.75, true],
    ];
    foreach ($rows as [$label, $val, $y, $rgb, $sz, $bold]) {
        $content .= $pdfText(33, $y, $label, 'F1', 9.75, '0.420 0.447 0.502');
        $vw = $textWidth($val, $sz, $bold);
        $content .= $pdfText(282 - $vw, $y, $val, $bold ? 'F2' : 'F1', $sz, $rgb);
    }
    $content .= "q\n0.953 0.957 0.965 RG\n0.75 w\n33 109.5 m 282 109.5 l S\nQ\n";
    $content .= $pdfText(33, 90, 'Amount Paid', 'F1', 9.75, '0.420 0.447 0.502');
    $paidW = $textWidth($amount, 11.25, true);
    $content .= $pdfText(282 - $paidW, 90, $amount, 'F2', 11.25, '0.231 0.000 1.000');

    // Footer
    $content .= "q\n0.976 0.980 0.984 rg\n15 15 285 55.5 re f\nQ\n";
    $content .= "q\n0.898 0.906 0.922 RG\n0.75 w\n15 70.5 m 300 70.5 l S\nQ\n";
    $f1 = 'Thank you for using GemData.';
    $f2 = 'Secure digital transaction receipt';
    $content .= $pdfText(157.5 - ($textWidth($f1, 9.75, true) / 2), 46.5, $f1, 'F2', 9.75, '0.216 0.255 0.318');
    $content .= $pdfText(157.5 - ($textWidth($f2, 8.25, false) / 2), 31.5, $f2, 'F1', 8.25, '0.612 0.639 0.686');

    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 315 480] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>',
        '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
    ];
    $pdf = "%PDF-1.4\n%GemData\n";
    $offsets = [0];
    foreach ($objects as $i => $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    return $pdf;
}
