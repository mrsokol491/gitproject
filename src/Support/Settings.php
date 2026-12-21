<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Настройки хаба (data/settings.json).
 *
 * Ключи:
 *  - dev_mode (bool): режим разработчика; открывает раздел «Обслуживание хаба»
 *    и мейнтейнерские функции в UI. По умолчанию выключен.
 */
final class Settings
{
    private static ?array $data = null;

    private static function file(): string
    {
        return dirname(__DIR__, 2) . '/data/settings.json';
    }

    private static function load(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }
        $defaults = [
            'dev_mode' => false,
            'hub_beta' => false,
        ];
        $f = self::file();
        if (is_file($f)) {
            $j = json_decode((string) file_get_contents($f), true);
            if (is_array($j)) {
                return self::$data = array_merge($defaults, $j);
            }
        }
        return self::$data = $defaults;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $d = self::load();
        return $d[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $d = self::load();
        $d[$key] = $value;
        self::$data = $d;
        $f = self::file();
        $dir = dirname($f);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($f, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** Сбросить кеш (для тестов/после внешних правок файла). */
    public static function reset(): void
    {
        self::$data = null;
    }
}
