<?php

declare(strict_types=1);

/**
 * project_badges.php — бейджи README (issue #24).
 * Подзадача 1: только чтение пресетов и словарей.
 * Доступ наследуется от router.php: Gate::handle, LAN — Basic Auth, localhost — без пароля.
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

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET') {
    respond(false, ['error' => 'подзадача 1 поддерживает только GET'], 'method');
}

$action = (string)($_GET['action'] ?? '');
$readActions = ['badge_presets', 'badge_url'];
if (!in_array($action, $readActions, true)) {
    respond(false, ['error' => 'неизвестное действие: ' . $action], 'unknown_action');
}

$root = dirname(__DIR__, 2);

function readJson(string $file): array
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

$dict = readJson($root . '/config/badge.json');
if ($dict === []) {
    respond(false, ['error' => 'не читается config/badge.json'], 'config_missing');
}

if ($action === 'badge_url') {
    require_once $root . '/src/autoload.php';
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

$presets = [];
$files = glob($root . '/config/templates/badges/*.json') ?: [];
sort($files);
foreach ($files as $file) {
    $preset = readJson($file);
    if ($preset === [] || !isset($preset['code'])) {
        continue;
    }
    $presets[] = $preset;
}

respond(true, [
    'presets' => $presets,
    'dictionaries' => $dict,
    'stage' => 'presets_only',
]);
