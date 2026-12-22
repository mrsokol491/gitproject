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

$readActions = ['csrf', 'overview', 'ops_log', 'reflog_list', 'branch_list', 'tag_list', 'notes_show', 'composer_templates', 'license_templates', 'license_status', 'status_files', 'identity', 'remote_list', 'sync_job_status', 'log_commits', 'diff_commits', 'diff_worktree', 'stash_list'];
$writeActions = ['commit', 'notes_add', 'branch_create', 'branch_checkout', 'branch_delete', 'branch_merge', 'tag_create', 'tag_delete', 'composer_from_template', 'license_create', 'remote_set_url', 'fetch_remote', 'remote_add', 'remote_remove', 'reset_soft', 'reset_mixed', 'reset_hard', 'revert_commit', 'cherry_pick', 'stash_save', 'stash_apply', 'stash_drop', 'reflog_reset', 'tag_push', 'notes_push'];
if (!in_array($action, $readActions, true) && !in_array($action, $writeActions, true)) {
    respond(false, ['error' => 'неизвестное действие: ' . $action], 'unknown_action');
}
if (in_array($action, $writeActions, true) && $method !== 'POST') {
    respond(false, ['error' => 'действие требует POST'], 'method');
}

if ($action === 'csrf') {
    respond(true, ['csrf' => (string)$_SESSION['csrf_token'], 'csrf_token' => (string)$_SESSION['csrf_token']]);
}

if (!in_array($action, ['composer_templates', 'identity', 'license_templates'], true)) {
    try {
        GitOps::repoPath($slug);
    } catch (RuntimeException $e) {
        respond(false, ['error' => $e->getMessage()], 'bad_slug');
    }
}

function confirmOk(array $body): bool
{
    return ($body['confirm'] ?? '') === 'YES';
}
function refNameOk(string $n): bool
{
    return $n !== '' && strlen($n) <= 100
        && preg_match('/^[A-Za-z0-9._\/-]+$/', $n) === 1
        && !str_starts_with($n, '-') && !str_contains($n, '..')
        && !str_contains($n, '//') && !str_ends_with($n, '/') && !str_ends_with($n, '.');
}
function shaOk(string $s): bool
{
    return preg_match('/^[0-9a-f]{4,40}$/', $s) === 1;
}
function finish(string $slug, string $action, array $r, array $extra = []): never
{
    GitOps::appendLog($slug, array_merge([
        'action' => $action,
        'result' => $r['ok'] ? 'ok' : 'error',
        'stderr' => $r['stderr'] ?? '',
    ], $extra));
    respond($r['ok'], $r['ok'] ? ['stdout' => $r['stdout']] : ['error' => trim((string)($r['stderr'] ?? '')) ?: 'ошибка git'], $r['ok'] ? '' : 'git_error');
}
function branchOf(string $slug): string
{
    return trim(GitOps::run($slug, ['rev-parse', '--abbrev-ref', 'HEAD'])['stdout']);
}
function headOf(string $slug): string
{
    return trim(GitOps::run($slug, ['rev-parse', '--short', 'HEAD'])['stdout']);
}

if ($action === 'commit') {
    $msg = trim((string)($body['message'] ?? ''));
    if ($msg === '' || mb_strlen($msg) > 2000) {
        respond(false, ['error' => 'сообщение коммита: 1..2000 символов'], 'validation');
    }
    $files = $body['files'] ?? null;
    if (is_array($files) && $files !== []) {
        foreach ($files as $f) {
            if (!is_string($f) || $f === '' || str_starts_with($f, '/') || str_contains($f, '..')) {
                respond(false, ['error' => 'некорректный путь файла'], 'validation');
            }
        }
        $r = GitOps::run($slug, array_merge(['add', '--'], $files));
    } else {
        $r = GitOps::run($slug, ['add', '-A']);
    }
    if (!$r['ok']) {
        finish($slug, 'commit', $r);
    }
    $st = GitOps::run($slug, ['diff', '--cached', '--name-only']);
    $bad = array_values(array_filter(explode("\n", trim($st['stdout'])), static function (string $p): bool {
        return preg_match('/(^|\/)\.env($|[^.])|\.pem$|\.key$|\.sqlite|\.log$|^vendor\/|^node_modules\/|^storage\//', $p) === 1;
    }));
    if ($bad !== []) {
        GitOps::run($slug, ['reset', '-q']);
        respond(false, ['error' => 'в индексе запрещённые пути: ' . implode(', ', $bad)], 'forbidden');
    }
    $authorArgs = [];
    if (($body['use_gitid'] ?? '') === '1' && !empty($_SESSION['gitid_nickname'])) {
        $authorArgs = ['-c', 'user.name=' . $_SESSION['gitid_nickname'], '-c', 'user.email=' . ($_SESSION['gitid_email'] ?? ($_SESSION['gitid_nickname'] . '@gitid.local'))];
    } elseif (!empty($body['author_name']) && !empty($body['author_email'])) {
        if (!filter_var((string)$body['author_email'], FILTER_VALIDATE_EMAIL)) {
            respond(false, ['error' => 'некорректный email автора'], 'validation');
        }
        $authorArgs = ['-c', 'user.name=' . (string)$body['author_name'], '-c', 'user.email=' . (string)$body['author_email']];
    }
    $r = GitOps::run($slug, array_merge($authorArgs, ['commit', '-m', $msg]));
    finish($slug, 'commit', $r, ['branch' => branchOf($slug), 'sha' => headOf($slug)]);
}
if ($action === 'notes_add') {
    $sha = (string)($body['sha'] ?? '');
    $msg = trim((string)($body['message'] ?? ''));
    if (!shaOk($sha) || $msg === '' || mb_strlen($msg) > 2000) {
        respond(false, ['error' => 'нужны sha (4..40 hex) и сообщение 1..2000'], 'validation');
    }
    finish($slug, 'notes_add', GitOps::run($slug, ['notes', 'add', '-f', '-m', $msg, $sha]), ['sha' => $sha]);
}
if ($action === 'branch_create') {
    $name = (string)($body['name'] ?? '');
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя ветки'], 'validation');
    }
    finish($slug, 'branch_create', GitOps::run($slug, ['branch', $name]), ['branch' => $name]);
}
if ($action === 'branch_checkout') {
    $name = (string)($body['name'] ?? '');
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя ветки'], 'validation');
    }
    finish($slug, 'branch_checkout', GitOps::run($slug, ['checkout', $name]), ['branch' => $name]);
}
if ($action === 'branch_delete') {
    if (!confirmOk($body)) {
        respond(false, ['error' => 'удаление ветки требует confirm=YES'], 'confirm');
    }
    $name = (string)($body['name'] ?? '');
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя ветки'], 'validation');
    }
    finish($slug, 'branch_delete', GitOps::run($slug, ['branch', '-d', $name]), ['branch' => $name]);
}
if ($action === 'branch_merge') {
    $name = (string)($body['name'] ?? '');
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя ветки'], 'validation');
    }
    $args = ($body['no_ff'] ?? '') === '1'
        ? ['merge', '--no-ff', '-m', 'merge: ' . $name, $name]
        : ['merge', '--ff-only', $name];
    finish($slug, 'branch_merge', GitOps::run($slug, $args), ['branch' => $name]);
}
if ($action === 'tag_create') {
    $name = (string)($body['name'] ?? '');
    $msg = trim((string)($body['message'] ?? ''));
    if (!refNameOk($name) || $msg === '' || mb_strlen($msg) > 2000) {
        respond(false, ['error' => 'нужны имя тега и сообщение аннотации'], 'validation');
    }
    finish($slug, 'tag_create', GitOps::run($slug, ['tag', '-a', $name, '-m', $msg]), ['sha' => headOf($slug)]);
}
if ($action === 'tag_delete') {
    if (!confirmOk($body)) {
        respond(false, ['error' => 'удаление тега требует confirm=YES'], 'confirm');
    }
    $name = (string)($body['name'] ?? '');
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя тега'], 'validation');
    }
    finish($slug, 'tag_delete', GitOps::run($slug, ['tag', '-d', $name]));
}
if ($action === 'composer_from_template') {
    $tpl = (string)($body['template'] ?? '');
    if (!in_array($tpl, ['library', 'project', 'minimal'], true)) {
        respond(false, ['error' => 'шаблон: library|project|minimal'], 'validation');
    }
    $tplFile = GitOps::hubRoot() . '/config/templates/composer/' . $tpl . '.json';
    if (!is_file($tplFile)) {
        respond(false, ['error' => 'шаблон не найден'], 'template_missing');
    }
    $target = GitOps::repoPath($slug) . '/composer.json';
    if (is_file($target) && !confirmOk($body)) {
        respond(false, ['error' => 'composer.json уже существует; перезапись требует confirm=YES'], 'confirm');
    }
    $vendor = (string)($body['vendor'] ?? 'app');
    $package = (string)($body['package'] ?? $slug);
    $ns = (string)($body['namespace'] ?? 'App');
    $desc = (string)($body['description'] ?? '');
    if (!preg_match('/^[a-z0-9]([a-z0-9._-]*[a-z0-9])?$/', $vendor) || !preg_match('/^[a-z0-9]([a-z0-9._-]*[a-z0-9])?$/', $package)) {
        respond(false, ['error' => 'vendor/package: строчные буквы, цифры, . _ -'], 'validation');
    }
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $ns)) {
        respond(false, ['error' => 'namespace: App или App\\Sub'], 'validation');
    }
    if (mb_strlen($desc) > 500) {
        respond(false, ['error' => 'description до 500 символов'], 'validation');
    }
    $json = (string)file_get_contents($tplFile);
    $subs = [
        '{{NAME}}' => $vendor . '/' . $package,
        '{{DESCRIPTION}}' => substr(json_encode($desc, JSON_UNESCAPED_UNICODE), 1, -1),
        '{{NAMESPACE}}' => str_replace('\\', '\\\\', $ns),
    ];
    $json = strtr($json, $subs);
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        respond(false, ['error' => 'шаблон после подстановки не является валидным JSON'], 'template_invalid');
    }
    $tmp = tempnam(dirname($target), 'cmt');
    if ($tmp === false || file_put_contents($tmp, $json, LOCK_EX) === false || !rename($tmp, $target)) {
        respond(false, ['error' => 'не удалось атомарно записать composer.json'], 'write');
    }
    GitOps::appendLog($slug, ['action' => 'composer_from_template', 'result' => 'ok', 'template' => $tpl]);
    respond(true, ['path' => 'composer.json', 'template' => $tpl, 'content' => $decoded]);
}

if ($action === 'identity') {
    respond(true, ['gitid' => !empty($_SESSION['gitid_nickname']), 'nickname' => $_SESSION['gitid_nickname'] ?? null]);
}
if ($action === 'remote_list') {
    $r = GitOps::run($slug, ['remote', '-v']);
    $rows = [];
    foreach (array_filter(explode("\n", trim($r['stdout']))) as $line) {
        if (preg_match('/^(\S+)\t(\S+)\s+\((fetch|push)\)$/', $line, $m) && $m[3] === 'fetch') {
            $rows[] = ['name' => $m[1], 'url' => $m[2]];
        }
    }
    respond(true, ['remotes' => $rows]);
}
if ($action === 'remote_set_url') {
    $name = (string)($body['name'] ?? '');
    $url = trim((string)($body['url'] ?? ''));
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя remote'], 'validation');
    }
    if (!preg_match('#^(https://|git@|ssh://)[^\s]+$#', $url)) {
        respond(false, ['error' => 'URL: https://, git@ или ssh:// без пробелов'], 'validation');
    }
    finish($slug, 'remote_set_url', GitOps::run($slug, ['remote', 'set-url', $name, $url]), ['remote' => $name]);
}
if ($action === 'fetch_remote') {
    $name = (string)($body['name'] ?? '');
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя remote'], 'validation');
    }
    finish($slug, 'fetch_remote', GitOps::run($slug, ['fetch', $name], 60), ['remote' => $name]);
}

if ($action === 'remote_add') {
    $name = (string)($body['name'] ?? '');
    $url = trim((string)($body['url'] ?? ''));
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя remote'], 'validation');
    }
    if (!preg_match('#^(https://|git@|ssh://)[^\s]+$#', $url)) {
        respond(false, ['error' => 'URL: https://, git@ или ssh:// без пробелов'], 'validation');
    }
    finish($slug, 'remote_add', GitOps::run($slug, ['remote', 'add', $name, $url]), ['remote' => $name]);
}
if ($action === 'remote_remove') {
    if (!confirmOk($body)) {
        respond(false, ['error' => 'удаление remote требует confirm=YES'], 'confirm');
    }
    $name = (string)($body['name'] ?? '');
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя remote'], 'validation');
    }
    finish($slug, 'remote_remove', GitOps::run($slug, ['remote', 'remove', $name]), ['remote' => $name]);
}
if ($action === 'sync_job_status') {
    $jobsDir = GitOps::hubRoot() . '/data/jobs';
    $jobFile = $jobsDir . '/' . $slug . '.json';
    if (!is_file($jobFile)) {
        respond(true, ['status' => 'idle', 'progress' => 0, 'log' => '', 'error' => '']);
    }
    $job = json_decode((string)file_get_contents($jobFile), true);
    if (!is_array($job)) {
        respond(false, ['error' => 'job повреждён'], 'job_read');
    }
    $logFile = $jobsDir . '/' . $slug . '.log';
    $log = is_file($logFile) ? (string)file_get_contents($logFile) : '';
    $log = preg_replace('/\x1b\[[0-9;]*[a-zA-Z]/', '', $log) ?? $log;
    $status = (string)($job['status'] ?? 'pending');
    $pid = (int)($job['pid'] ?? 0);
    $alive = $pid > 0 && function_exists('posix_kill') ? posix_kill($pid, 0) : false;
    if ($pid > 0 && !$alive && in_array($status, ['pending', 'running'], true)) {
        $status = preg_match('/(Ошибка|error|failed|фатал)/i', $log) === 1 ? 'failed' : 'completed';
        $job['status'] = $status;
        $job['progress'] = 100;
        file_put_contents($jobFile, json_encode($job, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        $marker = $jobsDir . '/' . $slug . '.' . ($job['job_id'] ?? 'x') . '.logged';
        if (!is_file($marker)) {
            GitOps::appendLog($slug, [
                'action' => 'push_all',
                'result' => $status === 'completed' ? 'ok' : 'error',
                'stderr' => $status === 'failed' ? mb_substr($log, -500) : '',
            ]);
            file_put_contents($marker, '1');
        }
    }
    $progress = (int)($job['progress'] ?? 0);
    if (in_array($status, ['pending', 'running'], true)) {
        $progress = min(95, max(10, count(array_filter(explode("\n", $log))) * 3));
    }
    respond(true, [
        'status' => $status,
        'progress' => $progress,
        'log' => mb_substr($log, -8000),
        'error' => (string)($job['error'] ?? ''),
    ]);
}

if ($action === 'log_commits') {
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 20)));
    $r = GitOps::run($slug, ['log', '-n', (string)$limit, '--date=short', '--format=%h%x09%ad%x09%an%x09%s']);
    $rows = [];
    foreach (array_filter(explode("\n", trim($r['stdout']))) as $line) {
        $p = explode("\t", $line, 4);
        $rows[] = ['sha' => $p[0] ?? '', 'date' => $p[1] ?? '', 'author' => $p[2] ?? '', 'subject' => $p[3] ?? ''];
    }
    respond(true, ['commits' => $rows]);
}
if ($action === 'diff_commits') {
    $from = (string)($_GET['from'] ?? '');
    $to = (string)($_GET['to'] ?? '');
    if (!shaOk($from) || !shaOk($to)) {
        respond(false, ['error' => 'нужны sha (4..40 hex) для from и to'], 'validation');
    }
    $r = GitOps::run($slug, ['diff', $from, $to]);
    respond(true, ['diff' => $r['stdout']]);
}
if ($action === 'diff_worktree') {
    $r = GitOps::run($slug, ['diff', 'HEAD']);
    if (!$r['ok']) {
        respond(false, ['error' => trim($r['stderr'] ?: 'ошибка diff')], 'git_error');
    }
    respond(true, ['diff' => $r['stdout']]);
}
if ($action === 'stash_list') {
    $r = GitOps::run($slug, ['stash', 'list', '--date=short']);
    $rows = [];
    foreach (array_filter(explode("\n", trim($r['stdout']))) as $line) {
        // Формат: stash@{0}: WIP on master: 1234567 msg
        if (preg_match('/^(stash@\{\d+\}):\s+([^:]+):\s+(.+)$/', $line, $m)) {
            $rows[] = ['ref' => $m[1], 'date' => trim($m[2]), 'subject' => trim($m[3])];
        }
    }
    respond(true, ['stashes' => $rows]);
}
if ($action === 'reset_soft') {
    $sha = (string)($body['sha'] ?? '');
    if (!shaOk($sha)) {
        respond(false, ['error' => 'нужен sha (4..40 hex)'], 'validation');
    }
    finish($slug, 'reset_soft', GitOps::run($slug, ['reset', '--soft', $sha]), ['sha' => $sha]);
}
if ($action === 'reset_mixed') {
    $sha = (string)($body['sha'] ?? '');
    if (!shaOk($sha)) {
        respond(false, ['error' => 'нужен sha (4..40 hex)'], 'validation');
    }
    finish($slug, 'reset_mixed', GitOps::run($slug, ['reset', '--mixed', $sha]), ['sha' => $sha]);
}
if ($action === 'reset_hard') {
    if (!confirmOk($body)) {
        respond(false, ['error' => 'reset --hard требует confirm=YES'], 'confirm');
    }
    $sha = (string)($body['sha'] ?? '');
    if (!shaOk($sha)) {
        respond(false, ['error' => 'нужен sha (4..40 hex)'], 'validation');
    }
    finish($slug, 'reset_hard', GitOps::run($slug, ['reset', '--hard', $sha]), ['sha' => $sha]);
}
if ($action === 'revert_commit') {
    $sha = (string)($body['sha'] ?? '');
    if (!shaOk($sha)) {
        respond(false, ['error' => 'нужен sha (4..40 hex)'], 'validation');
    }
    finish($slug, 'revert_commit', GitOps::run($slug, ['revert', '--no-edit', $sha]), ['sha' => $sha]);
}
if ($action === 'cherry_pick') {
    $sha = (string)($body['sha'] ?? '');
    if (!shaOk($sha)) {
        respond(false, ['error' => 'нужен sha (4..40 hex)'], 'validation');
    }
    finish($slug, 'cherry_pick', GitOps::run($slug, ['cherry-pick', '--no-edit', $sha]), ['sha' => $sha]);
}
if ($action === 'stash_save') {
    $msg = trim((string)($body['message'] ?? 'WIP'));
    if (mb_strlen($msg) > 500) {
        respond(false, ['error' => 'сообщение stash до 500 символов'], 'validation');
    }
    finish($slug, 'stash_save', GitOps::run($slug, ['stash', 'push', '-m', $msg]));
}
if ($action === 'stash_apply') {
    $ref = (string)($body['ref'] ?? '');
    if (!preg_match('/^stash@\{[0-9]+\}$/', $ref)) {
        respond(false, ['error' => 'ref: stash@{N}'], 'validation');
    }
    finish($slug, 'stash_apply', GitOps::run($slug, ['stash', 'apply', $ref]), ['ref' => $ref]);
}
if ($action === 'stash_drop') {
    if (!confirmOk($body)) {
        respond(false, ['error' => 'удаление stash требует confirm=YES'], 'confirm');
    }
    $ref = (string)($body['ref'] ?? '');
    if (!preg_match('/^stash@\{[0-9]+\}$/', $ref)) {
        respond(false, ['error' => 'ref: stash@{N}'], 'validation');
    }
    finish($slug, 'stash_drop', GitOps::run($slug, ['stash', 'drop', $ref]), ['ref' => $ref]);
}
if ($action === 'reflog_reset') {
    if (!confirmOk($body)) {
        respond(false, ['error' => 'reset по reflog требует confirm=YES'], 'confirm');
    }
    $entry = (string)($body['entry'] ?? '');
    if (!preg_match('/^HEAD@\{[0-9]+\}$/', $entry)) {
        respond(false, ['error' => 'entry: HEAD@{N}'], 'validation');
    }
    finish($slug, 'reflog_reset', GitOps::run($slug, ['reset', '--hard', $entry]), ['entry' => $entry]);
}

if ($action === 'tag_push') {
    $name = (string)($body['name'] ?? '');
    if (!refNameOk($name)) {
        respond(false, ['error' => 'некорректное имя тега'], 'validation');
    }
    $remotes = $body['remotes'] ?? 'all';
    if ($remotes === 'all') {
        $rl = GitOps::run($slug, ['remote']);
        $remotes = array_values(array_filter(explode("\n", trim($rl['stdout']))));
    }
    if (!is_array($remotes) || $remotes === []) {
        respond(false, ['error' => 'нет remote для публикации'], 'validation');
    }
    $results = [];
    $okAll = true;
    foreach ($remotes as $rm) {
        $rm = (string)$rm;
        if (!refNameOk($rm)) {
            $results[] = ['remote' => $rm, 'ok' => false, 'stderr' => 'некорректное имя remote'];
            $okAll = false;
            continue;
        }
        $r = GitOps::run($slug, ['push', $rm, 'refs/tags/' . $name], 60);
        $results[] = ['remote' => $rm, 'ok' => $r['ok'], 'stderr' => $r['ok'] ? '' : mb_substr($r['stderr'], 0, 300)];
        if (!$r['ok']) {
            $okAll = false;
        }
    }
    GitOps::appendLog($slug, [
        'action' => 'tag_push',
        'result' => $okAll ? 'ok' : 'error',
        'tag' => $name,
        'stderr' => $okAll ? '' : mb_substr((string)json_encode(array_values(array_filter($results, static fn(array $x): bool => !$x['ok'])), JSON_UNESCAPED_UNICODE), 0, 500),
    ]);
    respond($okAll, $okAll ? ['results' => $results] : ['error' => 'публикация тега завершилась с ошибками', 'results' => $results], $okAll ? '' : 'git_error');
}

if ($action === 'notes_push') {
    $rl = GitOps::run($slug, ['remote']);
    $remotes = array_values(array_filter(explode("\n", trim($rl['stdout']))));
    if ($remotes === []) {
        respond(false, ['error' => 'нет remote для публикации'], 'validation');
    }
    $results = [];
    $okAll = true;
    foreach ($remotes as $rm) {
        $rm = (string)$rm;
        $r = GitOps::run($slug, ['push', $rm, 'refs/notes/*:refs/notes/*'], 60);
        $results[] = ['remote' => $rm, 'ok' => $r['ok'], 'stderr' => $r['ok'] ? '' : mb_substr($r['stderr'], 0, 300)];
        if (!$r['ok']) {
            $okAll = false;
        }
    }
    GitOps::appendLog($slug, ['action' => 'notes_push', 'result' => $okAll ? 'ok' : 'error', 'stderr' => '']);
    respond($okAll, $okAll ? ['results' => $results] : ['error' => 'публикация notes завершилась с ошибками', 'results' => $results], $okAll ? '' : 'git_error');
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
if ($action === 'branch_list') {
    $r = GitOps::run($slug, ['for-each-ref', '--format=%(refname:short)%09%(objectname:short)%09%(HEAD)', 'refs/heads/']);
    $rows = [];
    foreach (array_filter(explode("\n", trim($r['stdout']))) as $line) {
        $p = explode("\t", $line, 3);
        $rows[] = ['name' => $p[0] ?? '', 'sha' => $p[1] ?? '', 'current' => trim($p[2] ?? '') === '*'];
    }
    respond(true, ['branches' => $rows]);
}
if ($action === 'tag_list') {
    $r = GitOps::run($slug, ['tag', '--sort=-v:refname', '--format=%(refname:short)%09%(objectname:short)']);
    $rows = [];
    foreach (array_filter(explode("\n", trim($r['stdout']))) as $line) {
        $p = explode("\t", $line, 2);
        $rows[] = ['name' => $p[0] ?? '', 'sha' => $p[1] ?? ''];
    }
    respond(true, ['tags' => $rows]);
}
if ($action === 'notes_show') {
    $sha = (string)($_GET['sha'] ?? '');
    if (!shaOk($sha)) {
        respond(false, ['error' => 'нужен sha (4..40 hex)'], 'validation');
    }
    $r = GitOps::run($slug, ['notes', 'show', $sha]);
    respond(true, ['sha' => $sha, 'note' => $r['ok'] ? $r['stdout'] : '']);
}
if ($action === 'composer_templates') {
    $dir = GitOps::hubRoot() . '/config/templates/composer';
    $names = [];
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        $names[] = basename($f, '.json');
    }
    respond(true, ['templates' => $names]);
}
// ---------- license_templates / license_status / license_create (#23) ----------
if ($action === 'license_templates') {
    $dir = GitOps::hubRoot() . '/config/templates/licenses';
    $list = [];
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        $meta = json_decode((string) file_get_contents($f), true);
        if (!is_array($meta)) { continue; }
        $id = basename($f, '.json');
        if (!is_file($dir . '/' . $id . '.txt')) { continue; }
        $list[] = [
            'id' => (string) ($meta['id'] ?? $id),
            'name' => (string) ($meta['name'] ?? $id),
            'spdx' => (string) ($meta['spdx'] ?? ''),
            'description' => (string) ($meta['description'] ?? ''),
            'requires_author' => !empty($meta['requires_author']),
            'requires_year' => !empty($meta['requires_year']),
        ];
    }
    usort($list, static function ($a, $b): int { return strcmp($a['name'], $b['name']); });
    respond(true, ['templates' => $list]);
}

if ($action === 'license_status') {
    $target = GitOps::repoPath($slug) . '/LICENSE';
    $exists = is_file($target);
    $un = GitOps::run($slug, ['config', '--get', 'user.name']);
    $defaultAuthor = trim((string) ($un['stdout'] ?? ''));
    respond(true, [
        'exists' => $exists,
        'path' => 'LICENSE',
        'bytes' => $exists ? (int) filesize($target) : 0,
        'default_author' => $defaultAuthor,
    ]);
}

if ($action === 'license_create') {
    $tpl = (string) ($body['template'] ?? '');
    $dir = GitOps::hubRoot() . '/config/templates/licenses';
    $metaFile = $dir . '/' . $tpl . '.json';
    $txtFile = $dir . '/' . $tpl . '.txt';
    if ($tpl === '' || !is_file($metaFile) || !is_file($txtFile)) {
        respond(false, ['error' => 'Неизвестный шаблон лицензии: ' . $tpl], 'template_missing');
    }
    $meta = json_decode((string) file_get_contents($metaFile), true);
    if (!is_array($meta)) {
        respond(false, ['error' => 'Некорректный meta шаблона лицензии'], 'template_invalid');
    }
    $spdx = (string) ($meta['spdx'] ?? $tpl);
    $reqAuthor = !empty($meta['requires_author']);
    $reqYear = !empty($meta['requires_year']);
    $author = trim((string) ($body['author'] ?? ''));
    $year = trim((string) ($body['year'] ?? ''));
    if ($reqAuthor) {
        if ($author === '' || mb_strlen($author) > 200 || preg_match('/[\r\n]/', $author) === 1) {
            respond(false, ['error' => 'Укажите автора (до 200 символов, без переводов строк)'], 'validation');
        }
    } elseif ($author !== '' && (mb_strlen($author) > 200 || preg_match('/[\r\n]/', $author) === 1)) {
        respond(false, ['error' => 'Некорректный автор'], 'validation');
    }
    if ($reqYear) {
        if ($year === '') { $year = date('Y'); }
        if (preg_match('/^\d{4}$/', $year) !== 1) {
            respond(false, ['error' => 'Год должен быть 4 цифрами'], 'validation');
        }
    } elseif ($year !== '' && preg_match('/^\d{4}$/', $year) !== 1) {
        respond(false, ['error' => 'Год должен быть 4 цифрами'], 'validation');
    }
    // Для Apache/GPL поля необязательны, но если пусты — подставляем дефолты,
    // чтобы в тексте не оставались [yyyy]/[name of copyright owner].
    if (in_array($tpl, ['apache-2.0', 'gpl-3.0'], true)) {
        if ($author === '') { $author = 'Project authors'; }
        if ($year === '') { $year = date('Y'); }
    }
    $target = GitOps::repoPath($slug) . '/LICENSE';
    $existed = is_file($target);
    if ($existed && empty($body['overwrite'])) {
        respond(false, ['error' => 'LICENSE уже существует; включите перезапись и подтвердите'], 'license_exists');
    }
    if ($existed && !confirmOk($body)) {
        respond(false, ['error' => 'Перезапись LICENSE требует confirm=YES'], 'confirm');
    }
    $content = (string) file_get_contents($txtFile);
    $subs = [];
    if ($year !== '') {
        $subs['{{YEAR}}'] = $year;
        $subs['[yyyy]'] = $year;
        $subs['<year>'] = $year;
    }
    if ($author !== '') {
        $subs['{{AUTHOR}}'] = $author;
        $subs['[name of copyright owner]'] = $author;
        $subs['<name of author>'] = $author;
    }
    if ($subs !== []) { $content = strtr($content, $subs); }
    $tmp = tempnam(dirname($target), 'lic');
    if ($tmp === false || file_put_contents($tmp, $content, LOCK_EX) === false || !rename($tmp, $target)) {
        respond(false, ['error' => 'Не удалось записать LICENSE'], 'write');
    }
    $nameR = GitOps::run($slug, ['config', '--get', 'user.name']);
    $mailR = GitOps::run($slug, ['config', '--get', 'user.email']);
    if (trim((string) ($nameR['stdout'] ?? '')) === '' || trim((string) ($mailR['stdout'] ?? '')) === '') {
        GitOps::run($slug, ['config', 'user.name', 'GitProject']);
        GitOps::run($slug, ['config', 'user.email', 'project@localhost']);
    }
    $add = GitOps::run($slug, ['add', 'LICENSE']);
    if (empty($add['ok'])) {
        respond(false, ['error' => 'git add LICENSE: ' . trim((string) ($add['stderr'] ?? ''))], 'git_error');
    }
    $commitMsg = ($existed ? 'update' : 'add') . ' LICENSE (' . $spdx . ')';
    $committed = false;
    $st = GitOps::run($slug, ['status', '--porcelain', '--', 'LICENSE']);
    $hasChanges = trim((string) ($st['stdout'] ?? '')) !== '';
    if ($hasChanges) {
        $commit = GitOps::run($slug, ['commit', '-m', $commitMsg]);
        $committed = !empty($commit['ok']);
        if (!$committed) {
            $err = trim((string) ($commit['stderr'] ?? '') . "\n" . (string) ($commit['stdout'] ?? ''));
            if (stripos($err, 'nothing to commit') === false && stripos($err, 'nothing added') === false) {
                respond(false, ['error' => 'git commit: ' . $err], 'git_error');
            }
            $committed = true; // nothing to commit — считаем, что уже зафиксировано
        }
    }
    GitOps::appendLog($slug, [
        'action' => 'license_create',
        'result' => 'ok',
        'template' => $tpl,
        'spdx' => $spdx,
        'overwrite' => $existed,
        'committed' => $committed,
        'commit_msg' => $commitMsg,
    ]);
    respond(true, [
        'file' => 'LICENSE',
        'template' => $tpl,
        'spdx' => $spdx,
        'bytes' => strlen($content),
        'overwrite' => $existed,
        'committed' => $committed,
        'commit_msg' => $commitMsg,
    ]);
}

if ($action === 'status_files') {
    $r = GitOps::run($slug, ['status', '--porcelain']);
    $rows = [];
    foreach (array_filter(explode("\n", trim($r['stdout']))) as $line) {
        $rows[] = ['status' => substr($line, 0, 2), 'path' => substr($line, 3)];
    }
    respond(true, ['files' => $rows]);
}

respond(false, ['error' => 'недостижимо'], 'internal');
