<?php
declare(strict_types=1);

use App\Support\Url;
?>
<div class="ws-maintain">
  <h1 class="ws-settings-title">Обслуживание хаба</h1>
  <p class="ws-desc" style="color:#8a93a3;margin:.25rem 0 1.5rem;">
    Мейнтейнерские функции для репозитория самого хаба. Доступно только мейнтейнеру при включённом «Режиме разработчика».
  </p>

  <section id="maintain-sync" class="ws-settings-section" style="margin-bottom:2rem;"
           data-api-status="<?= htmlspecialchars(Url::to('/api/maintain_git.php?action=status')) ?>"
           data-api-actions="<?= htmlspecialchars(Url::to('/api/maintain_actions.php')) ?>">
    <h2>Синхронизация хаба</h2>
    <p class="ws-desc" style="color:#8a93a3;">Статус по remote, локальный SHA, теги, последние коммиты.</p>
    <div style="margin:.75rem 0;display:flex;gap:.5rem;flex-wrap:wrap;">
      <button type="button" id="maintain-refresh" class="btn btn--ghost">🔄 Проверить статус</button>
      <button type="button" id="maintain-fetch" class="btn btn--ghost">📥 Fetch (все remote)</button>
      <button type="button" id="maintain-multi-push" class="btn btn--primary">🚀 Опубликовать во все remote</button>
    </div>
    <div id="maintain-job" style="margin:.5rem 0;color:#8a93a3;"></div>
    <pre id="maintain-job-log" style="background:#111;color:#ddd;padding:.5rem;border-radius:4px;max-height:20rem;overflow:auto;font-size:.85em;" hidden></pre>
    <div id="maintain-status" style="color:#8a93a3;">Загрузка…</div>
    <div id="maintain-remotes" style="margin-top:.75rem;"></div>

    <h3 style="margin-top:1.5rem;">Создать тег</h3>
    <form id="maintain-tag-create" style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem;">
      <input type="text" id="tag-name" placeholder="v0.1.21" required pattern="[a-zA-Z0-9._-]{1,64}"
             style="padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;min-width:12rem;">
      <input type="text" id="tag-message" placeholder="Описание релиза" required
             style="padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;flex:1;min-width:16rem;">
      <button type="submit" class="btn btn--primary">Создать тег</button>
    </form>

    <h3 style="margin-top:1.5rem;">Теги (последние 30)</h3>
    <div id="maintain-tags"></div>
    <h3 style="margin-top:1rem;">Последние коммиты</h3>
    <div id="maintain-commits"></div>
    <h3 style="margin-top:1rem;">Последние действия мейнтейнера</h3>
    <div id="maintain-actions"></div>
  </section>

  <section class="ws-settings-section" style="margin-bottom:2rem;">
    <h2>Remote'ы хаба</h2>
    <p class="ws-desc" style="color:#8a93a3;">Управление списком remote (добавить/удалить/изменить URL) — в следующих подзадачах.</p>
  </section>

  <p><a href="<?= htmlspecialchars(Url::to('/?view=settings')) ?>">← Назад в настройки</a></p>
</div>
<script type="module" src="<?= htmlspecialchars(Url::to('/assets/js/maintain.js')) ?>?v=3"></script>
