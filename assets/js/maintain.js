const root = document.getElementById('maintain-sync');
if (root) {
  const apiStatus = root.dataset.apiStatus;
  const apiActions = root.dataset.apiActions;
  const statusEl = document.getElementById('maintain-status');
  const remotesEl = document.getElementById('maintain-remotes');
  const tagsEl = document.getElementById('maintain-tags');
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
    const msgEl = document.getElementById('maintain-multi-push-message');
    const message = msgEl ? msgEl.value.trim() : '';
    let confirmText = 'Опубликовать хаб во все remote (gitproject-sync-hub.sh)?\n';
    confirmText += 'Создаст коммит при наличии локальных изменений и запушит во все remote.';
    if (message) {
      const preview = message.length > 80 ? message.slice(0, 80) + '…' : message;
      confirmText += '\n\nСообщение коммита: "' + preview + '"';
    } else {
      confirmText += '\nСообщение: служебное (sync: gitproject hub …)';
    }
    if (!confirm(confirmText)) return;
    showJob('Запуск multi-push…');
    try {
      const payload = { action: 'multi_push', confirm: 'YES' };
      if (message) payload.message = message;
      const { res, data } = await postAction(payload);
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
      loadNotes();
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


    renderList(actionsEl, d.actions, a => {
      const div = el('div', a);
      div.style.fontSize = '.8em';
      div.style.color = '#999';
      div.style.fontFamily = 'monospace';
      div.style.padding = '1px 0';
      return div;
    }, 'Лог действий пуст');

    renderRemotesManage(d.remotes);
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
    if (!name) { showJob('Заполните имя тега', true); return; }
    doTagCreate(name, message);
  });
  const tagAutofillBtn = document.getElementById('tag-autofill');
  if (tagAutofillBtn) tagAutofillBtn.addEventListener('click', async () => {
    const name = document.getElementById('tag-name').value.trim();
    if (!name) { showJob('Сначала укажите имя тега', true); return; }
    try {
      const { res, data } = await postAction({ action: 'tag_preview', name });
      const msg = (data && data.ok && data.data && data.data.message) ? data.data.message : '';
      if (res.ok && msg) {
        document.getElementById('tag-message').value = msg;
      } else {
        showJob('Не удалось сгенерировать: ' + ((data && data.error) || 'ошибка'), true);
      }
    } catch (err) {
      showJob('Ошибка: ' + err.message, true);
    }
  });

  function renderRemotesManage(remotes) {
    const container = document.getElementById('maintain-remotes-list');
    if (!container) return;
    container.innerHTML = '';
    container.style.color = '';
    if (!remotes || remotes.length === 0) {
      const d = el('div', 'Remote\'ов нет.');
      d.style.color = '#8a93a3';
      container.appendChild(d);
      return;
    }
    const table = el('table');
    table.style.width = '100%';
    table.style.borderCollapse = 'collapse';
    remotes.forEach(r => {
      const tr = el('tr');
      tr.style.borderBottom = '1px solid #222';

      const tdName = el('td', r.name);
      tdName.style.padding = '4px 8px';
      tdName.style.fontWeight = 'bold';
      tdName.style.width = '10rem';
      tdName.style.whiteSpace = 'nowrap';
      tr.appendChild(tdName);

      const tdUrl = el('td');
      tdUrl.style.padding = '4px 8px';
      const inp = document.createElement('input');
      inp.type = 'text';
      inp.value = r.url || '';
      inp.dataset.remoteUrl = r.name;
      inp.style.cssText = 'width:100%;padding:.3rem;border-radius:4px;border:1px solid #333;background:#1a1a1a;color:#ddd;font-size:.9em;';
      tdUrl.appendChild(inp);
      tr.appendChild(tdUrl);

      const tdAct = el('td');
      tdAct.style.padding = '4px 8px';
      tdAct.style.whiteSpace = 'nowrap';

      const saveBtn = el('button', 'Сохранить');
      saveBtn.type = 'button';
      saveBtn.className = 'btn btn--ghost';
      saveBtn.style.fontSize = '.85em';
      saveBtn.style.padding = '2px 8px';
      saveBtn.style.marginRight = '.25rem';
      saveBtn.dataset.remoteSave = r.name;
      tdAct.appendChild(saveBtn);

      const delBtn = el('button', 'Удалить');
      delBtn.type = 'button';
      delBtn.style.cssText = 'padding:2px 8px;font-size:.85em;border-radius:4px;border:1px solid #d66;background:transparent;color:#e57373;cursor:pointer;';
      delBtn.dataset.remoteDelete = r.name;
      tdAct.appendChild(delBtn);

      tr.appendChild(tdAct);
      table.appendChild(tr);
    });
    container.appendChild(table);
  }

  async function doRemoteAdd(name, url) {
    showJob('Добавление remote ' + name + '…');
    try {
      const { res, data } = await postAction({ action: 'remote_add', name, url });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      showJob('Remote добавлен: ' + name);
      const frm = document.getElementById('maintain-remote-add');
      if (frm) frm.reset();
      await loadStatus();
    } catch (e) { showJob('Добавление: ' + e.message, true); }
  }

  async function doRemoteSave(name, url) {
    if (!url) { showJob('Пустой URL', true); return; }
    showJob('Изменение URL remote ' + name + '…');
    try {
      const { res, data } = await postAction({ action: 'remote_set_url', name, url });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      if (data.data && data.data.unchanged) {
        showJob('URL не изменился: ' + name);
      } else {
        showJob('URL обновлён: ' + name);
      }
      await loadStatus();
    } catch (e) { showJob('Сохранение: ' + e.message, true); }
  }

  async function doRemoteDelete(name) {
    if (!confirm('Удалить remote «' + name + '» из локального репозитория хаба?\nСам репозиторий на хосте не удаляется.')) return;
    showJob('Удаление remote ' + name + '…');
    try {
      const { res, data } = await postAction({ action: 'remote_remove', name, confirm: 'YES' });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      showJob('Remote удалён: ' + name);
      await loadStatus();
    } catch (e) { showJob('Удаление: ' + e.message, true); }
  }

  const remotesListEl = document.getElementById('maintain-remotes-list');
  if (remotesListEl) {
    remotesListEl.addEventListener('click', (e) => {
      const saveBtn = e.target.closest('button[data-remote-save]');
      if (saveBtn) {
        const tr = saveBtn.closest('tr');
        const inp = tr ? tr.querySelector('input[data-remote-url]') : null;
        if (inp) doRemoteSave(saveBtn.dataset.remoteSave, inp.value.trim());
        return;
      }
      const delBtn = e.target.closest('button[data-remote-delete]');
      if (delBtn) doRemoteDelete(delBtn.dataset.remoteDelete);
    });
  }

  const remoteAddForm = document.getElementById('maintain-remote-add');
  if (remoteAddForm) {
    remoteAddForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const name = document.getElementById('remote-name').value.trim();
      const url = document.getElementById('remote-url').value.trim();
      if (!name || !url) { showJob('Заполните имя и URL', true); return; }
      doRemoteAdd(name, url);
    });
  }
  async function loadNotes() {
    const listEl = document.getElementById('maintain-notes-list');
    const selectEl = document.getElementById('note-sha');
    const msgEl = document.getElementById('note-message');
    if (!listEl) return;
    try {
      const res = await fetch(apiActions + '?action=notes_list', { headers: { 'Accept': 'application/json' } });
      const data = await res.json();
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      renderNotes(data.data.commits || []);
      if (selectEl) {
        const prev = selectEl.value;
        selectEl.innerHTML = '';
        (data.data.commits || []).forEach(c => {
          const o = el('option', (c.short || '') + ' — ' + (c.date || '') + ' — ' + (c.subject || ''));
          o.value = c.sha || '';
          selectEl.appendChild(o);
        });
        if (prev && Array.from(selectEl.options).some(o => o.value === prev)) {
          selectEl.value = prev;
        }
        syncNoteMessage(selectEl, msgEl, data.data.commits || []);
      }
    } catch (e) {
      listEl.textContent = 'Ошибка загрузки заметок: ' + e.message;
      listEl.style.color = '#e57373';
    }
  }

  function syncNoteMessage(selectEl, msgEl, commits) {
    if (!selectEl || !msgEl) return;
    const c = commits.find(x => x.sha === selectEl.value);
    if (c) {
      msgEl.value = c.note || '';
    }
  }

  function renderNotes(commits) {
    const listEl = document.getElementById('maintain-notes-list');
    if (!listEl) return;
    listEl.innerHTML = '';
    listEl.style.color = '';
    if (!commits.length) {
      const d = el('div', 'Коммитов нет.');
      d.style.color = '#8a93a3';
      listEl.appendChild(d);
      return;
    }
    const table = el('table');
    table.style.width = '100%';
    table.style.borderCollapse = 'collapse';
    const thead = el('thead');
    const trh = el('tr');
    ['SHA', 'Дата', 'Сообщение коммита', 'Заметка', ''].forEach(h => {
      const th = el('th', h);
      th.style.textAlign = 'left';
      th.style.padding = '4px 8px';
      th.style.borderBottom = '1px solid #333';
      trh.appendChild(th);
    });
    thead.appendChild(trh);
    table.appendChild(thead);
    const tbody = el('tbody');
    commits.forEach(c => {
      const tr = el('tr');
      const tdSha = el('td', c.short || '');
      tdSha.style.padding = '4px 8px';
      tdSha.style.borderBottom = '1px solid #222';
      tdSha.style.fontFamily = 'monospace';
      tr.appendChild(tdSha);

      const tdDate = el('td', c.date || '');
      tdDate.style.padding = '4px 8px';
      tdDate.style.borderBottom = '1px solid #222';
      tr.appendChild(tdDate);

      const tdSubj = el('td', c.subject || '');
      tdSubj.style.padding = '4px 8px';
      tdSubj.style.borderBottom = '1px solid #222';
      tr.appendChild(tdSubj);

      const tdNote = el('td', c.note || '—');
      tdNote.style.padding = '4px 8px';
      tdNote.style.borderBottom = '1px solid #222';
      tdNote.style.whiteSpace = 'pre-wrap';
      if (c.note) tdNote.style.color = '#ffd54f'; else tdNote.style.color = '#666';
      tr.appendChild(tdNote);

      const tdAct = el('td');
      tdAct.style.padding = '4px 8px';
      tdAct.style.borderBottom = '1px solid #222';
      tdAct.style.whiteSpace = 'nowrap';
      if (c.note) {
        const del = el('button', 'Удалить');
        del.type = 'button';
        del.style.cssText = 'padding:2px 8px;font-size:.85em;border-radius:4px;border:1px solid #d66;background:transparent;color:#e57373;cursor:pointer;';
        del.dataset.noteDelete = c.sha || '';
        tdAct.appendChild(del);
      } else {
        const add = el('button', 'Выбрать');
        add.type = 'button';
        add.style.cssText = 'padding:2px 8px;font-size:.85em;border-radius:4px;border:1px solid #444;background:transparent;color:#bbb;cursor:pointer;';
        add.dataset.noteSelect = c.sha || '';
        tdAct.appendChild(add);
      }
      tr.appendChild(tdAct);
      tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    listEl.appendChild(table);
  }

  async function doNoteSave(sha, message) {
    if (!sha || !message) { showJob('Выберите коммит и заполните сообщение', true); return; }
    showJob('Сохранение заметки…');
    try {
      const { res, data } = await postAction({ action: 'notes_add', sha, message });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      showJob('Заметка сохранена: ' + (data.data.short || sha));
      await loadNotes();
    } catch (e) { showJob('Заметка: ' + e.message, true); }
  }

  async function doNoteDelete(sha) {
    if (!confirm('Удалить заметку у коммита ' + sha.slice(0, 7) + '?')) return;
    showJob('Удаление заметки…');
    try {
      const { res, data } = await postAction({ action: 'notes_remove', sha, confirm: 'YES' });
      if (!res.ok || !data.ok) throw new Error(data.error || ('HTTP ' + res.status));
      showJob('Заметка удалена: ' + sha.slice(0, 7));
      await loadNotes();
    } catch (e) { showJob('Удаление: ' + e.message, true); }
  }

  const noteForm = document.getElementById('maintain-note-form');
  const noteSha = document.getElementById('note-sha');
  const noteMessage = document.getElementById('note-message');
  if (noteSha) {
    noteSha.addEventListener('change', () => {
      fetch(apiActions + '?action=notes_list', { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(data => { if (data.ok) syncNoteMessage(noteSha, noteMessage, data.data.commits || []); })
        .catch(() => {});
    });
  }
  if (noteForm) {
    noteForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const sha = noteSha ? noteSha.value : '';
      const message = noteMessage ? noteMessage.value.trim() : '';
      doNoteSave(sha, message);
    });
  }
  const notesListEl = document.getElementById('maintain-notes-list');
  if (notesListEl) {
    notesListEl.addEventListener('click', (e) => {
      const delBtn = e.target.closest('button[data-note-delete]');
      if (delBtn) { doNoteDelete(delBtn.dataset.noteDelete); return; }
      const selBtn = e.target.closest('button[data-note-select]');
      if (selBtn && noteSha) {
        noteSha.value = selBtn.dataset.noteSelect;
        if (noteMessage) noteMessage.value = '';
        if (noteMessage) noteMessage.focus();
        window.scrollTo({ top: 0, behavior: 'smooth' });
      }
    });
  }
  window.__maintainLoadNotes = loadNotes;
  loadStatus();
}

// --- вкладки «Обслуживание хаба» ---
(() => {
  const nav = document.getElementById('maintain-tabs');
  if (!nav) return;
  const tabs = Array.from(nav.querySelectorAll('.pg-tab-btn'));
  const panels = Array.from(document.querySelectorAll('.ws-maintain .pg-tab'));
  const show = (targetId) => {
    panels.forEach((p) => { p.hidden = (p.id !== targetId); });
    tabs.forEach((b) => { b.setAttribute('aria-selected', b.dataset.target === targetId ? 'true' : 'false'); });
  };
  let notesLoaded = false;
  const activate = (targetId) => {
    show(targetId);
    if (targetId === 'maintain-notes-sec' && !notesLoaded) {
      notesLoaded = true;
      if (typeof window.__maintainLoadNotes === 'function') { window.__maintainLoadNotes(); }
    }
  };
  nav.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.pg-tab-btn');
    if (btn && btn.dataset.target) activate(btn.dataset.target);
  });
  const first = tabs.find((b) => b.dataset.target);
  if (first) activate(first.dataset.target);
})();
