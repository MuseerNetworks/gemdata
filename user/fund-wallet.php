<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_user();
$payments = app(\GemData\Classes\PaymentGatewayService::class);
$fundingAccounts = app(\GemData\Classes\FundingAccountProviderService::class);

if (is_post()) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action !== 'generate_funding_account') {
        http_response_code(400);
        exit;
    }

    try {
        $bvn = trim((string) ($_POST['bvn'] ?? ''));
        $existing = $fundingAccounts->getActiveAccountForUser((int) $user['id']);
        $account = $fundingAccounts->ensureActiveAccountForUser(
            (int) $user['id'],
            !$existing || ($existing['status'] ?? '') !== 'assigned',
            null,
            $bvn !== '' ? $bvn : null
        );
        if (($account['status'] ?? '') === 'assigned') {
            flash('success', 'Your funding account is ready.');
        } elseif (($account['status'] ?? '') === 'pending') {
            flash('success', 'We are preparing your funding account.');
        } else {
            flash('error', (string) (($account['last_error_message'] ?? '') ?: 'We could not generate your funding account. Please contact support or try again.'));
        }
    } catch (Throwable $throwable) {
        app_logger()->warning('Funding account generation failed.', [
            'user_id' => $user['id'] ?? null,
            'error' => $throwable->getMessage(),
        ]);
        flash('error', $throwable->getMessage() ?: 'We could not generate your funding account. Please contact support or try again.');
    }

    redirect(base_url('user/fund-wallet.php'));
}

$recentFunding = $payments->userFundingRequests((int) $user['id']);
$walletBalance = app(\GemData\Classes\Wallet::class)->balance((int) $user['id']);
$activeFundingProvider = $fundingAccounts->activeProvider();
$displayAccounts = $fundingAccounts->displayAccountsForUser((int) $user['id']);
$account = $fundingAccounts->primaryDisplayAccountForUser((int) $user['id']);
$multiProviderFunding = $fundingAccounts->multiProviderFunding();
$status = (string) ($account['status'] ?? '');
$accountNumber = (string) ($account['dedicated_account_number'] ?? '');
$bankName = (string) ($account['bank_name'] ?? '');
$accountName = (string) ($account['account_name'] ?? '');
$fullDetails = trim($bankName . "\n" . $accountNumber . "\n" . $accountName);
$accountAssigned = $status === 'assigned' && $accountNumber !== '';
$assignedDisplayAccounts = array_values(array_filter($displayAccounts, static function (array $row): bool {
    return ($row['status'] ?? '') === 'assigned' && trim((string) ($row['dedicated_account_number'] ?? '')) !== '';
}));

render_header('Fund Wallet', 'user');
?>
<div class="space-y-6">
    <div class="stagger-1">
        <h1 class="text-2xl font-extrabold text-gem-text">Fund Wallet</h1>
        <p class="text-[14px] text-gem-muted mt-0.5">Use your funding account to add money to your wallet.</p>
    </div>

    <?php if ($message = flash('success')): ?>
        <div class="bg-green-50 border border-green-100 text-gem-green rounded-2xl px-5 py-4 text-[13px] font-semibold"><?= e($message); ?></div>
    <?php endif; ?>
    <?php if ($message = flash('error')): ?>
        <div class="bg-red-50 border border-red-100 text-gem-red rounded-2xl px-5 py-4 text-[13px] font-semibold"><?= e($message); ?></div>
    <?php endif; ?>

    <div class="grid grid-cols-1 xl:grid-cols-5 gap-4 stagger-2">
        <section class="wallet-card rounded-2xl p-5 text-white xl:col-span-2 shadow-panel">
            <div class="relative z-10">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-[13px] font-semibold text-blue-200">Main Wallet Balance</span>
                    <span class="bg-white/15 rounded-lg px-2.5 py-1.5 text-[12px] font-semibold">NGN</span>
                </div>
                <div class="text-[28px] font-extrabold tracking-tight font-mono"><?= e(money($walletBalance)); ?></div>
                <div class="mt-5 grid grid-cols-2 gap-2">
                    <a href="<?= e(base_url('user/dashboard.php')); ?>" class="flex items-center justify-center gap-2 bg-white/15 hover:bg-white/25 rounded-xl py-3 px-2 text-[12px] font-semibold">Dashboard</a>
                    <a href="<?= e(base_url('user/transactions.php')); ?>" class="flex items-center justify-center gap-2 bg-white/15 hover:bg-white/25 rounded-xl py-3 px-2 text-[12px] font-semibold">History</a>
                </div>
            </div>
        </section>

        <section class="xl:col-span-3 user-premium-card bg-white rounded-2xl shadow-card border border-gem-border p-5">
            <div class="flex items-start justify-between gap-4 mb-4">
                <div>
                    <h2 class="text-[16px] font-bold text-gem-text"><?= $multiProviderFunding ? 'Your Funding Accounts' : 'Your Funding Account'; ?></h2>
                    <p class="text-[13px] text-gem-muted mt-0.5">Transfer from any Nigerian bank to this account.</p>
                </div>
                <?php if ($assignedDisplayAccounts !== []): ?>
                    <span class="inline-flex items-center gap-1 bg-green-50 text-gem-green text-[11px] font-semibold px-2.5 py-1 rounded-full"><span class="w-1.5 h-1.5 rounded-full bg-gem-green"></span>Active</span>
                <?php else: ?>
                    <span class="inline-flex items-center gap-1 bg-amber-50 text-amber-600 text-[11px] font-semibold px-2.5 py-1 rounded-full"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Not ready</span>
                <?php endif; ?>
            </div>

            <?php if ($assignedDisplayAccounts !== []): ?>
                <div class="space-y-4">
                    <?php foreach ($assignedDisplayAccounts as $displayAccount): ?>
                        <?php
                        $displayBankName = (string) ($displayAccount['bank_name'] ?? '');
                        $displayAccountNumber = (string) ($displayAccount['dedicated_account_number'] ?? '');
                        $displayAccountName = (string) ($displayAccount['account_name'] ?? '');
                        $displayFullDetails = trim($displayBankName . "\n" . $displayAccountNumber . "\n" . $displayAccountName);
                        ?>
                        <div class="rounded-2xl bg-gem-gray border border-gem-border px-4 py-3">
                            <div class="text-[15px] font-extrabold text-gem-text"><?= e($displayBankName); ?></div>
                            <div class="mt-1 flex items-center gap-2">
                                <span class="text-[20px] font-mono font-extrabold tracking-tight text-gem-text"><?= e($displayAccountNumber); ?></span>
                                <button class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-gem-blue text-white hover:bg-gem-blueDk" type="button" aria-label="Copy account number" data-copy-value="<?= e($displayAccountNumber); ?>">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="11" height="11" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                                </button>
                            </div>
                            <div class="mt-0.5 text-[12px] text-gem-muted"><?= e($displayAccountName); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="text-[12px] text-gem-muted mt-4">Transfers to your dedicated virtual account credit your wallet automatically once confirmed.</p>
            <?php else: ?>
                <div class="user-empty-state rounded-2xl bg-gem-gray border border-gem-border p-4 text-[13px] text-gem-muted">
                    <?= $status === 'failed' ? 'We could not generate your funding account. Please check your details and try again.' : 'Generate a funding account to receive bank transfer details.'; ?>
                </div>
                <form method="post" class="mt-4 space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                    <input type="hidden" name="action" value="generate_funding_account">
                    <?php if ($activeFundingProvider === 'zenithpay'): ?>
                        <div>
                            <label class="block text-[12px] font-bold text-gem-text mb-1" for="funding-bvn">11-Digit BVN (Required by ZenithPay)</label>
                            <input class="w-full rounded-xl border border-gem-border bg-white px-3 py-2 text-[13px] font-mono" id="funding-bvn" name="bvn" type="text" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" placeholder="Enter your 11-digit BVN" required>
                            <p class="text-[11px] text-gem-muted mt-1">Used only to verify and assign your virtual account. Not stored on GemData.</p>
                        </div>
                    <?php endif; ?>
                    <button class="inline-flex items-center gap-2 bg-gem-blue hover:bg-gem-blueDk text-white text-[13px] font-bold px-4 py-2.5 rounded-xl shadow-panel" type="submit">
                        Generate Funding Account
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <section class="stagger-3">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-[16px] font-bold text-gem-text">Funding History</h2>
        </div>
        <div class="user-premium-card bg-white rounded-2xl shadow-card border border-gem-border overflow-hidden">
            <div class="user-table-head hidden sm:grid grid-cols-5 gap-4 px-5 py-3 bg-gem-gray border-b border-gem-border text-[11px] font-bold text-gem-muted uppercase tracking-wider">
                <div class="col-span-2">Reference / Provider</div><div>Amount</div><div>Status</div><div>Date</div>
            </div>
            <div class="divide-y divide-gem-border">
                <?php if ($recentFunding === []): ?>
                    <div class="user-empty-state px-5 py-8 text-center text-[13px] text-gem-muted">No funding transfers yet.</div>
                <?php endif; ?>
                <?php foreach ($recentFunding as $row): ?>
                    <div class="user-list-row grid grid-cols-1 sm:grid-cols-5 gap-2 sm:gap-4 px-5 py-4 hover:bg-gem-gray/50 transition-colors">
                        <div class="col-span-2"><div class="text-[13px] font-semibold text-gem-text font-mono"><?= e((string) $row['reference']); ?></div><div class="text-[11px] text-gem-muted"><?= e(ucwords(str_replace('_', ' ', (string) $row['provider']))); ?></div></div>
                        <div class="sm:flex sm:items-center"><span class="text-[13px] font-bold text-gem-text font-mono"><?= e(money($row['amount'])); ?></span></div>
                        <div class="sm:flex sm:items-center"><span class="inline-flex items-center gap-1 bg-amber-50 text-amber-600 text-[11px] font-semibold px-2.5 py-1 rounded-full"><?= e(ucfirst((string) $row['status'])); ?></span></div>
                        <div class="sm:flex sm:items-center"><span class="text-[12px] text-gem-muted"><?= e(human_datetime((string) $row['created_at'])); ?></span></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>
<?php render_footer(); ?>
