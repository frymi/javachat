<?php header('Cache-Control: no-cache'); header('X-Frame-Options: SAMEORIGIN'); header('X-Content-Type-Options: nosniff'); ?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
<title>JavaChat</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body { height: 100%; background: #000; color: #fff; font: 15px Arial, Helvetica, sans-serif; }
  #app { display: flex; flex-direction: column; height: 100vh; height: 100dvh; }
  #main { flex: 1; display: flex; min-height: 0; }
  #log { flex: 1; overflow-y: auto; padding: 2px 4px; line-height: 1.3; }
  #log div { white-space: pre-wrap; overflow-wrap: anywhere; min-height: 1.3em; }
  #side { width: 180px; display: flex; flex-direction: column; border-left: 14px solid #eee; padding: 2px 4px; }
  #users, #rooms { overflow-y: auto; flex: 1; }
  #rooms div { cursor: pointer; }
  .sys { color: #888; }
  .nick { color: #ffc34d; }
  .pm { color: #7fd17f; }
  .me-act { color: #c9a0ff; }
  .draft .caret { display: inline-block; width: 7px; height: 1em; background: #888; vertical-align: text-bottom; }
  .self { color: #4fd6c8; }
  form#bar { display: flex; border-top: 1px solid #555; }
  #input { flex: 1; background: #000; color: #fff; border: 0; padding: 8px 4px; font: inherit; outline: none; }
  #status { color: #888; padding: 8px 6px; font-size: 12px; white-space: nowrap; }
  #login { position: fixed; inset: 0; background: #000; display: flex; align-items: center; justify-content: center; }
  #login form { border: 1px solid #555; padding: 20px; width: 260px; display: flex; flex-direction: column; gap: 10px; }
  #login input, #login select, #login button { background: #111; color: #fff; border: 1px solid #555; padding: 8px; font: inherit; }
  #err { color: #f77; min-height: 1.2em; }
  [hidden] { display: none !important; }
  #top, #sendbtn { display: none; }
  #live { display: none; }
  @media (max-width: 700px), (pointer: coarse) and (max-height: 500px) {
    #app { position: fixed; left: 0; right: 0; top: 0; }
    #top { display: block; width: 100%; background: #111; color: #ccc; border: 0; border-bottom: 1px solid #333;
           padding: 6px; font: 13px Arial, sans-serif; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #main { position: relative; }
    #side { display: none; position: absolute; top: 0; right: 0; bottom: 0; width: 70%; background: #000; border-left: 2px solid #eee; z-index: 2; }
    #side.open { display: flex; }
    #side div div { padding: 6px 0; }
    #live { display: block; flex: none; max-height: 45%; overflow-y: auto; background: #101010; padding: 0 4px; }
    #live:empty { display: none; }
    #live > div { border-top: 1px solid #333; line-height: 1.3; max-height: 3.9em; overflow: hidden; white-space: pre-wrap; overflow-wrap: anywhere; }
    #input { font-size: 16px; min-width: 0; }
    #status { display: none; }
    #sendbtn { display: block; background: #222; color: #fff; border: 0; padding: 0 16px; font-size: 18px; }
    #bar { padding-bottom: env(safe-area-inset-bottom); }
    #login { overflow-y: auto; }
    #login form { margin: auto; }
  }
</style>
</head>
<body>
<div id="app">
  <button id="top" type="button">offline</button>
  <div id="main">
    <div id="log"></div>
    <div id="side"><div id="users"><div class="sys">-login-</div></div><div id="rooms"></div></div>
  </div>
  <div id="live"></div>
  <form id="bar" autocomplete="off">
    <input id="input" maxlength="500" placeholder="Piš… ostatní to vidí hned (/help)" enterkeyhint="send">
    <span id="status">offline</span>
    <button id="sendbtn" aria-label="Odeslat">➤</button>
  </form>
</div>
<div id="login">
  <form>
    <b>JavaChat</b>
    <input id="nick" placeholder="Přezdívka" maxlength="20" required>
    <input id="pass" type="password" maxlength="72" placeholder="Heslo (jen registrovaní)" autocomplete="current-password">
    <label class="sys"><input id="register" type="checkbox"> Zaregistrovat tuto přezdívku</label>
    <input id="age" type="number" min="1" max="120" placeholder="Věk (nepovinné)">
    <select id="sex"><option value="">Pohlaví (nepovinné)</option><option value="M">M</option><option value="F">F</option></select>
    <small class="sys">Pozor: ostatní vidí text už během psaní, včetně překlepů. Vypnout: /live off</small>
    <button>Vstoupit</button>
    <a href="top.php" target="_blank" class="self">Žebříček hodin</a>
    <div id="err"></div>
  </form>
</div>
<script>
'use strict';
const $ = id => document.getElementById(id);
const log = $('log'), input = $('input');
const lines = new Map();          // číslo řádku -> element
let me = null, myNick = '', token = '', since = 0, seq = 0, live = true;
let queue = [], busy = false, timer = null, due = 0, running = false, errors = 0, lastActive = 0, lastStart = 0, dirty = false;

function el(cls, text) {
  const e = document.createElement('span');
  e.className = cls; e.textContent = text;   // nikdy innerHTML (XSS)
  return e;
}
function atBottom() { return log.scrollHeight - log.scrollTop - log.clientHeight < 40; }
function change(fn) { const stick = atBottom(); fn(); if (stick) log.scrollTop = log.scrollHeight; }
function add(parts, cls = '') {
  const d = document.createElement('div');
  d.className = cls; d.append(...parts);
  d.dataset.time = new Date().toLocaleTimeString('cs-CZ');
  change(() => {
    log.append(d);
    while (log.childElementCount > 500) log.firstElementChild.remove();
  });
  return d;
}
const sys = text => add([text], 'sys');

const narrow = matchMedia('(max-width: 700px), (pointer: coarse) and (max-height: 500px)');
// Na PC řádek zůstává na svém místě v okně, na mobilu je rozepsaný text v pruhu nad psaním.
function setLine(id, nick, text, draft) {
  const dock = draft && narrow.matches;
  if (dock && nick === myNick) return dropLine(id);   // svůj text vidím v políčku
  change(() => {
    const target = dock ? $('live') : log;
    let d = lines.get(id);
    if (!d) { d = document.createElement('div'); lines.set(id, d); target.append(d); }
    else if (d.parentNode !== target) target.append(d);
    d.className = draft ? 'draft' : '';
    if (!draft) d.dataset.time = new Date().toLocaleTimeString('cs-CZ');
    const body = draft && text === null ? el('sys', 'píše…') : el('', text);
    d.replaceChildren(el(nick === myNick ? 'self' : 'nick', nick + ': '), body);
    if (draft) d.append(el('caret', ''));
    d.scrollTop = d.scrollHeight;                      // u dlouhého textu ukázat konec
  });
  if (!draft) lines.delete(id);
}
function dropLine(id) { const d = lines.get(id); if (d) change(() => d.remove()); lines.delete(id); }


function wake(ms) {            // naplánuje nejbližší dotaz
  if (!running || busy) return;
  const at = Math.max(Date.now() + ms, lastStart + 300);
  if (timer && due <= at) return;
  clearTimeout(timer); due = at; timer = setTimeout(sync, at - Date.now());
}
async function call(body) {
  const ctl = new AbortController(), t = setTimeout(() => ctl.abort(), 8000);
  try {
    const r = await fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), signal: ctl.signal });
    return await r.json();
  } finally { clearTimeout(t); }
}
function stop(text) {
  running = false; clearTimeout(timer); timer = null; token = '';
  for (const id of [...lines.keys()]) dropLine(id);
  $('status').textContent = 'offline';
  if (text) sys(text);
}
async function sync() {
  timer = null;
  if (!running || busy) return;
  busy = true; lastStart = Date.now();
  try {
    if (!token) {
      const r = await call({ a: 'hello', ...me });
      if (r.error) {
        if ($('login').hidden) { sys(r.error); throw new Error(r.error); }
        $('err').textContent = r.error; running = false; return;
      }
      token = r.token; since = r.since; seq = 0; queue = [];
      me.register = false; $('pass').value = '';
      if (!live) queue.push({ seq: ++seq, text: '/live off' });
      dirty = !!input.value;
      $('login').hidden = true; input.focus(); sys('Spojení navázáno.');
      return;
    }
    const body = { a: 'sync', token, since, msgs: queue.slice(0, 5) };
    if (dirty) {
      const v = input.value, hidden = v.trimStart().startsWith('/');
      // příkazy a text při vypnutém živém psaní neopouštějí prohlížeč
      body.draft = live && !hidden ? v : '';
      body.typing = !live && !hidden && !!v;
      dirty = false;
    }
    let r;
    try { r = await call(body); } catch (e) { if ('draft' in body) dirty = true; throw e; }
    if (!running) return;
    if (r.error) { if (r.fatal) { stop(r.error); return; } throw new Error(r.error); }
    if (r.expired) { token = ''; for (const id of [...lines.keys()]) dropLine(id); sys('Spojení vypršelo, připojuji znovu...'); return; }
    errors = 0; since = r.since; live = r.live; myNick = me.nick = r.you;
    queue = queue.filter(m => m.seq > r.seq);
    render(r);
    $('status').textContent = 'připojeno';
  } catch (e) {
    if (++errors === 2) { $('status').textContent = 'obnovuji…'; sys('Spojení ztraceno, zkouším znovu.'); }
  } finally {
    busy = false;
    const idle = document.hidden ? 5000 : Date.now() - lastActive < 5000 ? 400 : 1500;
    wake(errors ? Math.min(1000 * 2 ** errors, 15000) : (dirty || queue.length || since === 0) ? 300 : idle);
  }
}
function render(r) {
  if (r.events.length || r.drafts.length) lastActive = Date.now();
  for (const e of r.events) {
    if (e.t === 'commit') setLine(e.line, e.nick, e.text, false);
    else if (e.t === 'sys') sys(e.text);
    else if (e.t === 'link') link(e.url, e.text);
    else if (e.t === 'export') exportFile(e);
    else if (e.t === 'me') add(['* ' + e.nick + ' ' + e.text], 'me-act');
    else if (e.t === 'pm') add([(e.from ? `[od ${e.from}] ` : `[pro ${e.toNick}] `) + e.text], 'pm');
  }
  const seen = new Set(r.drafts.map(d => d.line));
  for (const id of [...lines.keys()]) if (!seen.has(id)) dropLine(id);
  for (const d of r.drafts) setLine(d.line, d.nick, d.text, true);
  $('users').replaceChildren(...r.users.map(u => {
    const d = document.createElement('div');
    d.className = u.nick === r.you ? 'self' : '';
    d.textContent = (u.role === 'moderator' ? '@' : '') + u.nick + (u.age ? ', ' + u.age : '') + (u.away ? ' (pryč)' : '');
    d.onclick = () => { if (token) send('/whois ' + u.nick); };   // klepnutí na jméno ukáže profil
    return d;
  }));
  $('rooms').replaceChildren(...r.rooms.map(x => {
    const d = document.createElement('div');
    d.textContent = `${x.name} (${x.count})`;
    d.className = x.name === r.room ? '' : 'sys';
    d.onclick = () => { if (x.name !== r.room) send('/join ' + x.name); };
    return d;
  }));
  document.title = `${r.room} – JavaChat`;
}
function link(url, text) {
  const a = document.createElement('a');
  a.href = url; a.target = '_blank'; a.rel = 'noopener'; a.className = 'self'; a.textContent = text;
  add([a]);
}
function exportFile(e) {
  let name, body;
  if (e.what === 'ucet') { name = 'javachat-ucet.json'; body = JSON.stringify(e.data, null, 2); }
  else {
    // to, co je na obrazovce: bez rozepsaných řádků, soukromé jen na /export vse
    const rows = [...log.children].filter(d => !d.classList.contains('draft') && (e.private || !d.classList.contains('pm')));
    name = 'javachat-' + new Date().toISOString().slice(0, 10) + '.txt';
    body = rows.map(d => '[' + d.dataset.time + '] ' + d.textContent).join('\r\n');
  }
  const url = URL.createObjectURL(new Blob(['\ufeff' + body], { type: 'text/plain;charset=utf-8' }));
  const a = document.createElement('a');
  a.href = url; a.download = name; a.className = 'self'; a.textContent = 'Stáhnout ' + name;
  add([a]);                          // odkaz zůstane i pro mobil, kde se stažení samo nespustí
  a.click();
}
function send(text) { queue.push({ seq: ++seq, text }); lastActive = Date.now(); wake(0); }

input.addEventListener('input', () => { dirty = true; lastActive = Date.now(); wake(0); });
input.addEventListener('keydown', e => { if (e.key === 'Escape') { input.value = ''; dirty = true; wake(0); } });
$('bar').addEventListener('submit', e => {
  e.preventDefault();
  const v = input.value.trim();
  if (!token || !v) return;
  input.value = '';
  if (v === '/clear') { log.replaceChildren(); $('live').replaceChildren(); lines.clear(); dirty = true; wake(0); return; }
  dirty = false;
  send(v);
});
$('login').querySelector('form').addEventListener('submit', e => {
  e.preventDefault();
  if (busy) return;
  me = { nick: $('nick').value.trim(), age: $('age').value, sex: $('sex').value, pass: $('pass').value, register: $('register').checked };
  myNick = me.nick; token = ''; since = 0; errors = 0; running = true; $('err').textContent = '';
  log.replaceChildren();
  sys('Vítej do JavaChatu!'); sys('Kontaktuji server...');
  sync();
});
document.addEventListener('visibilitychange', () => { if (!document.hidden) wake(0); });
addEventListener('pagehide', () => {
  if (token) navigator.sendBeacon('api.php', new Blob([JSON.stringify({ a: 'bye', token })], { type: 'application/json' }));
});
$('nick').focus();

// mobil: výška podle viditelné plochy (klávesnice), seznam lidí pod horní lištou
const vv = window.visualViewport;
function fit() {
  if (!vv) return;
  $('app').style.height = narrow.matches ? vv.height + 'px' : '';
  $('app').style.top = narrow.matches ? vv.offsetTop + 'px' : '';
  log.scrollTop = log.scrollHeight;
}
if (vv) { vv.addEventListener('resize', fit); vv.addEventListener('scroll', fit); fit(); }
$('top').addEventListener('click', () => $('side').classList.toggle('open'));
$('log').addEventListener('click', () => $('side').classList.remove('open'));
$('sendbtn').addEventListener('pointerdown', e => e.preventDefault());   // klávesnice zůstane otevřená
new MutationObserver(() => {
  const room = $('rooms').querySelector('div:not(.sys)');
  const names = [...$('users').children].map(d => d.textContent).join(' · ');
  $('top').textContent = '☰ ' + (room ? room.textContent + ': ' : '') + names;
}).observe($('side'), { childList: true, subtree: true });
</script>
</body>
</html>
