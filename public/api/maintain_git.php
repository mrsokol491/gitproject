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

$action = (string) ($_GET['action'] ?? 'status');
if ($action !== 'status') {
    err('Неизвестное действие', 'UNKNOWN_ACTION', 400);
}

[$rcB, $branch] = gitCmd($hubRoot, ['rev-parse', '--abbrev-ref', 'HEAD']);
$branch = $rcB === 0 ? $branch : '';
[$rcL, $localSha] = gitCmd($hubRoot, ['rev-parse', 'HEAD']);
$localSha = $rcL === 0 ? $localSha : '';

[$rcR, $remoteNamesRaw] = gitCmd($hubRoot, ['remote']);
$remoteNames = ($rcR === 0 && $remoteNamesRaw !== '') ? preg_split('/\s+/', $remoteNamesRaw) : [];

$targetRef = 'refs/heads/' . ($branch !== '' ? $branch : 'master');
$remotes = [];
foreach ($remoteNames as $name) {
    $name = trim((string) $name);
    if ($name === '') { continue; }
    [$rcU, $url] = gitCmd($hubRoot, ['remote', 'get-url', $name]);
    $url = $rcU === 0 ? $url : '';

    $remoteSha = '';
    if ($url !== '') {
        [$rcLs, $lsOut] = gitCmd($hubRoot, ['ls-remote', '--heads', $url, $targetRef], 6);
        if ($rcLs === 0 && $lsOut !== '') {
            $parts = preg_split('/\s+/', trim(explode("\n", $lsOut)[0]));
            if (isset($parts[0]) && preg_match('/^[0-9a-f]{40}$/', $parts[0]) === 1) {
                $remoteSha = $parts[0];
            }
        }
    }

    $state = 'missing';
    if ($remoteSha !== '') {
        if ($localSha !== '' && $remoteSha === $localSha) {
            $state = 'synced';
        } else {
            [$rcObj] = gitCmd($hubRoot, ['cat-file', '-e', $remoteSha], 3);
            if ($rcObj !== 0) {
                $state = 'differs';
            } else {
                [$rcA] = gitCmd($hubRoot, ['merge-base', '--is-ancestor', $remoteSha, $localSha], 3);
                [$rcB2] = gitCmd($hubRoot, ['merge-base', '--is-ancestor', $localSha, $remoteSha], 3);
                if ($rcA === 0) { $state = 'ahead'; }
                elseif ($rcB2 === 0) { $state = 'behind'; }
                else { $state = 'diverged'; }
            }
        }
    }

    $remotes[] = [
        'name' => $name,
        'url' => $url,
        'remote_sha' => $remoteSha,
        'remote_short' => $remoteSha !== '' ? substr($remoteSha, 0, 7) : '',
        'state' => $state,
    ];
}

$tags = [];
[$rcT, $tagsRaw] = gitCmd($hubRoot, ['for-each-ref', '--sort=-creatordate', '--format=%(refname:short)|%(creatordate:short)|%(contents:subject)', 'refs/tags']);
if ($rcT === 0 && $tagsRaw !== '') {
    foreach (array_slice(explode("\n", $tagsRaw), 0, 30) as $line) {
        $p = explode('|', $line, 3);
        if (count($p) < 2) { continue; }
        $tags[] = ['name' => $p[0], 'date' => $p[1], 'subject' => $p[2] ?? ''];
    }
}

$commits = [];
[$rcC, $logRaw] = gitCmd($hubRoot, ['log', '-n', '10', '--format=%h|%cs|%s']);
if ($rcC === 0 && $logRaw !== '') {
    foreach (explode("\n", $logRaw) as $line) {
        $p = explode('|', $line, 3);
        if (count($p) < 3) { continue; }
        $commits[] = ['sha' => $p[0], 'date' => $p[1], 'subject' => $p[2]];
    }
}

$actions = [];
$actionsFile = $hubRoot . '/data/maintain-actions.log';
if (is_file($actionsFile)) {
    $lines = file($actionsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $actions = array_slice($lines, -20);
}

out([
    'branch' => $branch,
    'local_sha' => $localSha,
    'local_short' => $localSha !== '' ? substr($localSha, 0, 7) : '',
    'remotes' => $remotes,
    'tags' => $tags,
    'commits' => $commits,
    'actions' => $actions,
]);
