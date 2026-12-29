<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$pendingAdmin = auth()->pendingTwoFactorAdmin();
if (!$pendingAdmin) { redirect(base_url('admin/login.php')); }

// The pending-login session is intentionally created before enrollment. Read
// the current enrollment state from the database so a newly generated secret
// remains stable across the QR display and the form submission.
$currentAdmin = db()->first(
    'SELECT id, email, two_factor_enabled, two_factor_secret FROM admins WHERE id = :id AND is_active = 1 LIMIT 1',
    ['id' => (int) $pendingAdmin['id']]
);
if (!$currentAdmin) {
    auth()->clearPendingAdminTwoFactor();
    redirect(base_url('admin/login.php'));
}
$pendingAdmin = array_merge($pendingAdmin, $currentAdmin);
$error = null;
$isEnrollment = (int) ($pendingAdmin['two_factor_enabled'] ?? 0) !== 1;
$secret = trim((string) ($pendingAdmin['two_factor_secret'] ?? ''));
if ($secret === '') {
    $secret = base32_encode_secret(random_bytes(20));
    db()->execute('UPDATE admins SET two_factor_secret = :secret WHERE id = :id', ['secret' => $secret, 'id' => (int) $pendingAdmin['id']]);
}

// Temporary diagnostic: never log the raw TOTP secret or submitted code.
$twoFactorDiagnostic = [
    'admin_id' => (int) $pendingAdmin['id'],
    'request_method' => $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
    'secret_fingerprint_prefix' => substr(hash('sha256', $secret), 0, 16),
    'unix_time' => time(),
    'time_slice' => (int) floor(time() / 30),
    'enrollment' => $isEnrollment,
];
app_logger()->info('Temporary admin 2FA diagnostic', $twoFactorDiagnostic);
$twoFactorDiagnosticLog = (string) config('app.bootstrap_log_file', '');
if ($twoFactorDiagnosticLog !== '') {
    @file_put_contents(
        $twoFactorDiagnosticLog,
        '[GemData 2FA diagnostic][' . gmdate('c') . '] ' . json_encode($twoFactorDiagnostic, JSON_UNESCAPED_SLASHES) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}
if (is_post()) {
    verify_csrf();
    $submittedCode = (string) ($_POST['code'] ?? '');
    $normalizedSubmittedCode = preg_replace('/\D+/', '', $submittedCode) ?? '';
    $currentTimeSlice = (int) floor(time() / 30);
    $rfcCounterHigh = (int) floor($currentTimeSlice / 4294967296);
    $rfcCounterLow = $currentTimeSlice % 4294967296;
    $rfcHash = hash_hmac(
        'sha1',
        pack('N2', $rfcCounterHigh, $rfcCounterLow),
        base32_decode_secret($secret),
        true
    );
    $rfcOffset = ord(substr($rfcHash, -1)) & 0x0F;
    $rfcValue = (((ord($rfcHash[$rfcOffset]) & 0x7F) << 24)
        | ((ord($rfcHash[$rfcOffset + 1]) & 0xFF) << 16)
        | ((ord($rfcHash[$rfcOffset + 2]) & 0xFF) << 8)
        | (ord($rfcHash[$rfcOffset + 3]) & 0xFF)) % 1000000;
    $rfcCode = str_pad((string) $rfcValue, 6, '0', STR_PAD_LEFT);
    $matchedOffset = null;
    if (strlen($normalizedSubmittedCode) === 6) {
        for ($offset = -1; $offset <= 1; $offset++) {
            if (hash_equals(totp_code($secret, $currentTimeSlice + $offset), $normalizedSubmittedCode)) {
                $matchedOffset = $offset;
                break;
            }
        }
    }
    app_logger()->info('Temporary admin 2FA verification result', [
        'admin_id' => (int) $pendingAdmin['id'],
        'code_length' => strlen($normalizedSubmittedCode),
        'matched_offset' => $matchedOffset,
        'time_slice' => $currentTimeSlice,
        'rfc_implementation_match' => hash_equals(totp_code($secret, $currentTimeSlice), $rfcCode),
    ]);
    if ($twoFactorDiagnosticLog !== '') {
        @file_put_contents(
            $twoFactorDiagnosticLog,
            '[GemData 2FA verification result][' . gmdate('c') . '] ' . json_encode([
                'admin_id' => (int) $pendingAdmin['id'],
                'code_length' => strlen($normalizedSubmittedCode),
                'matched_offset' => $matchedOffset,
                'time_slice' => $currentTimeSlice,
                'rfc_implementation_match' => hash_equals(totp_code($secret, $currentTimeSlice), $rfcCode),
            ], JSON_UNESCAPED_SLASHES) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
    $verified = $matchedOffset !== null;
    $usedRecoveryCode = !$verified && !$isEnrollment && auth()->verifyAdminRecoveryCode((int) $pendingAdmin['id'], $submittedCode);
    if ($verified) {
        auth()->completeAdminTwoFactor((int) $pendingAdmin['id']);
        redirect(base_url($isEnrollment ? 'admin/recovery-codes.php' : 'admin/dashboard.php'));
    }
    if ($usedRecoveryCode) {
        $_SESSION['admin_2fa_attempts'] = 0;
        redirect(base_url('admin/verify-2fa.php'));
    }
    $attempts = (int) ($_SESSION['admin_2fa_attempts'] ?? 0) + 1;
    $_SESSION['admin_2fa_attempts'] = $attempts;
    if ($attempts >= 5) {
        auth()->clearPendingAdminTwoFactor('five_invalid_codes');
        flash('success', 'Too many invalid verification attempts. Sign in with your password and try again.');
        redirect(base_url('admin/login.php'));
    }
    $error = 'Invalid authentication or recovery code. ' . (5 - $attempts) . ' attempt(s) remaining.';
}
$provisioningUri = totp_provisioning_uri((string) $pendingAdmin['email'], $secret);
$controlledDiagnosticCode = null;
if (isset($_GET['diagnostic']) && $_GET['diagnostic'] === '1') {
    $controlledDiagnosticCode = totp_code($secret);
}
render_header('Admin Two-Factor Verification');
?>
<?php if ($isEnrollment): ?><script nonce="<?= e(csp_nonce()); ?>" src="<?= e(base_url('assets/js/vendor/qrcode-generator.js')); ?>"></script><?php endif; ?>
<div class="mx-auto max-w-xl rounded-2xl border border-white/10 bg-white/5 p-8">
    <h1 class="text-3xl font-black">Two-factor verification</h1>
    <?php if ($isEnrollment): ?>
        <p class="mt-3 text-slate-300">Set up your authenticator before continuing. Scan this QR code with Google Authenticator, Microsoft Authenticator, or another TOTP app.</p>
        <div id="admin-2fa-qr" class="mx-auto mt-6 grid place-items-center rounded-xl bg-white p-3" style="width: 256px; height: 256px;" data-qr-value="<?= e($provisioningUri); ?>" aria-label="Authenticator setup QR code"></div>
        <p class="mt-5 text-sm text-slate-300">If you cannot scan it, add a <strong>time-based</strong> account using this setup key:</p>
        <div class="mt-2 flex items-center gap-2 rounded-lg border border-white/10 bg-slate-900 p-3"><code class="min-w-0 flex-1 break-all text-sm text-cyan-300"><?= e($secret); ?></code><button class="secondary-action" type="button" data-copy-value="<?= e($secret); ?>">Copy</button></div>
    <?php else: ?>
        <p class="mt-3 text-slate-300">Enter the current 6-digit code from your authenticator app. You may also use one unused recovery code.</p>
    <?php endif; ?>
    <?php if (!empty($_SESSION['admin_2fa_reenrollment_required'])): ?><div class="notice notice-warning mt-6">A recovery code was used. You must enroll a new authenticator to continue.</div><?php endif; ?>
    <?php if ($controlledDiagnosticCode !== null): ?><div class="notice notice-warning mt-6">Temporary diagnostic — server code: <strong><?= e($controlledDiagnosticCode); ?></strong>. Compare it with the current Google Authenticator code now. Do not share this code.</div><?php endif; ?>
    <?php if ($error): ?><div class="notice notice-error mt-6"><?= e($error); ?></div><?php endif; ?>
    <form method="post" class="mt-6 grid gap-4" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
        <label class="grid gap-2"><span class="text-sm text-slate-300"><?= $isEnrollment ? 'Authentication code' : 'Authentication or recovery code'; ?></span><input class="rounded-lg border border-white/10 bg-slate-900 px-4 py-3 text-lg tracking-widest" name="code" inputmode="text" maxlength="16" autocomplete="one-time-code" required autofocus></label>
        <button class="rounded-lg bg-cyan-400 px-5 py-3 font-semibold text-slate-950" type="submit"><?= $isEnrollment ? 'Verify and save recovery codes' : 'Verify and continue'; ?></button>
    </form>
</div>
<?php if ($isEnrollment): ?><script nonce="<?= e(csp_nonce()); ?>">(function(){var t=document.getElementById('admin-2fa-qr');if(!t||typeof qrcode!=='function')return;var q=qrcode(0,'M');q.addData(t.dataset.qrValue);q.make();t.innerHTML=q.createSvgTag({scalable:true,margin:0,cellSize:6});var s=t.querySelector('svg');if(s){s.style.width='100%';s.style.height='100%';s.setAttribute('preserveAspectRatio','xMidYMid meet');}}());</script><?php endif; ?>
<?php render_footer(); ?>
