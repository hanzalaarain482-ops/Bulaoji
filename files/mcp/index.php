<?php
/**
 * BulaoJi MCP server (Model Context Protocol, "Streamable HTTP" transport, JSON responses).
 *
 * URL:   https://YOUR-SITE/mcp/
 * Auth:  Authorization: Bearer bj_xxxxxxxx   (or X-API-Key: bj_xxxxxxxx)
 * Keys:  developers request access at /developer/, the super admin approves in Admin > API directory,
 *        then the developer creates a key. Admin > API directory has the on/off switches.
 *
 * Read-only tools: list_orders, get_order, order_summary, list_technicians, get_technician, list_services.
 */
define('BJ_NO_SESSION', true);
require_once __DIR__ . '/../core/bootstrap.php';

const MCP_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

function mcp_send(?array $body, int $status = 200): void
{
    http_response_code($status);
    header('Cache-Control: no-store');
    if ($body === null) {
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function mcp_error($id, int $code, string $message, int $http = 200): void
{
    mcp_send(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $http);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    header('Allow: POST');
    mcp_send(null, 204);
}
if ($method !== 'POST') {
    // No server-to-client stream: this server only answers POST requests.
    header('Allow: POST');
    mcp_error(null, -32000, 'Use POST. This is the BulaoJi MCP server: see ' . url('developer/') . ' for access.', 405);
}

dev_migrate();
if (!dev_api_on()) {
    mcp_error(null, -32000, 'The BulaoJi developer API is turned off.', 503);
}

$token = dev_bearer_token();
$key = $token !== '' ? dev_key_lookup($token) : null;
if (!$key) {
    header('WWW-Authenticate: Bearer realm="BulaoJi MCP"');
    mcp_error(null, -32001, 'Missing or invalid API key. Send  Authorization: Bearer <your key>.', 401);
}
if (dev_rate_limited((int)$key['id'])) {
    header('Retry-After: 60');
    mcp_error(null, -32002, 'Too many requests: max ' . DEV_RATE_PER_MIN . ' tool calls a minute per key.', 429);
}

$raw = (string)file_get_contents('php://input', false, null, 0, 200000);
$msg = json_decode($raw, true);
if (!is_array($msg)) {
    mcp_error(null, -32700, 'Parse error: send one JSON-RPC 2.0 message.', 400);
}

/** Handles one JSON-RPC message. Returns a response array, or null for notifications. */
function mcp_handle(array $m, array $key): ?array
{
    $id = $m['id'] ?? null;
    $isNotification = !array_key_exists('id', $m);
    $rpcMethod = is_string($m['method'] ?? null) ? $m['method'] : '';
    $params = is_array($m['params'] ?? null) ? $m['params'] : [];
    $ok = static fn($result) => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    $err = static fn(int $code, string $text) => ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $text]];

    if (($m['jsonrpc'] ?? '') !== '2.0' || $rpcMethod === '') {
        return $isNotification ? null : $err(-32600, 'Invalid request.');
    }
    if ($isNotification) {
        return null; // notifications/initialized, notifications/cancelled ...: nothing to answer
    }

    switch ($rpcMethod) {
        case 'initialize':
            $asked = (string)($params['protocolVersion'] ?? '');
            return $ok([
                'protocolVersion' => in_array($asked, MCP_VERSIONS, true) ? $asked : MCP_VERSIONS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'bulaoji', 'title' => 'BulaoJi', 'version' => '1.0.0'],
                'instructions' => 'Read-only access to BulaoJi orders and technicians (a home-services app in Pakistan). '
                    . 'Prices are in Pakistani rupees. Times are Pakistan time (UTC+5). Use list_services to find service ids.',
            ]);

        case 'ping':
            return $ok((object)[]);

        case 'tools/list':
            $tools = [];
            foreach (dev_tools() as $name => [$title, $desc, $schema]) {
                if (dev_tool_on($name)) {
                    $tools[] = ['name' => $name, 'title' => $title, 'description' => $desc, 'inputSchema' => $schema,
                        'annotations' => ['title' => $title, 'readOnlyHint' => true, 'openWorldHint' => false]];
                }
            }
            return $ok(['tools' => $tools]);

        case 'tools/call':
            $name = is_string($params['name'] ?? null) ? $params['name'] : '';
            $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
            if (!isset(dev_tools()[$name])) {
                return $err(-32602, 'Unknown tool: ' . mb_substr($name, 0, 60));
            }
            if (!dev_tool_on($name)) {
                dev_log((int)$key['id'], $name, false);
                return $ok(['content' => [['type' => 'text', 'text' => 'This tool is turned off by the BulaoJi admin.']], 'isError' => true]);
            }
            try {
                $data = dev_tool_run($name, $args);
                dev_log((int)$key['id'], $name, true);
                return $ok([
                    'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE)]],
                    'structuredContent' => $data,
                    'isError' => false,
                ]);
            } catch (DevToolError $e) {
                dev_log((int)$key['id'], $name, false);
                return $ok(['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true]);
            } catch (Throwable $e) {
                error_log('BulaoJi MCP tool ' . $name . ' failed: ' . $e->getMessage());
                dev_log((int)$key['id'], $name, false);
                return $ok(['content' => [['type' => 'text', 'text' => 'Something went wrong on the server. Try again later.']], 'isError' => true]);
            }

        case 'resources/list':
            return $ok(['resources' => []]);
        case 'prompts/list':
            return $ok(['prompts' => []]);
    }
    return $err(-32601, 'Method not found: ' . mb_substr($rpcMethod, 0, 60));
}

// A list = JSON-RPC batch (older MCP versions). One message is the normal case.
if (array_is_list($msg) && $msg !== []) {
    $out = [];
    foreach (array_slice($msg, 0, 20) as $one) {
        $r = is_array($one) ? mcp_handle($one, $key) : ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Invalid request.']];
        if ($r !== null) {
            $out[] = $r;
        }
    }
    $out ? mcp_send($out) : mcp_send(null, 202);
}
$r = mcp_handle($msg, $key);
$r === null ? mcp_send(null, 202) : mcp_send($r);
