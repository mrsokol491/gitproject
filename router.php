<?php

declare(strict_types=1);

/**
 * Роутер хаба GitProject Workspace (корень workspace).
 * Версия 2.3 от 2026-11-17.
 *
 * Обязанности:
 *  - Basic Auth для LAN: с адресов НЕ loopback требует пароль NETWORK_PASSWORD
 *    из .env; с 127.0.0.1 / ::1 — без пароля;
 *  - отдаёт сам хаб: / и /assets/* (return false -> файл исполняет php -S);
 *  - легаси-панель: /panel.php -> public/panel.php;
 *  - маркетплейс: /marketplace... -> public/marketplace.php;
 *  - проксирует /<slug>/... в projects/<slug>/<docroot>/...;
 *  - передаёт HUB_ROOT чтобы docroot-лицо клона хаба показывало workspace хаба;
 *  - docroot: public/ первым, legacy-кандидаты временно с записью в error-log;
 *  - запрещает прямой доступ к служебному: .env, bin/, data/, projects/, lib/, config/, views/, *.md;
 *  - защита от path traversal через realpath-проверки.
 *
 * Запуск (systemd):
 *   php -S 0.0.0.0:8000 -t ~/gitproject ~/gitproject/router.php
 */

// --- Пути хаба --------------------------------------------------------------
$hubRoot      = __DIR__;
$projectsRoot = $hubRoot . '/projects';
$envFile      = $hubRoot . '/.env';

$docrootCandidates = ['public', 'Project', 'project', 'www', 'web', 'html'];

// --- Запрошенный путь без query ---------------------------------------------
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri = is_string($uri) ? rawurldecode($uri) : '/';
$uri = (string) (preg_replace('#/+#', '/', $uri) ?? '/');

// APP_BASE_PATH: префикс хаба для App\Support\Url.
// Покрывает /hub/, /hub/project/<slug>/ и любые будущие ветки хаба.
// Ветки /hub/app/<slug> и /<slug> ниже перезапишут его своим префиксом.
$_SERVER['APP_BASE_PATH'] = ($uri === '/hub' || str_starts_with($uri, '/hub/')) ? '/hub' : '';

// API и админка хаба могут приходить с префиксом /hub/ (через nginx)
if (str_starts_with($uri, '/hub/api/')) {
    $uri = '/api/' . substr($uri, 9);
} elseif ($uri === '/hub/admin.php') {
    $uri = '/admin.php';
} elseif ($uri === '/hub/assets' || str_starts_with($uri, '/hub/assets/')) {
    $uri = '/assets' . substr($uri, 11);
}

// --- 0) Доступ: реальный IP за nginx, Basic Auth для LAN, CSRF для записи -----
require_once __DIR__ . '/src/autoload.php';
if (!\App\Support\Gate::handle($envFile, $uri)) {
    return true;
}
// --- 1) Сам хаб: / и /assets/* ----------------------------------------------
if ($uri === '/' || $uri === '/index.php') {
    $file = __DIR__ . '/index.php';
    if (is_file($file)) {
        $_SERVER['SCRIPT_FILENAME'] = $file;
        require $file;
        return true;
    }
    return false;
}
if ($uri === '/assets' || str_starts_with($uri, '/assets/')) {
    $assetsRoot = realpath(__DIR__ . '/assets');
    $rel        = $uri === '/assets' ? '' : ltrim(substr($uri, 7), '/');
    $real       = $assetsRoot !== false ? realpath($assetsRoot . ($rel === '' ? '' : '/' . $rel)) : false;
    if ($assetsRoot === false || $real === false
        || ($real !== $assetsRoot && !str_starts_with($real . '/', $assetsRoot . '/'))) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "404 Not Found\n";
        return true;
    }
    if (is_dir($real)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden\n";
        return true;
    }
    $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'css'         => 'text/css; charset=utf-8',
        'js', 'mjs'   => 'application/javascript; charset=utf-8',
        'json', 'map' => 'application/json; charset=utf-8',
        'svg'         => 'image/svg+xml',
        'png'         => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'gif'         => 'image/gif',
        'webp'        => 'image/webp',
        'ico'         => 'image/x-icon',
        'woff'        => 'font/woff',
        'woff2'       => 'font/woff2',
        'ttf'         => 'font/ttf',
        'txt'         => 'text/plain; charset=utf-8',
        'html', 'htm' => 'text/html; charset=utf-8',
        default       => 'application/octet-stream',
    };
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (string) filesize($real));
    readfile($real);
    return true;
}


// --- 1.5) API и админ-панель хаба (из папки public/) ------------------------
if ($uri === '/admin.php') {
    $file = __DIR__ . '/public/admin.php';
    if (is_file($file)) {
        $_SERVER['SCRIPT_FILENAME'] = $file;
        require $file;
        return true;
    }
}
if (str_starts_with($uri, '/api/')) {
    $file = __DIR__ . '/public' . $uri;
    if (is_file($file)) {
        $_SERVER['SCRIPT_FILENAME'] = $file;
        require $file;
        return true;
    }
}

// --- 1.7) Маркетплейс теперь внутри рабочего поля хаба ----------------------
if ($uri === '/marketplace' || str_starts_with($uri, '/marketplace/')) {
    header('Location: /?view=market', true, 302);
    return true;
}

// --- 2) Запрет прямого доступа к служебным файлам хаба ----------------------
$forbidden = [
    '.env', '.git', '.gitignore',
    'bin', 'data', 'projects', 'lib', 'config', 'views',
    'README.md', 'STANDARD.md', 'gitproject-workspace-guide.md',
];
foreach ($forbidden as $blocked) {
    if ($uri === '/' . $blocked || str_starts_with($uri, '/' . $blocked . '/')) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden\n";
        return true;
    }
}

// --- 2.5) Запрет на доступ к .md файлам -------------------------------------
if (str_ends_with($uri, '.md') && !str_starts_with($uri, '/api/') && !str_starts_with($uri, '/assets/')) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden\n";
    return true;
}

// --- 2.6) Страница проекта в хабе: /hub/project/<slug>/ --------------------
if (str_starts_with($uri, '/hub/project/')) {
    $file = __DIR__ . '/index.php';
    if (is_file($file)) {
        $_SERVER['SCRIPT_FILENAME'] = $file;
        $_SERVER['REQUEST_URI']     = $uri;
        require $file;
        return true;
    }
}

// --- 2.4) Приложения GitProject: /hub/app/<slug>/... ------------------------
if (preg_match('#^/hub/app/([a-z0-9][a-z0-9_-]{0,62})(/.*)?$#', $uri, $m) === 1) {
    $slug = $m[1];
    $relPath = ltrim($m[2] ?? '', '/');
    $realProjects = realpath($projectsRoot);
    $realProject  = realpath($projectsRoot . '/' . $slug);
    if ($realProjects === false || $realProject === false
        || !str_starts_with($realProject . '/', $realProjects . '/')) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "404 Not Found: project missing\n";
        return true;
    }
    $docroot = null;
    foreach ($docrootCandidates as $candidate) {
        $dir = $realProject . '/' . $candidate;
        if (is_dir($dir) && (is_file($dir . '/index.php') || is_file($dir . '/index.html'))) {
            $docroot = realpath($dir) ?: null;
            break;
        }
    }
    if ($docroot === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "404 Not Found: project has no docroot with index\n";
        return true;
    }
    foreach (explode('/', $relPath) as $seg) {
        if ($seg === '..' || $seg === '.git' || $seg === '.env' || $seg === 'data') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo "403 Forbidden\n";
            return true;
        }
    }
    $target = $relPath === '' ? $docroot . '/index.php' : $docroot . '/' . $relPath;
    if (is_dir($target)) {
        $target = rtrim($target, '/') . '/index.php';
    }
    $real = realpath($target);
    if ($real === false || ($real !== $docroot && !str_starts_with($real . '/', $docroot . '/'))) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "404 Not Found\n";
        return true;
    }
    if (is_dir($real)) {
        $real .= '/index.php';
    }
    if (!is_file($real)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "404 Not Found\n";
        return true;
    }
    if (pathinfo($real, PATHINFO_EXTENSION) === 'php') {
        $_SERVER['APP_BASE_PATH']   = '/hub/app/' . $slug;
        $_SERVER['HUB_ROOT']        = $hubRoot;
        $_SERVER['SCRIPT_FILENAME'] = $real;
        $_SERVER['SCRIPT_NAME']     = '/hub/app/' . $slug . '/index.php';
        $_SERVER['PHP_SELF']        = $_SERVER['SCRIPT_NAME'];
        chdir(dirname($real));
        require $real;
        return true;
    }
    $ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'css'         => 'text/css; charset=utf-8',
        'js', 'mjs'   => 'application/javascript; charset=utf-8',
        'json', 'map' => 'application/json; charset=utf-8',
        'svg'         => 'image/svg+xml',
        'png'         => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'gif'         => 'image/gif',
        'webp'        => 'image/webp',
        'ico'         => 'image/x-icon',
        'woff'        => 'font/woff',
        'woff2'       => 'font/woff2',
        'ttf'         => 'font/ttf',
        'txt'         => 'text/plain; charset=utf-8',
        'html', 'htm' => 'text/html; charset=utf-8',
        'pdf'         => 'application/pdf',
        default       => 'application/octet-stream',
    };
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (string) filesize($real));
    readfile($real);
    return true;
}
// --- 2.5) Хаб-роутер: /hub/... -> корневой index.php ----------------------
if ($uri === '/hub' || str_starts_with($uri, '/hub/')) {
    $file = $hubRoot . '/index.php';
    if (is_file($file)) {
        $_SERVER['APP_BASE_PATH']    = '/hub';
        $_SERVER['HUB_ROOT']         = $hubRoot;
        $_SERVER['SCRIPT_FILENAME']  = $file;
        $_SERVER['SCRIPT_NAME']      = '/index.php';
        $_SERVER['PHP_SELF']         = $uri;
        require $file;
        return true;
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "404 Not Found: hub index.php missing\n";
    return true;
}

// --- 3) Разбор /<slug>/<path...> --------------------------------------------
$parts   = explode('/', trim($uri, '/'));
$slug    = (string) ($parts[0] ?? '');
$relPath = implode('/', array_slice($parts, 1));

if (preg_match('/^[a-z0-9][a-z0-9_-]{0,62}$/', $slug) !== 1) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "404 Not Found\n";
    return true;
}

// --- 4) Проект существует и лежит строго внутри projects/ -------------------
$realProjects = realpath($projectsRoot);
$realProject  = realpath($projectsRoot . '/' . $slug);
if ($realProjects === false || $realProject === false
    || !str_starts_with($realProject . '/', $realProjects . '/')) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "404 Not Found: project missing\n";
    return true;
}

// --- 5) Docroot: public/ первым, legacy — временно --------------------------
$docroot = null;
foreach ($docrootCandidates as $candidate) {
    $dir = $realProject . '/' . $candidate;
    if (is_dir($dir) && (is_file($dir . '/index.php') || is_file($dir . '/index.html'))) {
        $docroot = realpath($dir) ?: null;
        if ($candidate !== 'public') {
            error_log(sprintf(
                'HUB: legacy docroot "%s" у проекта "%s" — требуется миграция на public/',
                $candidate,
                $slug
            ));
        }
        break;
    }
}
if ($docroot === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "404 Not Found: project has no docroot with index\n";
    return true;
}

if ($relPath === '' && !str_ends_with($uri, '/')) {
    header('Location: /' . $slug . '/', true, 301);
    return true;
}

// --- 6) Целевой файл внутри docroot ------------------------------------------
$target = ($relPath === '') ? $docroot . '/index.php' : $docroot . '/' . $relPath;
$real   = realpath($target);

if ($real === false
    || ($real !== $docroot && !str_starts_with($real . '/', $docroot . '/'))) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "404 Not Found\n";
    return true;
}
if (is_dir($real)) {
    $real .= '/index.php';
    if (!is_file($real)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "404 Not Found\n";
        return true;
    }
}

// --- 7) Статику отдаём сами (URI проекта не совпадает с путём на диске) ------
$ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
if ($ext !== 'php') {
    $mime = match ($ext) {
        'css'         => 'text/css; charset=utf-8',
        'js', 'mjs'   => 'application/javascript; charset=utf-8',
        'json', 'map' => 'application/json; charset=utf-8',
        'svg'         => 'image/svg+xml',
        'png'         => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'gif'         => 'image/gif',
        'webp'        => 'image/webp',
        'ico'         => 'image/x-icon',
        'woff'        => 'font/woff',
        'woff2'       => 'font/woff2',
        'ttf'         => 'font/ttf',
        'txt'         => 'text/plain; charset=utf-8',
        'html', 'htm' => 'text/html; charset=utf-8',
        'pdf'         => 'application/pdf',
        default       => 'application/octet-stream',
    };
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (string) filesize($real));
    readfile($real);
    return true;
}

// --- 8) PHP проекта исполняем в его docroot ----------------------------------
$_SERVER['APP_BASE_PATH']   = '/' . $slug;
$_SERVER['HUB_ROOT']        = $hubRoot;
$_SERVER['SCRIPT_FILENAME'] = $real;
$_SERVER['SCRIPT_NAME']     = '/' . $slug . '/' . ltrim($relPath, '/');
$_SERVER['PHP_SELF']        = $_SERVER['SCRIPT_NAME'];

chdir(dirname($real));
require $real;
return true;