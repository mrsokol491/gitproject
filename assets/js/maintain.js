const root = document.getElementById('maintain-sync');
if (root) {
  const apiStatus = root.dataset.apiStatus;
  const apiActions = root.dataset.apiActions;
  const statusEl = document.getElementById('maintain-status');
  const remotesEl = document.getElementById('maintain-remotes');
  const tagsEl = document.getElementById('maintain-tags');
  const commitsEl = document.getElementById('maintain-commits');
  const actionsEl = document.getElementById('maintain-actions');
  const refreshBtn = document.getElementById('maintain-refresh');
  const fetchBtn = document.getElementById('maintain-fetch');
  const multiPushBtn = document.getElementById('maintain-multi-push');
  const jobEl = document.getElementById('maintain-job');
  const jobLogEl = document.getElementById('maintain-job-log');
  const tagForm = document.getElementById('maintain-tag-create');

  function el(tag, text) {
    const e = document.createElement(tag);
    if (text !== undefined) e.textContent = text;
    return e;
  }
  function renderList(parent, items, renderItem, emptyText) {
    parent.innerHTML = '';
    if (!items || items.length === 0) {
      const d = el('div', emptyText);
      d.style.color = '#8a93a3';
      parent.appendChild(d);
      return;
    }
    items.forEach(it => parent.appendChild(renderItem(it)));
  }
  function showJob(msg, isError) {
    jobEl.textContent = msg;
    jobEl.style.color = isError ? '#e57373' : '#8a93a3';
  }
  async function postAction(params) {
    const res = await fetch(apiActions, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(params).toString(),
    });
    let data;
    try { data = await res.json(); } catch { data = { ok: false, error: 'HTTP ' + res.status }; }
    return { res, data };
  }

  async function doFetch() {
    if (!confirm('Выполнить fetch по всем remote (без тегов)?')) return;
    showJob('Fetch…');
    try {
      const { res, data } = await postAction({ action: 'fetch' });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      showJob('Fetch OK');
      await loadStatus();
    } catch (e) { showJob('Fetch: ' + e.message, true); }
  }

  async function doMultiPush() {
    if (!confirm('Опубликовать хаб во все remote (gitproject-sync-hub.sh)?\nСоздаст коммит при наличии локальных изменений и запушит во все remote.')) return;
    showJob('Запуск multi-push…');
    try {
      const { res, data } = await postAction({ action: 'multi_push', confirm: 'YES' });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      const jobId = data.data.job_id;
      showJob('Выполняется: ' + jobId);
      jobLogEl.hidden = false;
      jobLogEl.textContent = '(ожидание лога…)';
      pollJob(jobId);
    } catch (e) { showJob('Multi-push: ' + e.message, true); }
  }

  async function pollJob(jobId) {
    for (let i = 0; i < 300; i++) {
      await new Promise(r => setTimeout(r, 1500));
      try {
        const res = await fetch(apiActions + '?action=job_status&id=' + encodeURIComponent(jobId));
        const data = await res.json();
        if (!data.ok) { showJob('Job: ' + (data.error || '?'), true); return; }
        jobLogEl.textContent = data.data.log || '(пусто)';
        if (data.data.done) {
          showJob('Готово: ' + jobId);
          await loadStatus();
          return;
        }
      } catch (e) { showJob('Опрос: ' + e.message, true); return; }
    }
    showJob('Таймаут ожидания job ' + jobId, true);
  }

  async function doPushRemote(remote) {
    if (!confirm('Push в remote «' + remote + '»?')) return;
    showJob('Push → ' + remote + '…');
    try {
      const { res, data } = await postAction({ action: 'push_remote', remote, confirm: 'YES' });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      showJob('Push OK: ' + remote);
      await loadStatus();
    } catch (e) { showJob('Push ' + remote + ': ' + e.message, true); }
  }

  async function doTagCreate(name, message) {
    showJob('Создание тега ' + name + '…');
    try {
      const { res, data } = await postAction({ action: 'tag_create', name, message });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      showJob('Тег создан: ' + name + ' (локально; push — кнопкой «Опубликовать во все remote» или push_remote)');
      await loadStatus();
    } catch (e) { showJob('Тег: ' + e.message, true); }
  }

  async function doTagDelete(name) {
    if (!confirm('Удалить тег «' + name + '» локально?\nВнимание: на remote тег останется, пока не будет перезаписан/удалён отдельно.')) return;
    showJob('Удаление тега ' + name + '…');
    try {
      const { res, data } = await postAction({ action: 'tag_delete', name, confirm: 'YES' });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      showJob('Тег удалён локально: ' + name);
      await loadStatus();
    } catch (e) { showJob('Удаление: ' + e.message, true); }
  }

  async function loadStatus() {
    statusEl.textContent = 'Загрузка…';
    statusEl.style.color = '#8a93a3';
    try {
      const res = await fetch(apiStatus, { headers: { 'Accept': 'application/json' } });
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      render(data.data);
    } catch (e) {
      statusEl.textContent = 'Ошибка: ' + e.message;
      statusEl.style.color = '#e57373';
    }
  }

  function render(d) {
    statusEl.style.color = '#8a93a3';
    statusEl.textContent = 'Ветка: ' + (d.branch || '?') + ' · локальный SHA: ' + (d.local_short || '?');

    const table = el('table');
    table.style.width = '100%';
    table.style.borderCollapse = 'collapse';
    const thead = el('thead');
    const trh = el('tr');
    ['Remote', 'URL', 'Remote SHA', 'Состояние', 'Действие'].forEach(h => {
      const th = el('th', h);
      th.style.textAlign = 'left';
      th.style.padding = '4px 8px';
      th.style.borderBottom = '1px solid #333';
      trh.appendChild(th);
    });
    thead.appendChild(trh);
    table.appendChild(thead);
    const tbody = el('tbody');
    (d.remotes || []).forEach(r => {
      const tr = el('tr');
      [r.name, r.url, r.remote_short || '—', r.state].forEach(c => {
        const td = el('td', String(c));
        td.style.padding = '4px 8px';
        td.style.borderBottom = '1px solid #222';
        if (c === 'synced') td.style.color = '#81c784';
        else if (c === 'missing' || c === 'diverged') td.style.color = '#e57373';
        else if (c === 'ahead' || c === 'behind' || c === 'differs') td.style.color = '#ffb74d';
        tr.appendChild(td);
      });
      const tdAct = el('td');
      tdAct.style.padding = '4px 8px';
      tdAct.style.borderBottom = '1px solid #222';
      const btn = el('button', 'Push');
      btn.type = 'button';
      btn.className = 'btn btn--ghost';
      btn.style.fontSize = '.85em';
      btn.style.padding = '2px 8px';
      btn.dataset.pushRemote = r.name;
      tdAct.appendChild(btn);
      tr.appendChild(tdAct);
      tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    remotesEl.innerHTML = '';
    remotesEl.appendChild(table);

    renderList(tagsEl, d.tags, t => {
      const row = el('div');
      row.style.display = 'flex';
      row.style.alignItems = 'center';
      row.style.gap = '.5rem';
      row.style.padding = '2px 0';
      const txt = el('span', (t.name || '') + ' — ' + (t.date || '') + ' — ' + (t.subject || ''));
      txt.style.fontSize = '.9em';
      txt.style.color = '#bbb';
      const del = el('button', '✕');
      del.type = 'button';
      del.style.cssText = 'padding:1px 6px;font-size:.75em;border-radius:3px;border:1px solid #444;background:#1a1a1a;color:#e57373;cursor:pointer;';
      del.dataset.tagDelete = t.name || '';
      del.title = 'Удалить тег локально';
      row.appendChild(txt);
      row.appendChild(del);
      return row;
    }, 'Тегов нет');

    renderList(commitsEl, d.commits, c => {
      const div = el('div', (c.sha || '') + ' ' + (c.date || '') + ' ' + (c.subject || ''));
      div.style.fontSize = '.9em';
      div.style.color = '#bbb';
      div.style.padding = '2px 0';
      return div;
    }, 'Коммитов нет');

    renderList(actionsEl, d.actions, a => {
      const div = el('div', a);
      div.style.fontSize = '.8em';
      div.style.color = '#999';
      div.style.fontFamily = 'monospace';
      div.style.padding = '1px 0';
      return div;
    }, 'Лог действий пуст');
  }

  if (refreshBtn) refreshBtn.addEventListener('click', loadStatus);
  if (fetchBtn) fetchBtn.addEventListener('click', doFetch);
  if (multiPushBtn) multiPushBtn.addEventListener('click', doMultiPush);
  remotesEl.addEventListener('click', (e) => {
    const btn = e.target.closest('button[data-push-remote]');
    if (btn) doPushRemote(btn.dataset.pushRemote);
  });
  tagsEl.addEventListener('click', (e) => {
    const btn = e.target.closest('button[data-tag-delete]');
    if (btn) doTagDelete(btn.dataset.tagDelete);
  });
  if (tagForm) tagForm.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = document.getElementById('tag-name').value.trim();
    const message = document.getElementById('tag-message').value.trim();
    if (!name || !message) { showJob('Заполните имя и сообщение', true); return; }
    doTagCreate(name, message);
  });

  loadStatus();
}
