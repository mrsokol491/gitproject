<?php

declare(strict_types=1);

/**
 * Каркас интерфейса v0.3: сайдбар + header + рабочее поле.
 * Виды: home (проекты), hosts (хосты и токены), market (маркетплейс), git-add (клонирование по URL).
 * Легаси-панель удалена: её функции покрыты видами и CLI-скриптами bin/.
 */

$ws_side = $ws_side ?? ['projects' => 0, 'market' => 0, 'hosts' => 0];
$ws_view = $ws_view ?? 'home';
$ws_crumb = $ws_crumb ?? 'Workspace / Проекты';
$ws_pills = $ws_pills ?? '';
$ws_search_ph = $ws_search_ph ?? 'Поиск…';
$ws_view_files = [
    'home'    => __DIR__ . '/home.php',
    'hosts'   => __DIR__ . '/hosts.php',
    'market'  => __DIR__ . '/market.php',
    'git-add' => __DIR__ . '/git-add.php',
    'settings' => __DIR__ . '/settings.php',
    'maintain' => __DIR__ . '/maintain.php',
];
$ws_content = $ws_view_files[$ws_view] ?? $ws_view_files['home'];
$__layoutIsMaintainer = \App\Support\Gate::isMaintainer();
$__layoutDevMode = (bool) \App\Support\Settings::get('dev_mode', false);
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= htmlspecialchars($csrf ?? '') ?>">
<title><?= htmlspecialchars($ws_title ?? 'GitProject Workspace Hub') ?></title>
<link rel="stylesheet" href="/assets/css/tokens.css?v=12">
<link rel="stylesheet" href="/assets/style.css?v=19">
</head>
<body class="ws-body" data-view="<?= htmlspecialchars($ws_view) ?>">

<aside class="ws-side">
  <div class="ws-brand">🚀 GitProject</div>
  <nav class="ws-nav">
    <div class="ws-sec">Workspace</div>
    <a class="ws-item<?= $ws_view === 'home' ? ' ws-item--on' : '' ?>" href="<?= htmlspecialchars(\App\Support\Url::to('/?view=home')) ?>">📁 Проекты <span class="ws-count"><?= (int) $ws_side['projects'] ?></span></a>
    <button type="button" class="ws-item ws-item--action<?= $ws_view === 'git-add' ? ' ws-item--on' : '' ?>" id="nav-git-add">➕ Добавить git</button>
    <button type="button" class="ws-item ws-item--action" id="nav-create-project">📁 Создать проект</button>
    <div class="ws-sec">Marketplace</div>
    <a class="ws-item<?= $ws_view === 'market' ? ' ws-item--on' : '' ?>" href="<?= htmlspecialchars(\App\Support\Url::to('/?view=market')) ?>">🛒 Каталог <span class="ws-count"><?= (int) $ws_side['market'] ?></span></a>
    <div class="ws-sec">System</div>
    <a class="ws-item<?= $ws_view === 'settings' ? ' ws-item--on' : '' ?>" href="<?= htmlspecialchars(\App\Support\Url::to('/?view=settings')) ?>">⚙ Настройки</a>
    <?php if ($__layoutIsMaintainer && $__layoutDevMode): ?>
    <a class="ws-item<?= $ws_view === 'maintain' ? ' ws-item--on' : '' ?>" href="<?= htmlspecialchars(\App\Support\Url::to('/?view=maintain')) ?>">🛠 Обслуживание хаба</a>
    <?php endif; ?>
  </nav>
  <div class="ws-hub" id="hub-update">
    <div class="ws-hub-title">Hub</div>
    <div class="ws-hub-text" id="hub-update-text">Загрузка…</div>
    <div class="hub-update-buttons ws-hub-btns">
      <button type="button" class="btn btn--primary ws-hub-btn" id="hub-check" title="Проверить обновления">🔍</button>
      <button type="button" class="btn ws-hub-btn" id="hub-stable" hidden title="Обновить до стабильной">⬇</button>
      <button type="button" class="btn btn--danger ws-hub-btn" id="hub-edge" hidden title="Edge (на свой риск)">⚠</button>
    </div>
    <pre class="hub-log" id="hub-log" hidden></pre>
  </div>
</aside>

<?php
// Пользователь воркспейса: первый не-placeholder из .env.
// Приоритет: *_USER -> *_PROJECT_USER -> *_HUB_USER.
$wsUser = 'local';
$wsEnv = dirname(__DIR__) . '/.env';
if (is_readable($wsEnv)) {
    $wsLines = file($wsEnv, FILE_IGNORE_NEW_LINES) ?: [];
    foreach (['_USER', '_PROJECT_USER', '_HUB_USER'] as $suf) {
        $found = false;
        $re = '/^[A-Z]+' . preg_quote($suf, '/') . '=(.+)$/';
        foreach ($wsLines as $wsLine) {
            if (preg_match($re, $wsLine, $wsM) === 1) {
                $wsU = trim($wsM[1]);
                if ($wsU !== '' && $wsU !== 'placeholder') {
                    $wsUser = $wsU;
                    $found = true;
                    break;
                }
            }
        }
        if ($found) break;
    }
}
?>
<div class="ws-main">
  <header class="ws-head">
    <div class="ws-crumb"><?= $ws_crumb ?></div>
    <div class="ws-pills" id="ws-pills"><?= $ws_pills ?></div>
    <div class="ws-head-right">
      <input type="search" class="ws-search" id="ws-search" placeholder="<?= htmlspecialchars($ws_search_ph) ?>" maxlength="80">
      <a class="ws-gear" href="<?= htmlspecialchars(\App\Support\Url::to('/?view=settings')) ?>" title="Настройки">⚙</a>
      <span class="ws-user">@<?= htmlspecialchars($wsUser, ENT_QUOTES) ?></span>
    </div>
  </header>
  <main class="ws-content">
<?php include $ws_content; ?>
  </main>
</div>

<div class="mp-toast" id="mp-toast" hidden></div>
<script type="module" src="/assets/js/project-page.js?v=19"></script>
<script type="module" src="/assets/js/project-git.js?v=1"></script>
<script type="module" src="/assets/js/workspace.js?v=12"></script>
</body>
</html>