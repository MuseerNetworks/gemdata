<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_user();
$reference = strtoupper(trim((string) ($_GET['reference'] ?? '')));
$transaction = $reference === '' ? null : db()->first('SELECT t.*, s.name AS service_name FROM transactions t INNER JOIN services s ON s.id=t.service_id WHERE t.reference=:reference AND t.user_id=:user_id LIMIT 1', ['reference'=>$reference, 'user_id'=>(int)$user['id']]);
if (!$transaction || strtolower((string)$transaction['status']) !== 'successful') { http_response_code(404); exit('Final receipt is not available.'); }
$receipt = transaction_receipt_context($transaction);
$xml = static fn(string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$amount = $xml(money((float)$transaction['amount']));
$status = $xml(ucfirst((string)$transaction['status']));
$referenceXml = $xml($reference);
$date = $xml((string)$receipt['display_time']);
$service = $xml((string)$transaction['service_name']);
$recipient = $xml((string)$receipt['recipient']);
$svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 420 640" width="420" height="640">
<defs><linearGradient id="brand" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#3B00FF"/><stop offset="1" stop-color="#5A2DFF"/></linearGradient><pattern id="wm" width="120" height="60" patternUnits="userSpaceOnUse" patternTransform="rotate(-25)"><text x="0" y="30" fill="#3B00FF" fill-opacity=".03" font-size="14" font-weight="700">GemData</text></pattern><clipPath id="clip"><rect x="20" y="20" width="380" height="600" rx="20"/></clipPath></defs>
<rect width="420" height="640" fill="#F3F4F6"/><rect x="20" y="20" width="380" height="600" rx="20" fill="#fff"/>
<g clip-path="url(#clip)"><rect x="20" y="100" width="380" height="520" fill="url(#wm)"/><rect x="20" y="20" width="380" height="84" fill="url(#brand)"/><rect x="20" y="100" width="380" height="4" fill="#00B87C"/>
<g transform="translate(44 42)"><polygon points="16,0 32,12 16,34 0,12" fill="#fff"/><polygon points="16,0 24,12 16,34 8,12" fill="#C7D2FE"/></g><text x="88" y="61" fill="#fff" font-size="22" font-weight="800">GemData</text><text x="88" y="77" fill="#E0E7FF" font-size="10" font-weight="600" letter-spacing="1.5">TRUST IN DATA</text><text x="376" y="65" fill="#fff" font-size="12" text-anchor="end">Transaction Receipt</text>
<circle cx="210" cy="154" r="28" fill="#E6F8F2"/><circle cx="210" cy="154" r="21" fill="#00B87C"/><path d="M201 154l6 6 12-13" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/><text x="210" y="216" fill="#111827" font-size="34" font-weight="800" text-anchor="middle">$amount</text><rect x="148" y="230" width="124" height="26" rx="13" fill="#E6F8F2"/><text x="210" y="247" fill="#008A5C" font-size="12" font-weight="700" text-anchor="middle">$status</text>
<line x1="44" y1="286" x2="376" y2="286" stroke="#E5E7EB" stroke-width="1.5" stroke-dasharray="6,6"/><text x="44" y="320" fill="#111827" font-size="13" font-weight="700">Transaction Details</text><text x="44" y="356" fill="#6B7280" font-size="13">Reference</text><text x="376" y="356" fill="#111827" font-size="13" text-anchor="end">$referenceXml</text><text x="44" y="394" fill="#6B7280" font-size="13">Date &amp; Time</text><text x="376" y="394" fill="#111827" font-size="13" text-anchor="end">$date</text><text x="44" y="432" fill="#6B7280" font-size="13">Service</text><text x="376" y="432" fill="#111827" font-size="13" text-anchor="end">$service</text><text x="44" y="470" fill="#6B7280" font-size="13">Recipient</text><text x="376" y="470" fill="#111827" font-size="13" text-anchor="end">$recipient</text><line x1="44" y1="494" x2="376" y2="494" stroke="#F3F4F6"/><text x="44" y="520" fill="#6B7280" font-size="13">Amount Paid</text><text x="376" y="520" fill="#3B00FF" font-size="15" font-weight="700" text-anchor="end">$amount</text><rect x="20" y="546" width="380" height="74" fill="#F9FAFB"/><text x="210" y="578" fill="#374151" font-size="13" font-weight="600" text-anchor="middle">Thank you for using GemData.</text><text x="210" y="598" fill="#9CA3AF" font-size="11" text-anchor="middle">Secure digital transaction receipt</text></g></svg>
SVG;
$filename = 'gemdata-receipt-' . (preg_replace('/[^A-Z0-9_-]/', '', $reference) ?: 'receipt') . '.pdf';
// The branded receipt is authored as SVG; download that exact artwork without conversion.
$svgFilename = preg_replace('/\.pdf$/', '.svg', $filename) ?: 'gemdata-receipt.svg';
header('Content-Type: image/svg+xml; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $svgFilename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $svg;
exit;
require_once dirname(__DIR__) . '/vendor/autoload.php';
$html = '<!doctype html><html><head><style>@page{margin:0}*{box-sizing:border-box}body{margin:0;background:#f3f4f6;font-family:DejaVu Sans,Arial,sans-serif;color:#111827}.card{width:420px;height:640px;margin:0;background:#fff;border-radius:20px;overflow:hidden}.brand{height:84px;background:linear-gradient(135deg,#3B00FF,#5A2DFF);border-bottom:4px solid #00B87C;color:#fff;padding:20px 24px}.brand b{font-size:22px}.brand small{display:block;color:#E0E7FF;letter-spacing:1.5px;font-size:10px}.brand em{float:right;font-size:12px;font-style:normal;margin-top:-25px}.body{padding:28px 24px}.mark{margin:0 auto 10px;width:42px;height:42px;border-radius:50%;background:#00B87C;color:white;text-align:center;line-height:42px;font-size:26px}.amount{text-align:center;font-size:34px;font-weight:800}.status{margin:8px auto 28px;width:124px;padding:6px;text-align:center;border-radius:14px;background:#E6F8F2;color:#008A5C;font-weight:700;font-size:12px}.rule{border-top:2px dashed #E5E7EB;margin-bottom:28px}.title{font-weight:700;margin-bottom:22px}.row{display:flex;justify-content:space-between;padding:11px 0;background:#F7FAFF;margin-bottom:4px;font-size:12px}.row span:first-child{color:#6B7280}.row b{max-width:62%;text-align:right}.footer{text-align:center;background:#F9FAFB;padding:22px 10px;font-size:12px;color:#374151}.footer small{display:block;color:#9CA3AF;margin-top:8px}</style></head><body><div class="card"><div class="brand"><b>◆ GemData</b><small>TRUST IN DATA</small><em>Transaction Receipt</em></div><div class="body"><div class="mark">✓</div><div class="amount">'.$amount.'</div><div class="status">'.$status.'</div><div class="rule"></div><div class="title">Transaction Details</div><div class="row"><span>Reference</span><b>'.$referenceXml.'</b></div><div class="row"><span>Date &amp; Time</span><b>'.$date.'</b></div><div class="row"><span>Service</span><b>'.$service.'</b></div><div class="row"><span>Recipient</span><b>'.$recipient.'</b></div><div class="row"><span>Amount Paid</span><b>'.$amount.'</b></div></div><div class="footer">Thank you for using GemData.<small>Secure digital transaction receipt</small></div></div></body></html>';
$dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true]);
$dompdf->loadHtml($html);
$dompdf->setPaper([0, 0, 420, 640], 'portrait');
$dompdf->render();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $dompdf->output();
exit;
$escape = static fn(string $v): string => str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)','', ' '],$v);
$content = "q\n0.23 0.00 1 rg\n0 700 612 92 re f\nQ\nq\n0.00 0.72 0.48 rg\n0 696 612 4 re f\nQ\nq\n1 1 1 rg\n54 724 m 66 735 l 54 750 l 42 735 l h f\nQ\nBT\n1 1 1 rg\n/F2 20 Tf 1 0 0 1 82 740 Tm (GemData) Tj\n/F1 9 Tf 1 0 0 1 82 724 Tm (TRUST IN DATA) Tj\n/F1 10 Tf 1 0 0 1 430 735 Tm (Transaction Receipt) Tj\n0 0 0 rg\nq\n0.90 0.98 0.95 rg\n240 625 132 28 re f\nQ\n/F2 24 Tf 1 0 0 1 220 610 Tm (" . $escape(money((float)$transaction['amount'])) . ") Tj\n/F2 11 Tf 1 0 0 1 276 635 Tm (Successful) Tj\n/F2 13 Tf 1 0 0 1 54 555 Tm (Transaction Details) Tj\n";
$rows = [['Reference',$reference],['Date & Time',(string)$receipt['display_time']],['Service',(string)$transaction['service_name']],['Recipient',(string)$receipt['recipient']],['Amount Paid',money((float)$transaction['amount'])]]; $y=510; foreach($rows as [$label,$value]){$content.="q\n0.96 0.98 1 rg\n42 ".($y-12)." 528 28 re f\nQ\n/F1 11 Tf 1 0 0 1 54 {$y} Tm (".$escape($label).") Tj\n/F2 11 Tf 1 0 0 1 250 {$y} Tm (".$escape($value).") Tj\n";$y-=42;} $content.="/F1 10 Tf 1 0 0 1 180 270 Tm (Thank you for using GemData.) Tj\n/F1 9 Tf 1 0 0 1 170 250 Tm (Secure digital transaction receipt) Tj\nET\n";
$objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>','<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>']; $pdf="%PDF-1.4\n%GemData\n";$offsets=[0];foreach($objects as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$obj."\nendobj\n";}$xref=strlen($pdf);$pdf.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";for($i=1;$i<=count($objects);$i++){$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);}$pdf.="trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="'.$filename.'"'); header('Content-Length: '.strlen($pdf)); header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); header('X-Content-Type-Options: nosniff'); echo $pdf;
