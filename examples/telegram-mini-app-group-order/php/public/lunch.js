const byId = id => document.getElementById(id);
const app = window.Telegram?.WebApp;
const invitation = new URLSearchParams(location.search).get('invite') || app?.initDataUnsafe?.start_param || '';
const savedKey = 'lunch-id-' + (app?.initDataUnsafe?.user?.id ?? 'demo');
let id = invitation ? 0 : Number(sessionStorage.getItem(savedKey) || 0);
let cart, busy = false, reviewing = false;
const money = kop => (kop / 100).toLocaleString('ru-RU') + ' ₽';

async function api(action, fields = {}) {
  const res = await fetch('api.php', {
    method: 'POST', headers: {'Content-Type': 'application/json', 'X-Lunch': '1',
      'X-Telegram-Init-Data': app?.initData || ''},
    body: JSON.stringify({action, id, ...fields})
  });
  const result = await res.json();
  if (!res.ok) throw new Error(result.error);
  return result;
}

function button(parent, title, action) {
  const el = document.createElement('button');
  el.textContent = title;
  el.onclick = action;
  parent.append(el);
}

function show(result) {
  const actions = byId('actions'), area = byId('cart');
  actions.replaceChildren();
  area.replaceChildren();
  if (result.login) {
    for (const [role, label] of [['anna','Анна'],['boris','Борис']]) {
      button(actions, 'Войти как ' + label, () => request('login', {role}));
    }
    return;
  }
  byId('who').textContent = 'Участник: ' + result.name;
  cart = result.view;
  if (!cart) {
    button(actions, 'Собрать обед', () => request('create'));
    if (invitation) button(actions, 'Присоединиться', () => request('join', {invite: invitation}));
    return;
  }
  id = cart.id;
  sessionStorage.setItem(savedKey, String(id));
  if (result.invite) {
    const field = document.createElement('input');
    field.readOnly = true;
    field.setAttribute('aria-label', 'Ссылка для коллег');
    field.value = new URL(result.invite, location.href).href;
    byId('invite').replaceChildren('Ссылка для коллег ', field);
  }
  if (cart.state === 'frozen') byId('invite').replaceChildren();
  const list = document.createElement('ul');
  for (const row of cart.lines) {
    const li = document.createElement('li');
    li.textContent = row.participant + ' · ' + row.name + ' × ' + row.qty + ' · ' + money(row.amount);
    list.append(li);
  }
  area.append(list, 'Итого ' + money(cart.total));
  if (cart.state === 'frozen') {
    area.append(' · Заказ зафиксирован');
    return;
  }
  for (const dish of cart.menu) {
    const qty = cart.lines.find(r => r.person === cart.me && r.dish === dish.id)?.qty || 0;
    for (const step of [1,-1]) {
      if (reviewing || qty + step < 0 || qty + step > 20) continue;
      button(actions, (step > 0 ? '+ ' : '− ') + dish.name, () => request('quantity',
        {dish: dish.id, qty: qty + step, version: cart.version}));
    }
  }
  if (cart.organizer && cart.total) {
    if (reviewing) button(actions, 'Оформить за ' + money(cart.total),
      () => request('freeze', {version: cart.version}));
    else button(actions, 'Проверить состав', () => { reviewing = true; show(result); });
  }
}

async function request(action, fields) {
  if (busy) return;
  busy = true;
  try {
    show(await api(action, fields));
    if (action !== 'read') byId('status').textContent = '';
  } catch (error) {
    byId('status').textContent = error.message;
    reviewing = false;
    if (id) {
      try { show(await api('read')); } catch { id = 0; sessionStorage.removeItem(savedKey); show(await api('read')); }
    }
  } finally { busy = false; }
}
app?.ready();
request('read');
setInterval(() => {
  if (id && !reviewing && !document.hidden && cart?.state === 'open') request('read');
}, 3000);
