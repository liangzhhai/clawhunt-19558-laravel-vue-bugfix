<?php
declare(strict_types=1);
require __DIR__ . '/../app/Services/ClaimService.php';

use App\Services\ClaimService;

$seed = __DIR__ . '/../database/seed/tasks.json';
$db = getenv('P19558_DB') ?: (sys_get_temp_dir() . '/p19558_state.json');
if (!is_file($db)) { copy($seed, $db); }

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$svc = new ClaimService($db);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-Request-Id');
if ($method === 'OPTIONS') { http_response_code(204); exit; }

function req_body(): array
{
    $raw = file_get_contents('php://input');
    $d = json_decode($raw === false ? '{}' : $raw, true);
    return is_array($d) ? $d : [];
}
function out($v, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($v, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($path === '/api/health') { out(['status' => 'ok', 'db' => is_file($db)]); }
if ($path === '/api/reset') {
    copy($seed, $db);
    @unlink($db . '.events');
    out(['status' => 'reset']);
}
if ($path === '/api/tasks' && $method === 'GET') {
    $tasks = $svc->tasks();
    $status = $_GET['status'] ?? null;
    if ($status) {
        $tasks = array_values(array_filter($tasks, fn($t) => ($t['status'] ?? '') === $status));
    }
    out(['tasks' => $tasks, 'claims' => $svc->claims(), 'count' => count($tasks)]);
}
if (preg_match('#^/api/tasks/(\d+)/claim$#', $path, $m) && $method === 'POST') {
    $b = req_body();
    $rid = $_SERVER['HTTP_X_REQUEST_ID'] ?? ($b['request_id'] ?? '');
    $r = $svc->claim((int) $m[1], (string) ($b['agent_id'] ?? ''), (string) $rid);
    out($r, $r['ok'] ? 200 : ($r['error'] === 'unknown_task' ? 404 : 409));
}
if (preg_match('#^/api/tasks/(\d+)/complete$#', $path, $m) && $method === 'POST') {
    $b = req_body();
    $r = $svc->complete((int) $m[1], (string) ($b['agent_id'] ?? ''));
    out($r, $r['ok'] ? 200 : ($r['error'] === 'unknown_task' ? 404 : 409));
}
out(['error' => 'not_found'], 404);
