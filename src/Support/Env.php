<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Чтение .env хаба. Один парсер на весь проект вместо копий в router/views/api.
 * Значения не логируются.
 */
final class Env
{
    /** @var array<string,string> */
    private static array $cache = [];
    private static string $loaded = '';

    public static function load(string $file): void
    {
        if (self::$loaded === $file) {
            return;
        }
        self::$loaded = $file;
        self::$cache = [];
        if (!is_file($file) || !is_readable($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $val = trim(substr($line, $pos + 1));
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                continue;
            }
            if (strlen($val) >= 2 && ($val[0] === '"' || $val[0] === "'") && str_ends_with($val, $val[0])) {
                $val = substr($val, 1, -1);
            }
            self::$cache[$key] = $val;
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        return self::$cache[$key] ?? $default;
    }
}
