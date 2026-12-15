<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Построение URL с учётом APP_BASE_PATH, который выставил роутер.
 *
 * Пример: при APP_BASE_PATH='/hub'
 *   Url::to('/?view=hosts')        → '/hub/?view=hosts'
 *   Url::to('/hub/?view=hosts')    → '/hub/?view=hosts'  (двойной /hub/ не появится)
 *   Url::to('https://example.com') → 'https://example.com' (абсолютные не трогаем)
 *
 * Ограничения:
 * - не работает для протокол-относительных URL (//foo.bar) — используем Url::to() только для внутренних;
 * - не добавляет trailing slash — сохраняем тот, что пришёл от вызывающего кода.
 */
final class Url
{
    public static function base(): string
    {
        $base = (string) ($_SERVER['APP_BASE_PATH'] ?? '');
        return rtrim($base, '/');
    }

    public static function to(string $path): string
    {
        if ($path === '') {
            return self::base() ?: '/';
        }
        if (preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $path) === 1) {
            return $path;
        }
        $base = self::base();
        if ($base === '') {
            return '/' . ltrim($path, '/');
        }
        if (str_starts_with($path, $base . '/') || $path === $base) {
            return $path;
        }
        return $base . '/' . ltrim($path, '/');
    }
}
