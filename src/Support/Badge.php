<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Badge — сборка URL бейджей (issue #24, подзадача 2).
 * Правила кодирования сверены с js/app.js и эталонами tests/README.md репозитория badge.
 */
final class Badge
{
    public static function dictionaries(string $root): array
    {
        $file = $root . '/config/badge.json';
        $raw = is_file($file) ? file_get_contents($file) : false;
        $data = $raw === false ? null : json_decode($raw, true);
        if (!is_array($data) || !isset($data['api_base'])) {
            throw new \RuntimeException('не читается config/badge.json');
        }
        return $data;
    }

    public static function encodeField(string $value): string
    {
        $encoded = rawurlencode($value);
        $encoded = str_replace(
            ['%21', '%2A', '%27', '%28', '%29'],
            ['!', '*', "'", '(', ')'],
            $encoded
        );
        $encoded = str_replace('-', '%2D', $encoded);
        return str_replace('%20', '_', $encoded);
    }

    public static function color(array $dict, string $color): string
    {
        if (in_array($color, $dict['colors'] ?? [], true)) {
            return $color;
        }
        $hex = ltrim($color, '#');
        if (preg_match('/^(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex) === 1) {
            return '#' . strtolower($hex);
        }
        throw new \InvalidArgumentException('недопустимый цвет: ' . $color);
    }

    public static function pick(array $dict, string $key, string $value, string $default): string
    {
        if ($value === '') {
            return $default;
        }
        if (!in_array($value, $dict[$key] ?? [], true)) {
            throw new \InvalidArgumentException('недопустимое значение ' . $key . ': ' . $value);
        }
        return $value;
    }

    public static function spdxLabel(string $spdx): string
    {
        return trim(str_replace('-', ' ', $spdx));
    }

    public static function buildUrl(array $opt, array $dict): string
    {
        $subject = trim((string)($opt['subject'] ?? ''));
        $status = trim((string)($opt['status'] ?? ''));
        if ($status === '') {
            throw new \InvalidArgumentException('значение бейджа пустое');
        }
        if (mb_strlen($subject) > (int)($dict['max_subject'] ?? 40)
            || mb_strlen($status) > (int)($dict['max_status'] ?? 40)) {
            throw new \InvalidArgumentException('превышена длина текста бейджа');
        }
        $bad = [];
        if (str_contains($subject, '..') || str_contains($status, '..')) {
            $bad[] = 'двойная точка';
        }
        if (str_contains($subject, '/') || str_contains($status, '/')
            || str_contains($subject, '\\') || str_contains($status, '\\')) {
            $bad[] = 'слэш';
        }
        if (!($dict['allow_hyphen'] ?? false) && (str_contains($subject, '-') || str_contains($status, '-'))) {
            $bad[] = 'дефис';
        }
        if (!($dict['allow_underscore'] ?? false) && (str_contains($subject, '_') || str_contains($status, '_'))) {
            $bad[] = 'подчёркивание';
        }
        if ($bad !== []) {
            throw new \InvalidArgumentException('не поддерживается сервисом Badge: ' . implode(', ', $bad));
        }
        $color = self::color($dict, (string)($opt['color'] ?? 'grey'));
        $style = self::pick($dict, 'styles', (string)($opt['style'] ?? ''), 'flat');
        $label = self::pick($dict, 'label_colors', (string)($opt['label_color'] ?? ''), 'grey');
        $icon = self::pick($dict, 'icons', (string)($opt['icon'] ?? ''), '');
        $path = $subject === ''
            ? self::encodeField($status) . '-' . self::encodeField($color)
            : self::encodeField($subject) . '-' . self::encodeField($status) . '-' . self::encodeField($color);
        if ($icon !== '') {
            $path .= '-' . $icon;
        }
        $query = [];
        if ($style !== 'flat') {
            $query['style'] = $style;
        }
        if ($label !== 'grey') {
            $query['labelColor'] = $label;
        }
        $url = rtrim((string)$dict['api_base'], '/') . '/' . $path;
        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }
}
