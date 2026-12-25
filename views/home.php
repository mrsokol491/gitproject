<?php

declare(strict_types=1);

/**
 * Вид home: таблица проектов; страница проекта — один живой блок сравнения с сервером
 * внутри панели информации (без дублирующего статического блока и без верхнего баннера).
 * Пустой список: CTA на существующих классах btn/btn--primary (без новых CSS-сущностей).
 */

if ($project === null): ?>
<section class="ws-table-wrap">
  <table class="ws-table">
    <thead>
      <tr>
        <th class="ws-th-name">NAME</th>
        <th>STATE</th>
        <th>TYPE</th>
        <th>SIZE</th>
        <th>UPDATED</th>
        <th class="ws-th-act">ACTIONS</th>
      </tr>
    </thead>
    <?php if ($projects === []): ?>
      <tbody>
        <tr><td colspan="6" class="ws-empty">📂 В projects/ пока нет репозиториев. <a class="btn btn--primary" href="<?= htmlspecialchars(\App\Support\Url::to('/?view=git-add')) ?>" id="empty-go-add">➕ Добавить git</a></td></tr>
      </tbody>
    <?php else: ?>
      <?php foreach (['PHP', 'Node.js', 'unknown'] as $grp): ?>
        <?php $rows = array_values(array_filter($projects, static fn(array $p): bool => $p['type'] === $grp)); if ($rows === []) { continue; } ?>
        <tbody class="ws-tbody" data-group="<?= htmlspecialchars($grp) ?>">
          <tr class="ws-group" data-group="<?= htmlspecialchars($grp) ?>">
            <td colspan="6">
              <button type="button" class="ws-group-btn" data-group="<?= htmlspecialchars($grp) ?>">
                <span class="ws-arrow">▾</span> <?= htmlspecialchars($grp) ?> <span class="ws-count"><?= count($rows) ?></span>
              </button>
            </td>
          </tr>
          <?php foreach ($rows as $p): ?>
            <?php $state = $p['synced'] === true ? 'synced' : ($p['synced'] === false ? 'behind' : 'none'); ?>
            <tr class="ws-row"
                data-group="<?= htmlspecialchars($grp) ?>"
                data-state="<?= $state ?>"
                data-name="<?= htmlspecialchars($p['name']) ?>"
                data-desc="<?= htmlspecialchars($p['description']) ?>"
                data-slug="<?= htmlspecialchars($p['name']) ?>"
                data-page="<?= htmlspecialchars($p['page_url']) ?>"
                data-preview="<?= htmlspecialchars($p['entry_point'] ?? '') ?>"
                data-remote="<?= htmlspecialchars($p['git_remote'] ?? '') ?>">
              <td class="ws-cell-name">
                <span class="ws-ico"><?= $p['type'] === 'PHP' ? '🐘' : ($p['type'] === 'Node.js' ? '🟨' : '📦') ?></span>
                <span class="ws-namebox">
                  <a class="ws-name" href="<?= htmlspecialchars($p['page_url']) ?>"><?= htmlspecialchars($p['name']) ?></a>
                  <span class="ws-sub"><?= htmlspecialchars($p['description'] !== '' ? $p['description'] : 'без описания') ?></span>
                </span>
              </td>
              <td>
                <span class="ws-dot ws-dot--<?= $state ?>"></span><span class="ws-state"><?= $state === 'synced' ? 'Синхронизирован' : ($state === 'behind' ? 'Есть обновления' : 'Нет данных') ?></span>
              </td>
              <td><span class="badge badge--<?= str_replace(['.', ' '], '-', strtolower($p['type'])) ?>"><?= htmlspecialchars($p['type']) ?></span></td>
              <td class="ws-dim"><?= htmlspecialchars($p['size_human']) ?></td>
              <td class="ws-dim" title="<?= htmlspecialchars($p['modified_full']) ?>"><?= htmlspecialchars($p['modified']) ?></td>
              <td class="ws-cell-act">
                <?php if ($p['entry_point'] !== null): ?>
                  <button type="button" class="ws-act" data-act="preview" title="Открыть проект">👁</button>
                <?php else: ?>
                  <button type="button" class="ws-act" disabled title="Нет docroot с index">👁</button>
                <?php endif; ?>
                <button type="button" class="ws-act" data-act="pull" title="Получить с Git-сервера">⬇</button>
                <button type="button" class="ws-act" data-act="push" title="Загрузить на Git-сервер">⬆</button>
                <button type="button" class="ws-act" data-act="export" title="Экспорт zip">📦</button>
                <button type="button" class="ws-act ws-act--danger" data-act="delete" title="Удалить локально">🗑</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php endforeach; ?>
    <?php endif; ?>
  </table>
</section>
<footer class="ws-foot">Состояние синхронизации — по tracking-ссылкам последнего fetch каждого проекта. Точное сравнение — на странице проекта.</footer>

<?php else: ?>
  <header class="project-header">
    <h1 class="project-title"><span class="dot dot--<?= $project['dot'] ?>"></span><?= htmlspecialchars($project['name']) ?></h1>
  </header>
  <nav class="pg-tabs" id="pg-tabs" role="tablist" data-slug="<?= htmlspecialchars($project['name']) ?>" aria-label="Разделы проекта">
    <button type="button" class="pg-tab-btn" data-pg-tab="overview" role="tab">Обзор</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="sync" role="tab">Синхронизация</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="commit" role="tab">Коммит</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="branches" role="tab">Ветки</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="tags" role="tab">Теги</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="history" role="tab">История</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="rollback" role="tab">Откат</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="undo" role="tab">Undo</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="files" role="tab">Файлы</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="meta" role="tab">Метаданные</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="badges" role="tab">Бейджи</button>
    <button type="button" class="pg-tab-btn" data-pg-tab="danger" role="tab">Опасная зона</button>
  </nav>
  <p class="pg-hint" id="pg-hint"></p>
  <section class="pg-tab" id="pg-tab-badges" role="tabpanel" hidden>
    <h3 class="action-group-title">Бейджи для README</h3>
    <div id="project-badges"></div>
  </section>
  <section class="pg-tab" id="pg-tab-overview" role="tabpanel">
    <div class="pg-dyn" id="pg-overview">Загрузка…</div>
    <div class="pg-ops">
      <h3 class="action-group-title">Последние операции</h3>
      <label class="pg-ops-filter"><input type="checkbox" id="pg-ops-errors"> только ошибки</label>
      <div id="pg-ops-list"></div>
    </div>
  </section>
  <section class="pg-tab" id="pg-tab-sync" role="tabpanel" hidden>
    <div class="pg-form" id="pg-sync-extra">
      <h3 class="action-group-title">Расширенная синхронизация</h3>
      <button type="button" class="btn btn--primary" id="pg-push-all" title="Фоновый job: gitproject-sync.sh &lt;slug&gt; --all; прогресс и лог ниже">Опубликовать во все remote (фон)</button>
      <span class="pg-soon" id="pg-push-all-state"></span>
      <pre class="hub-log" id="pg-push-all-log" hidden></pre>
      <div id="pg-remote-table"></div>
      <input type="text" id="pg-remote-add-name" maxlength="60" placeholder="Имя нового remote">
      <input type="text" id="pg-remote-add-url" maxlength="300" placeholder="URL (https://…)">
      <button type="button" class="btn" id="pg-remote-add" title="git remote add &lt;имя&gt; &lt;url&gt;">Добавить remote</button>
      <pre class="hub-log" id="pg-remote-log" hidden></pre>
    </div>
  </section>
  <section class="pg-tab" id="pg-tab-commit" role="tabpanel" hidden>
    <div class="pg-form">
      <label class="info-label" for="pg-commit-msg">Сообщение коммита</label>
      <textarea id="pg-commit-msg" rows="3" maxlength="2000"></textarea>
      <label class="pg-ops-filter"><input type="checkbox" id="pg-commit-all" checked> все изменённые файлы</label>
      <label class="pg-ops-filter"><input type="checkbox" id="pg-commit-publish" checked> сразу опубликовать на все remote</label>
      <div id="pg-commit-files"></div>
      <label class="pg-ops-filter"><input type="checkbox" id="pg-commit-gitid" disabled> nickname из GitID (нет сессии)</label>
      <input type="text" id="pg-commit-name" maxlength="100" placeholder="Имя автора (пусто = gitconfig)">
      <input type="text" id="pg-commit-email" maxlength="200" placeholder="Email автора (пусто = gitconfig)">
      <button type="button" class="btn btn--primary" id="pg-commit-do" title="git add (все или выбранные) + git commit -m">Закоммитить</button>
      <pre class="hub-log" id="pg-commit-log" hidden></pre>
      <h3 class="action-group-title">Git notes</h3>
      <input type="text" id="pg-note-sha" maxlength="40" placeholder="sha коммита">
      <textarea id="pg-note-msg" rows="2" maxlength="2000" placeholder="Текст notes"></textarea>
      <button type="button" class="btn" id="pg-note-add" title="git notes add -f на SHA коммита">Добавить notes</button>
      <button type="button" class="btn" id="pg-note-show" title="git notes show для SHA">Показать notes</button>
      <button type="button" class="btn" id="pg-note-push" title="git push refs/notes/* на все remote">Опубликовать notes</button>
      <pre class="hub-log" id="pg-note-out" hidden></pre>
    </div>
  </section>
  <section class="pg-tab" id="pg-tab-branches" role="tabpanel" hidden>
    <div class="pg-form">
      <div id="pg-branch-list"></div>
      <input type="text" id="pg-branch-name" maxlength="100" placeholder="Имя новой ветки">
      <button type="button" class="btn" id="pg-branch-create" title="git branch &lt;имя&gt;">Создать ветку</button>
      <button type="button" class="btn" id="pg-branch-refresh" title="Обновить список веток">Обновить список</button>
      <pre class="hub-log" id="pg-branch-log" hidden></pre>
    </div>
  </section>
  <section class="pg-tab" id="pg-tab-tags" role="tabpanel" hidden>
    <div class="pg-form">
      <div id="pg-tag-list"></div>
      <input type="text" id="pg-tag-name" maxlength="100" placeholder="Имя тега (1.2.3)">
      <input type="text" id="pg-tag-msg" maxlength="2000" placeholder="Сообщение аннотации">
      <label class="pg-ops-filter"><input type="checkbox" id="pg-tag-publish" checked> сразу опубликовать на все remote</label>
      <button type="button" class="btn" id="pg-tag-create" title="git tag -a &lt;имя&gt; -m &lt;сообщение&gt;">Создать аннотированный тег</button>
      <button type="button" class="btn" id="pg-tag-refresh" title="Обновить список тегов">Обновить список</button>
      <pre class="hub-log" id="pg-tag-log" hidden></pre>
    </div>
  </section>
  <section class="pg-tab" id="pg-tab-history" role="tabpanel" hidden>
    <div class="pg-form" id="pg-history-extra">
      <h3 class="action-group-title">Diff между коммитами</h3>
      <input type="text" id="pg-diff-from" maxlength="40" placeholder="SHA from">
      <input type="text" id="pg-diff-to" maxlength="40" placeholder="SHA to">
      <button type="button" class="btn" id="pg-diff-show" title="git diff &lt;from&gt; &lt;to&gt;">Показать diff</button>
      <button type="button" class="btn" id="pg-diff-wt" title="git diff HEAD: незакоммиченные изменения">Diff рабочего дерева</button>
      <pre class="hub-log" id="pg-diff-out" hidden></pre>
    </div>
  </section>
  <section class="pg-tab" id="pg-tab-rollback" role="tabpanel" hidden>
    <div class="pg-form">
      <h3 class="action-group-title">Откат на коммит</h3>
      <input type="text" id="pg-rb-sha" maxlength="40" placeholder="SHA коммита">
      <button type="button" class="btn" id="pg-rb-soft" title="reset --soft: SHA в индекс, файлы и рабочий каталог сохранены">reset --soft</button>
      <button type="button" class="btn" id="pg-rb-mixed" title="reset --mixed: сброс индекса до SHA, изменения остаются в рабочем каталоге">reset --mixed</button>
      <button type="button" class="btn btn--danger" id="pg-rb-hard" title="ОПАСНО: уничтожает незакоммиченные изменения; требует YES">reset --hard</button>
      <button type="button" class="btn" id="pg-rb-revert" title="git revert: отмена коммита созданием нового">revert (новый коммит)</button>
      <button type="button" class="btn" id="pg-rb-cherry" title="git cherry-pick: перенос коммита в текущую ветку">cherry-pick</button>
      <pre class="hub-log" id="pg-rb-log" hidden></pre>
      <h3 class="action-group-title">Stash</h3>
      <div id="pg-stash-list"></div>
      <input type="text" id="pg-stash-msg" maxlength="500" placeholder="Сообщение stash">
      <button type="button" class="btn" id="pg-stash-save" title="git stash push -m &lt;сообщение&gt;">Сохранить в stash</button>
      <pre class="hub-log" id="pg-stash-log" hidden></pre>
    </div>
  </section>
  <section class="pg-tab" id="pg-tab-undo" role="tabpanel" hidden><div class="pg-dyn" id="pg-reflog">Загрузка…</div></section>
  <section class="pg-tab" id="pg-tab-files" role="tabpanel" hidden></section>
  <section class="pg-tab" id="pg-tab-meta" role="tabpanel" hidden>
    <div class="pg-form">
      <h3 class="action-group-title">composer.json из шаблона</h3>
      <select id="pg-cmt-tpl">
        <option value="library">library</option>
        <option value="project">project</option>
        <option value="minimal">minimal</option>
      </select>
      <input type="text" id="pg-cmt-vendor" maxlength="60" placeholder="vendor (по умолчанию app)">
      <input type="text" id="pg-cmt-package" maxlength="60" placeholder="package (пусто = slug)">
      <input type="text" id="pg-cmt-ns" maxlength="100" placeholder="Namespace (App)">
      <input type="text" id="pg-cmt-desc" maxlength="500" placeholder="Описание">
      <label class="pg-ops-filter"><input type="checkbox" id="pg-cmt-overwrite"> перезаписать существующий composer.json</label>
      <button type="button" class="btn btn--primary" id="pg-cmt-create" title="Создать composer.json из шаблона; перезапись требует галочки и YES">Создать composer.json</button>
      <pre class="hub-log" id="pg-cmt-out" hidden></pre>
    </div>
    <div class="pg-form" id="pg-license-block" style="margin-top:1.5rem;">
      <h3 class="action-group-title">Лицензия (LICENSE)</h3>
      <div id="pg-license-status" class="pg-desc">Проверка…</div>
      <select id="pg-lic-tpl">
        <option value="">— выберите лицензию —</option>
      </select>
      <div id="pg-lic-desc" class="pg-desc" style="margin:.25rem 0;"></div>
      <input type="text" id="pg-lic-author" maxlength="200" placeholder="Автор (Copyright (c) YEAR AUTHOR)" hidden>
      <input type="text" id="pg-lic-year" maxlength="4" placeholder="Год (пусто = текущий)" hidden>
      <label class="pg-ops-filter"><input type="checkbox" id="pg-lic-overwrite"> перезаписать существующий LICENSE</label>
      <label class="pg-ops-filter"><input type="checkbox" id="pg-lic-publish" checked> сразу опубликовать на все remote</label>
      <button type="button" class="btn btn--primary" id="pg-lic-create">Создать LICENSE</button>
      <pre class="hub-log" id="pg-lic-out" hidden></pre>
    </div>
  </section>
  <section class="pg-tab" id="pg-tab-danger" role="tabpanel" hidden></section>

  <section class="project-info">
    <?php if ($project['description'] !== ''): ?>
    <div class="info-row"><span class="info-label">Описание</span><span class="info-value"><?= htmlspecialchars($project['description']) ?></span></div>
    <?php endif; ?>
    <div class="info-row"><span class="info-label">Тип</span><span class="info-value"><?= htmlspecialchars($project['type']) ?></span></div>
    <?php if ($project['version'] !== null): ?>
    <div class="info-row"><span class="info-label">Версия</span><span class="info-value"><?= htmlspecialchars($project['version']) ?></span></div>
    <?php endif; ?>
    <div class="info-row"><span class="info-label">Docroot</span><span class="info-value"><?= $project['docroot'] !== null ? htmlspecialchars($project['docroot']) . '/' : 'none' ?></span></div>
    <div class="info-row"><span class="info-label">Размер</span><span class="info-value"><?= htmlspecialchars($project['size_human']) ?></span></div>
    <div class="info-row"><span class="info-label">Обновлено</span><span class="info-value"><?= htmlspecialchars($project['modified_full']) ?></span></div>
    <hr class="info-divider">
    <div class="remote-badges" id="remote-badges"></div>
    <div id="proj-update">
      <div class="hosts-head">
        <span class="info-label">Сравнение с сервером</span>
        <button type="button" class="btn btn--primary" id="proj-check">🔍 Проверить сервер</button>
      </div>
      <div id="proj-update-text">Загрузка…</div>
      <div class="hub-update-buttons">
        <button type="button" class="btn" id="proj-pull" hidden>⬇ Обновить из сервера</button>
        <button type="button" class="btn" id="proj-push" hidden>⬆ Опубликовать на сервер</button>
      </div>
      <pre class="hub-log" id="proj-log" hidden></pre>
    </div>
  </section>

  <section class="project-actions">
    <div class="action-group">
      <h3 class="action-group-title">Интеграция и статус</h3>
      <div class="action-buttons">
        <button type="button" class="btn btn--primary" data-op="pull" hidden>⬇ Получить версию с Git-сервера</button>
        <button type="button" class="btn" data-op="push" hidden>⬆ Загрузить локальную версию на Git-сервер</button>
        <button type="button" class="btn" data-op="merge">🔀 Merge (все remote)</button>
        <button type="button" class="btn" id="git-status">📊 Статус репозитория</button>
      </div>
      <div class="status-box" id="status-box" hidden></div>
      <pre class="hub-log" id="git-log" hidden></pre>
    </div>
    <div class="action-group">
      <h3 class="action-group-title">Просмотр</h3>
      <div class="action-buttons">
        <?php if ($project['entry_point'] !== null): ?>
          <a href="<?= htmlspecialchars($project['entry_point']) ?>" class="btn" target="_blank" rel="noopener">🌐 Открыть проект для визуального отображения</a>
        <?php else: ?>
          <button type="button" class="btn" disabled>🌐 Открыть проект для визуального отображения</button>
        <?php endif; ?>
      </div>
    </div>
    <div class="action-group">
      <h3 class="action-group-title">Информация</h3>
      <div class="action-buttons">
        <button type="button" class="btn" id="show-commits">📜 Просмотр логов коммитов</button>
        <button type="button" class="btn" id="export-project">📦 Экспорт проекта (zip)</button>
        <button type="button" class="btn" id="fm-open">📁 Файловый менеджер</button>
      </div>
      <div class="commits-list" id="commits-list" hidden></div>
      <div class="fm-box" id="fm-box" hidden>
        <div class="fm-crumbs" id="fm-crumbs"></div>
        <button type="button" class="btn fm-back" id="fm-back" hidden>← К списку</button>
        <div class="fm-list" id="fm-list"></div>
        <pre class="fm-view" id="fm-view" hidden></pre>
      </div>
    </div>
    <div class="action-group">
      <h3 class="action-group-title">Настройки</h3>
      <div class="action-buttons">
        <button type="button" class="btn" id="edit-desc">✏️ Изменить описание проекта</button>
        <button type="button" class="btn" id="edit-meta">⚙️ Редактировать мета-данные</button>
      </div>
      <div class="desc-form" id="desc-form" hidden>
        <textarea id="desc-input" rows="3" maxlength="500"><?= htmlspecialchars($project['description']) ?></textarea>
        <button type="button" class="btn btn--primary" id="save-desc">Сохранить</button>
      </div>
      <div class="desc-form" id="meta-form" hidden>
        <input type="text" id="meta-version" maxlength="50" placeholder="Версия (1.2.3)">
        <input type="url" id="meta-homepage" maxlength="200" placeholder="Homepage (https://…)">
        <input type="text" id="meta-license" maxlength="100" placeholder="Лицензия (MIT)">
        <input type="text" id="meta-keywords" maxlength="1100" placeholder="Keywords через запятую">
        <button type="button" class="btn btn--primary" id="save-meta">Сохранить мета-данные</button>
      </div>
    </div>
    <div class="action-group action-group--danger">
      <h3 class="action-group-title">Опасная зона</h3>
      <div class="action-buttons">
        <button type="button" class="btn btn--danger" id="delete-local">🗑 Удалить локально</button>
      </div>
      <p class="action-hint">Удаление репозитория с хоста выполняется только в Web-UI хоста. Локальное удаление необратимо.</p>
    </div>
  </section>
<?php endif; ?>