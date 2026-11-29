<?php
/**
 * WhatsApp webhook (Meta Cloud API or Twilio): incoming customer messages are saved for admin
 * (Admin > New Features > WhatsApp) and the customer gets an automatic reply with the booking link.
 */
require_once __DIR__ . '/../core/bootstrap.php';

// Meta verification handshake
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['hub_mode'])) {
    $token = ikey('wa_verify_token');
    if ($token !== '' && ($_GET['hub_mode'] ?? '') === 'subscribe' && hash_equals($token, (string)($_GET['hub_verify_token'] ?? ''))) {
        header('Content-Type: text/plain');
        echo (string)($_GET['hub_challenge'] ?? '');
        exit;
    }
    http_response_code(403);
    exit('Forbidden');
}
if (!is_post()) {
    http_response_code(405);
    exit('POST only');
}
$raw = (string)file_get_contents('php://input');
$msgs = [];
// Meta signs every webhook with the app secret: when it is set, unsigned/forged requests are refused
$secret = ikey('wa_app_secret');
if ($secret !== '' && isset($_SERVER['HTTP_X_HUB_SIGNATURE_256']) === false && empty($_POST['From'])) {
    http_response_code(403);
    exit('Signature missing');
}
if ($secret !== '' && isset($_SERVER['HTTP_X_HUB_SIGNATURE_256']) && !hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), (string)$_SERVER['HTTP_X_HUB_SIGNATURE_256'])) {
    http_response_code(403);
    exit('Bad signature');
}
$j = json_decode($raw, true);
if (is_array($j) && isset($j['entry'])) {
    foreach ($j['entry'] as $en) {
        foreach ($en['changes'] ?? [] as $ch) {
            $val = $ch['value'] ?? [];
            $names = [];
            foreach ($val['contacts'] ?? [] as $c) {
                $names[$c['wa_id'] ?? ''] = $c['profile']['name'] ?? null;
            }
            foreach ($val['messages'] ?? [] as $m) {
                $text = $m['text']['body'] ?? ($m['button']['text'] ?? ($m['interactive']['button_reply']['title'] ?? '[' . ($m['type'] ?? 'message') . ']'));
                $msgs[] = ['phone' => (string)($m['from'] ?? ''), 'name' => $names[$m['from'] ?? ''] ?? null, 'body' => (string)$text];
            }
        }
    }
} elseif (!empty($_POST['From'])) {
    // Twilio
    $msgs[] = ['phone' => preg_replace('/^whatsapp:/', '', (string)$_POST['From']), 'name' => $_POST['ProfileName'] ?? null, 'body' => (string)($_POST['Body'] ?? '')];
}
foreach ($msgs as $m) {
    $phone = normalize_phone($m['phone']);
    if ($phone === '') {
        continue;
    }
    q("INSERT INTO nf_wa_log (direction, phone, name, body, status) VALUES ('in', ?, ?, ?, 'received')", [$phone, $m['name'] ? mb_substr((string)$m['name'], 0, 120) : null, mb_substr($m['body'], 0, 2000)]);
    if (!feature_on('whatsapp')) {
        continue;
    }
    notify_admins('WhatsApp: ' . ($m['name'] ?: $phone), mb_substr($m['body'], 0, 140), 'admin/nf-whatsapp.php');
    // one automatic reply per number per 6 hours
    if (whatsapp_available() && !q_val("SELECT id FROM nf_wa_log WHERE direction = 'out' AND phone = ? AND body LIKE 'BulaoJi: Shukriya%' AND created_at > NOW() - INTERVAL 6 HOUR", [$phone])) {
        $known = q_val("SELECT id FROM users WHERE phone = ? AND role = 'customer'", [$phone]);
        wa_text($phone, 'BulaoJi: Shukriya! Aap ka message mil gaya, hamari team jald rabta karegi. Foran booking ke liye: ' . url($known ? 'customer/request.php' : 'register.php'));
    }
}
header('Content-Type: application/json');
echo '{"ok":true}';
