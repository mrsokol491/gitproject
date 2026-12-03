<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$hubRoot      = dirname(__DIR__, 2);
$scanScript   = "$hubRoot/bin/gitproject-scan.sh";
$projectsDir  = "$hubRoot/projects";
$hubSlug      = 'gitproject';
$tempDir      = "$hubRoot/data/temp";

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// --- Валидация slug ---------------------------------------------------------
$slug = '';
if ($method === 'GET') {
    $slug = (string) ($_GET['slug'] ?? '');
} else {
    $body = json_decode((string) file_get_contents('php://input'), true);
    $slug = (string) ($body['slug'] ?? '');
}

if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9_-]{0,62}$/', $slug)) {
    echo json_encode([
        'ok' => false,
        'error' => 'Некорректное имя проекта',
        'error_code' => 'INVALID_SLUG',
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

// --- Slug должен существовать (в projects/ или это сам хаб) ----------------
if ($slug !== $hubSlug && !is_dir("$projectsDir/$slug/.git")) {
    echo json_encode([
        'ok' => false,
        'error' => 'Проект не найден',
        'error_code' => 'PROJECT_NOT_FOUND',
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

$cacheFile = "$tempDir/scan_project_$slug.json";

// --- GET: вернуть кэш -------------------------------------------------------
if ($method === 'GET') {
    if (!is_file($cacheFile)) {
        echo json_encode([
            'ok' => true,
            'data' => [
                'slug' => $slug,
                'status' => null,
                'message' => 'Сканирование ещё не выполнялось',
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit(0);
    }
    $cached = json_decode((string) file_get_contents($cacheFile), true);
    if (!is_array($cached)) {
        echo json_encode([
            'ok' => false,
            'error' => 'Кэш повреждён',
            'error_code' => 'CACHE_CORRUPT',
        ], JSON_UNESCAPED_UNICODE);
        exit(1);
    }
    echo json_encode([
        'ok' => true,
        'data' => [
            'slug' => $slug,
            'status' => $cached,
            'source' => 'cache',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit(0);
}

// --- POST: live-сканирование ------------------------------------------------
if ($method !== 'POST') {
    echo json_encode([
        'ok' => false,
        'error' => 'Метод не разрешён',
        'error_code' => 'METHOD_NOT_ALLOWED',
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

if (!is_executable($scanScript)) {
    echo json_encode([
        'ok' => false,
        'error' => 'Скрипт сканирования не найден',
        'error_code' => 'SCRIPT_MISSING',
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

// Таймаут 60с: 10 хостов × 1 проект параллельно — обычно 2-5 сек
$cmd = 'timeout 60 ' . escapeshellarg($scanScript) . ' --project ' . escapeshellarg($slug) . ' 2>&1';

$output     = [];
$returnCode = 0;
exec($cmd, $output, $returnCode);

if ($returnCode !== 0 && $returnCode !== 124) {
    echo json_encode([
        'ok' => false,
        'error' => 'Ошибка сканирования',
        'error_code' => 'SCAN_FAILED',
        'data' => [
            'log'       => implode("\n", $output),
            'exit_code' => $returnCode,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

if (!is_file($cacheFile)) {
    echo json_encode([
        'ok' => false,
        'error' => 'Файл результата не создан',
        'error_code' => 'RESULT_MISSING',
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

$status = json_decode((string) file_get_contents($cacheFile), true);

echo json_encode([
    'ok' => true,
    'data' => [
        'slug'    => $slug,
        'status'  => $status,
        'source'  => 'live',
        'log'     => implode("\n", $output),
    ],
], JSON_UNESCAPED_UNICODE);
