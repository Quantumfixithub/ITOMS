/* ITOMS app shell: theme, menu, toasts, confirm prompts, online/offline indicator, backup runner. */
(function () {
  var d = document, root = d.documentElement;
  var themeBtn = d.getElementById('themeBtn');
  if (themeBtn) themeBtn.addEventListener('click', function () {
    var t = root.dataset.theme === 'dark' ? 'light' : 'dark'; root.dataset.theme = t;
    try { localStorage.setItem('itoms-theme', t); } catch (e) {}
    if (window.ITOMSCharts) window.ITOMSCharts.render();
  });
  var menu = d.getElementById('menuBtn'), side = d.getElementById('side');
  if (menu && side) { menu.addEventListener('click', function () { side.classList.toggle('open'); }); d.getElementById('main').addEventListener('click', function () { side.classList.remove('open'); }); }
  setTimeout(function () { d.querySelectorAll('.toasts:not(.static) .toast.t-success').forEach(function (t) { t.style.transition = 'opacity .4s'; t.style.opacity = 0; setTimeout(function () { t.remove(); }, 450); }); }, 5000);
  d.addEventListener('submit', function (e) { var m = e.target.getAttribute('data-confirm'); if (m && !confirm(m)) e.preventDefault(); });
  d.addEventListener('click', function (e) { var b = e.target.closest('[data-print]'); if (b) window.print(); var o = e.target.closest('[data-open]'); if (o) { var dl = d.getElementById(o.dataset.open); dl && dl.showModal(); } var c = e.target.closest('[data-close]'); if (c) c.closest('dialog').close(); });
  function net() {
    var on = navigator.onLine, bar = d.getElementById('offlineBar'), dot = d.getElementById('netDot'), tx = d.getElementById('netText');
    if (bar) bar.hidden = on; if (dot) dot.className = 'dot ' + (on ? 'ok' : 'bad'); if (tx) tx.textContent = on ? 'Online' : 'Offline';
  }
  addEventListener('online', net); addEventListener('offline', net); net();
  // Resumable backup runner (admin/backups?run=ID)
  var run = d.getElementById('backupRun');
  if (run) {
    var id = run.dataset.job, bar = run.querySelector('.bar i'), msg = run.querySelector('.msg');
    (function step() {
      fetch(location.pathname + '?job=' + encodeURIComponent(id), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (j.error) { msg.textContent = j.error; return; }
        bar.style.width = (j.pct || 0) + '%';
        if (j.done) { msg.textContent = 'Backup complete (' + j.rows + ' rows). Reloading…'; setTimeout(function () { location.href = location.pathname; }, 800); }
        else { msg.textContent = 'Backing up ' + j.table + '… ' + j.pct + '%'; step(); }
      }).catch(function () { msg.textContent = 'Connection problem. Reload this page to resume — progress is saved.'; });
    })();
  }
})();

/* Knowledge base search suggestions (progressive: the search form works without this) */
(function () {
  var i = document.querySelector('input[data-suggest]'); if (!i) { return; }
  var dl = document.getElementById(i.getAttribute('list')), t;
  i.addEventListener('input', function () {
    clearTimeout(t); var q = i.value.trim(); if (q.length < 2 || !dl) { return; }
    t = setTimeout(function () {
      fetch(i.getAttribute('data-suggest') + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : { items: [] }; })
        .then(function (d) { dl.innerHTML = ''; (d.items || []).forEach(function (x) { var o = document.createElement('option'); o.value = x.title; dl.appendChild(o); }); })
        .catch(function () {});
    }, 200);
  });
})();

/* Quick finder / assistant (Ctrl+K). Typing filters the menu on this device, so it works offline; Enter asks the server when online. */
(function () {
  var dlg = document.getElementById('finder'); if (!dlg || typeof dlg.showModal !== 'function') { return; }
  var inp = document.getElementById('finderInput'), list = document.getElementById('finderList'), note = document.getElementById('finderNote'), btn = document.getElementById('finderBtn');
  var csrf = (document.querySelector('meta[name="csrf"]') || {}).content || '', base = (document.querySelector('meta[name="base"]') || {}).content || '';
  var links = [].slice.call(document.querySelectorAll('#side nav a')).map(function (a) { return { t: a.textContent.trim(), h: a.getAttribute('href') }; });
  function clear() { while (list.firstChild) { list.removeChild(list.firstChild); } }
  function add(text, href) { var li = document.createElement('li'), a = document.createElement('a'); a.textContent = text; a.href = href; li.appendChild(a); list.appendChild(li); return li; }
  function local() {
    var q = inp.value.trim().toLowerCase(); clear(); if (!q) { return; }
    links.filter(function (l) { return l.t.toLowerCase().indexOf(q) !== -1; }).slice(0, 6).forEach(function (l) { add(l.t, l.h); });
    note.textContent = navigator.onLine ? 'Press Enter to ask the assistant.' : 'You are offline. Showing menu matches only.';
  }
  function show(d) {
    clear(); note.textContent = d.message || '';
    (d.items || []).forEach(function (i) {
      if (i.type === 'confirm') { var li = document.createElement('li'), b = document.createElement('button'); b.className = 'btn sm'; b.textContent = i.title; b.addEventListener('click', function () {
        fetch(base + '/assistant/confirm', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' }, body: 'token=' + encodeURIComponent(i.token) + '&_csrf=' + encodeURIComponent(csrf) })
          .then(function (r) { return r.json(); }).then(function (j) { clear(); note.textContent = j.message || ''; }).catch(function () { note.textContent = 'Could not reach the server.'; }); });
        li.appendChild(b); list.appendChild(li); }
      else if (i.type === 'note') { var n = document.createElement('li'); n.textContent = i.title; list.appendChild(n); }
      else { add(i.title, i.url); }
    });
  }
  function ask() {
    var q = inp.value.trim(); if (!q) { return; }
    if (!navigator.onLine) { note.textContent = 'The assistant needs a connection. Showing menu matches only.'; return local(); }
    note.textContent = 'Thinking…';
    fetch(base + '/assistant/ask', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' }, body: 'q=' + encodeURIComponent(q) + '&_csrf=' + encodeURIComponent(csrf) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (x) { if (x.ok) { show(x.j); } else { clear(); note.textContent = x.j.error || 'The assistant could not answer.'; } })
      .catch(function () { note.textContent = 'Could not reach the assistant. Showing menu matches only.'; local(); });
  }
  function open() { clear(); note.textContent = ''; inp.value = ''; dlg.showModal(); inp.focus(); }
  inp.addEventListener('input', local); document.getElementById('finderForm').addEventListener('submit', function (e) { e.preventDefault(); ask(); });
  if (btn) { btn.addEventListener('click', open); }
  document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); if (dlg.open) { dlg.close(); } else { open(); } } });
  dlg.addEventListener('click', function (e) { if (e.target === dlg) { dlg.close(); } });
})();
