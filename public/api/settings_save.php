<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use App\Support\Env;
use App\Support\Gate;
use App\Support\Settings;

$hubRoot = dirname(__DIR__, 2);
Env::load($hubRoot . '/.env');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
    exit;
}

if (!Gate::isMaintainer()) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Доступ только для мейнтейнера хаба', 'error_code' => 'FORBIDDEN_MAINTAINER'], JSON_UNESCAPED_UNICODE);
    exit;
}

$devMode = !empty($_POST['dev_mode']);
Settings::set('dev_mode', $devMode);

$next = (string) ($_POST['next'] ?? ($_SERVER['HTTP_REFERER'] ?? ''));
if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//')) {
    $next = '/?view=settings';
}
$next = preg_replace('/[?&]saved=[^&]*/', '', $next);
$sep = (strpos($next, '?') === false) ? '?' : '&';
header('Location: ' . $next . $sep . 'saved=1', true, 303);
exit;
