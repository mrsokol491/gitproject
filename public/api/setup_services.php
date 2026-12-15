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

$log = dirname(__DIR__, 2) . '/data/setup-systemd.log';
@mkdir(dirname($log), 0775, true);
$cmd = 'sleep 1; bash ' . escapeshellarg($script) . ' --from-web > ' . escapeshellarg($log) . ' 2>&1';
exec('nohup bash -c ' . escapeshellarg($cmd) . ' >/dev/null 2>&1 &');
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<title>Автозапуск сервисов</title>
<style>body{font-family:sans-serif;padding:2rem;}pre{background:#f4f4f4;padding:1rem;border-radius:4px;}</style>
</head>
<body>
<h1>⚙️ Автозапуск сервисов запущен</h1>
<p>Через 2–3 секунды службы будут перезапущены. Обновите страницу.</p>
<p>Лог: <code><?= htmlspecialchars($log) ?></code></p>
<p><a href="/hub/">← Вернуться на главную</a></p>
</body>
</html>
