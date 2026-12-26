<?php

declare(strict_types=1);

/**
 * project_badges.php — бейджи README (issue #24).
 * Read: badge_presets, badge_url, badge_preview. Write: badge_apply (POST, CSRF, confirm=YES).
 * Доступ наследуется от router.php: Gate::handle.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(bool $ok, array $payload = [], string $code = ''): never
{
    echo json_encode(
        $ok ? ['ok' => true, 'data' => $payload]
            : ['ok' => false, 'error' => $payload['error'] ?? 'ошибка', 'error_code' => $code],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

function readJsonFile(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $raw = file_get_contents($file);
    if ($raw === false) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

$root = dirname(__DIR__, 2);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string)($_GET['action'] ?? '');
$readActions = ['badge_presets', 'badge_url', 'badge_preview'];
$writeActions = ['badge_apply'];

if (!in_array($action, $readActions, true) && !in_array($action, $writeActions, true)) {
    respond(false, ['error' => 'неизвестное действие: ' . $action], 'unknown_action');
}
if (in_array($action, $writeActions, true) && $method !== 'POST') {
    respond(false, ['error' => 'действие требует POST'], 'method');
}
if (in_array($action, $readActions, true) && $method !== 'GET') {
    respond(false, ['error' => 'действие поддерживает только GET'], 'method');
}

$dict = readJsonFile($root . '/config/badge.json');
if ($dict === []) {
    respond(false, ['error' => 'не читается config/badge.json'], 'config_missing');
}

$body = [];
if ($method === 'POST') {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $raw = (string)file_get_contents('php://input');
    if (strlen($raw) > 2097152) {
        respond(false, ['error' => 'тело запроса больше 2 МБ'], 'body_too_large');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        respond(false, ['error' => 'некорректный JSON'], 'bad_json');
    }
    $body = $decoded;
    $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $body['csrf'] ?? $body['csrf_token'] ?? '');
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
        respond(false, ['error' => 'CSRF-токен не совпадает'], 'csrf');
    }
}

require_once $root . '/src/autoload.php';

if ($action === 'badge_url') {
    $opt = [
        'subject' => (string)($_GET['subject'] ?? ''),
        'status' => (string)($_GET['status'] ?? ''),
        'color' => (string)($_GET['color'] ?? 'grey'),
        'label_color' => (string)($_GET['label_color'] ?? ''),
        'style' => (string)($_GET['style'] ?? ''),
        'icon' => (string)($_GET['icon'] ?? ''),
    ];
    try {
        $url = \App\Support\Badge::buildUrl($opt, $dict);
    } catch (\InvalidArgumentException $e) {
        respond(false, ['error' => $e->getMessage()], 'validation');
    }
    $alt = $opt['subject'] !== '' ? $opt['subject'] : $opt['status'];
    $alt = str_replace(['[', ']', "\n", "\r"], '', $alt);
    $deep = rtrim((string)$dict['constructor_base'], '/') . '/?' . http_build_query([
        's' => $opt['subject'],
        'v' => $opt['status'],
        'c' => $opt['color'],
        'lc' => $opt['label_color'] !== '' ? $opt['label_color'] : 'grey',
        'st' => $opt['style'] !== '' ? $opt['style'] : 'flat',
        'i' => $opt['icon'],
    ]);
    respond(true, ['url' => $url, 'markdown' => '![' . $alt . '](' . $url . ')', 'constructor' => $deep]);
}

if ($action === 'badge_preview') {
    $slug = (string)($_GET['slug'] ?? '');
    if ($slug === '') {
        respond(false, ['error' => 'не указан slug проекта'], 'validation');
    }
    require_once $root . '/lib/GitOps.php';
    try {
        $repoPath = GitOps::repoPath($slug);
    } catch (\RuntimeException $e) {
        respond(false, ['error' => $e->getMessage()], 'bad_slug');
    }
    $readme = $repoPath . '/README.md';
    if (!is_file($readme)) {
        respond(true, ['status' => 'no_readme', 'preview' => '']);
    }
    $content = (string)file_get_contents($readme);
    $ms = (string)$dict['marker_start'];
    $me = (string)$dict['marker_end'];
    $start = strpos($content, $ms);
    $end = strpos($content, $me);
    if ($start === false && $end === false) {
        respond(true, ['status' => 'no_block', 'preview' => '']);
    }
    if ($start === false || $end === false || $end < $start) {
        respond(false, ['error' => 'некорректные маркеры в README.md'], 'invalid_markers');
    }
    $block = substr($content, $start + strlen($ms), $end - $start - strlen($ms));
    respond(true, ['status' => 'has_block', 'preview' => trim($block)]);
}

if ($action === 'badge_apply') {
    $slug = (string)($body['slug'] ?? '');
    $markdown = (string)($body['markdown'] ?? '');
    if ($slug === '' || $markdown === '') {
        respond(false, ['error' => 'нужны slug и markdown'], 'validation');
    }
    if ((string)($body['confirm'] ?? '') !== 'YES') {
        respond(false, ['error' => 'требуется подтверждение: confirm=YES'], 'confirm_required');
    }
    require_once $root . '/lib/GitOps.php';
    try {
        $repoPath = GitOps::repoPath($slug);
    } catch (\RuntimeException $e) {
        respond(false, ['error' => $e->getMessage()], 'bad_slug');
    }
    $readme = $repoPath . '/README.md';
    $content = is_file($readme) ? (string)file_get_contents($readme) : '# ' . $slug . "\n\n";
    $ms = (string)$dict['marker_start'];
    $me = (string)$dict['marker_end'];
    $block = $ms . "\n" . $markdown . "\n" . $me;
    $start = strpos($content, $ms);
    $end = strpos($content, $me);
    if ($start !== false && $end !== false && $end > $start) {
        $content = substr($content, 0, $start) . $block . substr($content, $end + strlen($me));
    } else {
        $h1 = strpos($content, "\n# ");
        if ($h1 === false) {
            $content = $block . "\n\n" . $content;
        } else {
            $nl = strpos($content, "\n", $h1 + 1);
            $content = $nl === false
                ? $content . "\n\n" . $block
                : substr($content, 0, $nl) . "\n\n" . $block . substr($content, $nl);
        }
    }
    $tmp = tempnam(dirname($readme), 'readme');
    if ($tmp === false || file_put_contents($tmp, $content, LOCK_EX) === false) {
        respond(false, ['error' => 'не удалось записать временный файл'], 'io_error');
    }
    if (!rename($tmp, $readme)) {
        @unlink($tmp);
        respond(false, ['error' => 'не удалось заменить README.md'], 'io_error');
    }
    GitOps::appendLog($slug, ['action' => 'badge_apply', 'result' => 'ok', 'bytes' => strlen($content)]);
    respond(true, ['message' => 'блок бейджей применён к README.md']);
}

$presets = [];
$files = glob($root . '/config/templates/badges/*.json') ?: [];
sort($files);
foreach ($files as $file) {
    $preset = readJsonFile($file);
    if ($preset === [] || !isset($preset['code'])) {
        continue;
    }
    $presets[] = $preset;
}

respond(true, ['presets' => $presets, 'dictionaries' => $dict, 'stage' => 'presets_and_apply']);
