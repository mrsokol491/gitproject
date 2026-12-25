// project-badges.js — вкладка «Бейджи» на странице проекта (issue #24).
// ES-модуль без window-глобалов. Монтируется в #project-badges.
// URL строит сервер (App\Support\Badge), правила кодирования здесь не дублируются.

const HUB_BASE = (window.location.pathname === '/hub' || window.location.pathname.startsWith('/hub/')) ? '/hub' : '';
const API = HUB_BASE + '/api/project_badges.php';
const DEBOUNCE_MS = 300;

function el(tag, cls, text) {
  const node = document.createElement(tag);
  if (cls) { node.className = cls; }
  if (text !== undefined) { node.textContent = text; }
  return node;
}

async function api(query) {
  const res = await fetch(API + '?' + query, { credentials: 'same-origin' });
  const type = res.headers.get('content-type') || '';
  if (!type.includes('application/json')) {
    throw new Error('ответ не JSON, HTTP ' + res.status);
  }
  const payload = await res.json();
  if (!payload.ok) {
    throw new Error(payload.error || 'ошибка API');
  }
  return payload.data;
}

function buildUi(host) {
  host.textContent = '';
  const ui = {};
  ui.presets = el('div', 'bd-presets');
  const form = el('div', 'bd-form');
  const fields = [
    ['subject', 'Текст слева', 'input'],
    ['status', 'Значение', 'input'],
    ['color', 'Цвет', 'select'],
    ['style', 'Стиль', 'select'],
    ['icon', 'Иконка', 'select'],
  ];
  fields.forEach(([key, label, tag]) => {
    const node = el(tag, 'bd-input');
    node.setAttribute('aria-label', label);
    if (tag === 'input') {
      node.type = 'text';
      node.maxLength = 40;
      node.placeholder = label;
    }
    ui[key] = node;
    form.appendChild(node);
  });
  ui.img = el('img', 'bd-img');
  ui.img.alt = 'Предпросмотр бейджа';
  ui.error = el('div', 'bd-error');
  ui.error.hidden = true;
  ui.out = el('input', 'bd-input bd-out');
  ui.out.readOnly = true;
  ui.out.setAttribute('aria-label', 'Markdown для README');
  ui.copyMd = el('button', 'bd-btn', 'Скопировать Markdown');
  ui.copyMd.type = 'button';
  ui.copyUrl = el('button', 'bd-btn', 'Скопировать URL');
  ui.copyUrl.type = 'button';
  ui.open = el('a', 'bd-btn bd-link', 'Открыть в конструкторе');
  ui.open.target = '_blank';
  ui.open.rel = 'noopener';
  const actions = el('div', 'bd-actions');
  actions.appendChild(ui.copyMd);
  actions.appendChild(ui.copyUrl);
  actions.appendChild(ui.open);
  [ui.presets, form, ui.img, ui.error, ui.out, actions].forEach((n) => host.appendChild(n));
  return ui;
}

function fillSelect(select, values, emptyLabel) {
  select.textContent = '';
  if (emptyLabel !== undefined) {
    const opt = el('option', '', emptyLabel);
    opt.value = '';
    select.appendChild(opt);
  }
  values.forEach((value) => {
    const opt = el('option', '', value);
    opt.value = value;
    select.appendChild(opt);
  });
}

function applyPreset(ui, preset) {
  ui.subject.value = preset.subject || '';
  ui.status.value = preset.value_fallback || '';
  ui.color.value = preset.color || 'blue';
  ui.style.value = preset.style || 'flat';
  ui.icon.value = preset.icon || '';
}

function urlQuery(ui) {
  return new URLSearchParams({
    action: 'badge_url',
    subject: ui.subject.value.trim(),
    status: ui.status.value.trim(),
    color: ui.color.value,
    style: ui.style.value,
    icon: ui.icon.value,
  }).toString();
}

async function copyText(text, button) {
  const original = button.textContent;
  if (!text) {
    button.textContent = 'Нечего копировать';
    setTimeout(() => { button.textContent = original; }, 1500);
    return;
  }
  try {
    await navigator.clipboard.writeText(text);
    button.textContent = 'Скопировано';
  } catch (e) {
    button.textContent = 'Скопируйте вручную из поля';
  }
  setTimeout(() => { button.textContent = original; }, 1500);
}

async function refresh(ui, state) {
  try {
    const data = await api(urlQuery(ui));
    state.url = data.url;
    state.markdown = data.markdown;
    ui.error.hidden = true;
    ui.img.hidden = false;
    ui.img.src = data.url;
    ui.out.value = data.markdown;
    ui.open.href = data.constructor;
  } catch (e) {
    state.url = '';
    state.markdown = '';
    ui.img.hidden = true;
    ui.out.value = '';
    ui.open.removeAttribute('href');
    ui.error.hidden = false;
    ui.error.textContent = e.message;
  }
}

function schedule(ui, state) {
  clearTimeout(state.timer);
  state.timer = setTimeout(() => refresh(ui, state), DEBOUNCE_MS);
}

export async function initProjectBadges() {
  const host = document.getElementById('project-badges');
  if (!host) { return; }
  const ui = buildUi(host);
  const state = { url: '', markdown: '', timer: 0 };
  let dict = {};
  let presets = [];
  try {
    const data = await api('action=badge_presets');
    dict = data.dictionaries || {};
    presets = data.presets || [];
  } catch (e) {
    ui.error.hidden = false;
    ui.error.textContent = 'Пресеты не загружены: ' + e.message;
    return;
  }
  fillSelect(ui.color, dict.colors || []);
  fillSelect(ui.style, dict.styles || []);
  fillSelect(ui.icon, dict.icons || [], '— без иконки —');
  presets.forEach((preset) => {
    const chip = el('button', 'bd-chip', preset.title || preset.code);
    chip.type = 'button';
    chip.addEventListener('click', () => { applyPreset(ui, preset); refresh(ui, state); });
    ui.presets.appendChild(chip);
  });
  [ui.subject, ui.status].forEach((n) => n.addEventListener('input', () => schedule(ui, state)));
  [ui.color, ui.style, ui.icon].forEach((n) => n.addEventListener('change', () => refresh(ui, state)));
  ui.img.addEventListener('error', () => {
    ui.error.hidden = false;
    ui.error.textContent = 'Предпросмотр недоступен: картинка не загрузилась. Markdown скопировать можно.';
  });
  ui.copyMd.addEventListener('click', () => copyText(state.markdown, ui.copyMd));
  ui.copyUrl.addEventListener('click', () => copyText(state.url, ui.copyUrl));
  if (presets.length > 0) { applyPreset(ui, presets[0]); }
  await refresh(ui, state);
}
