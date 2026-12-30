<?php

declare(strict_types=1);

function app_container(string $key = null)
{
    if (!isset($GLOBALS['__gemdata_container'])) {
        $GLOBALS['__gemdata_container'] = [];
    }
    if ($key === null) {
        return $GLOBALS['__gemdata_container'];
    }
    if (!array_key_exists($key, $GLOBALS['__gemdata_container'])) {
        throw new RuntimeException("Service {$key} is not registered.");
    }
    return $GLOBALS['__gemdata_container'][$key];
}

function register_service(string $key, $value): void
{
    $GLOBALS['__gemdata_container'][$key] = $value;
}

function app(string $key)
{
    return app_container($key);
}

function config(?string $path = null, $default = null)
{
    $config = app_container('config');
    if ($path === null) {
        return $config;
    }
    $segments = explode('.', $path);
    $value = $config;
    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

function config_meta(string $key, $default = null)
{
    $meta = app_container('config')['__meta'] ?? [];
    return array_key_exists($key, $meta) ? $meta[$key] : $default;
}

function base_url(string $path = ''): string
{
    $base = rtrim((string) config('app.base_url', ''), '/');
    $path = ltrim($path, '/');
    return $path === '' ? $base : $base . '/' . $path;
}

function app_origin(): string
{
    return rtrim((string) config('app.public_origin', ''), '/');
}

function absolute_url(string $path = ''): string
{
    return app_origin() . base_url($path);
}

function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }

    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function is_valid_https_url(string $url): bool
{
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }

    $parts = parse_url($url);
    return is_array($parts)
        && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
        && !empty($parts['host']);
}

function csp_nonce(): string
{
    if (empty($GLOBALS['__gemdata_csp_nonce'])) {
        $GLOBALS['__gemdata_csp_nonce'] = bin2hex(random_bytes(16));
    }
    return $GLOBALS['__gemdata_csp_nonce'];
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_get(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) $token)) {
        http_response_code(419);
        exit('Invalid CSRF token.');
    }
}

function public_api_error_message(Throwable $throwable): string
{
    $message = strtolower($throwable->getMessage());
    if (str_contains($message, 'rate limit')) {
        return 'Rate limit exceeded. Try again later.';
    }
    if (str_contains($message, 'credential') || str_contains($message, 'api account') || str_contains($message, 'whitelist') || str_contains($message, 'authentication')) {
        return 'API authentication failed.';
    }
    if (str_contains($message, 'insufficient')) {
        return 'Insufficient wallet balance.';
    }
    if (str_contains($message, 'disabled') || str_contains($message, 'unavailable') || str_contains($message, 'outside the allowed')) {
        return $throwable->getMessage();
    }
    return 'Request could not be processed right now.';
}

function base32_encode_secret(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0, $length = strlen($bytes); $i < $length; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $encoded = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $encoded .= $alphabet[bindec($chunk)];
    }
    return $encoded;
}

function base32_decode_secret(string $secret): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper(trim($secret));
    $secret = rtrim($secret, '=');
    if ($secret === '' || preg_match('/[^A-Z2-7]/', $secret)) {
        return '';
    }
    $bits = '';
    for ($i = 0, $length = strlen($secret); $i < $length; $i++) {
        $position = strpos($alphabet, $secret[$i]);
        if ($position !== false) {
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }
    }
    $decoded = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $decoded .= chr(bindec($byte));
        }
    }
    return $decoded;
}

function totp_code(string $secret, ?int $timeSlice = null): string
{
    $timeSlice ??= (int) floor(time() / 30);
    $key = base32_decode_secret($secret);
    if ($key === '') {
        return '';
    }
    // RFC 6238 uses an unsigned 64-bit big-endian moving counter.
    $counterHigh = (int) floor($timeSlice / 4294967296);
    $counterLow = $timeSlice % 4294967296;
    $counter = pack('N2', $counterHigh, $counterLow);
    $hash = hash_hmac('sha1', $counter, $key, true);
    $offset = ord(substr($hash, -1)) & 0x0F;
    $value = (((ord($hash[$offset]) & 0x7F) << 24) | ((ord($hash[$offset + 1]) & 0xFF) << 16) | ((ord($hash[$offset + 2]) & 0xFF) << 8) | (ord($hash[$offset + 3]) & 0xFF)) % 1000000;
    return str_pad((string) $value, 6, '0', STR_PAD_LEFT);
}

function verify_totp_code(string $secret, string $code, int $window = 1): bool
{
    $code = preg_replace('/\D+/', '', $code) ?? '';
    if (strlen($code) !== 6 || trim($secret) === '') {
        return false;
    }
    $current = (int) floor(time() / 30);
    for ($offset = -$window; $offset <= $window; $offset++) {
        if (hash_equals(totp_code($secret, $current + $offset), $code)) {
            return true;
        }
    }
    return false;
}

function old(string $key, string $default = ''): string
{
    return e($_POST[$key] ?? $default);
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

function money($amount): string
{
    return 'NGN ' . number_format((float) $amount, 2);
}

function human_datetime(?string $value): string
{
    if (!$value) {
        return '-';
    }

    try {
        $timezone = new DateTimeZone((string) config('app.timezone', 'Africa/Lagos'));
        $date = (new DateTimeImmutable($value, $timezone))->setTimezone($timezone);
        $now = new DateTimeImmutable('now', $timezone);
        $diffSeconds = $now->getTimestamp() - $date->getTimestamp();

        if ($diffSeconds >= 0 && $diffSeconds < 60) {
            return 'Just now';
        }

        if ($diffSeconds >= 60 && $diffSeconds < 3600) {
            $minutes = (int) floor($diffSeconds / 60);
            return $minutes . ' min' . ($minutes === 1 ? '' : 's') . ' ago';
        }

        if ($date->format('Y-m-d') === $now->format('Y-m-d')) {
            return 'Today, ' . $date->format('g:i A');
        }

        $yesterday = $now->sub(new DateInterval('P1D'));
        if ($date->format('Y-m-d') === $yesterday->format('Y-m-d')) {
            return 'Yesterday, ' . $date->format('g:i A');
        }

        return $date->format('M j, Y g:i A');
    } catch (Throwable $throwable) {
        return (string) $value;
    }
}

function totp_provisioning_uri(string $accountName, string $secret): string
{
    $issuer = trim((string) config('app.name', 'GemData')) ?: 'GemData';
    $label = $issuer . ':' . trim($accountName);
    return 'otpauth://totp/' . rawurlencode($label) . '?' . http_build_query([
        'secret' => $secret,
        'issuer' => $issuer,
        'algorithm' => 'SHA1',
        'digits' => 6,
        'period' => 30,
    ], '', '&', PHP_QUERY_RFC3986);
}

function local_datetime(?string $value, string $format = 'M j, Y g:i A'): string
{
    if (!$value) {
        return '-';
    }

    try {
        $timezone = new DateTimeZone((string) config('app.timezone', 'Africa/Lagos'));
        return (new DateTimeImmutable($value, $timezone))->setTimezone($timezone)->format($format);
    } catch (Throwable) {
        return (string) $value;
    }
}

function transaction_display_timestamp(array $transaction): string
{
    $processedAt = trim((string) ($transaction['processed_at'] ?? ''));
    if ($processedAt !== '' && $processedAt !== '0000-00-00 00:00:00') {
        return $processedAt;
    }

    return trim((string) ($transaction['created_at'] ?? ''));
}

function transaction_display_datetime(array $transaction, string $format = 'M j, Y g:i A'): string
{
    return local_datetime(transaction_display_timestamp($transaction), $format);
}

function transaction_receipt_context(array $transaction): array
{
    $payload = json_decode_array((string) ($transaction['payload_json'] ?? '{}'));
    $networkCode = (string) ($payload['network'] ?? $payload['provider'] ?? '');
    $planCode = (string) ($payload['local_plan_code'] ?? $payload['package'] ?? $payload['exam_type'] ?? $payload['plan'] ?? '');
    $mapping = null;

    if ((int) ($transaction['provider_account_id'] ?? 0) > 0 && $planCode !== '') {
        $mapping = app(\GemData\Classes\ProviderPlanService::class)->resolveForProvider(
            (int) $transaction['provider_account_id'],
            (int) $transaction['service_id'],
            $networkCode,
            $planCode
        );
    }

    $planName = trim((string) ($payload['local_plan_name'] ?? ''));
    if ($planName === '' && is_array($mapping)) {
        $planName = trim((string) ($mapping['local_plan_name'] ?? ''));
    }
    if ($planName === '') {
        $planName = trim($planCode);
    }

    $validityLabel = trim((string) ($payload['validity_label'] ?? ''));
    if ($validityLabel === '' && is_array($mapping)) {
        $validityLabel = trim((string) ($mapping['validity_label'] ?? ''));
    }

    return [
        'plan_name' => $planName !== '' ? $planName : 'N/A',
        'validity_label' => $validityLabel,
        'recipient' => (string) (($transaction['recipient'] ?? '') ?: ($transaction['customer_name'] ?? 'N/A')),
        'status' => strtolower((string) ($transaction['status'] ?? 'pending')),
        'display_time' => transaction_display_datetime($transaction, 'M j, Y g:i A'),
    ];
}

function render_receipt_svg(array $transaction, array $receipt, array $attributes = [], bool $forPdf = false): string
{
    $xml = static fn(string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $reference = strtoupper(trim((string) ($transaction['reference'] ?? '')));
    $status = strtolower((string) ($receipt['status'] ?? $transaction['status'] ?? 'pending'));
    $amount = $xml(money((float) ($transaction['amount'] ?? 0)));
    $statusLabel = $xml(ucfirst($status));
    $referenceXml = $xml($reference);
    $date = $xml((string) ($receipt['display_time'] ?? ''));
    $service = $xml((string) ($transaction['service_name'] ?? 'Service'));
    $recipient = $xml((string) ($receipt['recipient'] ?? 'N/A'));

    $extraAttrs = '';
    foreach ($attributes as $attrName => $attrValue) {
        $extraAttrs .= ' ' . $xml((string) $attrName) . '="' . $xml((string) $attrValue) . '"';
    }

    if ($forPdf) {
        // Dompdf's php-svg-lib falls back to black on fill="url(#...)" gradients/patterns.
        // Render solid white body, subtle rotated watermark text, and stepped brand gradient rects.
        $gradientRects = '';
        $steps = 24;
        $sliceWidth = 380 / $steps;
        for ($i = 0; $i < $steps; $i++) {
            $ratio = $i / ($steps - 1);
            $r = (int) round(59 + (90 - 59) * $ratio);
            $g = (int) round(0 + (45 - 0) * $ratio);
            $x = 20 + ($i * $sliceWidth);
            $w = $sliceWidth + 0.8;
            $fill = sprintf('#%02X%02XFF', $r, $g);
            $gradientRects .= '<rect x="' . number_format($x, 2, '.', '') . '" y="20" width="' . number_format($w, 2, '.', '') . '" height="84" fill="' . $fill . '"/>';
        }
        $watermarks = '';
        for ($wy = 150; $wy <= 590; $wy += 88) {
            for ($wx = 40; $wx <= 340; $wx += 140) {
                $watermarks .= '<text x="' . $wx . '" y="' . $wy . '" fill="#EEF0FF" font-size="14" font-weight="700" transform="rotate(-25 ' . $wx . ' ' . $wy . ')">GemData</text>';
            }
        }
        $defs = '<defs><clipPath id="receiptClip"><rect x="20" y="20" width="380" height="600" rx="20"/></clipPath></defs>';
        $bgAndHeader = '<rect x="20" y="100" width="380" height="520" fill="#FFFFFF"/>' . $watermarks . $gradientRects . '<rect x="20" y="100" width="380" height="4" fill="#00B87C"/>';
    } else {
        $defs = <<<'DEFS'
    <defs>
        <linearGradient id="receiptBrandGrad" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#3B00FF"/><stop offset="100%" stop-color="#5A2DFF"/></linearGradient>
        <pattern id="receiptWatermark" width="120" height="60" patternUnits="userSpaceOnUse" patternTransform="rotate(-25)"><text x="0" y="30" fill="#3B00FF" fill-opacity="0.03" font-size="14" font-weight="700">GemData</text></pattern>
        <clipPath id="receiptClip"><rect x="20" y="20" width="380" height="600" rx="20"/></clipPath>
    </defs>
DEFS;
        $bgAndHeader = '<rect x="20" y="100" width="380" height="520" fill="url(#receiptWatermark)"/><rect x="20" y="20" width="380" height="84" fill="url(#receiptBrandGrad)"/><rect x="20" y="100" width="380" height="4" fill="#00B87C"/>';
    }

    return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 420 640" width="420" height="640"{$extraAttrs}>
{$defs}
    <rect width="420" height="640" fill="#F3F4F6"/><rect x="20" y="20" width="380" height="600" rx="20" fill="#fff"/>
    <g clip-path="url(#receiptClip)">
        {$bgAndHeader}
        <g transform="translate(44 42)"><polygon points="16,0 32,12 16,34 0,12" fill="#fff" fill-opacity=".95"/><polygon points="16,0 24,12 16,34 8,12" fill="#C7D2FE"/><line x1="0" y1="12" x2="32" y2="12" stroke="#3B00FF" stroke-opacity=".25"/></g>
        <text x="88" y="61" fill="#fff" font-size="22" font-weight="800">GemData</text><text x="88" y="77" fill="#E0E7FF" font-size="10" font-weight="600" letter-spacing="1.5">TRUST IN DATA</text><text x="376" y="65" fill="#fff" fill-opacity=".85" font-size="12" text-anchor="end">Transaction Receipt</text>
        <circle cx="210" cy="154" r="28" fill="#E6F8F2"/><circle cx="210" cy="154" r="21" fill="#00B87C"/><path d="M201 154.5 L207 160.5 L219 147.5" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>
        <text x="210" y="216" fill="#111827" font-size="34" font-weight="800" text-anchor="middle">{$amount}</text>
        <rect x="148" y="230" width="124" height="26" rx="13" fill="#E6F8F2"/><text x="210" y="247" fill="#008A5C" font-size="12" font-weight="700" text-anchor="middle">{$statusLabel}</text>
        <line x1="44" y1="286" x2="376" y2="286" stroke="#E5E7EB" stroke-width="1.5" stroke-dasharray="6,6"/><circle cx="20" cy="286" r="10" fill="#F3F4F6"/><circle cx="400" cy="286" r="10" fill="#F3F4F6"/>
        <text x="44" y="320" fill="#111827" font-size="13" font-weight="700">Transaction Details</text>
        <text x="44" y="356" fill="#6B7280" font-size="13">Reference</text><text x="376" y="356" fill="#111827" font-size="13" font-weight="600" text-anchor="end">{$referenceXml}</text>
        <text x="44" y="394" fill="#6B7280" font-size="13">Date &amp; Time</text><text x="376" y="394" fill="#111827" font-size="13" font-weight="600" text-anchor="end">{$date}</text>
        <text x="44" y="432" fill="#6B7280" font-size="13">Service</text><text x="376" y="432" fill="#111827" font-size="13" font-weight="600" text-anchor="end">{$service}</text>
        <text x="44" y="470" fill="#6B7280" font-size="13">Recipient</text><text x="376" y="470" fill="#111827" font-size="13" font-weight="600" text-anchor="end">{$recipient}</text>
        <line x1="44" y1="494" x2="376" y2="494" stroke="#F3F4F6"/><text x="44" y="520" fill="#6B7280" font-size="13">Amount Paid</text><text x="376" y="520" fill="#3B00FF" font-size="15" font-weight="700" text-anchor="end">{$amount}</text>
        <rect x="20" y="546" width="380" height="74" fill="#F9FAFB"/><line x1="20" y1="546" x2="400" y2="546" stroke="#E5E7EB"/><text x="210" y="578" fill="#374151" font-size="13" font-weight="600" text-anchor="middle">Thank you for using GemData.</text><text x="210" y="598" fill="#9CA3AF" font-size="11" text-anchor="middle">Secure digital transaction receipt</text>
    </g>
</svg>
SVG;
}

function client_ip(): string
{
    $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    $trustedProxies = array_map('trim', (array) config('app.trusted_proxies', []));
    $allowForwarded = $trustedProxies !== [] && in_array($remoteAddr, $trustedProxies, true);

    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        if (!$allowForwarded && in_array($key, ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'], true)) {
            continue;
        }
        $value = trim((string) ($_SERVER[$key] ?? ''));
        if ($value === '') {
            continue;
        }
        if ($key === 'HTTP_X_FORWARDED_FOR') {
            $parts = array_map('trim', explode(',', $value));
            return $parts[0] ?? '127.0.0.1';
        }
        return $value;
    }

    return '127.0.0.1';
}

function fresh_idempotency_key(string $prefix = 'req'): string
{
    return $prefix . ':' . bin2hex(random_bytes(16));
}

function current_user_agent(): string
{
    return substr(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown')), 0, 255);
}

function json_decode_array(?string $json): array
{
    if (!$json) {
        return [];
    }
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : [];
}

function current_path_with_base(): string
{
    return (string) ($_SERVER['REQUEST_URI'] ?? base_url());
}

function app_logger(): \GemData\Classes\AppLogger
{
    return app(\GemData\Classes\AppLogger::class);
}

function query_except(array $keysToRemove = []): array
{
    $query = $_GET;
    foreach ($keysToRemove as $key) {
        unset($query[$key]);
    }

    return array_filter($query, static fn($value): bool => $value !== '' && $value !== null);
}

function pagination_meta(int $total, int $page, int $perPage): array
{
    $perPage = max(1, $perPage);
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));

    return [
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'total_pages' => $totalPages,
        'offset' => ($page - 1) * $perPage,
        'has_prev' => $page > 1,
        'has_next' => $page < $totalPages,
    ];
}

function render_pagination(array $meta, string $path, array $query = []): void
{
    if (($meta['total_pages'] ?? 1) <= 1) {
        return;
    }

    $current = (int) ($meta['page'] ?? 1);
    $totalPages = (int) ($meta['total_pages'] ?? 1);
    $start = max(1, $current - 2);
    $end = min($totalPages, $current + 2);
    ?>
    <nav class="pagination-shell" aria-label="Pagination">
        <?php
        $prevQuery = array_merge($query, ['page' => max(1, $current - 1)]);
        $nextQuery = array_merge($query, ['page' => min($totalPages, $current + 1)]);
        ?>
        <a class="pagination-link<?= !empty($meta['has_prev']) ? '' : ' is-disabled'; ?>" href="<?= !empty($meta['has_prev']) ? e(base_url($path . '?' . http_build_query($prevQuery))) : '#'; ?>">Previous</a>
        <div class="pagination-pages">
            <?php for ($page = $start; $page <= $end; $page++): ?>
                <a class="pagination-link<?= $page === $current ? ' is-active' : ''; ?>" href="<?= e(base_url($path . '?' . http_build_query(array_merge($query, ['page' => $page])))); ?>"><?= $page; ?></a>
            <?php endfor; ?>
        </div>
        <a class="pagination-link<?= !empty($meta['has_next']) ? '' : ' is-disabled'; ?>" href="<?= !empty($meta['has_next']) ? e(base_url($path . '?' . http_build_query($nextQuery))) : '#'; ?>">Next</a>
    </nav>
    <?php
}
