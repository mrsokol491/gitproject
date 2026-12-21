<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/GitOps.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(bool $ok, array $payload = [], string $code = ''): never
{
    echo json_encode($ok ? ['ok' => true, 'data' => $payload] : ['ok' => false, 'error' => $payload['error'] ?? 'ошибка', 'error_code' => $code], JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 2097152) {
    respond(false, ['error' => 'тело запроса больше 2 МБ'], 'body_too_large');
}
$body = [];
if ($raw !== '') {
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        respond(false, ['error' => 'некорректный JSON'], 'bad_json');
    }
    $body = $decoded;
}
$action = (string)($_GET['action'] ?? $body['action'] ?? '');
$slug = (string)($_GET['slug'] ?? $body['slug'] ?? '');

if ($method === 'POST') {
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $body['csrf'] ?? $body['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['csrf_token'], $token)) {
        respond(false, ['error' => 'CSRF-токен не совпадает'], 'csrf');
    }
}

$readActions = ['csrf', 'overview', 'ops_log', 'reflog_list'];
if (!in_array($action, $readActions, true)) {
    respond(false, ['error' => 'неизвестное действие этапа A: ' . $action], 'unknown_action');
}

if ($action === 'csrf') {
    respond(true, ['csrf' => (string)$_SESSION['csrf_token'], 'csrf_token' => (string)$_SESSION['csrf_token']]);
}

try {
    GitOps::repoPath($slug);
} catch (RuntimeException $e) {
    respond(false, ['error' => $e->getMessage()], 'bad_slug');
}

if ($action === 'overview') {
    respond(true, GitOps::overview($slug));
}
if ($action === 'ops_log') {
    $limit = max(1, min(50, (int)($_GET['limit'] ?? 20)));
    $errorsOnly = ($_GET['errors_only'] ?? '') === '1';
    respond(true, ['operations' => GitOps::readLog($slug, $limit, $errorsOnly)]);
}
if ($action === 'reflog_list') {
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
    respond(true, ['reflog' => GitOps::reflogList($slug, $limit)]);
}
respond(false, ['error' => 'недостижимо'], 'internal');
