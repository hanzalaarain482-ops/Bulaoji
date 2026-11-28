<?php
/** Login throttling + password helpers. */

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 64);
}

function login_blocked(string $identifier): bool
{
    q('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
    $byIp = (int)q_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > NOW() - INTERVAL 15 MINUTE', [client_ip()]);
    $byId = (int)q_val('SELECT COUNT(*) FROM login_attempts WHERE identifier = ? AND created_at > NOW() - INTERVAL 15 MINUTE', [$identifier]);
    return $byIp >= 20 || $byId >= 8;
}

function login_failed(string $identifier): void
{
    q('INSERT INTO login_attempts (ip, identifier) VALUES (?, ?)', [client_ip(), $identifier]);
}

function login_cleared(string $identifier): void
{
    q('DELETE FROM login_attempts WHERE identifier = ?', [$identifier]);
}

/**
 * Checks a password. Old v1 accounts stored plain text passwords: if one matches, it is
 * converted to a secure hash immediately ($table/$id given).
 */
function check_password(string $given, string $stored, string $table, int $id): bool
{
    if (password_get_info($stored)['algo'] !== null && password_get_info($stored)['algo'] !== 0) {
        if (!password_verify($given, $stored)) {
            return false;
        }
        if (password_needs_rehash($stored, PASSWORD_DEFAULT)) {
            q("UPDATE `$table` SET password = ? WHERE id = ?", [password_hash($given, PASSWORD_DEFAULT), $id]);
        }
        return true;
    }
    if ($stored !== '' && hash_equals($stored, $given)) {
        q("UPDATE `$table` SET password = ? WHERE id = ?", [password_hash($given, PASSWORD_DEFAULT), $id]);
        return true;
    }
    return false;
}

function password_problem(string $pw): ?string
{
    if (strlen($pw) < 6) {
        return 'Password kam se kam 6 characters ka ho.';
    }
    if (strlen($pw) > 72) {
        return 'Password 72 characters se chhota rakhein.';
    }
    return null;
}

/** Simple spam guard for public forms: hidden honeypot field + one submission per 30 seconds. */
function spam_field(): string
{
    return '<div class="hidden" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
}

function spam_blocked(): ?string
{
    if (!empty($_POST['website'])) {
        return 'Request block ho gayi.';
    }
    $last = (int)($_SESSION['last_public_form'] ?? 0);
    if (time() - $last < 30) {
        return 'Thora intezar karein, phir dobara bhejein.';
    }
    $_SESSION['last_public_form'] = time();
    return null;
}
