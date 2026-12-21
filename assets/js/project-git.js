// project-git.js — issue #15, этап A: вкладки, обзор, операции, reflog (read-only).
const BASE = document.querySelector('meta[name="app-base"]')?.content || '';
const $ = (id) => document.getElementById(id);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const HINTS = {
  overview: 'Состояние репозитория: ветка, HEAD, незакоммиченные изменения, последние коммиты и операции.',
  sync: 'Сравнение с серверами и публикация. «Проверить сервер» обновляет таблицу статусов.',
  commit: 'Коммит с сообщением и git notes появятся в этапе B.',
  branches: 'Создание, переключение, удаление и слияние веток появятся в этапе B.',
  tags: 'Аннотированные теги и связь с версией composer.json появятся в этапе B.',
  history: 'Лог коммитов проекта. Diff между коммитами появится в этапе C.',
  rollback: 'Reset/revert/cherry-pick/stash с подтверждениями появятся в этапе D.',
  undo: 'Reflog HEAD: список точек отката. Сам откат появится в этапе D.',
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
  box.innerHTML = '<p class="pg-soon">Откат на выбранную запись появится в этапе D.</p>'
    + '<table><thead><tr><th>SHA</th><th>Запись</th><th>Действие</th></tr></thead><tbody>'
    + rows.map((x) => '<tr><td><code>' + esc(x.sha) + '</code></td><td>' + esc(x.entry) + '</td><td>' + esc(x.subject) + '</td></tr>').join('')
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
