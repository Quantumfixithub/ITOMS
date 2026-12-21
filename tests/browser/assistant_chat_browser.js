/* Real-browser test of the assistant chat (Chrome via puppeteer-core), TEST site only. Needs Apache :8081, itoms_test, and tests/mock_ai.php on :8090.
   Usage: NODE_PATH=<dir with node_modules> node assistant_chat_browser.js */
const puppeteer = require('puppeteer-core'); const { execSync, spawn } = require('child_process');
const B = 'http://127.0.0.1:8081', PW = 'TestPass12345'; let pass = 0, fail = 0;
const ok = (c, m, d) => { if (c) pass++; else { fail++; console.log('  FAIL ' + m + (d ? ' :: ' + d : '')); } };
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
const sql = (q) => execSync(`mysql -uroot itoms_test -N -e ${JSON.stringify(q)}`).toString().trim();
(async () => {
  const mock = spawn('php', ['-S', '127.0.0.1:8090', '/home/claude/work/itoms/tests/mock_ai.php'], { stdio: 'ignore' }); await sleep(800);
  execSync(`php -r 'require "/home/claude/work/itoms/tests/bootstrap.php"; seed_role_users($pdo); $pdo->exec("DELETE FROM login_attempts");'`);
  // turn answer mode on through the real settings page, as the admin would
  const b = await puppeteer.launch({ executablePath: '/usr/bin/google-chrome', headless: 'new', args: ['--no-sandbox'] });
  const login = async (pg, email) => { await pg.goto(B + '/login'); await pg.type('input[name=email]', email); await pg.type('input[name=password]', PW); await Promise.all([pg.waitForNavigation(), pg.click('button[type=submit], form button')]); };
  const adm = await (await b.createBrowserContext()).newPage(); await login(adm, 'test.super_admin@example.test'); await adm.goto(B + '/admin/assistant');
  await adm.$eval('input[name=assistant_ai_enabled]', e => e.checked = true); await adm.$eval('input[name=assistant_ai_url]', e => e.value = 'http://127.0.0.1:8090/v1/chat/completions'); await adm.$eval('input[name=assistant_ai_model]', e => e.value = 'mock-1'); await adm.type('input[name=assistant_ai_key]', 'sk-test-123'); await adm.click('input[name=assistant_ai_mode][value=answer]');
  await Promise.all([adm.waitForNavigation(), adm.click('button.btn.primary')]);
  const ctx = await b.createBrowserContext(); const pg = await ctx.newPage(); const errs = []; pg.on('pageerror', e => errs.push(e.message)); pg.on('dialog', d => d.accept()); let alerted = false; pg.on('dialog', () => { alerted = true; });
  await login(pg, 'test.employee@example.test'); await pg.goto(B + '/assistant', { waitUntil: 'networkidle0' });
  ok(await pg.$eval('#chat', e => !e.hidden), 'chat panel is shown when scripts run'); ok(await pg.$$eval('.suggest button', a => a.length) === 4, 'suggested questions are shown');
  await pg.type('#chatq', 'printer spooler problem'); await pg.click('button.send'); await pg.waitForSelector('.msg.assistant .md', { timeout: 8000 }); await sleep(900);
  const txt = await pg.$eval('.chatlog', e => e.innerText); ok(/restarting the spooler/i.test(txt), 'answer is shown', txt.slice(0, 200));
  ok(await pg.$$eval('.chatlog script', a => a.length) === 0, 'a <script> in the reply was not turned into an element'); ok(txt.includes('<script>alert(1)</script>'), 'the script text is shown as plain text'); ok(!alerted, 'no script ran');
  ok(await pg.$$eval('.msgbar .linkbtn', a => a.length) >= 3, 'copy and feedback buttons are present'); ok(await pg.$$eval('.convlist li', a => a.length) >= 1, 'conversation appears in history');
  await pg.type('#chatq', 'and the next step?'); await pg.click('button.send'); await sleep(2500); ok(await pg.$$eval('.msg.user', a => a.length) === 2, 'follow-up is in the same log');
  await pg.$$eval('.msgbar .linkbtn', a => a.find(x => x.textContent === 'Helpful').click()); await sleep(600); ok(sql('SELECT COUNT(*) FROM assistant_messages WHERE feedback=1') >= '1', 'feedback button saved a rating');
  await pg.click('.newchat'); ok(await pg.$$eval('.msg', a => a.length) === 0, 'new conversation clears the screen'); await pg.$$eval('.convlist .linkbtn', a => a[0].click()); await sleep(900); ok(await pg.$$eval('.msg', a => a.length) >= 2, 'an earlier conversation reopens');
  await pg.setViewport({ width: 380, height: 800 }); ok(await pg.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 2), 'no sideways scrolling on a phone-sized screen');
  await pg.evaluate(() => matchMedia); await pg.screenshot({ path: '/tmp/chat_mobile.png' });
  await pg.$$eval('.convlist .danger', a => a[0].click()); await sleep(800); ok(sql('SELECT COUNT(*) FROM assistant_conversations') === '0', 'delete button removes the conversation');
  ok(errs.length === 0, 'no page errors', errs.join(' | ')); await b.close(); mock.kill();
  execSync('mysql -uroot itoms_test', { input: "REPLACE INTO settings (`key`,`value`) VALUES ('assistant_ai_enabled','0'),('assistant_ai_mode','router');" }); execSync('rm -f /home/claude/work/itoms/itoms_private/storage/secrets/assistant.key');
  console.log(`== assistant chat in Chrome: ${pass} passed, ${fail} failed ==`); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
