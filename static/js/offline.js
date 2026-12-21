/* ITOMS offline layer: IndexedDB queue + cache, foreground sync on reconnect, optional Background Sync.
   Honest limits: this is browser storage, not a local database server. Nothing queued here is "saved" until the server confirms it.
   High-risk actions (approvals, checkout, role changes, disposal) are never queued. No passwords or session tokens are stored. */
(function () {
  'use strict';
  var base = (document.querySelector('meta[name=base]') || {}).content || '', DB = 'itoms-offline-v1', db;
  var meta = document.querySelector('meta[name=csrf]'), csrf = meta ? meta.content : null, uidm = document.querySelector('meta[name=uid]'), UID = uidm ? uidm.content : null;
  function open() { return new Promise(function (res, rej) { if (db) return res(db); var r = indexedDB.open(DB, 1);
    r.onupgradeneeded = function () { var d = r.result; d.createObjectStore('queue', { keyPath: 'uuid' }); d.createObjectStore('kv', { keyPath: 'k' }); };
    r.onsuccess = function () { db = r.result; res(db); }; r.onerror = function () { rej(r.error); }; }); }
  function tx(store, mode, fn) { return open().then(function (d) { return new Promise(function (res, rej) { var t = d.transaction(store, mode), s = t.objectStore(store), out = fn(s); t.oncomplete = function () { res(out && out.result !== undefined ? out.result : out); }; t.onerror = function () { rej(t.error); }; }); }); }
  var Q = { all: function () { return tx('queue', 'readonly', function (s) { return s.getAll(); }); }, put: function (o) { return tx('queue', 'readwrite', function (s) { s.put(o); }); }, del: function (id) { return tx('queue', 'readwrite', function (s) { s.delete(id); }); } };
  var KV = { get: function (k) { return tx('kv', 'readonly', function (s) { return s.get(k); }).then(function (r) { return r ? r.v : null; }); }, set: function (k, v) { return tx('kv', 'readwrite', function (s) { s.put({ k: k, v: v }); }); }, del: function (k) { return tx('kv', 'readwrite', function (s) { s.delete(k); }); } };
  function uuid() { return (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) { var r = Math.random() * 16 | 0; return (c === 'x' ? r : r & 3 | 8).toString(16); })); }
  function device() { return KV.get('device').then(function (d) { if (d) return d; d = uuid(); return KV.set('device', d).then(function () { return d; }); }); }
  function badge() { Q.all().then(function (all) { var p = document.getElementById('syncCount'); if (p) { p.hidden = !all.length; p.textContent = all.length; } var q = document.getElementById('qCount'); if (q) q.textContent = all.length; }); }
  function toast(msg, cls) { var t = document.getElementById('toasts'); if (!t) return; var d = document.createElement('div'); d.className = 'toast t-' + (cls || 'success'); d.textContent = msg; t.appendChild(d); setTimeout(function () { d.remove(); }, 7000); }

  function enqueue(type, payload, label) { var op = { uuid: uuid(), uid: UID, type: type, payload: payload, label: label, created: new Date().toISOString(), status: 'pending', attempts: 0 };
    return Q.put(op).then(function () { badge(); registerSync(); return op; }); }
  function registerSync() { if ('serviceWorker' in navigator && 'SyncManager' in window) navigator.serviceWorker.ready.then(function (r) { return r.sync.register('itoms-sync'); }).catch(function () {}); }

  var syncing = false;
  function sync() {
    if (syncing || !navigator.onLine) return Promise.resolve();
    syncing = true;
    return Q.all().then(function (all) {
      var todo = all.filter(function (o) { return (o.status === 'pending' || o.status === 'retry') && (!o.uid || o.uid === UID); });
      if (!todo.length) return;
      return fetch(base + '/api/session', { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
        if (r.status === 401) { toast('Sign in again to send your offline work. It is still saved on this device.', 'warning'); throw new Error('auth'); }
        return r.json(); }).then(function (s) { csrf = s.csrf; return device(); }).then(function (dev) {
        return fetch(base + '/api/sync', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ device: dev, label: navigator.userAgent.slice(0, 80), ops: todo.map(function (o) { return { uuid: o.uuid, type: o.type, payload: o.payload }; }) }) });
      }).then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.json(); }).then(function (j) {
        var applied = 0, problems = 0;
        return Promise.all(j.results.map(function (x) {
          var op = todo.find(function (o) { return o.uuid === x.uuid; }); if (!op) return;
          if (x.status === 'applied' || x.status === 'duplicate') { applied++; return Q.del(op.uuid); }   // server confirmed: remove
          if (x.retry) { op.status = 'retry'; op.attempts++; op.message = x.message; return Q.put(op); }
          problems++; op.status = x.status; op.message = x.message; return Q.put(op);                     // conflict/rejected: keep for the user to review
        })).then(function () { if (applied) toast(applied + ' offline change' + (applied > 1 ? 's' : '') + ' saved to the server.'); if (problems) toast(problems + ' item' + (problems > 1 ? 's need' : ' needs') + ' your attention in the Sync centre.', 'warning'); });
      });
    }).catch(function (e) { if (e && e.message !== 'auth') toast('Could not sync yet. Will retry.', 'warning'); }).then(function () { syncing = false; badge(); render(); });
  }
  function refreshCache() {
    return fetch(base + '/api/sync/bootstrap', { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) { return KV.set('boot', d).then(function () { return KV.set('boot_at', d.generated_at); }); });
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function render() {
    var ql = document.getElementById('queueList'), al = document.getElementById('articleList'); if (!ql && !al) return;
    Q.all().then(function (all) { if (ql) ql.innerHTML = all.length ? '<table><thead><tr><th>Saved</th><th>What</th><th>State</th><th></th></tr></thead><tbody>' + all.map(function (o) { return '<tr><td>' + esc(new Date(o.created).toLocaleString()) + '</td><td>' + esc(o.label || o.type) + '</td><td><span class="badge ' + (o.status === 'pending' || o.status === 'retry' ? 'b-info' : 'b-warn') + '">' + esc(o.status === 'pending' ? 'Waiting to sync' : o.status) + '</span><br><small>' + esc(o.message || '') + '</small></td><td><button class="btn sm" data-del="' + esc(o.uuid) + '">Discard</button></td></tr>'; }).join('') + '</tbody></table>' : 'Nothing waiting.'; });
    KV.get('boot').then(function (b) {
      var c = document.getElementById('aCount'), lb = document.getElementById('lastBoot'); if (lb) lb.textContent = b ? new Date(b.generated_at).toLocaleString() : 'never'; if (c) c.textContent = b ? b.articles.length : 0;
      var cl = document.getElementById('cacheList');
      if (cl) cl.innerHTML = b ? ('<h3>Your tickets (last synced)</h3>' + (b.tickets.length ? '<ul class="list">' + b.tickets.map(function (t) { return '<li><span><b>' + esc(t.reference) + '</b> ' + esc(t.subject) + '</span><span class="badge b-neutral">' + esc(t.status) + '</span></li>'; }).join('') + '</ul>' : '<p class="muted">None.</p>') + (b.services.length ? '<h3>Service states (last known — may be out of date)</h3><ul class="list">' + b.services.map(function (v) { return '<li><span>' + esc(v.name) + '</span><span><span class="badge b-neutral">' + esc(v.current_state) + '</span> <small>' + esc(v.last_checked_at || 'never checked') + ' UTC</small></span></li>'; }).join('') + '</ul>' : '')) : 'Press “Refresh offline data” while online.';
      if (al && b && b.articles.length) al.innerHTML = '<ul class="list">' + b.articles.map(function (a) { return '<li><a href="#" data-art="' + a.id + '">' + esc(a.title) + '</a></li>'; }).join('') + '</ul><div id="artView" class="prose card" style="margin-top:12px" hidden></div>';
    });
  }
  document.addEventListener('click', function (e) {
    var d = e.target.closest('[data-del]'); if (d && confirm('Discard this unsent item? It will be lost.')) Q.del(d.dataset.del).then(function () { badge(); render(); });
    var a = e.target.closest('[data-art]'); if (a) { e.preventDefault(); KV.get('boot').then(function (b) { var x = b.articles.find(function (z) { return String(z.id) === a.dataset.art; }), v = document.getElementById('artView'); if (x) { v.innerHTML = '<h2>' + esc(x.title) + '</h2>' + x.html; v.hidden = false; } }); }
    if (e.target.id === 'syncNow') sync();
    if (e.target.id === 'refreshCache') { refreshCache().then(function () { toast('Offline data refreshed.'); render(); }).catch(function () { toast('Could not refresh (are you online and signed in?).', 'error'); }); }
  });

  // Offline-aware forms: ticket draft, ticket reply, loan request. Only when truly offline.
  document.addEventListener('submit', function (e) {
    if (navigator.onLine) return; var f = e.target, fd = new FormData(f);
    function val(n) { return (fd.get(n) || '').toString(); }
    if (f.id === 'ticketForm') { e.preventDefault(); if (fd.get('file') && fd.get('file').name) { if (!confirm('Attachments cannot be saved offline. Save the ticket without the file?')) return; }
      enqueue('ticket.create', { subject: val('subject'), description: val('description'), category_id: +val('category_id'), priority: val('priority'), impact: val('impact'), urgency: val('urgency'), contact_method: val('contact_method'), subcategory: val('subcategory'), office_location: val('office_location'), building: val('building'), floor: val('floor'), room: val('room') }, 'New ticket: ' + val('subject')).then(function () { toast('Saved on this device as a draft. It is NOT on the server yet — it will be sent when you are online.', 'warning'); f.reset(); }); }
    else if (f.dataset.offlineComment) { e.preventDefault(); enqueue('ticket.comment', { ticket_id: +f.dataset.offlineComment, body: val('body'), internal: !!fd.get('internal'), base_version: +f.dataset.version }, 'Note on ticket #' + f.dataset.offlineComment).then(function () { toast('Note saved on this device. It will be added to the ticket when you reconnect.', 'warning'); f.reset(); }); }
    else if (f.dataset.offlineWorklog) { e.preventDefault(); enqueue('ticket.worklog', { ticket_id: +f.dataset.offlineWorklog, work_type: val('work_type'), description: val('description'), minutes_spent: +val('minutes_spent') || 0, next_step: val('next_step'), estimated_completion: val('estimated_completion'), visible_to_requester: !!fd.get('visible_to_requester') }, 'Work report on ticket #' + f.dataset.offlineWorklog).then(function () { toast('Work report saved on this device. It is stored on the server when you are back online.'); f.reset(); }); }
    else if (f.id === 'kbForm') { e.preventDefault(); var kb = { tags: val('tags'), category_id: +val('category_id') || 0 }; ['title', 'visibility', 'problem', 'symptoms', 'causes', 'requirements', 'troubleshooting', 'solution', 'verification', 'resources'].forEach(function (n) { kb[n] = val(n); }); enqueue('kb.draft', kb, 'Article draft: ' + kb.title.slice(0, 60)).then(function () { toast('Draft saved on this device. It becomes a draft article when you are back online. It is not submitted for review.'); f.reset(); }); }
    else if (f.id === 'loanForm') { e.preventDefault(); enqueue('loan.request', { reason: val('reason'), needed_from: val('needed_from'), expected_return: val('expected_return'), asset_ids: fd.getAll('asset_ids[]').map(Number) }, 'Loan request').then(function () { toast('Request saved on this device. It is not submitted until the server accepts it, and approval still needs a live connection.', 'warning'); }); }
  }, true);
  var hint = document.getElementById('offlineHint'); function net() { if (hint) hint.hidden = navigator.onLine; } addEventListener('offline', net); addEventListener('online', net); net();

  addEventListener('online', function () { setTimeout(sync, 800); });
  if ('serviceWorker' in navigator) {
    addEventListener('load', function () { navigator.serviceWorker.register(base + '/service-worker.js', { scope: base + '/' }).catch(function () {});
      navigator.serviceWorker.addEventListener('message', function (m) { if (m.data && m.data.type === 'sync-now') sync(); }); });
  }
  // Clear locally cached data on sign-out so a shared device does not keep another person's reference data.
  document.addEventListener('submit', function (e) { if (e.target.action && /\/logout$/.test(e.target.action)) { KV.del('boot'); KV.del('boot_at'); if (navigator.serviceWorker && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage('clear-pages'); } });
  // Cached pages and reference data belong to one signed-in person. If this page is the sign-in screen (no uid), or a different person is now signed in, drop what the last person left behind.
  function purge() { KV.del('boot'); KV.del('boot_at'); if (navigator.serviceWorker) { if (navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage('clear-pages'); else navigator.serviceWorker.ready.then(function (r) { if (r.active) r.active.postMessage('clear-pages'); }); } }
  if (navigator.onLine) { KV.get('last_uid').then(function (last) { if (!UID) { if (last) { purge(); KV.del('last_uid'); } } else { if (last && last !== UID) purge(); if (last !== UID) KV.set('last_uid', UID); } }); }
  badge(); render(); if (navigator.onLine) { Q.all().then(function (a) { if (a.length) sync(); }); KV.get('boot_at').then(function (t) { if (!t || Date.now() - Date.parse(t) > 6 * 3600e3) refreshCache().catch(function () {}); }); }
  window.ITOMSOffline = { enqueue: enqueue, sync: sync, refreshCache: refreshCache };
})();
