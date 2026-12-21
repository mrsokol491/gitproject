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

  <?php if ($isMaintainer): ?>
  <section class="ws-settings-section" style="margin-bottom:2rem;">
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

  <section class="ws-settings-section" style="margin-bottom:2rem;">
    <h2>Хосты и токены</h2>
    <p class="ws-desc" style="color:#8a93a3;margin:.25rem 0 .75rem;">
      Настройки Git-хостов (GitVerse, GitFlic, GitHub и др.) и токенов для работы с вашими проектами.
    </p>
    <a class="btn btn--ghost" href="<?= htmlspecialchars(Url::to('/?view=hosts')) ?>">🔑 Открыть «Хосты и токены»</a>
  </section>

  <section class="ws-settings-section" style="margin-bottom:2rem;">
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

  <p><a href="<?= htmlspecialchars(Url::to('/?view=home')) ?>">← Назад на главную</a></p>
</div>
<script type="module" src="<?= htmlspecialchars(Url::to('/assets/js/settings.js')) ?>?v=1"></script>
