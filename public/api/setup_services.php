<?php
declare(strict_types=1);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo "Method Not Allowed";
    exit;
}

$script = dirname(__DIR__, 2) . '/bin/setup-systemd.sh';
if (!is_file($script)) {
    echo "<h1>Ошибка</h1><p>Скрипт не найден: <code>$script</code></p>";
    exit;
}

$out = shell_exec('bash ' . escapeshellarg($script) . ' 2>&1');

echo "<!doctype html><html><head><meta charset='utf-8'><title>Автозапуск</title>";
echo "<style>body{font-family:sans-serif;padding:2rem;} pre{background:#f4f4f4;padding:1rem;border-radius:4px;}</style></head><body>";
echo "<h1>✅ Настройка завершена</h1>";
echo "<pre>" . htmlspecialchars((string)$out) . "</pre>";
echo "<a href='/'>← Вернуться на главную</a></body></html>";
