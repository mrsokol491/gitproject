<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use App\Support\Env;
use App\Support\Gate;

$hubRoot = dirname(__DIR__, 2);
Env::load($hubRoot . '/.env');
Gate::requireMaintainer();

header('Content-Type: application/json; charset=utf-8');

function out(array $data): never {
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}
function err(string $msg, string $code, int $http = 400): never {
    http_response_code($http);
    echo json_encode(['ok' => false, 'error' => $msg, 'error_code' => $code], JSON_UNESCAPED_UNICODE);
    exit;
}
function gitCmd(string $root, array $args, int $timeout = 0): array {
    $cmd = 'GIT_TERMINAL_PROMPT=0 ';
    if ($timeout > 0) { $cmd .= 'timeout ' . $timeout . ' '; }
    $cmd .= 'git -C ' . escapeshellarg($root);
    foreach ($args as $a) { $cmd .= ' ' . escapeshellarg((string) $a); }
    $out = []; $rc = 0;
    exec($cmd . ' 2>&1', $out, $rc);
    return [$rc, trim(implode("\n", $out))];
}
function logAction(string $action, string $result, array $extra = []): void {
    global $hubRoot;
    $file = $hubRoot . '/data/maintain-actions.log';
    $entry = array_merge([
        'ts' => date('c'),
        'ip' => Gate::clientIp(),
        'action' => $action,
        'result' => $result,
    ], $extra);
    @file_put_contents($file, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}
function branchOf(string $root): string {
    [$rc, $b] = gitCmd($root, ['rev-parse', '--abbrev-ref', 'HEAD']);
    return $rc === 0 ? $b : '';
}
function remoteExists(string $root, string $name): bool {
    [$rc] = gitCmd($root, ['remote', 'get-url', $name]);
    return $rc === 0;
}

$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');
if ($action === '') {
    err('Не указано action', 'NO_ACTION', 400);
}

$confirmRequired = ['push_remote', 'multi_push', 'tag_delete'];
if (in_array($action, $confirmRequired, true) && ($_POST['confirm'] ?? '') !== 'YES') {
    err('Требуется подтверждение: confirm=YES', 'CONFIRM_REQUIRED', 400);
}

// ---------- fetch ----------
if ($action === 'fetch') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    [$rc, $log] = gitCmd($hubRoot, ['fetch', '--all', '--prune', '--no-tags'], 60);
    logAction('fetch', $rc === 0 ? 'ok' : 'error', $rc === 0 ? [] : ['stderr' => substr($log, 0, 500)]);
    if ($rc !== 0) err('Fetch не удался: ' . substr($log, 0, 200), 'FETCH_FAILED', 500);
    out(['log' => $log]);
}

// ---------- push_remote ----------
if ($action === 'push_remote') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $remote = trim((string) ($_POST['remote'] ?? ''));
    if ($remote === '') err('Не указан remote', 'NO_REMOTE', 400);
    if (!remoteExists($hubRoot, $remote)) err('Remote не найден: ' . $remote, 'REMOTE_NOT_FOUND', 400);
    $branch = branchOf($hubRoot);
    if ($branch === '') err('Не удалось определить ветку', 'NO_BRANCH', 500);
    [$rc, $log] = gitCmd($hubRoot, ['push', $remote, $branch], 60);
    logAction('push_remote', $rc === 0 ? 'ok' : 'error', ['remote' => $remote, 'branch' => $branch, 'stderr' => $rc === 0 ? '' : substr($log, 0, 500)]);
    if ($rc !== 0) err('Push не удался: ' . substr($log, 0, 200), 'PUSH_FAILED', 500);
    out(['remote' => $remote, 'branch' => $branch, 'log' => $log]);
}

// ---------- multi_push (background) ----------
if ($action === 'multi_push') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $jobsDir = $hubRoot . '/data/jobs';
    if (!is_dir($jobsDir)) @mkdir($jobsDir, 0775, true);
    if (is_dir($jobsDir)) {
        foreach (glob($jobsDir . '/maintain_*.log') ?: [] as $f) {
            $base = basename($f, '.log');
            if (!is_file($jobsDir . '/' . $base . '.done')) {
                err('Уже выполняется другое задание: ' . $base, 'JOB_RUNNING', 409);
            }
        }
    }
    $script = $hubRoot . '/bin/hub/gitproject-sync-hub.sh';
    if (!is_file($script)) err('Скрипт не найден: ' . $script, 'NO_SCRIPT', 500);
    $jobId = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    $logFile = $jobsDir . '/maintain_' . $jobId . '.log';
    $doneFile = $jobsDir . '/maintain_' . $jobId . '.done';
    $inner = sprintf(
        'bash %s > %s 2>&1; touch %s',
        escapeshellarg($script),
        escapeshellarg($logFile),
        escapeshellarg($doneFile)
    );
    $cmd = sprintf('nohup bash -c %s >/dev/null 2>&1 &', escapeshellarg($inner));
    exec($cmd);
    logAction('multi_push', 'started', ['job_id' => $jobId]);
    out(['job_id' => $jobId, 'log_file' => 'maintain_' . $jobId . '.log']);
}

// ---------- job_status ----------
if ($action === 'job_status') {
    if ($method !== 'GET') err('Method Not Allowed', 'METHOD', 405);
    $id = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($_GET['id'] ?? ''));
    if ($id === '') err('Не указан id', 'NO_ID', 400);
    $jobsDir = $hubRoot . '/data/jobs';
    $logFile = $jobsDir . '/maintain_' . $id . '.log';
    $doneFile = $jobsDir . '/maintain_' . $id . '.done';
    if (!is_file($logFile) && !is_file($doneFile)) {
        err('Задание не найдено: ' . $id, 'JOB_NOT_FOUND', 404);
    }
    $done = is_file($doneFile);
    $log = is_file($logFile) ? (string) file_get_contents($logFile) : '';
    out(['id' => $id, 'done' => $done, 'log' => $log]);
}

// ---------- tag_create ----------
if ($action === 'tag_create') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $name = trim((string) ($_POST['name'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    if ($name === '') err('Не указано имя тега', 'NO_NAME', 400);
    if (preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $name) !== 1) err('Некорректное имя тега (a-z0-9._- до 64)', 'BAD_NAME', 400);
    if ($message === '') err('Не указано сообщение тега', 'NO_MESSAGE', 400);
    [$rcT] = gitCmd($hubRoot, ['rev-parse', '-q', '--verify', 'refs/tags/' . $name]);
    if ($rcT === 0) err('Тег уже существует: ' . $name, 'TAG_EXISTS', 409);
    [$rc, $log] = gitCmd($hubRoot, ['tag', '-a', $name, '-m', $message], 10);
    logAction('tag_create', $rc === 0 ? 'ok' : 'error', ['tag' => $name, 'stderr' => $rc === 0 ? '' : substr($log, 0, 500)]);
    if ($rc !== 0) err('Не удалось создать тег: ' . substr($log, 0, 200), 'TAG_CREATE_FAILED', 500);
    out(['tag' => $name]);
}

// ---------- tag_delete ----------
if ($action === 'tag_delete') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '') err('Не указано имя тега', 'NO_NAME', 400);
    if (preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $name) !== 1) err('Некорректное имя тега', 'BAD_NAME', 400);
    [$rcT] = gitCmd($hubRoot, ['rev-parse', '-q', '--verify', 'refs/tags/' . $name]);
    if ($rcT !== 0) err('Тег не найден: ' . $name, 'TAG_NOT_FOUND', 404);
    [$rc, $log] = gitCmd($hubRoot, ['tag', '-d', $name], 10);
    logAction('tag_delete', $rc === 0 ? 'ok' : 'error', ['tag' => $name, 'stderr' => $rc === 0 ? '' : substr($log, 0, 500)]);
    if ($rc !== 0) err('Не удалось удалить тег: ' . substr($log, 0, 200), 'TAG_DELETE_FAILED', 500);
    out(['tag' => $name]);
}
err('Неизвестное действие: ' . $action, 'UNKNOWN_ACTION', 400);
