// project-git.js — issue #15, этап A: вкладки, обзор, операции, reflog (read-only).
const BASE = document.querySelector('meta[name="app-base"]')?.content || '';
const $ = (id) => document.getElementById(id);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const HINTS = {
  overview: 'Состояние репозитория: ветка, HEAD, незакоммиченные изменения, последние коммиты и операции.',
  sync: 'Сравнение с серверами и публикация. «Проверить сервер» обновляет таблицу статусов.',
  commit: 'Сообщение, выбор файлов (add), автор коммита и git notes. Секреты (.env, *.pem, sqlite, логи) в коммит не попадают.',
  branches: 'Список веток, создание, переключение, слияние fast-forward и удаление с подтверждением YES.',
  tags: 'Аннотированные теги: создание с сообщением, публикация на все remote, удаление с подтверждением YES.',
  history: 'Лог коммитов, diff между двумя коммитами и diff незакоммиченных изменений рабочего дерева.',
  rollback: 'reset --soft/--mixed/--hard, revert и cherry-pick по SHA; stash: сохранить, применить, удалить. Hard и drop требуют YES.',
  undo: 'Reflog HEAD: точки отката. Кнопка «Откатиться сюда» выполняет reset --hard на запись reflog (требует YES).',
  files: 'Файловый менеджер, экспорт zip и вход в проект.',
  meta: 'Описание и мета-данные composer.json/package.json.',
  danger: 'Необратимые операции. Каждая требует подтверждения.',
};

let csrf = '';
async function gj(action, query = '') {
  if (!csrf) {
    const r = await fetch(`${BASE}/api/project_git.php?action=csrf`).then((x) => x.json());
    csrf = r?.data?.csrf || '';
  }
  return fetch(`${BASE}/api/project_git.php?action=${encodeURIComponent(action)}${query}`).then((x) => x.json());
}

function byTitle(text) {
  return [...document.querySelectorAll('.action-group')]
    .find((g) => g.querySelector('.action-group-title')?.textContent.trim() === text);
}
function moveInto(panelId, nodes) {
  const panel = $(panelId);
  if (!panel) { return; }
  nodes.forEach((n) => { if (n) { panel.appendChild(n); } });
}
function initLayout() {
  moveInto('pg-tab-overview', [document.querySelector('.project-info')]);
  moveInto('pg-tab-sync', [$('remote-badges'), $('proj-update'), byTitle('Интеграция и статус')]);
  moveInto('pg-tab-files', [byTitle('Просмотр'), byTitle('Информация')]);
  moveInto('pg-tab-history', [$('show-commits'), $('commits-list')]);
  moveInto('pg-tab-meta', [byTitle('Настройки')]);
  moveInto('pg-tab-danger', [document.querySelector('.action-group--danger')]);
  const shell = document.querySelector('.project-actions');
  if (shell) { shell.hidden = true; }
}

const loaded = {};
function show(tab) {
  document.querySelectorAll('.pg-tab').forEach((p) => { p.hidden = p.id !== `pg-tab-${tab}`; });
  document.querySelectorAll('.pg-tab-btn').forEach((b) => {
    b.setAttribute('aria-selected', String(b.dataset.pgTab === tab));
  });
  const hint = $('pg-hint');
  if (hint) { hint.textContent = HINTS[tab] || ''; }
  const slug = $('pg-tabs')?.dataset.slug || '';
  if (!slug) { return; }
  if (tab === 'overview' && !loaded.overview) { loaded.overview = true; loadOverview(slug); loadOps(slug); }
  if (tab === 'undo' && !loaded.undo) { loaded.undo = true; loadReflog(slug); }
}

async function loadOverview(slug) {
  const box = $('pg-overview');
  const r = await gj('overview', `&slug=${encodeURIComponent(slug)}`);
  if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
  const d = r.data;
  let html = '<div class="info-row"><span class="info-label">Ветка</span><span class="info-value">' + esc(d.branch) + '</span></div>'
    + '<div class="info-row"><span class="info-label">HEAD</span><span class="info-value"><code>' + esc(d.head) + '</code></span></div>'
    + '<div class="info-row"><span class="info-label">Незакоммичено</span><span class="info-value">' + d.dirty_count + '</span></div>'
    + '<div class="info-row"><span class="info-label">Версия composer</span><span class="info-value">' + esc(d.composer_version ?? '—') + '</span></div>'
    + '<div class="info-row"><span class="info-label">Теги</span><span class="info-value">' + (d.tags.map(esc).join(', ') || '—') + '</span></div>'
    + '<div class="info-row"><span class="info-label">Серверы</span><span class="info-value">' + (d.remotes.map(esc).join(', ') || '—') + '</span></div>';
  if (d.dirty.length) {
    html += '<pre class="hub-log">' + esc(d.dirty.join('\n')) + '</pre>';
  }
  html += '<table><thead><tr><th>Коммит</th><th>Дата</th><th>Тема</th></tr></thead><tbody>'
    + d.commits.map((c) => '<tr><td><code>' + esc(c.sha) + '</code></td><td>' + esc(c.date) + '</td><td>' + esc(c.subject) + '</td></tr>').join('')
    + '</tbody></table>';
  box.innerHTML = html;
}

async function loadOps(slug) {
  const box = $('pg-ops-list');
  const onlyErr = $('pg-ops-errors')?.checked ? '1' : '0';
  const r = await gj('ops_log', `&slug=${encodeURIComponent(slug)}&limit=20&errors_only=${onlyErr}`);
  if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
  const rows = r.data.operations;
  if (!rows.length) { box.innerHTML = '<p class="pg-soon">Операций пока нет.</p>'; return; }
  box.innerHTML = rows.map((o) => '<div class="pg-op-row ' + (o.result === 'ok' ? 'pg-op-ok' : 'pg-op-err') + '">'
    + esc(o.ts) + ' · <strong>' + esc(o.action) + '</strong> · ' + esc(o.result)
    + (o.branch ? ' · ' + esc(o.branch) : '') + (o.sha ? ' @ ' + esc(String(o.sha).slice(0, 7)) : '')
    + (o.stderr ? ' · ' + esc(String(o.stderr).slice(0, 120)) : '') + '</div>').join('');
}

async function loadReflog(slug) {
  const box = $('pg-reflog');
  const r = await gj('reflog_list', `&slug=${encodeURIComponent(slug)}&limit=30`);
  if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
  const rows = r.data.reflog;
  if (!rows.length) { box.innerHTML = '<p class="pg-soon">Reflog пуст.</p>'; return; }
  box.innerHTML = '<table><thead><tr><th>SHA</th><th>Запись</th><th>Действие</th><th></th></tr></thead><tbody>'
    + rows.map((x) => '<tr><td><code>' + esc(x.sha) + '</code></td><td>' + esc(x.entry) + '</td><td>' + esc(x.subject) + '</td><td><button type="button" class="btn btn--danger" data-rl="reset" data-entry="' + esc(x.entry) + '" title="git reset --hard на запись reflog (требует YES)">Откатиться сюда</button></td></tr>').join('')
    + '</tbody></table>';
}

const nav = $('pg-tabs');
if (nav) {
  initLayout();
  nav.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.pg-tab-btn');
    if (btn) { show(btn.dataset.pgTab); }
  });
  $('pg-ops-errors')?.addEventListener('change', () => loadOps(nav.dataset.slug || ''));
  show('overview');
}

// --- issue #15, этап B: коммит, notes, ветки, теги, composer-шаблоны ---
async function gjPost(action, body) {
  if (!csrf) {
    const r = await fetch(`${BASE}/api/project_git.php?action=csrf`).then((x) => x.json());
    csrf = r?.data?.csrf || '';
  }
  return fetch(`${BASE}/api/project_git.php`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
    body: JSON.stringify({ action, csrf, ...body }),
  }).then((x) => x.json());
}
const slugOf = () => $('pg-tabs')?.dataset.slug || '';
const askYes = (msg) => window.prompt(msg + '\nВведите YES для подтверждения:') === 'YES';
function logTo(id, r) {
  const el = $(id);
  if (!el) { return; }
  el.hidden = false;
  el.textContent = r.ok ? '✓ ' + JSON.stringify(r.data ?? {}, null, 1) : '✗ ' + (r.error || 'ошибка');
}
async function loadCommitFiles() {
  const box = $('pg-commit-files');
  if (!box) { return; }
  const r = await gj('status_files', `&slug=${encodeURIComponent(slugOf())}`);
  if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
  box.innerHTML = r.data.files.length
    ? r.data.files.map((f) => '<label class="pg-ops-filter"><input type="checkbox" class="pg-file" value="' + esc(f.path) + '" checked> ' + esc(f.status) + ' ' + esc(f.path) + '</label>').join('')
    : '<p class="pg-soon">Нет незакоммиченных изменений.</p>';
}
async function loadBranches() {
  const box = $('pg-branch-list');
  if (!box) { return; }
  const r = await gj('branch_list', `&slug=${encodeURIComponent(slugOf())}`);
  if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
  box.innerHTML = '<table><thead><tr><th>Ветка</th><th>HEAD</th><th>Действия</th></tr></thead><tbody>'
    + r.data.branches.map((b) => '<tr><td>' + esc(b.name) + (b.current ? ' <strong>(текущая)</strong>' : '') + '</td><td><code>' + esc(b.sha) + '</code></td><td>'
      + (b.current ? '' : '<button type="button" class="btn" data-br="checkout" data-name="' + esc(b.name) + '" title="git checkout: переключиться на ветку">Переключить</button> <button type="button" class="btn" data-br="merge" data-name="' + esc(b.name) + '" title="git merge --ff-only: слить ветку в текущую">Слить (fast-forward)</button> <button type="button" class="btn btn--danger" data-br="delete" data-name="' + esc(b.name) + '" title="git branch -d: удалить ветку (требует YES)">Удалить</button>')
      + '</td></tr>').join('') + '</tbody></table>';
}
async function loadTags() {
  const box = $('pg-tag-list');
  if (!box) { return; }
  const r = await gj('tag_list', `&slug=${encodeURIComponent(slugOf())}`);
  if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
  box.innerHTML = r.data.tags.length
    ? '<table><thead><tr><th>Тег</th><th>HEAD</th><th></th></tr></thead><tbody>'
      + r.data.tags.map((t) => '<tr><td>' + esc(t.name) + '</td><td><code>' + esc(t.sha) + '</code></td><td><button type="button" class="btn" data-tg="push" data-name="' + esc(t.name) + '" title="git push refs/tags/&lt;тег&gt; на все remote">Опубликовать</button> <button type="button" class="btn btn--danger" data-tg="delete" data-name="' + esc(t.name) + '" title="git tag -d: удалить тег (требует YES)">Удалить</button></td></tr>').join('') + '</tbody></table>'
    : '<p class="pg-soon">Тегов нет.</p>';
}
$('pg-commit-do')?.addEventListener('click', async () => {
  const msg = ($('pg-commit-msg')?.value || '').trim();
  if (!msg) { logTo('pg-commit-log', { ok: false, error: 'пустое сообщение коммита' }); return; }
  const body = { slug: slugOf(), message: msg };
  if (!$('pg-commit-all')?.checked) {
    body.files = [...document.querySelectorAll('.pg-file:checked')].map((c) => c.value);
    if (!body.files.length) { logTo('pg-commit-log', { ok: false, error: 'не выбраны файлы' }); return; }
  }
  const nm = ($('pg-commit-name')?.value || '').trim();
  const em = ($('pg-commit-email')?.value || '').trim();
  if (nm && em) { body.author_name = nm; body.author_email = em; }
  if ($('pg-commit-gitid')?.checked) { body.use_gitid = '1'; }
  const r = await gjPost('commit', body);
  logTo('pg-commit-log', r);
  loaded.overview = false;
  loadCommitFiles();
  if (r.ok && $('pg-commit-publish')?.checked) {
    await publishAllToLog('pg-commit-log');
  }
});
async function publishAllToLog(logId) {
  const el = $(logId);
  const note = (t) => { if (el) { el.hidden = false; el.textContent += '\n' + t; } };
  note('→ публикация на все remote (фон)…');
  const s = await fetch(`${BASE}/api/sync_async.php`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ slug: slugOf(), mode: 'all' }),
  }).then((x) => x.json());
  if (!s.ok) { note('✗ ' + (s.error || 'ошибка запуска job')); return; }
  for (let i = 0; i < 120; i++) {
    await new Promise((res) => setTimeout(res, 1500));
    const st = await gj('sync_job_status', `&slug=${encodeURIComponent(slugOf())}`);
    if (!st.ok) { note('✗ ' + st.error); return; }
    if (st.data.status === 'completed') { note('✓ опубликовано на все remote'); return; }
    if (st.data.status === 'failed') { note('✗ публикация с ошибками — подробности во вкладке Синхронизация'); return; }
  }
  note('⚠ публикация затянулась — проверьте вкладку Синхронизация');
}
$('pg-note-add')?.addEventListener('click', async () => {
  logTo('pg-note-out', await gjPost('notes_add', { slug: slugOf(), sha: ($('pg-note-sha')?.value || '').trim(), message: ($('pg-note-msg')?.value || '').trim() }));
});
$('pg-note-show')?.addEventListener('click', async () => {
  const r = await gj('notes_show', `&slug=${encodeURIComponent(slugOf())}&sha=${encodeURIComponent(($('pg-note-sha')?.value || '').trim())}`);
  logTo('pg-note-out', r);
});
$('pg-note-push')?.addEventListener('click', async () => {
  logTo('pg-note-out', await gjPost('notes_push', { slug: slugOf() }));
});
$('pg-branch-create')?.addEventListener('click', async () => {
  logTo('pg-branch-log', await gjPost('branch_create', { slug: slugOf(), name: ($('pg-branch-name')?.value || '').trim() }));
  loadBranches();
});
$('pg-branch-refresh')?.addEventListener('click', loadBranches);
$('pg-branch-list')?.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('[data-br]');
  if (!btn) { return; }
  const name = btn.dataset.name;
  const act = btn.dataset.br;
  if (act === 'delete' && !askYes('Удалить ветку ' + name + '?')) { return; }
  const action = act === 'checkout' ? 'branch_checkout' : act === 'merge' ? 'branch_merge' : 'branch_delete';
  const body = { slug: slugOf(), name };
  if (act === 'delete') { body.confirm = 'YES'; }
  logTo('pg-branch-log', await gjPost(action, body));
  loadBranches();
});
async function tagPush(name) {
  return gjPost('tag_push', { slug: slugOf(), name, remotes: 'all' });
}
$('pg-tag-create')?.addEventListener('click', async () => {
  const name = ($('pg-tag-name')?.value || '').trim();
  const r = await gjPost('tag_create', { slug: slugOf(), name, message: ($('pg-tag-msg')?.value || '').trim() });
  logTo('pg-tag-log', r);
  if (r.ok && $('pg-tag-publish')?.checked) {
    logTo('pg-tag-log', await tagPush(name));
  }
  loadTags();
});
$('pg-tag-refresh')?.addEventListener('click', loadTags);
$('pg-tag-list')?.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('[data-tg]');
  if (!btn) { return; }
  if (btn.dataset.tg === 'push') {
    logTo('pg-tag-log', await tagPush(btn.dataset.name));
    return;
  }
  if (!askYes('Удалить тег ' + btn.dataset.name + '?')) { return; }
  logTo('pg-tag-log', await gjPost('tag_delete', { slug: slugOf(), name: btn.dataset.name, confirm: 'YES' }));
  loadTags();
});
$('pg-cmt-create')?.addEventListener('click', async () => {
  const body = {
    slug: slugOf(),
    template: $('pg-cmt-tpl')?.value || 'library',
    vendor: ($('pg-cmt-vendor')?.value || '').trim() || undefined,
    package: ($('pg-cmt-package')?.value || '').trim() || undefined,
    namespace: ($('pg-cmt-ns')?.value || '').trim() || undefined,
    description: ($('pg-cmt-desc')?.value || '').trim(),
  };
  if ($('pg-cmt-overwrite')?.checked) {
    if (!askYes('Перезаписать существующий composer.json?')) { return; }
    body.confirm = 'YES';
  }
  logTo('pg-cmt-out', await gjPost('composer_from_template', body));
});
// --- #23: лицензия ---
async function loadLicenseBlock() {
  const sel = $('pg-lic-tpl');
  const statusEl = $('pg-license-status');
  if (!sel || !statusEl) return;
  const [tplR, stR] = await Promise.all([
    gj('license_templates'),
    gj('license_status', '&slug=' + encodeURIComponent(slugOf())),
  ]);
  sel.innerHTML = '<option value="">— выберите лицензию —</option>';
  window.__licTemplates = [];
  if (tplR && tplR.ok && tplR.data && Array.isArray(tplR.data.templates)) {
    window.__licTemplates = tplR.data.templates;
    tplR.data.templates.forEach(t => {
      const opt = document.createElement('option');
      opt.value = t.id;
      opt.textContent = t.name + ' (' + t.spdx + ')';
      sel.appendChild(opt);
    });
  }
  if (stR && stR.ok && stR.data) {
    statusEl.textContent = stR.data.exists
      ? 'LICENSE: есть (' + stR.data.bytes + ' байт)'
      : 'LICENSE: нет';
    const authorEl = $('pg-lic-author');
    if (authorEl && !authorEl.value && stR.data.default_author) {
      authorEl.value = stR.data.default_author;
    }
  } else {
    statusEl.textContent = 'LICENSE: статус неизвестен';
  }
}
function updateLicenseFields() {
  const sel = $('pg-lic-tpl');
  const desc = $('pg-lic-desc');
  const author = $('pg-lic-author');
  const year = $('pg-lic-year');
  if (!sel || !desc || !author || !year) return;
  const t = (window.__licTemplates || []).find(x => x.id === sel.value);
  if (!t) { desc.textContent = ''; author.hidden = true; year.hidden = true; return; }
  desc.textContent = t.description || '';
  author.hidden = false;
  year.hidden = false;
  author.placeholder = t.requires_author ? 'Автор (обязательно)' : 'Автор (необязательно; для Apache/GPL подставится)';
  year.placeholder = t.requires_year ? 'Год (обязательно; пусто = текущий)' : 'Год (необязательно; пусто = текущий)';
}
$('pg-lic-tpl')?.addEventListener('change', updateLicenseFields);
$('pg-lic-create')?.addEventListener('click', async () => {
  const sel = $('pg-lic-tpl');
  const t = (window.__licTemplates || []).find(x => x.id === sel?.value);
  if (!t) { logTo('pg-lic-out', { ok: false, error: 'выберите лицензию' }); return; }
  const body = {
    slug: slugOf(),
    template: t.id,
    author: ($('pg-lic-author')?.value || '').trim() || undefined,
    year: ($('pg-lic-year')?.value || '').trim() || undefined,
  };
  if ($('pg-lic-overwrite')?.checked) {
    if (!askYes('Перезаписать существующий LICENSE?')) { return; }
    body.overwrite = true;
    body.confirm = 'YES';
  }
  const r = await gjPost('license_create', body);
  logTo('pg-lic-out', r);
  if (r && r.ok) {
    await loadLicenseBlock();
    if ($('pg-lic-publish')?.checked) {
      await publishAllToLog('pg-lic-out');
    }
  }
});
loadLicenseBlock();
(async () => {
  const r = await gj('identity');
  const cb = $('pg-commit-gitid');
  if (cb && r.ok && r.data.gitid) {
    cb.disabled = false;
    cb.parentElement.textContent = '';
    cb.parentElement.append(cb, ' nickname из GitID: ' + r.data.nickname);
  }
})();
$('pg-tabs')?.addEventListener('click', (ev) => {
  const t = ev.target.closest('.pg-tab-btn')?.dataset.pgTab;
  if (t === 'commit') { loadCommitFiles(); }
  if (t === 'branches') { loadBranches(); }
  if (t === 'tags') { loadTags(); }
});

// --- issue #15, этап C: fetch/push-all job, управление remote ---
async function loadRemotes() {
  const box = $('pg-remote-table');
  if (!box) { return; }
  const r = await gj('remote_list', `&slug=${encodeURIComponent(slugOf())}`);
  if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
  box.innerHTML = '<table><thead><tr><th>Remote</th><th>URL</th><th>Действия</th></tr></thead><tbody>'
    + r.data.remotes.map((x) => '<tr><td>' + esc(x.name) + '</td><td><input type="text" class="pg-rem-url" data-name="' + esc(x.name) + '" value="' + esc(x.url) + '"></td><td>'
      + '<button type="button" class="btn" data-rem="fetch" data-name="' + esc(x.name) + '" title="git fetch: получить_refs remote">Fetch</button> '
      + '<button type="button" class="btn" data-rem="save" data-name="' + esc(x.name) + '" title="git remote set-url: сменить URL remote">Сохранить URL</button> '
      + '<button type="button" class="btn btn--danger" data-rem="remove" data-name="' + esc(x.name) + '" title="git remote remove (требует YES)">Удалить</button>'
      + '</td></tr>').join('') + '</tbody></table>';
}
let syncTimer = null;
async function pollSync() {
  const r = await gj('sync_job_status', `&slug=${encodeURIComponent(slugOf())}`);
  const state = $('pg-push-all-state');
  const log = $('pg-push-all-log');
  if (!r.ok) { if (state) { state.textContent = '✗ ' + r.error; } return; }
  const d = r.data;
  if (state) { state.textContent = d.status + ' · ' + d.progress + '%'; }
  if (log) { log.hidden = false; log.textContent = d.log || '(лог пуст)'; }
  if (d.status === 'completed' || d.status === 'failed' || d.status === 'idle') {
    const btn = $('pg-push-all');
    if (btn) { btn.disabled = false; }
    if (syncTimer) { clearTimeout(syncTimer); syncTimer = null; }
    loaded.overview = false;
    return;
  }
  syncTimer = setTimeout(pollSync, 1500);
}
$('pg-push-all')?.addEventListener('click', async () => {
  const btn = $('pg-push-all');
  if (btn) { btn.disabled = true; }
  const state = $('pg-push-all-state');
  if (state) { state.textContent = 'запуск…'; }
  const r = await fetch(`${BASE}/api/sync_async.php`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ slug: slugOf(), mode: 'all' }),
  }).then((x) => x.json());
  if (!r.ok) {
    if (state) { state.textContent = '✗ ' + (r.error || 'ошибка запуска'); }
    if (btn) { btn.disabled = false; }
    return;
  }
  pollSync();
});
$('pg-remote-table')?.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('[data-rem]');
  if (!btn) { return; }
  const name = btn.dataset.name;
  const act = btn.dataset.rem;
  if (act === 'fetch') {
    logTo('pg-remote-log', await gjPost('fetch_remote', { slug: slugOf(), name }));
    return;
  }
  if (act === 'save') {
    const input = document.querySelector('.pg-rem-url[data-name="' + CSS.escape(name) + '"]');
    logTo('pg-remote-log', await gjPost('remote_set_url', { slug: slugOf(), name, url: (input?.value || '').trim() }));
    loadRemotes();
    return;
  }
  if (act === 'remove') {
    if (!askYes('Удалить remote ' + name + '?')) { return; }
    logTo('pg-remote-log', await gjPost('remote_remove', { slug: slugOf(), name, confirm: 'YES' }));
    loadRemotes();
  }
});
$('pg-remote-add')?.addEventListener('click', async () => {
  logTo('pg-remote-log', await gjPost('remote_add', {
    slug: slugOf(),
    name: ($('pg-remote-add-name')?.value || '').trim(),
    url: ($('pg-remote-add-url')?.value || '').trim(),
  }));
  loadRemotes();
});
$('pg-tabs')?.addEventListener('click', (ev) => {
  if (ev.target.closest('.pg-tab-btn')?.dataset.pgTab === 'sync') { loadRemotes(); }
});
const extra = $('pg-sync-extra');
if (extra) { $('pg-tab-sync')?.appendChild(extra); }

// --- issue #15, этап D: откат, stash, diff, undo-reflog ---
async function loadStashes() {
  const box = $('pg-stash-list');
  if (!box) { return; }
  const r = await gj('stash_list', `&slug=${encodeURIComponent(slugOf())}`);
  if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
  box.innerHTML = r.data.stashes.length
    ? '<table><thead><tr><th>Ref</th><th>Дата</th><th>Описание</th><th></th></tr></thead><tbody>'
      + r.data.stashes.map((s) => '<tr><td><code>' + esc(s.ref) + '</code></td><td>' + esc(s.date) + '</td><td>' + esc(s.subject) + '</td><td>'
        + '<button type="button" class="btn" data-st="apply" data-ref="' + esc(s.ref) + '" title="git stash apply: применить запись">Применить</button> '
        + '<button type="button" class="btn btn--danger" data-st="drop" data-ref="' + esc(s.ref) + '" title="git stash drop: удалить запись (требует YES)">Удалить</button></td></tr>').join('')
      + '</tbody></table>'
    : '<p class="pg-soon">Stash пуст.</p>';
}
const rbSha = () => ($('pg-rb-sha')?.value || '').trim();
$('pg-rb-soft')?.addEventListener('click', async () => logTo('pg-rb-log', await gjPost('reset_soft', { slug: slugOf(), sha: rbSha() })));
$('pg-rb-mixed')?.addEventListener('click', async () => logTo('pg-rb-log', await gjPost('reset_mixed', { slug: slugOf(), sha: rbSha() })));
$('pg-rb-hard')?.addEventListener('click', async () => {
  if (!askYes('reset --hard уничтожит незакоммиченные изменения!')) { return; }
  logTo('pg-rb-log', await gjPost('reset_hard', { slug: slugOf(), sha: rbSha(), confirm: 'YES' }));
  loaded.overview = false;
});
$('pg-rb-revert')?.addEventListener('click', async () => logTo('pg-rb-log', await gjPost('revert_commit', { slug: slugOf(), sha: rbSha() })));
$('pg-rb-cherry')?.addEventListener('click', async () => logTo('pg-rb-log', await gjPost('cherry_pick', { slug: slugOf(), sha: rbSha() })));
$('pg-stash-save')?.addEventListener('click', async () => {
  logTo('pg-stash-log', await gjPost('stash_save', { slug: slugOf(), message: ($('pg-stash-msg')?.value || '').trim() || 'WIP' }));
  loadStashes();
});
$('pg-stash-list')?.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('[data-st]');
  if (!btn) { return; }
  if (btn.dataset.st === 'drop' && !askYes('Удалить ' + btn.dataset.ref + '?')) { return; }
  const action = btn.dataset.st === 'apply' ? 'stash_apply' : 'stash_drop';
  const body = { slug: slugOf(), ref: btn.dataset.ref };
  if (action === 'stash_drop') { body.confirm = 'YES'; }
  logTo('pg-stash-log', await gjPost(action, body));
  loadStashes();
});
$('pg-diff-show')?.addEventListener('click', async () => {
  const f = ($('pg-diff-from')?.value || '').trim();
  const t = ($('pg-diff-to')?.value || '').trim();
  const r = await gj('diff_commits', `&slug=${encodeURIComponent(slugOf())}&from=${encodeURIComponent(f)}&to=${encodeURIComponent(t)}`);
  logTo('pg-diff-out', r);
});
$('pg-diff-wt')?.addEventListener('click', async () => {
  logTo('pg-diff-out', await gj('diff_worktree', `&slug=${encodeURIComponent(slugOf())}`));
});
$('pg-reflog')?.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('[data-rl]');
  if (!btn) { return; }
  if (!askYes('Откатиться на ' + btn.dataset.entry + ' (reset --hard)?')) { return; }
  logTo('pg-reflog', await gjPost('reflog_reset', { slug: slugOf(), entry: btn.dataset.entry, confirm: 'YES' }));
  loaded.overview = false;
  loaded.undo = false;
});
$('pg-tabs')?.addEventListener('click', (ev) => {
  if (ev.target.closest('.pg-tab-btn')?.dataset.pgTab === 'rollback') { loadStashes(); }
});
