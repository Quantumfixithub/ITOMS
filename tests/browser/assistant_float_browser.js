/* Floating assistant in real Chrome: visible on ordinary pages, opens, answers, hidden for people without access. TEST site only. */
const puppeteer = require('puppeteer-core'); const { execSync, spawn } = require('child_process');
const B = 'http://127.0.0.1:8081', PW = 'TestPass12345'; let pass = 0, fail = 0; const ok = (c, m) => { if (c) pass++; else { fail++; console.log('  FAIL ' + m); } }; const sleep = (ms) => new Promise(r => setTimeout(r, ms));
(async () => {
  execSync(`php -r 'require "/home/claude/work/itoms/tests/bootstrap.php"; seed_role_users($pdo); $pdo->exec("DELETE FROM login_attempts");'`);
  const b = await puppeteer.launch({ executablePath: '/usr/bin/google-chrome', headless: 'new', args: ['--no-sandbox'] });
  const pg = await (await b.createBrowserContext()).newPage(); const errs = []; pg.on('pageerror', e => errs.push(e.message));
  await pg.goto(B + '/login'); ok(!(await pg.$('#aiFab')), 'no floating button on the sign-in page');
  await pg.type('input[name=email]', 'test.employee@example.test'); await pg.type('input[name=password]', PW); await Promise.all([pg.waitForNavigation(), pg.click('button[type=submit], form button')]);
  for (const path of ['/', '/tickets', '/knowledge']) { await pg.goto(B + path); const vis = await pg.$eval('#aiFab', e => { const r = e.getBoundingClientRect(); return r.width > 30 && r.height > 30 && getComputedStyle(e).position === 'fixed' && r.bottom <= innerHeight && r.right <= innerWidth; }).catch(() => false); ok(vis, 'floating button is visible on ' + path); }
  await pg.goto(B + '/tickets'); ok(await pg.$eval('#aiPanel', e => e.hidden), 'panel starts closed'); await pg.click('#aiFab'); await sleep(500);
  ok(await pg.$eval('#aiPanel', e => !e.hidden), 'clicking opens the panel'); ok(await pg.$eval('#aiFab', e => e.getAttribute('aria-expanded') === 'true'), 'aria-expanded updates'); ok(await pg.$$eval('#aiPanel .suggest button', a => a.length) === 4, 'suggested questions show');
  await pg.type('#chatq', 'how many tickets do i have'); await pg.keyboard.press('Enter'); await pg.waitForSelector('#aiPanel .msg.assistant .md', { timeout: 8000 }); ok((await pg.$eval('#aiPanel .chatlog', e => e.innerText)).length > 20, 'an answer appears in the panel');
  await pg.keyboard.press('Escape'); await sleep(200); ok(await pg.$eval('#aiPanel', e => e.hidden), 'Escape closes it');
  await pg.setViewport({ width: 380, height: 760 }); await pg.click('#aiFab'); await sleep(400); ok(await pg.evaluate(() => { const r = document.getElementById('aiPanel').getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.top >= 0; }), 'panel fits a phone screen'); await pg.screenshot({ path: '/tmp/float_mobile.png' });
  await pg.goto(B + '/assistant'); ok(!(await pg.$('#aiFab')), 'no duplicate floating button on the full assistant page'); ok(await pg.$eval('#chat', e => !e.hidden), 'full page chat still opens');
  ok(errs.length === 0, 'no page errors ' + errs.join('|')); await b.close();
  console.log(`== floating assistant in Chrome: ${pass} passed, ${fail} failed ==`); process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
