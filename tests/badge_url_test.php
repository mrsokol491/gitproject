<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Support\Badge;

$root = dirname(__DIR__);
$dict = Badge::dictionaries($root);
$base = rtrim((string)$dict['api_base'], '/');

$cases = [
    ['License-Apache_2.0-green', ['subject' => 'License', 'status' => 'Apache 2.0', 'color' => 'green']],
    ['License-Apache%2D2.0-green', ['subject' => 'License', 'status' => 'Apache-2.0', 'color' => 'green']],
    ['PHP-8.3%2B-blue-php', ['subject' => 'PHP', 'status' => '8.3+', 'color' => 'blue', 'icon' => 'php']],
    ['Git-2.30%2B-orange', ['subject' => 'Git', 'status' => '2.30+', 'color' => 'orange']],
    ['SOKOL491-blue-vk', ['subject' => '', 'status' => 'SOKOL491', 'color' => 'blue', 'icon' => 'vk']],
    ['channel-sokol491-gitverse-max?style=plastic', ['subject' => 'channel', 'status' => 'sokol491', 'color' => 'gitverse', 'icon' => 'max', 'style' => 'plastic']],
    ['GitProject-v0.1.18-green?style=plastic', ['subject' => 'GitProject', 'status' => 'v0.1.18', 'color' => 'green', 'style' => 'plastic']],
    ['8.3%2B_(LTS)-blue', ['subject' => '', 'status' => '8.3+ (LTS)', 'color' => 'blue']],
    ["it's_(ok)*!-blue", ['subject' => '', 'status' => "it's (ok)*!", 'color' => 'blue']],
    ['flat%2Dsquare-blue', ['subject' => '', 'status' => 'flat-square', 'color' => 'blue']],
    ['Test-x-purple', ['subject' => 'Test', 'status' => 'x', 'color' => 'purple']],
    ['Test-x-%23ccc', ['subject' => 'Test', 'status' => 'x', 'color' => '#ccc']],
];

$fail = 0;
foreach ($cases as [$expected, $opt]) {
    $got = Badge::buildUrl($opt, $dict);
    $want = $base . '/' . $expected;
    if ($got === $want) {
        echo "PASS  ", $expected, PHP_EOL;
    } else {
        $fail++;
        echo "FAIL  want ", $want, PHP_EOL, "      got  ", $got, PHP_EOL;
    }
}

$spdx = Badge::spdxLabel('Apache-2.0');
if ($spdx === 'Apache 2.0') {
    echo "PASS  SPDX Apache-2.0 -> Apache 2.0", PHP_EOL;
} else {
    $fail++;
    echo "FAIL  SPDX: ", $spdx, PHP_EOL;
}

$ru = Badge::buildUrl([
    'subject' => 'TEST',
    'status' => 'РУССКИЙ',
    'color' => '#007700',
    'style' => 'for-the-badge',
    'label_color' => 'rfblue',
], $dict);
$etalon = $base . '/TEST-РУССКИЙ-%23007700?style=for-the-badge&labelColor=rfblue';
if (rawurldecode($ru) === rawurldecode($etalon)) {
    echo "PASS  кириллица, семантическое совпадение с эталоном", PHP_EOL;
} else {
    $fail++;
    echo "FAIL  кириллица: ", $ru, PHP_EOL;
}

$rejects = [
    ['несуществующий цвет', ['subject' => 'X', 'status' => 'y', 'color' => 'nosuchcolor']],
    ['несуществующая иконка', ['subject' => 'X', 'status' => 'y', 'color' => 'blue', 'icon' => 'gitproject']],
    ['несуществующий стиль', ['subject' => 'X', 'status' => 'y', 'color' => 'blue', 'style' => 'rounded']],
    ['пустое значение', ['subject' => 'X', 'status' => '', 'color' => 'blue']],
    ['длинное значение', ['subject' => 'X', 'status' => str_repeat('a', 41), 'color' => 'blue']],
    ['двойная точка', ['subject' => 'X', 'status' => '1.0..2', 'color' => 'blue']],
    ['слэш в значении', ['subject' => 'X', 'status' => 'MIT/Apache', 'color' => 'blue']],
];
foreach ($rejects as [$label, $opt]) {
    try {
        Badge::buildUrl($opt, $dict);
        $fail++;
        echo "FAIL  не отклонено: ", $label, PHP_EOL;
    } catch (\InvalidArgumentException $e) {
        echo "PASS  отклонено ", $label, ": ", $e->getMessage(), PHP_EOL;
    }
}

// Тесты для allow_hyphen и allow_underscore
if (!($dict['allow_hyphen'] ?? false)) {
    try {
        Badge::buildUrl(['subject' => 'License', 'status' => 'Apache-2.0', 'color' => 'green'], $dict);
        $fail++;
        echo "FAIL  дефис не отклонён при allow_hyphen=false", PHP_EOL;
    } catch (\InvalidArgumentException $e) {
        if (strpos($e->getMessage(), 'дефис') !== false) {
            echo "PASS  отклонено дефис при allow_hyphen=false", PHP_EOL;
        } else {
            $fail++;
            echo "FAIL  неверное сообщение: ", $e->getMessage(), PHP_EOL;
        }
    }
} else {
    echo "SKIP  allow_hyphen=true, тест на отклонение дефиса пропущен", PHP_EOL;
}

if (!($dict['allow_underscore'] ?? false)) {
    try {
        Badge::buildUrl(['subject' => 'X', 'status' => 'a_b', 'color' => 'blue'], $dict);
        $fail++;
        echo "FAIL  подчёркивание не отклонено при allow_underscore=false", PHP_EOL;
    } catch (\InvalidArgumentException $e) {
        if (strpos($e->getMessage(), 'подчёркивание') !== false) {
            echo "PASS  отклонено подчёркивание при allow_underscore=false", PHP_EOL;
        } else {
            $fail++;
            echo "FAIL  неверное сообщение: ", $e->getMessage(), PHP_EOL;
        }
    }
} else {
    echo "SKIP  allow_underscore=true, тест на отклонение подчёркивания пропущен", PHP_EOL;
}

if ($dict['allow_hyphen'] ?? false) {
    try {
        $url = Badge::buildUrl(['subject' => 'License', 'status' => 'Apache-2.0', 'color' => 'green'], $dict);
        if (strpos($url, 'Apache-2.0') !== false || strpos($url, 'Apache%2D2.0') !== false) {
            echo "PASS  дефис разрешён при allow_hyphen=true: ", $url, PHP_EOL;
        } else {
            $fail++;
            echo "FAIL  дефис не сохранился в URL: ", $url, PHP_EOL;
        }
    } catch (\InvalidArgumentException $e) {
        $fail++;
        echo "FAIL  дефис отклонён при allow_hyphen=true: ", $e->getMessage(), PHP_EOL;
    }
} else {
    echo "SKIP  allow_hyphen=false, тест на разрешение дефиса пропущен", PHP_EOL;
}

echo $fail === 0 ? "ALL PASS" : ("FAILURES: " . $fail), PHP_EOL;
exit($fail === 0 ? 0 : 1);
