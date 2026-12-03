<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$hubRoot = dirname(__DIR__, 2);
$scanScript = "$hubRoot/bin/gitproject-scan.sh";
$statusFile = "$hubRoot/data/temp/scan_status.json";

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    if (!is_executable($scanScript)) {
        echo json_encode([
            'ok' => false,
            'error' => 'Скрипт сканирования не найден',
            'error_code' => 'SCRIPT_MISSING',
        ], JSON_UNESCAPED_UNICODE);
        exit(1);
    }

    $output = [];
    $returnCode = 0;
    // Таймаут 120 секунд на сканирование всех хостов
    exec('timeout 120 ' . escapeshellarg($scanScript) . ' 2>&1', $output, $returnCode);

    if ($returnCode !== 0 && $returnCode !== 124) {
        echo json_encode([
            'ok' => false,
            'error' => 'Ошибка сканирования',
            'error_code' => 'SCAN_FAILED',
            'data' => ['log' => implode("\n", $output)],
        ], JSON_UNESCAPED_UNICODE);
        exit(1);
    }

    if (!is_file($statusFile)) {
        echo json_encode([
            'ok' => false,
            'error' => 'Файл статуса не создан',
            'error_code' => 'STATUS_MISSING',
        ], JSON_UNESCAPED_UNICODE);
        exit(1);
    }

    $status = json_decode((string) file_get_contents($statusFile), true);
    echo json_encode([
        'ok' => true,
        'data' => [
            'message' => 'Сканирование завершено',
            'log' => implode("\n", $output),
            'status' => $status,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit(0);
}

// GET — вернуть последний статус
if (!is_file($statusFile)) {
    echo json_encode([
        'ok' => true,
        'data' => ['status' => null, 'message' => 'Сканирование ещё не выполнялось'],
    ], JSON_UNESCAPED_UNICODE);
    exit(0);
}

$status = json_decode((string) file_get_contents($statusFile), true);
echo json_encode(['ok' => true, 'data' => ['status' => $status]], JSON_UNESCAPED_UNICODE);
