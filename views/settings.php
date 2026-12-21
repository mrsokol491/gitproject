<?php
declare(strict_types=1);

use App\Support\Gate;
use App\Support\Settings;
use App\Support\Url;

$isMaintainer = Gate::isMaintainer();
$devMode = (bool) Settings::get('dev_mode', false);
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
    <p class="ws-desc" style="color:#8a93a3;margin:.25rem 0 .75rem;">
      Текущая версия и кнопки обновления — в боковой панели <strong>Hub</strong> (внизу слева).
      Здесь будут кнопки «Обновить», «Beta-канал» и «Откат» (в следующих подзадачах issue).
    </p>
  </section>

  <p><a href="<?= htmlspecialchars(Url::to('/?view=home')) ?>">← Назад на главную</a></p>
</div>
