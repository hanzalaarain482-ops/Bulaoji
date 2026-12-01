<?php
/**
 * Notifications (in-app + Firebase push) and email.
 */

function fee_hour_reached(): bool
{
    return (int)date('G') >= (int)setting('fee_check_hour', 9);
}

/** $userType: customer | technician | admin */
function notify(string $userType, int $userId, string $title, string $message, ?string $link = null, string $kind = 'general'): void
{
    try {
        q('INSERT INTO notifications (user_type, user_id, title, message, link, type) VALUES (?, ?, ?, ?, ?, ?)', [
            $userType, $userId, mb_substr($title, 0, 190), $message, $link, $kind,
        ]);
        push_send($userType, $userId, $title, $message, $link ? url($link) : url(home_for($userType)), $kind);
        nf_notify_hook($userType, $userId, $title, $message, $link, $kind);
    } catch (Throwable $e) {
        error_log('BulaoJi notify failed: ' . $e->getMessage());
    }
}

function notify_admins(string $title, string $message, ?string $link = null): void
{
    foreach (q("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        notify('admin', (int)$id, $title, $message, $link, 'admin');
    }
}

// ------------------------------------------------------------------ Firebase Cloud Messaging (HTTP v1)
function fcm_service_account(): ?array
{
    $json = ikey('fcm_service_account_json');
    if ($json === '' && is_file((string)config('fcm_service_account'))) {
        $json = (string)file_get_contents((string)config('fcm_service_account'));
    }
    $sa = json_decode($json, true);
    return is_array($sa) && !empty($sa['private_key']) && !empty($sa['client_email']) ? $sa : null;
}

function fcm_enabled(): bool
{
    return ikey('fcm_api_key') !== '' && ikey('fcm_project_id') !== '' && fcm_service_account() !== null;
}

function b64url(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function fcm_access_token(): ?string
{
    $cacheFile = BJ_ROOT . '/storage/fcm-token.json';
    if (is_file($cacheFile)) {
        $cached = json_decode((string)file_get_contents($cacheFile), true);
        if (is_array($cached) && ($cached['expires'] ?? 0) > time() + 60) {
            return $cached['token'];
        }
    }
    $sa = fcm_service_account();
    if (!$sa) {
        return null;
    }
    $now = time();
    $header = b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = b64url(json_encode([
        'iss' => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now,
        'exp' => $now + 3600,
    ]));
    $signature = '';
    if (!openssl_sign($header . '.' . $claims, $signature, $sa['private_key'], 'sha256WithRSAEncryption')) {
        return null;
    }
    $jwt = $header . '.' . $claims . '.' . b64url($signature);
    $res = http_post('https://oauth2.googleapis.com/token', http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion' => $jwt,
    ]), ['Content-Type: application/x-www-form-urlencoded']);
    $data = json_decode((string)$res, true);
    if (empty($data['access_token'])) {
        error_log('BulaoJi FCM token error: ' . $res);
        return null;
    }
    @file_put_contents($cacheFile, json_encode(['token' => $data['access_token'], 'expires' => $now + (int)$data['expires_in']]));
    return $data['access_token'];
}

function push_send(string $userType, int $userId, string $title, string $body, string $link, string $kind = 'general'): void
{
    if (!fcm_enabled()) {
        return;
    }
    $tokens = q('SELECT id, token FROM push_tokens WHERE user_type = ? AND user_id = ? ORDER BY id DESC LIMIT 5', [$userType, $userId])->fetchAll();
    if (!$tokens) {
        return;
    }
    $access = fcm_access_token();
    if (!$access) {
        return;
    }
    $endpoint = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode(ikey('fcm_project_id')) . '/messages:send';
    foreach ($tokens as $t) {
        $payload = json_encode(['message' => [
            'token' => $t['token'],
            'data' => ['title' => $title, 'body' => $body, 'link' => $link, 'kind' => $kind],
            'android' => ['priority' => $kind === 'call' || $kind === 'request' ? 'high' : 'normal', 'ttl' => $kind === 'call' ? '30s' : '3600s'],
            'webpush' => [
                'headers' => ['Urgency' => $kind === 'call' ? 'high' : 'normal', 'TTL' => $kind === 'call' ? '30' : '3600'],
                'notification' => ['title' => $title, 'body' => $body, 'icon' => url('assets/img/icon-192.png'), 'tag' => $kind, 'requireInteraction' => $kind === 'call'],
                'fcm_options' => ['link' => $link],
            ],
        ]]);
        $res = http_post($endpoint, $payload, ['Content-Type: application/json', 'Authorization: Bearer ' . $access], $code);
        if ($code === 404 || $code === 400 && strpos((string)$res, 'UNREGISTERED') !== false) {
            q('DELETE FROM push_tokens WHERE id = ?', [$t['id']]);
        }
    }
}

function http_post(string $url, string $body, array $headers = [], &$status = null): string
{
    $status = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        $res = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return is_string($res) ? $res : '';
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 6, 'ignore_errors' => true]]);
    $res = @file_get_contents($url, false, $ctx);
    return is_string($res) ? $res : '';
}

// ------------------------------------------------------------------ Email (SMTP or mail())
function send_mail(string $to, string $subject, string $html): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $fromEmail = (string)config('mail_from');
    $fromName = (string)config('mail_from_name', 'BulaoJi');
    $body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #eee;border-radius:12px;overflow:hidden">'
        . '<div style="background:#1e1b4b;color:#facc15;padding:18px 24px;font-size:22px;font-weight:bold">BulaoJi</div>'
        . '<div style="padding:24px;color:#1f2937;font-size:15px;line-height:1.6">' . $html . '</div>'
        . '<div style="padding:12px 24px;background:#f8fafc;color:#64748b;font-size:12px">' . e(setting('site_name', 'BulaoJi')) . ' &middot; ' . e(setting('contact_phone')) . '</div></div>';
    try {
        if ((string)config('smtp_host') === '') {
            $headers = "MIME-Version: 1.0\r\nContent-type: text/html; charset=UTF-8\r\nFrom: " . mb_encode_mimeheader($fromName) . " <$fromEmail>\r\n";
            return @mail($to, mb_encode_mimeheader($subject), $body, $headers);
        }
        return smtp_send($to, $subject, $body, $fromEmail, $fromName);
    } catch (Throwable $e) {
        error_log('BulaoJi mail failed: ' . $e->getMessage());
        return false;
    }
}

function smtp_send(string $to, string $subject, string $html, string $fromEmail, string $fromName): bool
{
    $host = (string)config('smtp_host');
    $port = (int)config('smtp_port', 587);
    $enc = (string)config('smtp_encryption', 'tls');
    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 10);
    if (!$fp) {
        throw new RuntimeException("SMTP connect failed: $errstr");
    }
    stream_set_timeout($fp, 10);
    $read = static function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $cmd = static function (string $c, array $okCodes) use ($fp, $read): string {
        fwrite($fp, $c . "\r\n");
        $r = $read();
        if (!in_array((int)substr($r, 0, 3), $okCodes, true)) {
            throw new RuntimeException('SMTP error after ' . explode(' ', $c)[0] . ': ' . trim($r));
        }
        return $r;
    };
    $read();
    $ehloHost = parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost';
    $cmd('EHLO ' . $ehloHost, [250]);
    if ($enc === 'tls') {
        $cmd('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('STARTTLS failed');
        }
        $cmd('EHLO ' . $ehloHost, [250]);
    }
    if ((string)config('smtp_user') !== '') {
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode((string)config('smtp_user')), [334]);
        $cmd(base64_encode((string)config('smtp_pass')), [235]);
    }
    $cmd('MAIL FROM:<' . $fromEmail . '>', [250]);
    $cmd('RCPT TO:<' . $to . '>', [250, 251]);
    $cmd('DATA', [354]);
    $headers = 'From: ' . mb_encode_mimeheader($fromName) . " <$fromEmail>\r\n"
        . "To: <$to>\r\n"
        . 'Subject: ' . mb_encode_mimeheader($subject) . "\r\n"
        . 'Date: ' . date('r') . "\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n";
    $cmd($headers . "\r\n" . chunk_split(base64_encode($html)) . "\r\n.", [250]);
    $cmd('QUIT', [221]);
    fclose($fp);
    return true;
}
