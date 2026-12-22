<?php
declare(strict_types=1);

use App\Support\Gate;
use App\Support\Settings;
use App\Support\Url;

$isMaintainer = Gate::isMaintainer();
$devMode = (bool) Settings::get('dev_mode', false);
$hubBeta = (bool) Settings::get('hub_beta', false);
$saved = isset($_GET['saved']) && $_GET['saved'] === '1';
$currentUrl = Url::to('/?view=settings');
?>
<div class="ws-settings">
  <h1 class="ws-settings-title">Настройки</h1>

  <?php if ($saved): ?>
    <div class="ws-flash ws-flash--ok" style="background:#1f4d2b;color:#d8ffe0;padding:.75rem 1rem;border-radius:6px;margin-bottom:1rem;">
      Настройки сохранены.
    </div>
  <?php endif; ?>

  <?php $firstSettingsTab = $isMaintainer ? 'settings-dev' : 'settings-hosts'; ?>
  <nav class="pg-tabs" id="settings-tabs" role="tablist" aria-label="Разделы настроек">
    <?php if ($isMaintainer): ?>
    <button type="button" class="pg-tab-btn" data-target="settings-dev" role="tab" aria-selected="<?= $firstSettingsTab === 'settings-dev' ? 'true' : 'false' ?>">Режим разработчика</button>
    <?php endif; ?>
    <button type="button" class="pg-tab-btn" data-target="settings-hosts" role="tab" aria-selected="<?= $firstSettingsTab === 'settings-hosts' ? 'true' : 'false' ?>">Хосты и токены</button>
    <button type="button" class="pg-tab-btn" data-target="settings-updates" role="tab" aria-selected="false">Обновления хаба</button>
  </nav>

  <?php if ($isMaintainer): ?>
  <section id="settings-dev" class="ws-settings-section pg-tab" role="tabpanel" <?= $firstSettingsTab === 'settings-dev' ? '' : 'hidden' ?> style="margin-bottom:2rem;">
    <h2>Режим разработчика</h2>
    <p class="ws-desc" style="color:#8a93a3;margin:.25rem 0 .75rem;">
      Включает раздел «Обслуживание хаба» и мейнтейнерские функции в интерфейсе.
      По умолчанию выключен; пользователям хаба раздел не виден.
    </p>
    <form method="post" action="<?= htmlspecialchars(Url::to('/api/settings_save.php')) ?>">
      <input type="hidden" name="next" value="<?= htmlspecialchars($currentUrl) ?>">
      <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;margin-bottom:.75rem;">
        <input type="checkbox" name="dev_mode" value="1" <?= $devMode ? 'checked' : '' ?>>
        <span>Режим разработчика</span>
      </label>
      <button type="submit" class="btn btn--primary">Сохранить</button>
    </form>
  </section>
  <?php endif; ?>

  <section id="settings-hosts" class="ws-settings-section pg-tab" role="tabpanel" <?= $firstSettingsTab === 'settings-hosts' ? '' : 'hidden' ?> style="margin-bottom:2rem;">
    <h2>Хосты и токены</h2>
    <p class="ws-desc" style="color:#8a93a3;margin:.25rem 0 .75rem;">
      Настройки Git-хостов (GitVerse, GitFlic, GitHub и др.) и токенов для работы с вашими проектами.
    </p>
    <p class="mp-stats-note">Конфигурация Git-хостов хранится в <code>config/hosts.json</code>, ключи — в <code>.env</code> (права 600). Правки мгновенно подхватываются скриптами синхронизации.</p>
    <section class="hosts-box">
      <div class="hosts-head">
        <h3 class="hosts-title">Настроенные хосты</h3>
        <button type="button" class="btn btn--primary" id="host-add-open">➕ Добавить хост</button>
      </div>
      <div class="hosts-table-wrap">
        <table class="hosts-table" id="hosts-table">
          <thead>
            <tr><th>ID</th><th>Домен</th><th>Статус</th><th>Реестр</th><th>Ключ</th><th></th></tr>
          </thead>
          <tbody>
            <tr><td colspan="6" class="hosts-empty">Загрузка…</td></tr>
          </tbody>
        </table>
      </div>
      <form class="desc-form host-form" id="host-form" hidden>
        <input type="text" id="hf-id" maxlength="30" placeholder="ID хоста (gitea, codebase…)" required>
        <input type="text" id="hf-domain" maxlength="100" placeholder="Домен (gitea.com)" required>
        <input type="text" id="hf-prefix" maxlength="20" placeholder="Префикс переменных (GITEA)" required>
        <select id="hf-registry">
          <option value="foreign">Реестр: иностранный</option>
          <option value="rf">Реестр: РФ</option>
        </select>
        <select id="hf-scope">
          <option value="BOTH">Область: HUB + PROJECT</option>
          <option value="HUB">Область: HUB</option>
          <option value="PROJECT">Область: PROJECT</option>
        </select>
        <input type="text" id="hf-user" maxlength="60" placeholder="Пользователь (owner)" required>
        <input type="password" id="hf-token" maxlength="300" placeholder="API-токен (пусто = не менять)">
        <div class="host-form-actions">
          <button type="submit" class="btn btn--primary" id="hf-save">Сохранить хост и ключ</button>
          <button type="button" class="btn" id="hf-cancel">Отмена</button>
        </div>
        <p class="mp-msg" id="hf-msg" role="status"></p>
      </form>
    </section>
  </section>

  <section id="settings-updates" class="ws-settings-section pg-tab" role="tabpanel" hidden style="margin-bottom:2rem;">
    <h2>Обновления хаба</h2>
    <div id="settings-hub"
         data-api-version="<?= htmlspecialchars(Url::to('/api/hub_version.php')) ?>"
         data-api-channel="<?= htmlspecialchars(Url::to('/api/hub_settings_save.php')) ?>">
      <p class="ws-desc" style="color:#8a93a3;margin:.25rem 0 .75rem;">
        Текущая версия: <strong id="hub-settings-current">…</strong>.<br>
        Каналы: <span id="hub-settings-channel">…</span>.
      </p>
      <form method="post" action="<?= htmlspecialchars(Url::to('/api/hub_settings_save.php')) ?>" style="margin-bottom:1rem;">
        <input type="hidden" name="next" value="<?= htmlspecialchars($currentUrl) ?>">
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
          <input type="checkbox" name="hub_beta" value="1" <?= $hubBeta ? 'checked' : '' ?>>
          <span>Beta-канал (нестабильные обновления)</span>
        </label>
        <button type="submit" class="btn btn--primary" style="margin-top:.75rem;">Сохранить канал</button>
      </form>
      <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;margin-bottom:.75rem;">
        <button type="button" id="hub-settings-update" class="btn btn--primary">⬇ Обновить</button>
        <button type="button" id="hub-settings-refresh" class="btn btn--ghost">🔍 Проверить обновления</button>
        <select id="hub-settings-rollback-branch" style="padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;min-width:16rem;">
          <option value="">— бэкапы для отката —</option>
        </select>
        <button type="button" id="hub-settings-rollback" class="btn btn--ghost">↩ Откатить</button>
      </div>
      <pre id="hub-settings-log" style="background:#111;color:#ddd;padding:.5rem;border-radius:4px;max-height:20rem;overflow:auto;font-size:.85em;" hidden></pre>
    </div>
  </section>

</div>
<script type="module" src="<?= htmlspecialchars(Url::to('/assets/js/settings.js')) ?>?v=3"></script>
