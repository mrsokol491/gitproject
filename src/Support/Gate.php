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
 *    HUB_MAINTAINER_PASSWORD_HASH / HUB_MAINTAINER_PASSWORD — отдельный пароль
 *    мейнтейнера хаба (опционально); даёт доступ как обычный пользователь и
 *    роль мейнтейнера (см. isMaintainer()).
 * 3. Роли: localhost всегда мейнтейнер; LAN с NETWORK_PASSWORD — обычный
 *    пользователь; LAN с HUB_MAINTAINER_PASSWORD — мейнтейнер.
 * 4. CSRF для записи в /api/: Sec-Fetch-Site либо Origin/Referer того же хоста.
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

    /**
     * Мейнтейнер хаба: localhost ИЛИ LAN-пользователь, введший пароль
     * мейнтейнера (HUB_MAINTAINER_PASSWORD_HASH / HUB_MAINTAINER_PASSWORD).
     * Если пароль мейнтейнера не задан — мейнтейнер только с localhost.
     */
    public static function isMaintainer(): bool
    {
        if (self::isLocal()) {
            return true;
        }
        $hash  = Env::get('HUB_MAINTAINER_PASSWORD_HASH');
        $plain = Env::get('HUB_MAINTAINER_PASSWORD');
        if ($plain === 'password_placeholder') {
            $plain = '';
        }
        if ($hash === '' && $plain === '') {
            return false;
        }
        $sent = $_SERVER['PHP_AUTH_PW'] ?? null;
        if (!is_string($sent) || $sent === '') {
            return false;
        }
        return self::passwordMatches($sent, $hash, $plain);
    }

    /**
     * Требует роль мейнтейнера + включённый «Режим разработчика».
     * При отказе — 403 и exit.
     */
    public static function requireMaintainer(): void
    {
        if (!self::isMaintainer()) {
            self::denyMaintainer('Доступ только для мейнтейнера хаба');
        }
        if (!Settings::get('dev_mode', false)) {
            self::denyMaintainer('Режим разработчика выключен (Настройки → Режим разработчика)');
        }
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
        $hash  = Env::get('NETWORK_PASSWORD_HASH');
        $plain = Env::get('NETWORK_PASSWORD');
        $mHash  = Env::get('HUB_MAINTAINER_PASSWORD_HASH');
        $mPlain = Env::get('HUB_MAINTAINER_PASSWORD');
        if ($plain === 'password_placeholder') {
            $plain = '';
        }
        if ($mPlain === 'password_placeholder') {
            $mPlain = '';
        }
        if ($hash === '' && $plain === '' && $mHash === '' && $mPlain === '') {
            error_log('HUB: пароль LAN не настроен — доступ из LAN запрещён');
            self::deny(503, 'Пароль LAN не настроен: bin/admin/set-lan-password.sh', 'AUTH_NOT_CONFIGURED');
            return false;
        }
        $sent = $_SERVER['PHP_AUTH_PW'] ?? null;
        if (!is_string($sent) || $sent === '') {
            self::challenge();
            return false;
        }
        if (self::passwordMatches($sent, $hash, $plain)) {
            if ($hash === '') {
                error_log('HUB: NETWORK_PASSWORD открытым текстом — выполните bin/admin/set-lan-password.sh');
            }
            return true;
        }
        if (self::passwordMatches($sent, $mHash, $mPlain)) {
            return true;
        }
        error_log('HUB: неверный пароль с ' . self::clientIp());
        self::challenge();
        return false;
    }

    private static function passwordMatches(string $sent, string $hash, string $plain): bool
    {
        if ($hash !== '' && password_verify($sent, $hash)) {
            return true;
        }
        if ($plain !== '' && hash_equals($plain, $sent)) {
            return true;
        }
        return false;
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

    private static function denyMaintainer(string $message): void
    {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (str_starts_with($reqUri, '/api/') || str_contains($reqUri, '/hub/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $message, 'error_code' => 'FORBIDDEN_MAINTAINER'], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo "403 $message\n";
        }
        exit;
    }

    private static function deny(int $status, string $message, string $code): void
    {
        http_response_code($status);
        header('X-Content-Type-Options: nosniff');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if (str_starts_with($uri, '/api/') || str_contains($uri, '/hub/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $message, 'error_code' => $code], JSON_UNESCAPED_UNICODE);
            return;
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo $status . ' ' . $message . "\n";
    }
}
