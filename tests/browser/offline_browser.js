/* Real-browser offline test (Chrome via puppeteer-core). Runs against the TEST site only.
   Usage: NODE_PATH=<dir with node_modules> node offline_browser.js   (needs Apache on :8081 and the itoms_test database) */
const puppeteer = require('puppeteer-core'); const { execSync } = require('child_process');
const B = 'http://127.0.0.1:8081', PW = 'TestPass12345'; let pass = 0, fail = 0;
const ok = (c, m, d) => { if (c) pass++; else { fail++; console.log('  FAIL ' + m + (d ? ' :: ' + d : '')); } };
const sql = (q) => execSync(`mysql -uroot itoms_test -N -e ${JSON.stringify(q)}`).toString().trim();
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
const fx = JSON.parse(execSync(`php -r 'require "/home/claude/work/itoms/tests/bootstrap.php"; $u=seed_role_users($pdo); $pdo->exec("DELETE FROM tickets WHERE subject LIKE \\"BROWSER-%\\""); $pdo->exec("DELETE FROM kb_articles WHERE title LIKE \\"BROWSER-%\\""); $pdo->exec("DELETE FROM sync_operations WHERE type IN (\\"ticket.create\\",\\"ticket.comment\\",\\"ticket.worklog\\",\\"kb.draft\\")"); $tech=(int)$pdo->query("SELECT id FROM users WHERE email=\\"".$u["it_technician"]."\\"")->fetchColumn(); $emp=(int)$pdo->query("SELECT id FROM users WHERE email=\\"".$u["employee"]."\\"")->fetchColumn(); $cat=(int)$pdo->query("SELECT id FROM ticket_categories LIMIT 1")->fetchColumn(); $pdo->prepare("INSERT INTO tickets (reference,subject,description,category_id,requester_id,assignee_id,status) VALUES (?,?,?,?,?,?,?)")->execute(["TMP".bin2hex(random_bytes(4)),"BROWSER-fixture","d",$cat,$emp,$tech,"in_progress"]); $id=(int)$pdo->lastInsertId(); $pdo->exec("UPDATE tickets SET reference=\\"TKT-8888-".str_pad($id,6,"0",STR_PAD_LEFT)."\\" WHERE id=$id"); echo json_encode(["id"=>$id,"tech"=>$u["it_technician"],"emp"=>$u["employee"]]);'`).toString());
const queue = (pg) => pg.evaluate(() => new Promise((res, rej) => { const r = indexedDB.open('itoms-offline-v1'); r.onsuccess = () => { const t = r.result.transaction('queue').objectStore('queue').getAll(); t.onsuccess = () => res(t.result.map(o => ({ type: o.type, status: o.status, label: o.label }))); }; r.onerror = () => rej(r.error); }));
const kv = (pg, k) => pg.evaluate((k) => new Promise((res) => { const r = indexedDB.open('itoms-offline-v1'); r.onsuccess = () => { const t = r.result.transaction('kv').objectStore('kv').get(k); t.onsuccess = () => res(t.result ? t.result.v : null); }; }), k);
const pageCaches = (pg) => pg.evaluate(async () => { const ks = await caches.keys(); const out = {}; for (const k of ks) { out[k] = (await (await caches.open(k)).keys()).length; } return out; });
const login = async (pg, email) => { await pg.goto(B + '/login'); await pg.type('input[name=email]', email); await pg.type('input[name=password]', PW); await Promise.all([pg.waitForNavigation(), pg.click('button[type=submit], form button')]); };
(async () => {
  const b = await puppeteer.launch({ executablePath: '/usr/bin/google-chrome', headless: 'new', args: ['--no-sandbox'] });
  const ctx = await b.createBrowserContext(); const pg = await ctx.newPage(); const errs = []; pg.on('pageerror', e => errs.push(e.message)); pg.on('dialog', d => d.accept());
  await login(pg, fx.tech);
  for (const p of ['/', '/tickets', '/tickets/new', '/knowledge/new', '/tickets/' + fx.id, '/admin/sync']) { await pg.goto(B + p, { waitUntil: 'networkidle0' }); }
  await pg.evaluate(() => navigator.serviceWorker.ready); await pg.reload({ waitUntil: 'networkidle0' });
  ok(await pg.evaluate(() => !!navigator.serviceWorker.controller), 'service worker controls the page');
  for (const p of ['/tickets', '/tickets/new', '/knowledge/new', '/tickets/' + fx.id]) { await pg.goto(B + p, { waitUntil: 'networkidle0' }); }
  const caches1 = await pageCaches(pg); ok(Object.keys(caches1).some(k => k.endsWith('-pages') && caches1[k] >= 3), 'visited pages are cached', JSON.stringify(caches1));
  ok(!(await pg.evaluate(async () => { const ks = await caches.keys(); for (const k of ks) { for (const r of await (await caches.open(k)).keys()) { if (/\/api\/|\/attachments\/|\/admin\/backups|\/logout/.test(r.url)) return r.url; } } return ''; })), 'no API, attachment, backup or logout URL is ever cached');
  // ---- go offline
  const cdp = await pg.createCDPSession(); await cdp.send('Network.enable'); await cdp.send('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: 0, uploadThroughput: 0 });
  await pg.goto(B + '/tickets/new', { waitUntil: 'domcontentloaded' }); ok(await pg.$('#ticketForm') !== null, 'offline: the new ticket form opens from cache');
  await pg.type('#ticketForm [name=subject]', 'BROWSER-offline ticket'); await pg.type('#ticketForm [name=description]', 'Created while offline'); await pg.select('#ticketForm [name=category_id]', await pg.$eval('#ticketForm [name=category_id] option:not([value=""])', o => o.value));
  await pg.click('#ticketForm button.primary, #ticketForm button[type=submit]'); await sleep(800); let q = await queue(pg); ok(q.length === 1 && q[0].type === 'ticket.create', 'offline: ticket is queued on the device', JSON.stringify(q));
  ok(sql('SELECT COUNT(*) FROM tickets WHERE subject="BROWSER-offline ticket"') === '0', 'offline: nothing reached the server yet');
  await pg.goto(B + '/tickets/' + fx.id, { waitUntil: 'domcontentloaded' }); ok(await pg.$('[data-offline-comment]') !== null && await pg.$('[data-offline-worklog]') !== null, 'offline: ticket page opens with note and work report forms');
  await pg.type('[data-offline-comment] [name=body]', 'BROWSER-note offline'); await pg.click('[data-offline-comment] button.primary'); await sleep(500);
  await pg.$eval('[data-offline-worklog]', f => { f.closest('details').open = true; }); await pg.type('[data-offline-worklog] [name=description]', 'BROWSER-work report done offline'); await pg.type('[data-offline-worklog] [name=minutes_spent]', '25'); await pg.click('[data-offline-worklog] button'); await sleep(500);
  await pg.goto(B + '/knowledge/new', { waitUntil: 'domcontentloaded' }); ok(await pg.$('#kbForm') !== null, 'offline: the new article form opens from cache');
  await pg.type('#kbForm [name=title]', 'BROWSER-offline article'); await pg.type('#kbForm [name=solution]', 'Restart the service, then check the log.'); await pg.click('#kbForm button.primary, #kbForm button[type=submit]'); await sleep(600);
  q = await queue(pg); ok(q.length === 4 && ['ticket.create', 'ticket.comment', 'ticket.worklog', 'kb.draft'].every(t => q.some(o => o.type === t)), 'offline: four items waiting (ticket, note, work report, article)', JSON.stringify(q));
  await pg.goto(B + '/tickets/' + fx.id + '/print', { waitUntil: 'domcontentloaded' }).catch(() => {}); // a page that was never cached must fail safely
  await pg.goto(B + '/changes', { waitUntil: 'domcontentloaded' }); ok((await pg.content()).toLowerCase().includes('offline'), 'offline: an uncached page shows the offline notice, not an error');
  // ---- back online
  await pg.goto(B + '/admin/sync', { waitUntil: 'domcontentloaded' }).catch(() => {}); await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  await pg.goto(B + '/admin/sync', { waitUntil: 'networkidle0' }); for (let i = 0; i < 30 && (await queue(pg)).length; i++) { await sleep(500); }
  ok((await queue(pg)).length === 0, 'online: the queue drains by itself');
  ok(sql('SELECT COUNT(*) FROM tickets WHERE subject="BROWSER-offline ticket"') === '1', 'server has exactly one new ticket');
  ok(sql(`SELECT COUNT(*) FROM ticket_comments WHERE ticket_id=${fx.id} AND body="BROWSER-note offline"`) === '1', 'server has exactly one note');
  ok(sql(`SELECT COUNT(*) FROM ticket_work_logs WHERE ticket_id=${fx.id} AND description="BROWSER-work report done offline" AND minutes_spent=25`) === '1', 'server has exactly one work report with 25 minutes');
  ok(sql('SELECT CONCAT(COUNT(*),status) FROM kb_articles WHERE title="BROWSER-offline article"') === '1draft', 'server has one article and it is a draft, never published');
  ok(sql('SELECT COUNT(*) FROM sync_operations WHERE status="applied" AND type IN ("ticket.create","ticket.comment","ticket.worklog","kb.draft")') === '4', 'sync history shows four applied operations');
  await pg.reload({ waitUntil: 'networkidle0' }); ok((await pg.content()).includes('ticket.worklog') || (await pg.content()).includes('applied'), 'sync centre lists the history');
  // ---- stale-data protection
  await pg.goto(B + '/tickets', { waitUntil: 'networkidle0' }); const before = await pageCaches(pg); ok(Object.keys(before).some(k => k.endsWith('-pages')), 'pages are cached before sign-out');
  await pg.evaluate(() => { const f = [...document.forms].find(f => /\/logout$/.test(f.action)); if (!f) throw new Error('no logout form'); }); await Promise.all([pg.waitForNavigation(), pg.evaluate(() => [...document.forms].find(f => /\/logout$/.test(f.action)).requestSubmit())]); await sleep(700);
  const after = await pageCaches(pg); ok(!Object.keys(after).some(k => k.endsWith('-pages') && after[k] > 0), 'sign-out clears cached pages', JSON.stringify(after)); ok((await kv(pg, 'boot')) === null, 'sign-out clears offline reference data');
  // expired session or another person on the same browser: sign-in screen drops the previous person's cache
  await login(pg, fx.tech); await pg.goto(B + '/tickets', { waitUntil: 'networkidle0' }); await pg.goto(B + '/tickets/new', { waitUntil: 'networkidle0' }); ok(Object.values(await pageCaches(pg)).some(n => n > 0), 'cache refilled after signing in again');
  await ctx.deleteCookie(...(await pg.cookies())); await pg.goto(B + '/login', { waitUntil: 'networkidle0' }); await sleep(900);
  const gone = await pageCaches(pg); ok(!Object.keys(gone).some(k => k.endsWith('-pages') && gone[k] > 0), 'an expired session leaves no cached pages behind (sign-in screen purges)', JSON.stringify(gone));
  await pg.type('input[name=email]', fx.emp); await pg.type('input[name=password]', PW); await Promise.all([pg.waitForNavigation(), pg.click('button[type=submit], form button')]); await pg.goto(B + '/tickets', { waitUntil: 'networkidle0' });
  await cdp.send('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: 0, uploadThroughput: 0 }); await pg.goto(B + '/tickets/' + fx.id, { waitUntil: 'domcontentloaded' }); const html = await pg.content(); ok(!html.includes('BROWSER-fixture') || html.toLowerCase().includes('offline'), 'a second person never sees the first person\'s cached ticket'); await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 });
  ok(errs.length === 0, 'no uncaught script errors', errs.join(' | ')); await b.close();
  sql('DELETE FROM tickets WHERE subject LIKE "BROWSER-%"'); sql('DELETE FROM kb_articles WHERE title LIKE "BROWSER-%"');
  console.log(`\n== offline in real Chrome: ${pass} passed, ${fail} failed ==`); process.exit(fail ? 1 : 0);
})().catch(e => { console.log('CRASH', e.message); process.exit(2); });
