<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Доступ к хабу.
 *
 * 1. Реальный IP: nginx проксирует с 127.0.0.1, поэтому REMOTE_ADDR всегда loopback.
 *    Доверяем X-Real-IP / X-Forwarded-For ТОЛЬКО когда пир — loopback.
 * 2. Basic Auth для всех, кроме локали: NETWORK_PASSWORD_HASH (bcrypt).
 *    NETWORK_PASSWORD открытым текстом — fallback с записью в error_log.
 * 3. CSRF для записи в /api/: Sec-Fetch-Site либо Origin/Referer того же хоста.
 *    Токен в JS не нужен, поэтому 575 строк workspace.js не переписываются.
 */
final class Gate
{
    private const LOOPBACK = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
    private const WRITE = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public static function clientIp(): string
    {
        $peer = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!in_array($peer, self::LOOPBACK, true)) {
            return $peer;
        }
        $real = trim((string) ($_SERVER['HTTP_X_REAL_IP'] ?? ''));
        if ($real === '') {
            $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
            $real = trim(explode(',', $xff)[0]);
        }
        return $real !== '' ? $real : $peer;
    }

    public static function isLocal(): bool
    {
        return in_array(self::clientIp(), self::LOOPBACK, true);
    }

    /** true — запрос пропущен; false — ответ уже отправлен, роутер должен выйти. */
    public static function handle(string $envFile, string $uri): bool
    {
        Env::load($envFile);
        if (self::isLocal()) {
            return true;
        }
        if (!self::auth()) {
            return false;
        }
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, self::WRITE, true) && str_starts_with($uri, '/api/') && !self::sameOrigin()) {
            self::deny(403, 'CSRF: запрос не из интерфейса хаба', 'CSRF');
            return false;
        }
        return true;
    }

    private static function auth(): bool
    {
        $hash = Env::get('NETWORK_PASSWORD_HASH');
        $plain = Env::get('NETWORK_PASSWORD');
        if ($plain === 'password_placeholder') {
            $plain = '';
        }
        if ($hash === '' && $plain === '') {
            error_log('HUB: NETWORK_PASSWORD_HASH не задан — доступ из LAN запрещён');
            self::deny(503, 'Пароль LAN не настроен: bin/admin/set-lan-password.sh', 'AUTH_NOT_CONFIGURED');
            return false;
        }
        $sent = $_SERVER['PHP_AUTH_PW'] ?? null;
        if (!is_string($sent) || $sent === '') {
            self::challenge();
            return false;
        }
        $ok = $hash !== '' ? password_verify($sent, $hash) : hash_equals($plain, $sent);
        if (!$ok) {
            error_log('HUB: неверный пароль LAN с ' . self::clientIp());
            self::challenge();
            return false;
        }
        if ($hash === '') {
            error_log('HUB: NETWORK_PASSWORD открытым текстом — выполните bin/admin/set-lan-password.sh');
        }
        return true;
    }

    private static function sameOrigin(): bool
    {
        $site = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        if ($site === 'same-origin') {
            return true;
        }
        if ($site !== '') {
            return false;
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $key) {
            $value = (string) ($_SERVER[$key] ?? '');
            if ($value === '' || $value === 'null') {
                continue;
            }
            $h = parse_url($value, PHP_URL_HOST);
            if (!is_string($h) || $h === '') {
                return false;
            }
            $p = parse_url($value, PHP_URL_PORT);
            $cmp = strtolower($h . (is_int($p) ? ':' . $p : ''));
            return $cmp === $host;
        }
        return false;
    }

    private static function challenge(): void
    {
        header('WWW-Authenticate: Basic realm="GitProject", charset="UTF-8"');
        self::deny(401, 'Требуется пароль LAN', 'UNAUTHORIZED');
    }

    private static function deny(int $status, string $message, string $code): void
    {
        http_response_code($status);
        header('X-Content-Type-Options: nosniff');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (str_starts_with($uri, '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $message, 'error_code' => $code], JSON_UNESCAPED_UNICODE);
            return;
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo $status . ' ' . $message . "\n";
    }
}
