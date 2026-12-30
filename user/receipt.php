<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_user();
$reference = strtoupper(trim((string) ($_GET['reference'] ?? '')));
$transaction = $reference === '' ? null : db()->first(
    'SELECT t.*, s.name AS service_name, s.slug AS service_slug FROM transactions t INNER JOIN services s ON s.id = t.service_id WHERE t.reference = :reference AND t.user_id = :user_id LIMIT 1',
    ['reference' => $reference, 'user_id' => (int) $user['id']]
);
if (!$transaction) {
    http_response_code(404);
    render_header('Receipt Not Found', 'user');
    echo '<div class="user-premium-card rounded-2xl border border-gem-border bg-white p-6 shadow-card"><h1 class="text-xl font-extrabold text-gem-text">Receipt not found</h1><p class="mt-2 text-sm text-gem-muted">This receipt is unavailable or does not belong to your account.</p></div>';
    render_footer();
    exit;
}

$receipt = transaction_receipt_context($transaction);
$status = strtolower((string) ($transaction['status'] ?? 'pending'));
$safe = static fn(string $value): string => e($value);
$downloadUrl = base_url('user/receipt-download.php?reference=' . rawurlencode($reference));
render_header('Transaction Receipt', 'user');
?>
<div class="receipt-page mx-auto max-w-md space-y-3">
    <a class="purchase-back-link" href="<?= e(base_url('user/dashboard.php#recent-transactions')); ?>"><?= icon_svg('chevron'); ?> Back to Dashboard</a>
    <div class="receipt-svg-shell overflow-hidden rounded-[20px] shadow-card">
        <svg class="block h-auto w-full" viewBox="0 0 420 640" role="img" aria-label="GemData transaction receipt">
            <defs>
                <linearGradient id="receiptBrandGrad" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#3B00FF"/><stop offset="100%" stop-color="#5A2DFF"/></linearGradient>
                <pattern id="receiptWatermark" width="120" height="60" patternUnits="userSpaceOnUse" patternTransform="rotate(-25)"><text x="0" y="30" fill="#3B00FF" fill-opacity="0.03" font-size="14" font-weight="700">GemData</text></pattern>
                <clipPath id="receiptClip"><rect x="20" y="20" width="380" height="600" rx="20"/></clipPath>
            </defs>
            <rect width="420" height="640" fill="#F3F4F6"/><rect x="20" y="20" width="380" height="600" rx="20" fill="#fff"/>
            <g clip-path="url(#receiptClip)">
                <rect x="20" y="100" width="380" height="520" fill="url(#receiptWatermark)"/><rect x="20" y="20" width="380" height="84" fill="url(#receiptBrandGrad)"/><rect x="20" y="100" width="380" height="4" fill="#00B87C"/>
                <g transform="translate(44 42)"><polygon points="16,0 32,12 16,34 0,12" fill="#fff" fill-opacity=".95"/><polygon points="16,0 24,12 16,34 8,12" fill="#C7D2FE"/><line x1="0" y1="12" x2="32" y2="12" stroke="#3B00FF" stroke-opacity=".25"/></g>
                <text x="88" y="61" fill="#fff" font-size="22" font-weight="800">GemData</text><text x="88" y="77" fill="#E0E7FF" font-size="10" font-weight="600" letter-spacing="1.5">TRUST IN DATA</text><text x="376" y="65" fill="#fff" fill-opacity=".85" font-size="12" text-anchor="end">Transaction Receipt</text>
                <circle cx="210" cy="154" r="28" fill="#E6F8F2"/><circle cx="210" cy="154" r="21" fill="#00B87C"/><path d="M201 154.5 L207 160.5 L219 147.5" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>
                <text x="210" y="216" fill="#111827" font-size="34" font-weight="800" text-anchor="middle"><?= $safe(money((float) $transaction['amount'])); ?></text>
                <rect x="148" y="230" width="124" height="26" rx="13" fill="#E6F8F2"/><text x="210" y="247" fill="#008A5C" font-size="12" font-weight="700" text-anchor="middle"><?= $safe(ucfirst($status)); ?></text>
                <line x1="44" y1="286" x2="376" y2="286" stroke="#E5E7EB" stroke-width="1.5" stroke-dasharray="6,6"/><circle cx="20" cy="286" r="10" fill="#F3F4F6"/><circle cx="400" cy="286" r="10" fill="#F3F4F6"/>
                <text x="44" y="320" fill="#111827" font-size="13" font-weight="700">Transaction Details</text>
                <text x="44" y="356" fill="#6B7280" font-size="13">Reference</text><text x="376" y="356" fill="#111827" font-size="13" font-weight="600" text-anchor="end"><?= $safe($reference); ?></text>
                <text x="44" y="394" fill="#6B7280" font-size="13">Date &amp; Time</text><text x="376" y="394" fill="#111827" font-size="13" font-weight="600" text-anchor="end"><?= $safe((string) $receipt['display_time']); ?></text>
                <text x="44" y="432" fill="#6B7280" font-size="13">Service</text><text x="376" y="432" fill="#111827" font-size="13" font-weight="600" text-anchor="end"><?= $safe((string) $transaction['service_name']); ?></text>
                <text x="44" y="470" fill="#6B7280" font-size="13">Recipient</text><text x="376" y="470" fill="#111827" font-size="13" font-weight="600" text-anchor="end"><?= $safe((string) $receipt['recipient']); ?></text>
                <line x1="44" y1="494" x2="376" y2="494" stroke="#F3F4F6"/><text x="44" y="520" fill="#6B7280" font-size="13">Amount Paid</text><text x="376" y="520" fill="#3B00FF" font-size="15" font-weight="700" text-anchor="end"><?= $safe(money((float) $transaction['amount'])); ?></text>
                <rect x="20" y="546" width="380" height="74" fill="#F9FAFB"/><line x1="20" y1="546" x2="400" y2="546" stroke="#E5E7EB"/><text x="210" y="578" fill="#374151" font-size="13" font-weight="600" text-anchor="middle">Thank you for using GemData.</text><text x="210" y="598" fill="#9CA3AF" font-size="11" text-anchor="middle">Secure digital transaction receipt</text>
            </g>
        </svg>
    </div>
    <?php if ($status === 'successful'): ?><div class="flex flex-wrap justify-center gap-2 pt-2"><a class="primary-action inline-flex items-center gap-2" href="<?= e($downloadUrl); ?>" download><?= icon_svg('download'); ?> Download Receipt</a><button class="secondary-action receipt-share-button inline-flex items-center gap-2" type="button"><?= icon_svg('share'); ?> Share Receipt</button></div><?php endif; ?>
</div>
<?php render_footer(); ?>
