const root = document.getElementById('settings-hub');
if (root) {
  const apiVersion = root.dataset.apiVersion;
  const apiChannel = root.dataset.apiChannel;
  const currentEl = document.getElementById('hub-settings-current');
  const channelEl = document.getElementById('hub-settings-channel');
  const updateBtn = document.getElementById('hub-settings-update');
  const refreshBtn = document.getElementById('hub-settings-refresh');
  const rollbackSelect = document.getElementById('hub-settings-rollback-branch');
  const rollbackBtn = document.getElementById('hub-settings-rollback');
  const logEl = document.getElementById('hub-settings-log');
  const betaCheckbox = document.querySelector('input[name="hub_beta"]');

  function showLog(msg) {
    if (!logEl) return;
    logEl.hidden = false;
    logEl.textContent = msg;
  }

  async function loadStatus(force) {
    try {
      if (force) {
        await fetch(apiVersion + '?action=refresh&force=1', { method: 'POST' });
      }
      const res = await fetch(apiVersion + '?action=status', { headers: { 'Accept': 'application/json' } });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'status error');
      const d = data.data;
      if (currentEl) currentEl.textContent = d.current_label || d.local_sha || '?';
      if (channelEl) {
        const stable = d.stable ? d.stable.label : '—';
        const edge = d.edge ? d.edge.label : '—';
        channelEl.textContent = 'stable: ' + stable + ', edge: ' + edge;
      }
    } catch (e) {
      showLog('Статус: ' + e.message);
    }
  }

  async function doUpdate() {
    const channel = betaCheckbox && betaCheckbox.checked ? 'edge' : 'stable';
    let confirm = '';
    if (channel === 'edge') {
      if (!window.confirm('Обновить до edge (нестабильная версия)?')) return;
      confirm = 'EDGE';
    } else {
      if (!window.confirm('Обновить хаб до стабильной версии?')) return;
    }
    showLog('Обновление (' + channel + ')…');
    try {
      const res = await fetch(apiVersion + '?action=update', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ channel, confirm })
      });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'update error');
      showLog((data.data && data.data.log) ? data.data.log : 'Обновление выполнено');
      await loadStatus(false);
    } catch (e) {
      showLog('Ошибка: ' + e.message);
    }
  }

  async function loadBackups() {
    try {
      const res = await fetch(apiVersion + '?action=backups', { headers: { 'Accept': 'application/json' } });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'backups error');
      const backups = (data.data && data.data.backups) || [];
      if (!rollbackSelect) return;
      rollbackSelect.innerHTML = '';
      const opt0 = document.createElement('option');
      opt0.value = '';
      opt0.textContent = '— бэкапы для отката —';
      rollbackSelect.appendChild(opt0);
      backups.forEach(b => {
        const o = document.createElement('option');
        o.value = b.branch;
        o.textContent = b.branch + (b.date ? ' (' + b.date + ')' : '');
        rollbackSelect.appendChild(o);
      });
    } catch (e) {
      showLog('Бэкапы: ' + e.message);
    }
  }

  async function doRollback() {
    const branch = rollbackSelect ? rollbackSelect.value : '';
    if (!branch) { showLog('Выберите бэкап'); return; }
    if (!window.confirm('Откатить хаб к ' + branch + '?')) return;
    showLog('Откат к ' + branch + '…');
    try {
      const res = await fetch(apiVersion + '?action=rollback', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ branch })
      });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'rollback error');
      showLog((data.data && data.data.log) ? data.data.log : 'Откат выполнен');
      await loadStatus(false);
    } catch (e) {
      showLog('Ошибка: ' + e.message);
    }
  }

  if (refreshBtn) refreshBtn.addEventListener('click', () => loadStatus(true));
  if (updateBtn) updateBtn.addEventListener('click', doUpdate);
  if (rollbackBtn) rollbackBtn.addEventListener('click', doRollback);

  loadStatus(false);
  loadBackups();
}

// --- вкладки «Настройки» ---
(() => {
  const nav = document.getElementById('settings-tabs');
  if (!nav) return;
  const tabs = Array.from(nav.querySelectorAll('.pg-tab-btn'));
  const panels = Array.from(document.querySelectorAll('.ws-settings .pg-tab'));
  const show = (targetId) => {
    panels.forEach((p) => { p.hidden = (p.id !== targetId); });
    tabs.forEach((b) => { b.setAttribute('aria-selected', b.dataset.target === targetId ? 'true' : 'false'); });
  };
  nav.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.pg-tab-btn');
    if (btn && btn.dataset.target) show(btn.dataset.target);
  });
  const first = tabs.find((b) => b.dataset.target);
  if (first) show(first.dataset.target);
})();
