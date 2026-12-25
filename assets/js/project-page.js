const HUB_BASE = (window.location.pathname === '/hub' || window.location.pathname.startsWith('/hub/')) ? '/hub' : '';
// project-page.js — страница проекта и карточка Hub в сайдбаре.

initProjectBadges().catch((e) => console.error('project-badges:', e));
import { initRemoteBadges } from './remote-badges.js?v=19';
import { initProjectBadges } from './project-badges.js?v=1';
// Карточка Hub: текстом только текущая версия; стабильная/edge — на кнопках.
// Правило кнопок (на SHA, не на метках):
//   - stable: скрыта, когда current уже на stable (current_label === stable.label)
//             или когда HEAD — потомок stable с совпадающими файлами (is_stable_descendant).
//   - edge: скрыта, когда edge.sha === local_sha (уже на edge)
//           ИЛИ когда edge.sha === stable.sha (edge не предлагает ничего нового).
// Сравнение с сервером: один живой блок внутри панели информации.
// Взаимоисключение вывода: статус <-> лог операций, коммиты <-> файловый менеджер.
const slug = document.body.dataset.slug || (() => {
  const m = location.pathname.match(/^\/hub\/project\/([^/]+)\/?$/);
  return m ? decodeURIComponent(m[1]) : '';
})();
const $ = (id) => document.getElementById(id);

function on(id, evt, fn) {
  const el = $(id);
  if (el) { el.addEventListener(evt, fn); }
  return el;
}

function escapeHtml(str) {
  return String(str ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;')
    .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

async function api(url, options = {}) {
  const res = await fetch(url, options);
  return res.json();
}

function showLog(el, text) {
  if (!el) { return; }
  el.hidden = false;
  el.textContent = text;
  el.scrollTop = el.scrollHeight;
}

function hide(id) {
  const el = $(id);
  if (el) { el.hidden = true; }
}

// --- Карточка Hub в сайдбаре ---------------------------------------------------
async function hubStatus(refresh = false) {
  const box = $('hub-update');
  const text = $('hub-update-text');
  if (!box || !text) { return; }
  box.hidden = false;
  if (refresh) {
    text.textContent = 'Fetch GitVerse...';
    const r = await api('/api/hub_version.php?action=refresh', { method: 'POST' });
    if (!r.ok) { text.textContent = '✗ ' + r.error; return; }
  }
  const r = await api('/api/hub_version.php?action=status');
  if (!r.ok) { text.textContent = '✗ ' + r.error; return; }
  const d = r.data;
  const stable = d.stable ? d.stable.label : '—';
  const edge = d.edge ? d.edge.label : '—';

  // === ЛОГИКА КНОПОК НА SHA, НЕ НА МЕТКАХ ===
  // stable скрыта: уже на stable (метка совпадает) или HEAD — потомок stable после даунгрейда
  const alreadyOnStable = d.current_label === stable;
  const stableDescendant = d.is_stable_descendant === true;
  const hideStable = !d.stable || alreadyOnStable || stableDescendant;

  // edge скрыта: edge.sha === local_sha (уже на edge) ИЛИ edge.sha === stable.sha (edge не предлагает нового)
  const edgeIsCurrent = Boolean(d.edge && d.local_sha) && d.edge.sha === d.local_sha;
  const edgeEqualsStable = Boolean(d.edge && d.stable) && d.edge.sha === d.stable.sha;
  const hideEdge = !d.edge || edgeIsCurrent || edgeEqualsStable;

  text.innerHTML = 'Текущая: <strong>' + escapeHtml(d.current_label) + '</strong>';

  const stableBtn = $('hub-stable');
  if (stableBtn) {
    stableBtn.hidden = hideStable;
    stableBtn.textContent = '⬇ Стабильная ' + stable;
    stableBtn.title = stableDescendant
      ? 'Файлы уже соответствуют стабильной ' + stable + ' (HEAD — потомок релиза)'
      : (alreadyOnStable
        ? 'Уже на стабильной версии ' + stable
        : (d.is_downgrade
          ? 'Файлы будут откатаны к стабильной ' + stable + ' (локально впереди ' + (d.ahead_of_stable || 0) + ' коммитов, они сохранятся в backup)'
          : 'Обновить хаб до стабильной версии ' + stable));
  }

  const edgeBtn = $('hub-edge');
  if (edgeBtn) {
    edgeBtn.hidden = hideEdge;
    edgeBtn.textContent = '⚠ Edge ' + edge + ' (риск)';
    edgeBtn.title = edgeIsCurrent
      ? 'Уже на edge-версии ' + edge
      : (edgeEqualsStable
        ? 'Edge совпадает со стабильной ' + stable + ' — отдельная кнопка не нужна'
        : 'Нестабильная сборка ' + edge + ' — обновление на свой страх и риск');
  }

  const checkBtn = $('hub-check');
  if (checkBtn) { checkBtn.title = 'Проверить обновления хаба на GitVerse (свежий fetch)'; }
}

async function hubUpdate(channel) {
  let confirmWord = '';
  if (channel === 'edge') {
    confirmWord = prompt('Нестабильная версия на ваш страх и риск. Введите EDGE для подтверждения:') || '';
    if (confirmWord !== 'EDGE') { return; }
  } else {
    const s = await api('/api/hub_version.php?action=status');
    const d = s.ok ? s.data : null;
    if (d && d.is_downgrade) {
      const n = d.ahead_of_stable || 0;
      const msg = 'Это откатит файлы к стабильной версии ' + (d.stable ? d.stable.label : '') + '.\n\n'
        + 'Локально впереди на ' + n + ' коммит(ов). Они НЕ удаляются: история сохранится в backup, '
        + 'локальные новые файлы останутся, незакоммиченные правки уйдут в stash.\n\n'
        + 'Файлы вернутся к релизу. Продолжить?';
      if (!window.confirm(msg)) { return; }
    } else if (!window.confirm('Обновить хаб до стабильной версии?')) {
      return;
    }
  }
  showLog($('hub-log'), 'Обновление (' + channel + ')...');
  const r = await api('/api/hub_version.php?action=update', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ channel, confirm: confirmWord }),
  });
  showLog($('hub-log'), (r.ok ? '✅ ' + (r.data.version || '') + '\n' : '❌ ' + r.error + '\n') + (r.data?.log || ''));
  if (r.ok) { hubStatus(); }
}

if ($('hub-update') && $('hub-check') && $('hub-stable') && $('hub-edge')) {
  on('hub-check', 'click', async () => {
    $('hub-update-text').textContent = 'Fetch GitVerse...';
    $('hub-update').hidden = false;
    await api('/api/hub_version.php?action=refresh&force=1', { method: 'POST' });
    hubStatus();
  });
  on('hub-stable', 'click', () => hubUpdate('stable'));
  on('hub-edge', 'click', () => hubUpdate('edge'));

  const wrap = document.querySelector('.hub-update-buttons');
  if (wrap) {
    const rollbackBtn = document.createElement('button');
    rollbackBtn.type = 'button';
    rollbackBtn.className = 'btn ws-hub-btn';
    rollbackBtn.id = 'hub-rollback';
    rollbackBtn.textContent = '↩ Откат';
    rollbackBtn.title = 'Откатить хаб к одной из сохранённых backup-веток (текущее состояние сохранится)';
    wrap.appendChild(rollbackBtn);
    rollbackBtn.addEventListener('click', async () => {
      const r = await api('/api/hub_version.php?action=backups');
      if (!r.ok || r.data.backups.length === 0) { window.alert('Точек отката нет'); return; }
      const list = r.data.backups.map((b, i) => (i + 1) + ': ' + b.branch + ' (' + b.date + ')').join('\n');
      const pick = window.prompt('Точки отката:\n' + list + '\n\nНомер для отката (пусто — отмена):');
      const idx = parseInt(pick || '', 10) - 1;
      if (!(idx >= 0 && idx < r.data.backups.length)) { return; }
      const b = r.data.backups[idx];
      if (!window.confirm('Откатить хаб к ' + b.branch + '? Текущее состояние сохранится в backup.')) { return; }
      showLog($('hub-log'), 'Откат...');
      const rr = await api('/api/hub_version.php?action=rollback', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ branch: b.branch }),
      });
      showLog($('hub-log'), (rr.ok ? '✅ Откат выполнен\n' : '❌ ' + rr.error + '\n') + (rr.data?.log || ''));
      if (rr.ok) { hubStatus(); }
    });
  }
  hubStatus(false);
}

// --- Кнопки страницы проекта ---------------------------------------------------
if (slug) {
    initRemoteBadges(document.getElementById('remote-badges'));
  document.querySelectorAll('[data-op]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const op = btn.dataset.op;
      btn.disabled = true;
      hide('status-box');
      showCompactLog($('git-log'), op + '...');
      const mode = op === 'merge' ? 'all' : op;
      const remote = op === 'pull' ? (document.body.dataset.remote || 'origin') : '';
      const r = await api('/api/sync.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ slug, mode, remote }),
      });
      showCompactLog($('git-log'), (r.ok ? '✅ Успех\n' : '❌ ' + r.error + '\n') + (r.data?.log || ''));
      btn.disabled = false;
    });
  });

  on('git-status', 'click', async () => {
    const box = $('status-box');
    if (!box) { return; }
    hide('git-log');
    box.hidden = false;
    box.textContent = 'Загрузка…';
    const r = await api('/api/project_actions.php?action=status&slug=' + encodeURIComponent(slug));
    if (!r.ok) { box.textContent = '✗ ' + r.error; return; }
    const d = r.data;
    let html = '<div class="status-row"><span>Ветка</span><strong>' + escapeHtml(d.branch || 'detached HEAD') + '</strong></div>';
    html += '<div class="status-row"><span>Незакоммиченных</span><strong>' + d.dirty_count + '</strong></div>';
    d.remotes.forEach((rm) => {
      html += '<div class="status-row"><span>' + escapeHtml(rm.name) + '</span><strong>'
        + (rm.behind === null ? 'ветки нет' : '↓' + rm.behind + ' ↑' + rm.ahead) + '</strong></div>';
    });
    if (d.dirty.length) { html += '<pre class="hub-log">' + escapeHtml(d.dirty.join('\n')) + '</pre>'; }
    box.innerHTML = html;
  });

  on('show-commits', 'click', async () => {
    const list = $('commits-list');
    if (!list) { return; }
    hide('fm-box');
    list.hidden = false;
    list.textContent = 'Загрузка...';
    const r = await api('/api/project_actions.php?action=log&slug=' + encodeURIComponent(slug));
    if (!r.ok) { list.textContent = '✗ ' + r.error; return; }
    list.innerHTML = r.data.commits.map((c) =>
      '<div class="commit-row"><span class="commit-sha">' + escapeHtml(c.sha) + '</span>'
      + '<span class="commit-date">' + escapeHtml(c.date) + '</span>'
      + '<span class="commit-subject">' + escapeHtml(c.subject) + '</span></div>'
    ).join('');
  });

  on('edit-desc', 'click', () => { const f = $('desc-form'); if (f) { f.hidden = !f.hidden; } });
  on('save-desc', 'click', async () => {
    const r = await api('/api/project_actions.php?action=description', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ slug, description: $('desc-input').value }),
    });
    if (r.ok) { window.location.reload(); } else { window.alert('✗ ' + r.error); }
  });

  on('export-project', 'click', async () => {
    const btn = $('export-project');
    btn.disabled = true;
    btn.textContent = '⏳ Экспорт...';
    const r = await api('/api/project_actions.php?action=export&slug=' + encodeURIComponent(slug), { method: 'POST' });
    btn.disabled = false;
    btn.textContent = '📦 Экспорт проекта (zip)';
    if (r.ok) { window.location.href = r.data.download_url; } else { window.alert('✗ ' + r.error); }
  });

  on('delete-local', 'click', async () => {
    const word = window.prompt('Удаление проекта ' + slug + ' с диска необратимо.\nВведите DELETE-LOCAL для подтверждения:');
    if (word !== 'DELETE-LOCAL') { return; }
    const r = await api('/api/projects_remove.php?slug=' + encodeURIComponent(slug), {
      method: 'DELETE',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ confirm: 'DELETE-LOCAL' }),
    });
    if (r.ok) { window.location.href = '/'; } else { window.alert('✗ ' + r.error); }
  });

  // --- Файловый менеджер (read-only) ---
  const fmState = { path: '' };
  async function fmLoad(path) {
    if (!$('fm-box') || !$('fm-list') || !$('fm-crumbs')) { return; }
    fmState.path = path;
    const list = $('fm-list');
    const viewEl = $('fm-view');
    $('fm-box').hidden = false;
    if ($('fm-back')) { $('fm-back').hidden = true; }
    if (viewEl) { viewEl.hidden = true; }
    list.hidden = false;
    list.textContent = 'Загрузка…';
    const r = await api('/api/project_actions.php?action=files&slug=' + encodeURIComponent(slug) + '&path=' + encodeURIComponent(path));
    if (!r.ok) { list.textContent = '✗ ' + r.error; return; }
    const segs = path === '' ? [] : path.split('/');
    let acc = '';
    let crumbs = '<button type="button" class="fm-crumb" data-path="">' + escapeHtml(slug) + '</button>';
    segs.forEach((s) => {
      acc = acc === '' ? s : acc + '/' + s;
      crumbs += ' / <button type="button" class="fm-crumb" data-path="' + escapeHtml(acc) + '">' + escapeHtml(s) + '</button>';
    });
    $('fm-crumbs').innerHTML = crumbs;
    list.innerHTML = r.data.entries.map((e) =>
      '<button type="button" class="fm-row" data-name="' + escapeHtml(e.name) + '" data-dir="' + (e.dir ? '1' : '0') + '">'
      + (e.dir ? '📁' : '📄') + ' ' + escapeHtml(e.name)
      + (e.dir ? '' : ' <span class="fm-size">' + e.size + ' B</span>') + '</button>'
    ).join('') || '<p class="fm-empty">Каталог пуст</p>';
  }
  on('fm-open', 'click', () => {
    const box = $('fm-box');
    if (!box) { return; }
    if (box.hidden) { hide('commits-list'); fmLoad(''); } else { box.hidden = true; }
  });
  on('fm-crumbs', 'click', (ev) => {
    const c = ev.target.closest('.fm-crumb');
    if (c) { fmLoad(c.dataset.path); }
  });
  on('fm-back', 'click', () => {
    if ($('fm-view')) { $('fm-view').hidden = true; }
    if ($('fm-list')) { $('fm-list').hidden = false; }
    if ($('fm-back')) { $('fm-back').hidden = true; }
  });
  on('fm-list', 'click', async (ev) => {
    const row = ev.target.closest('.fm-row');
    if (!row) { return; }
    const path = fmState.path === '' ? row.dataset.name : fmState.path + '/' + row.dataset.name;
    if (row.dataset.dir === '1') { fmLoad(path); return; }
    const viewEl = $('fm-view');
    if (!viewEl) { return; }
    $('fm-list').hidden = true;
    if ($('fm-back')) { $('fm-back').hidden = false; }
    viewEl.hidden = false;
    viewEl.textContent = 'Загрузка…';
    const r = await api('/api/project_actions.php?action=file&slug=' + encodeURIComponent(slug) + '&path=' + encodeURIComponent(path));
    viewEl.textContent = r.ok ? r.data.content : '✗ ' + r.error;
  });

  // --- Мета-данные ---
  on('edit-meta', 'click', async () => {
    const form = $('meta-form');
    if (!form) { return; }
    if (!form.hidden) { form.hidden = true; return; }
    const r = await api('/api/project_actions.php?action=meta&slug=' + encodeURIComponent(slug));
    if (!r.ok) { window.alert('✗ ' + r.error); return; }
    $('meta-version').value = r.data.version || '';
    $('meta-homepage').value = r.data.homepage || '';
    $('meta-license').value = r.data.license || '';
    $('meta-keywords').value = (r.data.keywords || []).join(', ');
    form.hidden = false;
  });
  on('save-meta', 'click', async () => {
    const r = await api('/api/project_actions.php?action=metadata&slug=' + encodeURIComponent(slug), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        version: $('meta-version').value,
        homepage: $('meta-homepage').value,
        license: $('meta-license').value,
        keywords: $('meta-keywords').value,
      }),
    });
    if (r.ok) {
      $('meta-form').hidden = true;
      window.alert('✅ Сохранено в ' + r.data.file);
    } else {
      window.alert('✗ ' + r.error);
    }
  });

  // --- Сканирование проекта по всем хостам (кэш + live) ---
  const projRemote = document.body.dataset.remote || 'origin';

  // --- Сканирование проекта по всем хостам (кэш + live) ---
  let lastScan = null; // кэш данных сканирования для кнопок pull/push

  // Компактный лог: только важное, полный - в свёрнутом details
  function showCompactLog(el, text) {
    if (!el) { return; }
    el.hidden = false;
    const all = String(text).split('\n');
    const key = all.filter((l) => /[✓✗⚠]|УСПЕХ|Ошибка|ошибок|успешно|пропущено|Завершено/.test(l));
    el.textContent = (key.length ? key : all.slice(-4)).join('\n');
    let det = el.nextElementSibling;
    if (!det || !det.classList.contains('log-full')) {
      det = document.createElement('details');
      det.className = 'log-full';
      det.innerHTML = '<summary style="cursor:pointer;color:var(--muted,#94a3b8);font-size:.8rem;">Полный лог</summary><pre class="hub-log" style="margin:.4rem 0 0;"></pre>';
      el.parentNode.insertBefore(det, el.nextSibling);
    }
    det.querySelector('pre').textContent = text;
  }

  async function scanProjectCheck(force) {
    const box = $('proj-update');
    const text = $('proj-update-text');
    if (!box || !text) { return; }
    box.hidden = false;
    text.textContent = force ? 'Сканирование...' : 'Загрузка...';

    const url = '/api/scan-project.php' + (force ? '' : '?slug=' + encodeURIComponent(slug));
    const options = force
      ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ slug }) }
      : {};
    const r = await api(url, options);
    if (!r.ok) { text.textContent = '✗ ' + r.error; return; }

    const d = r.data;
    const pull = $('proj-pull');
    const push = $('proj-push');
    if (!d.status) {
      text.innerHTML = '<span class="sync-icon sync-none">⚪ Ещё не сканировалось</span>';
      if (pull) { pull.hidden = true; }
      if (push) { push.hidden = true; }
      return;
    }

    const s = d.status.summary || {};
    const hosts = d.status.hosts || [];
    const active = hosts.filter((h) => h.status !== 'missing');
    const missing = hosts.filter((h) => h.status === 'missing');
    const RU = { synced: 'синхронно', behind: 'отстаёт', ahead: 'впереди', diverged: 'расходится', remote_only: 'только сервер', error: 'ошибка' };

    const parts = [];
    if (s.synced) { parts.push('✓ синхронно: ' + s.synced); }
    if (s.behind) { parts.push('⬇ обновления: ' + s.behind); }
    if (s.ahead) { parts.push('⬆ впереди: ' + s.ahead); }
    if (s.diverged) { parts.push('⚠ расходятся: ' + s.diverged); }
    if (s.missing) { parts.push('нет репо: ' + s.missing); }

    let html = '<div class="sync-status" style="font-size:.9rem;">' + parts.join(' · ') + '</div>'
      + '<p class="mp-stats-note" style="margin:.2rem 0 .4rem;">'
      + (d.source === 'live' ? 'live' : 'кэш') + ' · ' + (d.status.scanned_at || '') + '</p>';

    if (active.length) {
      html += '<table style="width:100%;border-collapse:collapse;font-size:.85rem;">'
        + '<thead><tr style="border-bottom:1px solid var(--border,#334155);color:var(--muted,#94a3b8);">'
        + '<th style="text-align:left;padding:.3rem .5rem;">Хост</th>'
        + '<th style="text-align:left;padding:.3rem .5rem;">Статус</th>'
        + '<th style="text-align:left;padding:.3rem .5rem;">Локально</th>'
        + '<th style="text-align:left;padding:.3rem .5rem;">Сервер</th></tr></thead><tbody>';
      active.forEach((h) => {
        const cls = h.status === 'synced' ? 'ok' : 'warn';
        const l = (h.local_sha || '').slice(0, 7) || '—';
        const rr = (h.remote_sha || '').slice(0, 7) || '—';
        html += '<tr style="border-bottom:1px solid var(--border,#334155);">'
          + '<td style="padding:.3rem .5rem;"><strong>' + escapeHtml(h.host) + '</strong></td>'
          + '<td style="padding:.3rem .5rem;"><span class="sync-icon sync-' + cls + '">' + (RU[h.status] || h.status) + '</span></td>'
          + '<td style="padding:.3rem .5rem;"><code>' + escapeHtml(l) + '</code></td>'
          + '<td style="padding:.3rem .5rem;"><code>' + escapeHtml(rr) + '</code></td></tr>';
      });
      html += '</tbody></table>';
    }

    if (missing.length) {
      html += '<details style="margin-top:.4rem;"><summary style="cursor:pointer;color:var(--muted,#94a3b8);font-size:.8rem;">'
        + 'Нет репозитория на ' + missing.length + ' хостах</summary>'
        + '<p style="font-size:.8rem;color:var(--muted,#94a3b8);margin:.3rem 0;">'
        + missing.map((h) => escapeHtml(h.host)).join(' · ') + '</p></details>';
    }

    const hasBehind = hosts.some((h) => h.status === 'behind');
    const hasAhead = hosts.some((h) => h.status === 'ahead');
    const hasDiverged = hosts.some((h) => h.status === 'diverged');
    if (hasDiverged && !hasBehind) {
      html += '<p class="mp-stats-note" style="margin:.3rem 0;">Истории разошлись — используйте «Merge (все remote)».</p>';
    }
    text.innerHTML = html;

    if (pull) {
      pull.hidden = !hasBehind;
      const bh = (hosts.find((h) => h.status === 'behind') || {}).host || 'gitflic';
      pull.dataset.remote = bh;
      pull.textContent = '⬇ Обновить (' + bh + ')';
    }
    if (push) { push.hidden = !(hasAhead || hasDiverged); }
  }

  on('proj-check', 'click', () => scanProjectCheck(true));
  on('proj-pull', 'click', async () => {
    const btn = $('proj-pull');
    const remote = btn.dataset.remote || 'gitflic';
    btn.disabled = true;
    showCompactLog($('proj-log'), 'Обновление из ' + remote + '...');
    const r = await api('/api/sync.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ slug, mode: 'pull', remote }),
    });
    showCompactLog($('proj-log'), (r.ok ? '✅ Обновлено\n' : '❌ ' + r.error + '\n') + (r.data?.log || ''));
    btn.disabled = false;
    scanProjectCheck(true);
  });
  on('proj-push', 'click', async () => {
    const btn = $('proj-push');
    btn.disabled = true;
    showCompactLog($('proj-log'), 'Публикация...');
    const r = await api('/api/sync.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ slug, mode: 'all' }),
    });
    showCompactLog($('proj-log'), (r.ok ? '✅ Опубликовано\n' : '❌ ' + r.error + '\n') + (r.data?.log || ''));
    btn.disabled = false;
    scanProjectCheck(true);
  });
  scanProjectCheck(false);
}
// --- Статус репозитория: дедупликация alias-remote + человекочитаемые имена ---
// Перехват кнопки git-status: cloneNode снимает старый listener, новый рендерит
// группы по нормализованному URL (origin и именованный хост — одна строка).
(function () {
    const btn = document.getElementById('git-status');
    if (!btn || !btn.parentNode) { return; }
    const fresh = btn.cloneNode(true);
    btn.parentNode.replaceChild(fresh, btn);
    fresh.addEventListener('click', async () => {
        const box = document.getElementById('status-box');
        if (!box) { return; }
        const log = document.getElementById('git-log');
        if (log) { log.hidden = true; }
        box.hidden = false;
        box.textContent = 'Загрузка…';
        const m = location.pathname.match(/^\/hub\/project\/([^/]+)\/?$/);
        const slug = document.body.dataset.slug || (m ? decodeURIComponent(m[1]) : '');
        let st;
        let hs;
        try {
            const pair = await Promise.all([
                fetch('/api/project_actions.php?action=status&slug=' + encodeURIComponent(slug)).then((r) => r.json()),
                fetch('/api/project_remotes_status.php?slug=' + encodeURIComponent(slug)).then((r) => r.json())
            ]);
            st = pair[0];
            hs = pair[1];
        } catch (e) {
            box.textContent = '⚪ сеть: ' + e.message;
            return;
        }
        if (!st.ok) { box.textContent = '✗ ' + st.error; return; }
        const meta = new Map();
        if (hs.ok && Array.isArray(hs.data)) {
            hs.data.forEach((i) => meta.set(i.remote, i));
        }
        const groups = new Map();
        (st.data.remotes || []).forEach((rm) => {
            const info = meta.get(rm.name) || {};
            const url = String(info.url || '').toLowerCase().replace(/\.git$/, '').replace(/\/+$/, '');
            const key = url || ('remote:' + rm.name);
            if (!groups.has(key)) {
                groups.set(key, {
                    name: info.name || rm.name,
                    domain: info.domain || '',
                    aliases: [rm.name],
                    behind: rm.behind,
                    ahead: rm.ahead
                });
            } else {
                const g = groups.get(key);
                g.aliases.push(rm.name);
                if (g.behind === null && rm.behind !== null) {
                    g.behind = rm.behind;
                    g.ahead = rm.ahead;
                }
            }
        });
        let html = '<div class="status-row"><span>Ветка</span><strong>' + escapeHtml(st.data.branch || 'detached HEAD') + '</strong></div>';
        html += '<div class="status-row"><span>Незакоммиченных</span><strong>' + escapeHtml(String(st.data.dirty_count)) + '</strong></div>';
        groups.forEach((g) => {
            const alias = (g.aliases.indexOf('origin') !== -1 && g.name !== 'origin') ? ' · origin' : '';
            const label = g.name + (g.domain ? ' (' + g.domain + ')' : '') + alias;
            const val = g.behind === null ? 'ветки нет' : '↓' + g.behind + ' ↑' + g.ahead;
            html += '<div class="status-row"><span>' + escapeHtml(label) + '</span><strong>' + escapeHtml(val) + '</strong></div>';
        });
        if ((st.data.dirty || []).length) {
            html += '<pre class="hub-log">' + escapeHtml(st.data.dirty.join('\n')) + '</pre>';
        }
        box.innerHTML = html;
    });
})();
