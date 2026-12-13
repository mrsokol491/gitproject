<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

// Защита от CSRF (ожидаем POST и заголовок)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$script = dirname(__DIR__, 2) . '/bin/setup-systemd.sh';
if (!is_file($script)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Скрипт не найден: ' . $script]);
    exit;
}

$out = shell_exec('bash ' . escapeshellarg($script) . ' 2>&1');
echo json_encode(['ok' => true, 'output' => $out], JSON_UNESCAPED_UNICODE);
