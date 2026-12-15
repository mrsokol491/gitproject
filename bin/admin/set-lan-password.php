<?php
declare(strict_types=1);

/**
 * Запись bcrypt-хэша пароля LAN в .env хаба и GitStore.
 * Пароль читается из STDIN, в argv и в логи не попадает.
 * Атомарная запись: tempnam + LOCK_EX + rename (урок php-security).
 */
$root = dirname(__DIR__, 2);
$pw = stream_get_contents(STDIN);
if ($pw === false || strlen($pw) < 8) {
    fwrite(STDERR, "Пароль короче 8 символов или не передан\n");
    exit(1);
}

$hash = password_hash($pw, PASSWORD_BCRYPT);
if (!password_verify($pw, $hash)) {
    fwrite(STDERR, "password_verify не подтвердил хэш\n");
    exit(1);
}

/** Атомарно выставить ключи в .env, сохранив порядок строк и комментарии. */
$apply = static function (string $file, array $set) use (&$ok): void {
    $lines = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];
    foreach ($set as $key => $value) {
        $found = false;
        foreach ($lines as $i => $line) {
            if (str_starts_with(trim($line), $key . '=')) {
                $lines[$i] = $key . '=' . $value;
                $found = true;
            }
        }
        if (!$found) {
            $lines[] = $key . '=' . $value;
        }
    }
    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        fwrite(STDERR, "Не создан каталог: $dir\n");
        $ok = false;
        return;
    }
    $tmp = tempnam($dir, 'env_');
    if ($tmp === false || file_put_contents($tmp, implode("\n", $lines) . "\n", LOCK_EX) === false) {
        fwrite(STDERR, "Ошибка записи: $file\n");
        $ok = false;
        return;
    }
    if (!rename($tmp, $file)) {
        @unlink($tmp);
        fwrite(STDERR, "Ошибка rename: $file\n");
        $ok = false;
        return;
    }
    chmod($file, 0600);
    echo "записано: $file\n";
};

$ok = true;
$apply($root . '/.env', [
    'NETWORK_PASSWORD_HASH' => $hash,
    'NETWORK_PASSWORD' => '',
]);
$apply($root . '/gitstore/.env', [
    'STORE_PASSWORD_HASH' => $hash,
]);

if (!$ok) {
    exit(1);
}
echo "Готово. Basic Auth включён для LAN, plaintext-пароль очищен.\n";
echo "Перезапуск служб не нужен: .env читается на каждый запрос.\n";
