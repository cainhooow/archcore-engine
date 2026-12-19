/* Captura e geometria das telas novas (login com Google/passkey e Segurança), 3 larguras. Uso: LAB=mm-id229 node lab-visual.cjs  (lab com home=http://lab.localhost, google on + passkeys) */
const { chromium } = require('/mnt/dados-2tb/Projetos-Base/MundoMasculino/plugins/archgti-panel2/web/node_modules/playwright');
const fs = require('fs'); const { spawnSync } = require('child_process');
const LAB = process.env.LAB || 'mm-id229'; const IP = fs.readFileSync(`/tmp/${LAB}.env`, 'utf8').match(/LAB_URL=http:\/\/([^\s]+)/)[1]; const U = 'http://lab.localhost'; const OUT = process.env.OUT || (__dirname + '/evidence/visual'); const THEME = process.env.THEME || '';
const ops = (...a) => spawnSync('docker', ['exec', '-u', 'www-data', `${LAB}-web`, 'php', '/tmp/ops.php', ...a], { encoding: 'utf8' }).stdout.trim();
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64url');
const geo = async (page, sels) => page.evaluate(sels => sels.map(s => [...document.querySelectorAll(s)].filter(e => e.offsetParent !== null).map(e => { const r = e.getBoundingClientRect(), c = getComputedStyle(e); return { sel: s, text: (e.innerText || '').trim().slice(0, 40), x: Math.round(r.x), y: Math.round(r.y + scrollY), w: Math.round(r.width), h: Math.round(r.height), color: c.color, bg: c.backgroundColor, border: c.borderTopColor, font: c.fontSize + '/' + c.fontWeight }; })).flat(), sels);
(async () => {
  ops('google', 'on', 'pk'); ops('home', U); ops('rmuser'); ops('reset');
  const b = await chromium.launch({ args: [`--host-resolver-rules=MAP lab.localhost ${IP}`] }); const res = [];
  for (const [name, w, h] of [['mobile', 375, 800], ['tablet', 768, 1024], ['desktop', 1280, 900]]) {
    const ctx = await b.newContext({ viewport: { width: w, height: h } }); const page = await ctx.newPage(); if (THEME) await ctx.addInitScript(t => { document.addEventListener('DOMContentLoaded', () => document.documentElement.setAttribute('data-ag-theme', t)); }, THEME);
    await page.goto(U + '/my-account/'); await page.screenshot({ path: `${OUT}/login-${name}.png`, fullPage: true });
    const g1 = await geo(page, ['.mm-gbtn', '#mm-pk-login', 'button[name=login]', '#username', '#password']); res.push({ route: 'login', profile: name, geometry: g1, hscroll: await page.evaluate(() => document.documentElement.scrollWidth > innerWidth) });
    await page.fill('#username', 'cli1'); await page.fill('#password', 'Senha-Cli-1!x'); await Promise.all([page.waitForNavigation(), page.click('button[name=login]')]);
    await page.goto(U + '/my-account/seguranca/'); await page.screenshot({ path: `${OUT}/seguranca-senha-${name}.png`, fullPage: true });
    res.push({ route: 'seguranca-com-senha', profile: name, geometry: await geo(page, ['.mm-sec h2', '.mm-sec h3', '.mm-sec .button', '.mm-sec input', '.mm-sec li']), hscroll: await page.evaluate(() => document.documentElement.scrollWidth > innerWidth) });
    await ctx.close();
    // conta só-Google (sem senha)
    const c2 = await b.newContext({ viewport: { width: w, height: h } }); const p2 = await c2.newPage(); if (THEME) await c2.addInitScript(t => { document.addEventListener('DOMContentLoaded', () => document.documentElement.setAttribute('data-ag-theme', t)); }, THEME);
    /* o início do fluxo é buscado pelo IP (sem seguir o redirecionamento ao Google) e o navegador recebe o 302 direto ao callback, com o cookie de estado */
    await p2.route(U + '/?mm-google=start*', async r => { const f = await r.fetch({ url: `http://${IP}/?mm-google=start&purpose=login`, headers: { Host: 'lab.localhost' }, maxRedirects: 0 }); const q = new URL(f.headers()['location']).searchParams;
      const code = b64({ sub: 'g-visual-' + name, email: `visual-${name}@example.test`, email_verified: true, nonce: q.get('nonce') });
      await r.fulfill({ status: 302, headers: { location: `${U}/?mm-google=callback&code=${code}&state=${q.get('state')}`, 'set-cookie': f.headers()['set-cookie'] } }); });
    await p2.goto(U + '/?mm-google=start&purpose=login');
    await p2.goto(U + '/my-account/seguranca/'); await p2.screenshot({ path: `${OUT}/seguranca-google-${name}.png`, fullPage: true });
    res.push({ route: 'seguranca-so-google', profile: name, geometry: await geo(p2, ['.mm-sec h2', '.mm-sec h3', '.mm-sec .button', '.mm-sec li']), hscroll: await p2.evaluate(() => document.documentElement.scrollWidth > innerWidth) });
    await c2.close();
  }
  await b.close(); fs.writeFileSync(OUT + '/geometry.json', JSON.stringify(res, null, 1)); ops('home', 'http://' + IP); ops('google', 'off'); ops('rmuser'); console.log('ok', res.length);
})();
