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
$downloadUrl = base_url('user/receipt-download.php?reference=' . rawurlencode($reference));
$receiptSvg = render_receipt_svg($transaction, $receipt, [
    'class' => 'block h-auto w-full',
    'role' => 'img',
    'aria-label' => 'GemData transaction receipt',
]);
render_header('Transaction Receipt', 'user');
?>
<div class="receipt-page mx-auto max-w-md space-y-3">
    <a class="purchase-back-link" href="<?= e(base_url('user/dashboard.php#recent-transactions')); ?>"><?= icon_svg('chevron'); ?> Back to Dashboard</a>
    <div
        class="receipt-svg-shell overflow-hidden rounded-[20px] shadow-card"
        data-receipt-reference="<?= e($reference); ?>"
        data-receipt-date="<?= e((string) $receipt['display_time']); ?>"
        data-receipt-service="<?= e((string) $transaction['service_name']); ?>"
        data-receipt-recipient="<?= e((string) $receipt['recipient']); ?>"
        data-receipt-amount="<?= e(money((float) $transaction['amount'])); ?>"
        data-receipt-status="<?= e(ucfirst($status)); ?>"
    >
        <?= $receiptSvg; ?>
    </div>
    <?php if ($status === 'successful'): ?>
        <div class="flex flex-wrap justify-center gap-2 pt-2">
            <a class="primary-action inline-flex items-center gap-2" href="<?= e($downloadUrl); ?>" download><?= icon_svg('download'); ?> Download PDF</a>
            <button class="secondary-action receipt-image-button inline-flex items-center gap-2" type="button"><?= icon_svg('download'); ?> Save Image</button>
            <button class="secondary-action receipt-share-button inline-flex items-center gap-2" type="button"><?= icon_svg('share'); ?> Share Receipt</button>
        </div>
    <?php endif; ?>
</div>
<?php render_footer(); ?>
