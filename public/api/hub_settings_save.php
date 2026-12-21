<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/autoload.php';

use App\Support\Settings;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$beta = !empty($_POST['hub_beta']);
Settings::set('hub_beta', $beta);

$next = (string) ($_POST['next'] ?? ($_SERVER['HTTP_REFERER'] ?? ''));
if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//')) {
    $next = '/?view=settings';
}
$next = preg_replace('/[?&]saved=[^&]*/', '', $next);
$sep = (strpos($next, '?') === false) ? '?' : '&';
header('Location: ' . $next . $sep . 'saved=1', true, 303);
exit;
