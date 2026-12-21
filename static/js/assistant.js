/* ITOMS Assistant chat. Plain DOM only: all text is set with textContent, so a reply can never inject HTML. */
(function () {
  var root = document.getElementById('chat'); if (!root) { return; }
  var csrf = (document.querySelector('meta[name="csrf"]') || {}).content || '', base = (document.querySelector('meta[name="base"]') || {}).content || '';
  var log = root.querySelector('.chatlog'), form = root.querySelector('form'), box = form.querySelector('textarea'), btn = form.querySelector('button.send'), list = root.querySelector('.convlist'), status = root.querySelector('.chatstatus');
  var convId = 0, busy = false, reduced = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
  function post(path, data) {
    var b = Object.keys(data || {}).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(data[k]); }).concat('_csrf=' + encodeURIComponent(csrf)).join('&');
    return fetch(base + path, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' }, body: b }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); });
  }
  function get(path) { return fetch(base + path, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); }); }
  function inline(parent, text) {
    text.split(/(\*\*[^*]+\*\*|`[^`]+`)/).forEach(function (p) {
      if (!p) { return; }
      if (/^\*\*[^*]+\*\*$/.test(p)) { parent.appendChild(el('strong', '', p.slice(2, -2))); }
      else if (/^`[^`]+`$/.test(p)) { parent.appendChild(el('code', '', p.slice(1, -1))); }
      else { parent.appendChild(document.createTextNode(p)); }
    });
  }
  function markdown(text) {
    var out = el('div', 'md'), lines = String(text).split('\n'), i = 0, ul = null, code = null;
    for (; i < lines.length; i++) {
      var l = lines[i];
      if (/^```/.test(l)) { if (code) { out.appendChild(code); code = null; } else { code = el('pre', 'codeblock'); code.appendChild(el('code', '', '')); } continue; }
      if (code) { code.firstChild.textContent += (code.firstChild.textContent ? '\n' : '') + l; continue; }
      var m = l.match(/^\s*(?:[-*]|\d+[.)])\s+(.*)$/);
      if (m) { if (!ul) { ul = el('ul'); out.appendChild(ul); } var li = el('li'); inline(li, m[1]); ul.appendChild(li); continue; }
      ul = null; if (l.trim() === '') { continue; }
      var p = el('p'); inline(p, l); out.appendChild(p);
    }
    if (code) { out.appendChild(code); } return out;
  }
  function safeUrl(u) { return typeof u === 'string' && u.charAt(0) === '/' && u.charAt(1) !== '/' ? u : (typeof u === 'string' && u.indexOf(location.origin + '/') === 0 ? u : ''); }
  function addMsg(role, text, sources, meta) {
    var row = el('div', 'msg ' + role), bub = el('div', 'bubble'); row.appendChild(bub); log.appendChild(row);
    if (role === 'user') { bub.textContent = text; log.scrollTop = log.scrollHeight; return row; }
    var body = markdown(text);
    if (!reduced && meta && meta.fresh) { typeIn(bub, body); } else { bub.appendChild(body); }
    if (sources && sources.length) { var s = el('div', 'srcs'); s.appendChild(el('span', 'muted small', 'Sources: ')); sources.forEach(function (x) { var u = safeUrl(x.url); if (!u) { return; } var a = el('a', 'srcchip', '[' + x.n + '] ' + x.title); a.href = u; s.appendChild(a); }); bub.appendChild(s); }
    var bar = el('div', 'msgbar');
    var cp = el('button', 'linkbtn', 'Copy'); cp.type = 'button'; cp.addEventListener('click', function () { (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { cp.textContent = 'Copied'; }, function () { cp.textContent = 'Copy not allowed'; }); }); bar.appendChild(cp);
    if (meta && meta.id) { [['Helpful', 1], ['Not helpful', -1]].forEach(function (f) { var b = el('button', 'linkbtn', f[0]); b.type = 'button'; if (meta.feedback === f[1]) { b.classList.add('on'); } b.addEventListener('click', function () { post('/assistant/feedback', { message_id: meta.id, value: f[1] }).then(function (r) { if (r.ok) { b.textContent = 'Thanks'; } }); }); bar.appendChild(b); }); }
    if (meta && meta.mode === 'rules') { bar.appendChild(el('span', 'muted small', 'Built-in search')); }
    bub.appendChild(bar); log.scrollTop = log.scrollHeight; return row;
  }
  function typeIn(bub, body) {
    var nodes = Array.prototype.slice.call(body.children); nodes.forEach(function (n) { n.style.display = 'none'; }); bub.appendChild(body); var k = 0;
    (function next() { if (k >= nodes.length) { log.scrollTop = log.scrollHeight; return; } nodes[k].style.display = ''; k++; log.scrollTop = log.scrollHeight; setTimeout(next, 120); })();
  }
  function loading() { var r = el('div', 'msg assistant'), b = el('div', 'bubble typing'); b.setAttribute('aria-label', 'The assistant is thinking'); for (var i = 0; i < 3; i++) { b.appendChild(el('span', 'dot')); } r.appendChild(b); log.appendChild(r); log.scrollTop = log.scrollHeight; return r; }
  function empty() { log.textContent = ''; var w = el('div', 'chatwelcome'); w.appendChild(el('p', 'muted', 'Ask about an IT problem, your tickets or equipment, or where to find something. I answer from this organisation\u2019s knowledge base and training lessons, and only from what you are allowed to see.')); var s = el('div', 'suggest');
    ['My printer is offline, what should I try?', 'How many tickets do I have open?', 'Which lessons cover passwords?', 'What equipment is assigned to me?'].forEach(function (q) { var b = el('button', 'btn sm', q); b.type = 'button'; b.addEventListener('click', function () { box.value = q; form.requestSubmit ? form.requestSubmit() : send(); }); s.appendChild(b); }); w.appendChild(s); log.appendChild(w); }
  function refresh() {
    get('/assistant/history').then(function (r) { if (!r.ok) { return; } list.textContent = ''; (r.j.conversations || []).forEach(function (c) { var li = el('li'), a = el('button', 'linkbtn' + (c.id == convId ? ' on' : ''), c.title); a.type = 'button'; a.addEventListener('click', function () { open(c.id); }); var d = el('button', 'linkbtn danger', 'Delete'); d.type = 'button'; d.setAttribute('aria-label', 'Delete conversation ' + c.title); d.addEventListener('click', function () { if (!confirm('Delete this conversation?')) { return; } post('/assistant/conversations/' + c.id + '/delete').then(function () { if (c.id == convId) { reset(); } refresh(); }); }); li.appendChild(a); li.appendChild(d); list.appendChild(li); });
      status.textContent = r.j.ai ? 'Written answers are on.' : 'Written answers are off: the built-in search answers.'; });
  }
  function reset() { convId = 0; empty(); box.focus(); }
  function open(id) { get('/assistant/conversations/' + id).then(function (r) { if (!r.ok) { return; } convId = id; log.textContent = ''; r.j.messages.forEach(function (m) { addMsg(m.role, m.content, m.sources, { id: m.id, mode: m.mode, feedback: m.feedback }); }); refresh(); }); }
  function send() {
    var q = box.value.trim(); if (!q || busy) { return; } busy = true; btn.disabled = true; if (!convId) { log.textContent = ''; } addMsg('user', q); box.value = ''; var wait = loading();
    post('/assistant/chat', { q: q, conversation_id: convId }).then(function (r) {
      wait.remove(); busy = false; btn.disabled = false;
      if (!r.ok) { addMsg('assistant error', r.j.error || 'The assistant could not answer. Try again.', [], {}); return; }
      convId = r.j.conversation_id; addMsg('assistant', r.j.answer, r.j.sources, { id: r.j.message_id, mode: r.j.mode, fresh: true });
      if (r.j.notice) { log.appendChild(el('p', 'muted small', r.j.notice)); }
      (r.j.items || []).forEach(function (i) { var b = el('button', 'btn sm', i.title); b.type = 'button'; b.addEventListener('click', function () { post('/assistant/confirm', { token: i.token }).then(function (x) { b.disabled = true; b.textContent = x.j.message || 'Done'; }); }); log.appendChild(b); });
      refresh(); box.focus();
    }).catch(function () { wait.remove(); busy = false; btn.disabled = false; addMsg('assistant error', 'Could not reach the server. Check your connection and try again.', [], {}); });
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); send(); });
  box.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
  root.querySelector('.newchat').addEventListener('click', reset);
  var started = false; function start() { if (started) { return; } started = true; empty(); refresh(); }
  if (root.dataset.float) {
    var fab = document.getElementById('aiFab'), panel = document.getElementById('aiPanel'), closeBtn = document.getElementById('aiClose'); root.hidden = false;
    var toggle = function (show) { panel.hidden = !show; fab.setAttribute('aria-expanded', show ? 'true' : 'false'); if (show) { start(); box.focus(); } else { fab.focus(); } };
    fab.addEventListener('click', function () { toggle(panel.hidden); }); closeBtn.addEventListener('click', function () { toggle(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { toggle(false); } });
  } else { root.hidden = false; start(); }
})();
