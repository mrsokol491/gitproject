<?php
declare(strict_types=1);

use App\Support\Url;
?>
<div class="ws-maintain">
  <h1 class="ws-settings-title">Обслуживание хаба</h1>
  <p class="ws-desc" style="color:#8a93a3;margin:.25rem 0 1.5rem;">
    Мейнтейнерские функции для репозитория самого хаба. Доступно только мейнтейнеру при включённом «Режиме разработчика».
  </p>

  <nav class="pg-tabs" id="maintain-tabs" role="tablist" aria-label="Разделы обслуживания">
    <button type="button" class="pg-tab-btn" data-target="maintain-sync" role="tab" aria-selected="true">Синхронизация</button>
    <button type="button" class="pg-tab-btn" data-target="maintain-publish" role="tab" aria-selected="false">Публикация</button>
    <button type="button" class="pg-tab-btn" data-target="maintain-tags-sec" role="tab" aria-selected="false">Теги</button>
    <button type="button" class="pg-tab-btn" data-target="maintain-notes-sec" role="tab" aria-selected="false">Заметки</button>
    <button type="button" class="pg-tab-btn" data-target="maintain-remotes-sec" role="tab" aria-selected="false">Remote'ы</button>
    <button type="button" class="pg-tab-btn" data-target="maintain-actions-sec" role="tab" aria-selected="false">Мейнтейнер</button>
  </nav>

  <section id="maintain-sync" class="ws-settings-section pg-tab" role="tabpanel" style="margin-bottom:2rem;"
           data-api-status="<?= htmlspecialchars(Url::to('/api/maintain_git.php?action=status')) ?>"
           data-api-actions="<?= htmlspecialchars(Url::to('/api/maintain_actions.php')) ?>">
    <h2>Синхронизация хаба</h2>
    <p class="ws-desc" style="color:#8a93a3;">Статус по remote, локальный SHA, теги, последние коммиты.</p>
    <div style="margin:.75rem 0;display:flex;gap:.5rem;flex-wrap:wrap;">
      <button type="button" id="maintain-refresh" class="btn btn--ghost">🔄 Проверить статус</button>
      <button type="button" id="maintain-fetch" class="btn btn--ghost">📥 Fetch (все remote)</button>
    </div>
    <div id="maintain-status" style="color:#8a93a3;">Загрузка…</div>
    <div id="maintain-remotes" style="margin-top:.75rem;"></div>

  </section>

  <section id="maintain-publish" class="ws-settings-section pg-tab" role="tabpanel" hidden style="margin-bottom:2rem;">
    <h2>Публикация хаба</h2>
    <p class="ws-desc" style="color:#8a93a3;">Коммит локальных изменений и публикация во все remote.</p>
    <div style="margin:.75rem 0;display:flex;gap:.5rem;flex-wrap:wrap;">
      <button type="button" id="maintain-multi-push" class="btn btn--primary">🚀 Опубликовать во все remote</button>
    </div>
    <textarea id="maintain-multi-push-message" rows="2" maxlength="2000"
              placeholder="Сообщение коммита (необязательно; пусто — служебное sync: gitproject hub <дата>)"
              style="padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;width:100%;font-family:monospace;margin:.5rem 0;"></textarea>
    <div id="maintain-job" style="margin:.5rem 0;color:#8a93a3;"></div>
    <pre id="maintain-job-log" style="background:#111;color:#ddd;padding:.5rem;border-radius:4px;max-height:20rem;overflow:auto;font-size:.85em;" hidden></pre>
  </section>
  <section id="maintain-tags-sec" class="ws-settings-section pg-tab" role="tabpanel" hidden style="margin-bottom:2rem;">
    <h2>Теги</h2>
    <p class="ws-desc" style="color:#8a93a3;">Создание аннотированных тегов и просмотр последних.</p>
    <h3 style="margin-top:1.5rem;">Создать тег</h3>
    <form id="maintain-tag-create" style="display:flex;flex-direction:column;gap:.5rem;margin-bottom:1rem;">
      <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
        <input type="text" id="tag-name" placeholder="0.1.25" required pattern="[a-zA-Z0-9._-]{1,64}"
               style="padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;min-width:12rem;">
        <button type="button" id="tag-autofill" class="btn" title="Сгенерировать сообщение из коммитов">Автозаполнить</button>
        <button type="submit" class="btn btn--primary">Создать тег</button>
      </div>
      <textarea id="tag-message" rows="6" placeholder="Описание релиза (пусто — сгенерируется из коммитов)"
                style="padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;width:100%;font-family:monospace;"></textarea>
    </form>

    <h3 style="margin-top:1.5rem;">Теги (последние 30)</h3>
    <div id="maintain-tags"></div>
  </section>

  <section id="maintain-actions-sec" class="ws-settings-section pg-tab" role="tabpanel" hidden style="margin-bottom:2rem;">
    <h2>Действия мейнтейнера</h2>
    <p class="ws-desc" style="color:#8a93a3;">Последние операции из лога maintain-actions.log.</p>
    <h3 style="margin-top:1rem;">Последние действия мейнтейнера</h3>
    <div id="maintain-actions"></div>
  </section>

  <section id="maintain-notes-sec" class="ws-settings-section pg-tab" role="tabpanel" hidden style="margin-bottom:2rem;">
    <h2>Заметки к коммитам (git notes)</h2>
    <p class="ws-desc" style="color:#8a93a3;">
      Заметка — отдельное текстовое сообщение, привязанное к коммиту (refs/notes/commits).
      Хранится локально в репозитории хаба; автоматически не пушится — на remote уйдёт только
      отдельным push notes (в следующих подзадачах).
    </p>

    <form id="maintain-note-form" style="display:flex;flex-direction:column;gap:.5rem;margin:.75rem 0;max-width:48rem;">
      <label style="font-size:.9em;color:#aaa;">Коммит
        <select id="note-sha" required
                style="width:100%;padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;margin-top:.25rem;">
          <option value="">— загрузка коммитов… —</option>
        </select>
      </label>
      <label style="font-size:.9em;color:#aaa;">Сообщение заметки
        <textarea id="note-message" rows="3" required maxlength="4000"
                  style="width:100%;padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;margin-top:.25rem;box-sizing:border-box;font-family:inherit;resize:vertical;"></textarea>
      </label>
      <div>
        <button type="submit" class="btn btn--primary">Сохранить заметку</button>
      </div>
    </form>

    <h3 style="margin-top:1rem;">Коммиты и заметки (последние 30)</h3>
    <div id="maintain-notes-list" style="color:#8a93a3;">Загрузка…</div>
  </section>
  <section id="maintain-remotes-sec" class="ws-settings-section pg-tab" role="tabpanel" hidden style="margin-bottom:2rem;">
    <h2>Remote'ы хаба</h2>
    <p class="ws-desc" style="color:#8a93a3;">
      Добавление, удаление и изменение URL remote'ов локального репозитория хаба.
      Push в выбранный remote — кнопкой «Push» в таблице статуса выше (секция «Синхронизация хаба»).
    </p>
    <div id="maintain-remotes-list" style="margin:.75rem 0;color:#8a93a3;">Загрузка…</div>

    <h3 style="margin-top:1.25rem;">Добавить remote</h3>
    <form id="maintain-remote-add" style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.5rem;">
      <input type="text" id="remote-name" placeholder="huggingface" required pattern="[a-zA-Z][a-zA-Z0-9_-]{0,31}"
             style="padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;min-width:12rem;">
      <input type="text" id="remote-url" placeholder="https://huggingface.co/datasets/Sokol491/gitproject.git" required
             style="padding:.4rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;flex:1;min-width:20rem;">
      <button type="submit" class="btn btn--primary">Добавить</button>
    </form>
    <p class="ws-desc" style="color:#8a93a3;font-size:.85em;">
      URL: <code>http://…</code>, <code>https://…</code>, <code>git@…</code> или <code>ssh://…</code>.
      Токены для push берутся из <code>.env</code> через credential helper по домену URL.
      Если хост уже настроен в <code>.env</code>, sync-hub добавит remote автоматически при публикации.
    </p>
  </section>

</div>
<script type="module" src="<?= htmlspecialchars(Url::to('/assets/js/maintain.js')) ?>?v=5"></script>
