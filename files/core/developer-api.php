<?php
/**
 * Developer API + MCP server.
 *
 * How it works:
 *  1. A developer opens /developer/ and requests access (name, email, password, what they will build).
 *  2. The super admin opens Admin > API directory and approves (or rejects) the request.
 *  3. Only after approval can the developer create an API key in /developer/. The key is shown once;
 *     the database keeps only a SHA-256 hash of it.
 *  4. Apps and AI assistants call the MCP server at /mcp/ with  Authorization: Bearer <key>.
 *
 * Admin > API directory also has the master on/off switch (setting `dev_api_on`) and an on/off switch
 * per tool (setting `dev_tool_off_<tool>`). All tools are read-only and never return phone numbers,
 * CNIC, passwords, addresses or live locations.
 *
 * Tables are created on first use (setting `dev_schema`), so this module does not touch BJ_SCHEMA_VERSION.
 */

const DEV_SCHEMA = 1;
const DEV_KEY_PREFIX = 'bj_';
const DEV_MAX_KEYS = 3;
const DEV_RATE_PER_MIN = 60;

function dev_migrate(): void
{
    static $done = false;
    if ($done || (int)setting('dev_schema', '0') >= DEV_SCHEMA) {
        $done = true;
        return;
    }
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    db()->exec("CREATE TABLE IF NOT EXISTS dev_accounts (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150) NOT NULL,
        email VARCHAR(190) NOT NULL,
        company VARCHAR(150) NULL,
        purpose TEXT NULL,
        password VARCHAR(255) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        admin_note VARCHAR(255) NULL,
        decided_by INT UNSIGNED NULL,
        decided_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_dev_email (email),
        KEY idx_dev_status (status)
    ) $engine");
    db()->exec("CREATE TABLE IF NOT EXISTS dev_api_keys (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        dev_id INT UNSIGNED NOT NULL,
        label VARCHAR(80) NOT NULL,
        key_prefix VARCHAR(16) NOT NULL,
        key_hash CHAR(64) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        last_used_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_dev_key_hash (key_hash),
        KEY idx_dev_keys_dev (dev_id, status)
    ) $engine");
    db()->exec("CREATE TABLE IF NOT EXISTS dev_api_log (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        key_id INT UNSIGNED NOT NULL,
        tool VARCHAR(60) NOT NULL,
        ok TINYINT(1) NOT NULL DEFAULT 1,
        ip VARCHAR(64) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_dev_log_key (key_id, created_at),
        KEY idx_dev_log_created (created_at)
    ) $engine");
    set_setting('dev_schema', (string)DEV_SCHEMA);
    $done = true;
}

// ====================================================================== switches + roles
function dev_api_on(): bool
{
    return setting('dev_api_on', '0') === '1';
}

function dev_tool_on(string $tool): bool
{
    return setting('dev_tool_off_' . $tool, '0') !== '1';
}

/**
 * Super admins = active admins without a city when city franchises are installed (users.city_id),
 * otherwise the first admin (the same rule the dashboard uses for testing/live mode).
 */
function dev_super_admin_ids(): array
{
    static $ids = null;
    if ($ids === null) {
        $ids = bj_has_column('users', 'city_id')
            ? array_map('intval', q("SELECT id FROM users WHERE role = 'admin' AND status = 'active' AND (city_id IS NULL OR city_id = 0)")->fetchAll(PDO::FETCH_COLUMN))
            : [(int)q_val("SELECT MIN(id) FROM users WHERE role = 'admin' AND status = 'active'")];
    }
    return $ids;
}

function dev_is_super_admin(?array $me = null): bool
{
    $me = $me ?? auth();
    return $me && $me['type'] === 'admin' && in_array((int)$me['id'], dev_super_admin_ids(), true);
}

function dev_notify_super_admins(string $title, string $message): void
{
    foreach (dev_super_admin_ids() as $id) {
        if ($id > 0) {
            notify('admin', $id, $title, $message, 'admin/api-directory.php', 'admin');
        }
    }
}

// ====================================================================== developer session
function dev_current(): ?array
{
    if (empty($_SESSION['dev_id'])) {
        return null;
    }
    dev_migrate();
    $d = q_one('SELECT * FROM dev_accounts WHERE id = ?', [(int)$_SESSION['dev_id']]);
    if (!$d || $d['status'] === 'blocked') {
        unset($_SESSION['dev_id']);
        return null;
    }
    return $d;
}

function dev_login(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['dev_id'] = $id;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// ====================================================================== keys
/** Creates a key for an approved developer. Returns the full key (shown once) or null. */
function dev_key_create(int $devId, string $label): ?string
{
    $d = q_one("SELECT status FROM dev_accounts WHERE id = ?", [$devId]);
    if (!$d || $d['status'] !== 'approved') {
        return null;
    }
    if ((int)q_val("SELECT COUNT(*) FROM dev_api_keys WHERE dev_id = ? AND status = 'active'", [$devId]) >= DEV_MAX_KEYS) {
        return null;
    }
    $key = DEV_KEY_PREFIX . bin2hex(random_bytes(24));
    q('INSERT INTO dev_api_keys (dev_id, label, key_prefix, key_hash) VALUES (?, ?, ?, ?)', [
        $devId, mb_substr($label !== '' ? $label : 'My key', 0, 80), substr($key, 0, 11), hash('sha256', $key),
    ]);
    return $key;
}

/** Finds the active key + its approved developer, or null. */
function dev_key_lookup(string $key): ?array
{
    if (strpos($key, DEV_KEY_PREFIX) !== 0 || strlen($key) > 100) {
        return null;
    }
    return q_one("SELECT k.*, d.name AS dev_name, d.status AS dev_status FROM dev_api_keys k JOIN dev_accounts d ON d.id = k.dev_id
        WHERE k.key_hash = ? AND k.status = 'active' AND d.status = 'approved'", [hash('sha256', $key)]);
}

function dev_bearer_token(): string
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $h = (string)$v;
            }
        }
    }
    if (preg_match('/^Bearer\s+(\S+)$/i', trim((string)$h), $m)) {
        return $m[1];
    }
    // Some shared hosts drop the Authorization header: X-API-Key works too.
    return trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
}

function dev_rate_limited(int $keyId): bool
{
    return (int)q_val('SELECT COUNT(*) FROM dev_api_log WHERE key_id = ? AND created_at > NOW() - INTERVAL 1 MINUTE', [$keyId]) >= DEV_RATE_PER_MIN;
}

function dev_log(int $keyId, string $tool, bool $ok): void
{
    q('INSERT INTO dev_api_log (key_id, tool, ok, ip) VALUES (?, ?, ?, ?)', [$keyId, mb_substr($tool, 0, 60), $ok ? 1 : 0, client_ip()]);
    q('UPDATE dev_api_keys SET last_used_at = NOW() WHERE id = ?', [$keyId]);
    if (random_int(1, 200) === 1) {
        q('DELETE FROM dev_api_log WHERE created_at < NOW() - INTERVAL 90 DAY');
    }
}

// ====================================================================== tools (all read-only)
const DEV_ORDER_STATUSES = ['searching', 'booked', 'pending', 'accepted', 'arrived', 'in_progress', 'completed', 'cancelled', 'expired'];

/** The tool directory: name => [title, description, input schema]. */
function dev_tools(): array
{
    $page = [
        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'How many to return (default 20, max 50).'],
        'offset' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Skip this many (for paging).'],
    ];
    return [
        'list_orders' => ['List orders', 'List BulaoJi orders (bookings), newest first. Filter by status, date, service or technician.', [
            'type' => 'object',
            'properties' => [
                'status' => ['type' => 'string', 'enum' => DEV_ORDER_STATUSES, 'description' => 'Only orders with this status.'],
                'date_from' => ['type' => 'string', 'description' => 'Created on or after this date (YYYY-MM-DD).'],
                'date_to' => ['type' => 'string', 'description' => 'Created on or before this date (YYYY-MM-DD).'],
                'service_id' => ['type' => 'integer', 'description' => 'Service category id (see list_services).'],
                'technician_id' => ['type' => 'integer', 'description' => 'Only orders of this technician.'],
            ] + $page,
        ]],
        'get_order' => ['Get one order', 'Full details of one order: status, service, prices, timeline, technician and review.', [
            'type' => 'object',
            'properties' => ['order_id' => ['type' => 'integer', 'description' => 'The order number.']],
            'required' => ['order_id'],
        ]],
        'order_summary' => ['Order summary', 'Number of orders per status and the value of completed orders, for a date range (default: last 30 days).', [
            'type' => 'object',
            'properties' => [
                'date_from' => ['type' => 'string', 'description' => 'YYYY-MM-DD (default 30 days ago).'],
                'date_to' => ['type' => 'string', 'description' => 'YYYY-MM-DD (default today).'],
            ],
        ]],
        'list_technicians' => ['List technicians', 'List BulaoJi technicians (partners). Filter by status, service, city or online now.', [
            'type' => 'object',
            'properties' => [
                'status' => ['type' => 'string', 'enum' => ['pending', 'approved', 'blocked'], 'description' => 'Account status.'],
                'service_id' => ['type' => 'integer', 'description' => 'Service category id (see list_services).'],
                'city' => ['type' => 'string', 'description' => 'City name, for example Karachi.'],
                'online' => ['type' => 'boolean', 'description' => 'true = only technicians online now.'],
                'search' => ['type' => 'string', 'description' => 'Part of the technician name.'],
            ] + $page,
        ]],
        'get_technician' => ['Get one technician', 'Profile of one technician: service, city, rating, jobs done, level and their last 10 orders.', [
            'type' => 'object',
            'properties' => ['technician_id' => ['type' => 'integer', 'description' => 'The technician id.']],
            'required' => ['technician_id'],
        ]],
        'list_services' => ['List services', 'All service categories (AC repair, plumber, electrician ...) with their ids.', [
            'type' => 'object',
            'properties' => (object)[],
        ]],
    ];
}

class DevToolError extends RuntimeException
{
}

function dev_arg_date(array $a, string $k): ?string
{
    if (!isset($a[$k]) || $a[$k] === '') {
        return null;
    }
    $v = (string)$a[$k];
    $dt = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$dt || $dt->format('Y-m-d') !== $v) {
        throw new DevToolError($k . ' must be a date like 2026-11-29.');
    }
    return $v;
}

function dev_arg_int(array $a, string $k, ?int $default = null, int $min = 0, int $max = PHP_INT_MAX): ?int
{
    if (!isset($a[$k]) || $a[$k] === '') {
        return $default;
    }
    if (!is_int($a[$k]) && !(is_string($a[$k]) && ctype_digit($a[$k])) && !(is_float($a[$k]) && floor($a[$k]) === $a[$k])) {
        throw new DevToolError($k . ' must be a whole number.');
    }
    return max($min, min($max, (int)$a[$k]));
}

function dev_first_name(?string $name): string
{
    $name = trim((string)$name);
    return $name === '' ? '' : (string)preg_split('/\s+/u', $name)[0];
}

function dev_order_row(array $b, bool $full = false): array
{
    $o = [
        'order_id' => (int)$b['id'],
        'status' => $b['status'],
        'status_text' => booking_status_label((string)$b['status'])[0],
        'service' => $b['service'],
        'city' => $b['city_name'],
        'customer_first_name' => dev_first_name($b['customer_name']),
        'technician' => $b['technician_id'] ? ['id' => (int)$b['technician_id'], 'name' => $b['technician_name']] : null,
        'price_offered' => (float)$b['customer_price'],
        'final_price' => $b['final_price'] !== null ? (float)$b['final_price'] : null,
        'payment_method' => $b['payment_method'],
        'created_at' => $b['created_at'],
        'scheduled_at' => $b['scheduled_at'],
        'completed_at' => $b['completed_at'],
        'cancelled_at' => $b['cancelled_at'],
    ];
    if ($full) {
        $o['problem'] = mb_substr((string)$b['problem_details'], 0, 2000);
        $o['discount'] = (float)$b['discount'];
        $o['distance_km'] = $b['distance_km'] !== null ? (float)$b['distance_km'] : null;
        $o['timeline'] = [
            'created' => $b['created_at'], 'accepted' => $b['accepted_at'], 'arrived' => $b['arrived_at'],
            'started' => $b['started_at'], 'completed' => $b['completed_at'], 'cancelled' => $b['cancelled_at'],
        ];
        $o['cancelled_by'] = $b['cancelled_by'];
        $o['cancel_reason'] = $b['cancel_reason'];
        $r = q_one('SELECT rating, comment, created_at FROM reviews WHERE booking_id = ?', [(int)$b['id']]);
        $o['review'] = $r ? ['rating' => (int)$r['rating'], 'comment' => $r['comment'], 'created_at' => $r['created_at']] : null;
    } else {
        $o['problem'] = mb_strimwidth((string)$b['problem_details'], 0, 160, '…');
    }
    return $o;
}

function dev_tech_row(array $t): array
{
    return [
        'technician_id' => (int)$t['id'],
        'name' => $t['name'],
        'service' => $t['service'],
        'city' => $t['city'],
        'status' => $t['status'],
        'online' => (bool)$t['is_online'],
        'rating' => round((float)$t['rating'], 2),
        'rating_count' => (int)$t['rating_count'],
        'jobs_done' => (int)$t['jobs_done'],
        'level' => $t['level'],
        'experience' => $t['experience'],
        'joined_at' => $t['created_at'],
        'verified_at' => $t['verified_at'],
        'last_seen_at' => $t['last_seen_at'],
    ];
}

/** Orders query. Adds the order's city when City franchises is installed (bookings.city_id). */
function dev_order_select(): string
{
    static $sql = null;
    if ($sql === null) {
        $city = bj_has_column('bookings', 'city_id') && bj_has_column('nf_cities', 'name');
        $sql = 'SELECT b.*, c.name AS service, u.name AS customer_name, t.name AS technician_name, '
            . ($city ? 'ct.name' : 'NULL') . ' AS city_name
    FROM bookings b LEFT JOIN categories c ON c.id = b.category_id LEFT JOIN users u ON u.id = b.customer_id
    LEFT JOIN technicians t ON t.id = b.technician_id' . ($city ? ' LEFT JOIN nf_cities ct ON ct.id = b.city_id' : '');
    }
    return $sql;
}
const DEV_TECH_SELECT = "SELECT t.id, t.name, t.status, t.is_online, t.rating, t.rating_count, t.jobs_done, t.level, t.experience,
    t.city, t.created_at, t.verified_at, t.last_seen_at, c.name AS service
    FROM technicians t LEFT JOIN categories c ON c.id = t.category_id";

/** Runs a tool. Returns plain data (array). Throws DevToolError for bad input / not found. */
function dev_tool_run(string $tool, array $a): array
{
    switch ($tool) {
        case 'list_orders':
            $where = [];
            $p = [];
            if (!empty($a['status'])) {
                if (!in_array($a['status'], DEV_ORDER_STATUSES, true)) {
                    throw new DevToolError('Unknown status. Use one of: ' . implode(', ', DEV_ORDER_STATUSES));
                }
                $where[] = 'b.status = ?';
                $p[] = $a['status'];
            }
            if ($d = dev_arg_date($a, 'date_from')) {
                $where[] = 'b.created_at >= ?';
                $p[] = $d . ' 00:00:00';
            }
            if ($d = dev_arg_date($a, 'date_to')) {
                $where[] = 'b.created_at <= ?';
                $p[] = $d . ' 23:59:59';
            }
            if ($v = dev_arg_int($a, 'service_id')) {
                $where[] = 'b.category_id = ?';
                $p[] = $v;
            }
            if ($v = dev_arg_int($a, 'technician_id')) {
                $where[] = 'b.technician_id = ?';
                $p[] = $v;
            }
            $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
            $limit = dev_arg_int($a, 'limit', 20, 1, 50);
            $offset = dev_arg_int($a, 'offset', 0, 0, 1000000);
            $total = (int)q_val('SELECT COUNT(*) FROM bookings b' . $sqlWhere, $p);
            $rows = q(dev_order_select() . $sqlWhere . " ORDER BY b.id DESC LIMIT $limit OFFSET $offset", $p)->fetchAll();
            return ['total' => $total, 'limit' => $limit, 'offset' => $offset, 'orders' => array_map('dev_order_row', $rows)];

        case 'get_order':
            $id = dev_arg_int($a, 'order_id');
            $b = $id ? q_one(dev_order_select() . ' WHERE b.id = ?', [$id]) : null;
            if (!$b) {
                throw new DevToolError('Order not found.');
            }
            return dev_order_row($b, true);

        case 'order_summary':
            $from = dev_arg_date($a, 'date_from') ?? date('Y-m-d', strtotime('-30 days'));
            $to = dev_arg_date($a, 'date_to') ?? date('Y-m-d');
            $p = [$from . ' 00:00:00', $to . ' 23:59:59'];
            $by = [];
            foreach (q('SELECT status, COUNT(*) n FROM bookings WHERE created_at BETWEEN ? AND ? GROUP BY status', $p)->fetchAll() as $r) {
                $by[$r['status']] = (int)$r['n'];
            }
            $value = (float)q_val("SELECT COALESCE(SUM(COALESCE(final_price, customer_price)), 0) FROM bookings WHERE status = 'completed' AND created_at BETWEEN ? AND ?", $p);
            return ['date_from' => $from, 'date_to' => $to, 'total_orders' => array_sum($by), 'by_status' => (object)$by,
                'completed_value_rs' => $value, 'technicians_online_now' => (int)q_val("SELECT COUNT(*) FROM technicians WHERE is_online = 1 AND status = 'approved'")];

        case 'list_technicians':
            $where = ["t.status <> 'deleted'"];
            $p = [];
            if (!empty($a['status'])) {
                if (!in_array($a['status'], ['pending', 'approved', 'blocked'], true)) {
                    throw new DevToolError('status must be pending, approved or blocked.');
                }
                $where[] = 't.status = ?';
                $p[] = $a['status'];
            }
            if ($v = dev_arg_int($a, 'service_id')) {
                $where[] = 't.category_id = ?';
                $p[] = $v;
            }
            if (!empty($a['city']) && is_string($a['city'])) {
                $where[] = 't.city = ?';
                $p[] = mb_substr($a['city'], 0, 100);
            }
            if (isset($a['online']) && $a['online'] !== '' && $a['online'] !== null) {
                $where[] = 't.is_online = ?';
                $p[] = filter_var($a['online'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }
            if (!empty($a['search']) && is_string($a['search'])) {
                $where[] = 't.name LIKE ?';
                $p[] = '%' . addcslashes(mb_substr($a['search'], 0, 60), '%_\\') . '%';
            }
            $sqlWhere = ' WHERE ' . implode(' AND ', $where);
            $limit = dev_arg_int($a, 'limit', 20, 1, 50);
            $offset = dev_arg_int($a, 'offset', 0, 0, 1000000);
            $total = (int)q_val('SELECT COUNT(*) FROM technicians t' . $sqlWhere, $p);
            $rows = q(DEV_TECH_SELECT . $sqlWhere . " ORDER BY t.id DESC LIMIT $limit OFFSET $offset", $p)->fetchAll();
            return ['total' => $total, 'limit' => $limit, 'offset' => $offset, 'technicians' => array_map('dev_tech_row', $rows)];

        case 'get_technician':
            $id = dev_arg_int($a, 'technician_id');
            $t = $id ? q_one(DEV_TECH_SELECT . " WHERE t.id = ? AND t.status <> 'deleted'", [$id]) : null;
            if (!$t) {
                throw new DevToolError('Technician not found.');
            }
            $out = dev_tech_row($t);
            $out['orders_completed'] = (int)q_val("SELECT COUNT(*) FROM bookings WHERE technician_id = ? AND status = 'completed'", [$id]);
            $out['orders_cancelled'] = (int)q_val("SELECT COUNT(*) FROM bookings WHERE technician_id = ? AND status = 'cancelled'", [$id]);
            $out['recent_orders'] = array_map(static fn($r) => ['order_id' => (int)$r['id'], 'status' => $r['status'], 'service' => $r['service'], 'created_at' => $r['created_at']],
                q('SELECT b.id, b.status, b.created_at, c.name AS service FROM bookings b LEFT JOIN categories c ON c.id = b.category_id WHERE b.technician_id = ? ORDER BY b.id DESC LIMIT 10', [$id])->fetchAll());
            return $out;

        case 'list_services':
            return ['services' => array_map(static fn($c) => ['service_id' => (int)$c['id'], 'name' => $c['name'], 'status' => $c['status']],
                q('SELECT id, name, status FROM categories ORDER BY name')->fetchAll())];
    }
    throw new DevToolError('Unknown tool.');
}
