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
function tagAutoMessage(string $root, string $tag): string {
    $script = $root . '/bin/hub/gitproject-tag-message.sh';
    if (!is_file($script)) { return ''; }
    $cmd = 'bash ' . escapeshellarg($script) . ' ' . escapeshellarg($tag) . ' 2>/dev/null';
    $out = []; $rc = 0;
    exec($cmd, $out, $rc);
    if ($rc !== 0) { return ''; }
    return trim(implode("\n", $out));
}

$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');
if ($action === '') {
    err('Не указано action', 'NO_ACTION', 400);
}

$confirmRequired = ['push_remote', 'multi_push', 'tag_delete', 'remote_remove', 'notes_remove'];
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
    $message = trim((string) ($_POST['message'] ?? ''));
    if (strlen($message) > 4000) err('Сообщение слишком длинное (макс. 4000)', 'MSG_TOO_LONG', 400);
    $script = $hubRoot . '/bin/hub/gitproject-sync-hub.sh';
    if (!is_file($script)) err('Скрипт не найден: ' . $script, 'NO_SCRIPT', 500);
    $jobId = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    $logFile = $jobsDir . '/maintain_' . $jobId . '.log';
    $doneFile = $jobsDir . '/maintain_' . $jobId . '.done';
    $extraArgs = '';
    if ($message !== '') {
        $extraArgs = ' -m ' . escapeshellarg($message);
    }
    $inner = sprintf(
        'bash %s%s > %s 2>&1; touch %s',
        escapeshellarg($script),
        $extraArgs,
        escapeshellarg($logFile),
        escapeshellarg($doneFile)
    );
    $cmd = sprintf('nohup bash -c %s >/dev/null 2>&1 &', escapeshellarg($inner));
    exec($cmd);
    logAction('multi_push', 'started', [
        'job_id' => $jobId,
        'message_present' => $message !== '',
        'message_len' => strlen($message),
    ]);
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
    $log = preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $log) ?? $log;
    out(['id' => $id, 'done' => $done, 'log' => $log]);
}

// ---------- tag_preview ----------
if ($action === 'tag_preview') {
    $name = trim((string) ($_POST['name'] ?? $_GET['name'] ?? ''));
    if ($name === '') err('Не указано имя тега', 'NO_NAME', 400);
    if (preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $name) !== 1) err('Некорректное имя тега', 'BAD_NAME', 400);
    $msg = tagAutoMessage($hubRoot, $name);
    if ($msg === '') err('Не удалось сгенерировать сообщение', 'PREVIEW_FAILED', 500);
    out(['name' => $name, 'message' => $msg]);
}
// ---------- tag_create ----------
if ($action === 'tag_create') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $name = trim((string) ($_POST['name'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    if ($name === '') err('Не указано имя тега', 'NO_NAME', 400);
    if (preg_match('/^[a-zA-Z0-9._-]{1,64}$/', $name) !== 1) err('Некорректное имя тега (a-z0-9._- до 64)', 'BAD_NAME', 400);
    if ($message === '') {
        $message = tagAutoMessage($hubRoot, $name);
        if ($message === '') err('Не указано сообщение тега и не удалось сгенерировать', 'NO_MESSAGE', 400);
    }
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
// ---------- remote_add ----------
if ($action === 'remote_add') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $name = trim((string) ($_POST['name'] ?? ''));
    $url  = trim((string) ($_POST['url'] ?? ''));
    if ($name === '') err('Не указано имя remote', 'NO_NAME', 400);
    if (preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,31}$/', $name) !== 1) {
        err('Некорректное имя remote: латиница, цифры, _ -, до 32; начинается с буквы', 'BAD_NAME', 400);
    }
    if ($url === '') err('Не указан URL', 'NO_URL', 400);
    if (strlen($url) > 500) err('URL слишком длинный (макс. 500)', 'URL_TOO_LONG', 400);
    if (preg_match('/\s/', $url) === 1) err('URL содержит пробелы/переводы строк', 'BAD_URL', 400);
    if (preg_match('~^(https?://|git@|ssh://)~i', $url) !== 1) {
        err('URL должен начинаться с http://, https://, git@ или ssh://', 'BAD_URL', 400);
    }
    if (remoteExists($hubRoot, $name)) err('Remote уже существует: ' . $name, 'REMOTE_EXISTS', 409);
    [$rc, $log] = gitCmd($hubRoot, ['remote', 'add', $name, $url], 5);
    logAction('remote_add', $rc === 0 ? 'ok' : 'error', ['remote' => $name, 'url' => $url, 'stderr' => $rc === 0 ? '' : substr($log, 0, 500)]);
    if ($rc !== 0) err('Не удалось добавить remote: ' . substr($log, 0, 200), 'REMOTE_ADD_FAILED', 500);
    out(['name' => $name, 'url' => $url]);
}

// ---------- remote_remove ----------
if ($action === 'remote_remove') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '') err('Не указано имя remote', 'NO_NAME', 400);
    if (preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,31}$/', $name) !== 1) err('Некорректное имя', 'BAD_NAME', 400);
    if (!remoteExists($hubRoot, $name)) err('Remote не найден: ' . $name, 'REMOTE_NOT_FOUND', 404);
    [$rc, $log] = gitCmd($hubRoot, ['remote', 'remove', $name], 5);
    logAction('remote_remove', $rc === 0 ? 'ok' : 'error', ['remote' => $name, 'stderr' => $rc === 0 ? '' : substr($log, 0, 500)]);
    if ($rc !== 0) err('Не удалось удалить remote: ' . substr($log, 0, 200), 'REMOTE_REMOVE_FAILED', 500);
    out(['name' => $name]);
}

// ---------- remote_set_url ----------
if ($action === 'remote_set_url') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $name = trim((string) ($_POST['name'] ?? ''));
    $url  = trim((string) ($_POST['url'] ?? ''));
    if ($name === '') err('Не указано имя remote', 'NO_NAME', 400);
    if (preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,31}$/', $name) !== 1) err('Некорректное имя', 'BAD_NAME', 400);
    if ($url === '') err('Не указан URL', 'NO_URL', 400);
    if (strlen($url) > 500) err('URL слишком длинный', 'URL_TOO_LONG', 400);
    if (preg_match('/\s/', $url) === 1) err('URL содержит пробелы', 'BAD_URL', 400);
    if (preg_match('~^(https?://|git@|ssh://)~i', $url) !== 1) err('URL должен начинаться с http://, https://, git@ или ssh://', 'BAD_URL', 400);
    if (!remoteExists($hubRoot, $name)) err('Remote не найден: ' . $name, 'REMOTE_NOT_FOUND', 404);
    [$rcOld, $oldUrl] = gitCmd($hubRoot, ['remote', 'get-url', $name]);
    if ($rcOld === 0 && $oldUrl === $url) {
        out(['name' => $name, 'url' => $url, 'unchanged' => true]);
    }
    [$rc, $log] = gitCmd($hubRoot, ['remote', 'set-url', $name, $url], 5);
    logAction('remote_set_url', $rc === 0 ? 'ok' : 'error', ['remote' => $name, 'url' => $url, 'stderr' => $rc === 0 ? '' : substr($log, 0, 500)]);
    if ($rc !== 0) err('Не удалось изменить URL: ' . substr($log, 0, 200), 'REMOTE_SET_URL_FAILED', 500);
    out(['name' => $name, 'url' => $url]);
}
// ---------- notes_list ----------
if ($action === 'notes_list') {
    if ($method !== 'GET' && $method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    [$rc, $logRaw] = gitCmd($hubRoot, ['log', '-n', '30', '--format=%H|%h|%cs|%s']);
    $commits = [];
    if ($rc === 0 && $logRaw !== '') {
        foreach (explode("\n", $logRaw) as $line) {
            $p = explode('|', $line, 4);
            if (count($p) < 4) { continue; }
            [$sha, $short, $date, $subject] = $p;
            [$rcN, $note] = gitCmd($hubRoot, ['notes', 'show', $sha], 3);
            $commits[] = [
                'sha' => $sha,
                'short' => $short,
                'date' => $date,
                'subject' => $subject,
                'note' => $rcN === 0 ? $note : '',
            ];
        }
    }
    out(['commits' => $commits]);
}

// ---------- notes_add ----------
if ($action === 'notes_add') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $sha = trim((string) ($_POST['sha'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    if ($sha === '') err('Не указан коммит (sha)', 'NO_SHA', 400);
    if (preg_match('/^[0-9a-f]{4,40}$/i', $sha) !== 1) err('Некорректный sha (4-40 hex-символов)', 'BAD_SHA', 400);
    if ($message === '') err('Не указано сообщение заметки', 'NO_MESSAGE', 400);
    if (mb_strlen($message) > 4000) err('Сообщение слишком длинное (макс. 4000)', 'MESSAGE_TOO_LONG', 400);
    [$rcE, $resolved] = gitCmd($hubRoot, ['rev-parse', '--verify', $sha . '^{commit}'], 3);
    if ($rcE !== 0 || $resolved === '') err('Коммит не найден: ' . $sha, 'COMMIT_NOT_FOUND', 404);
    [$rc, $log] = gitCmd($hubRoot, ['notes', 'add', '-f', '-m', $message, $resolved], 10);
    logAction('notes_add', $rc === 0 ? 'ok' : 'error', ['sha' => $sha, 'resolved' => $resolved, 'stderr' => $rc === 0 ? '' : substr($log, 0, 500)]);
    if ($rc !== 0) err('Не удалось добавить заметку: ' . substr($log, 0, 200), 'NOTES_ADD_FAILED', 500);
    out(['sha' => $resolved, 'short' => substr($resolved, 0, 7)]);
}

// ---------- notes_remove ----------
if ($action === 'notes_remove') {
    if ($method !== 'POST') err('Method Not Allowed', 'METHOD', 405);
    $sha = trim((string) ($_POST['sha'] ?? ''));
    if ($sha === '') err('Не указан коммит (sha)', 'NO_SHA', 400);
    if (preg_match('/^[0-9a-f]{4,40}$/i', $sha) !== 1) err('Некорректный sha', 'BAD_SHA', 400);
    [$rcE, $resolved] = gitCmd($hubRoot, ['rev-parse', '--verify', $sha . '^{commit}'], 3);
    if ($rcE !== 0 || $resolved === '') err('Коммит не найден: ' . $sha, 'COMMIT_NOT_FOUND', 404);
    [$rcShow] = gitCmd($hubRoot, ['notes', 'show', $resolved], 3);
    if ($rcShow !== 0) err('У коммита нет заметки: ' . $sha, 'NOTE_NOT_FOUND', 404);
    [$rc, $log] = gitCmd($hubRoot, ['notes', 'remove', $resolved], 10);
    logAction('notes_remove', $rc === 0 ? 'ok' : 'error', ['sha' => $sha, 'resolved' => $resolved, 'stderr' => $rc === 0 ? '' : substr($log, 0, 500)]);
    if ($rc !== 0) err('Не удалось удалить заметку: ' . substr($log, 0, 200), 'NOTES_REMOVE_FAILED', 500);
    out(['sha' => $resolved]);
}
err('Неизвестное действие: ' . $action, 'UNKNOWN_ACTION', 400);
