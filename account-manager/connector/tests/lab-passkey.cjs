/* Passkey sem senha de ponta a ponta no Chromium com autenticador virtual (CDP WebAuthn). Uso: LAB=mm-id229 node lab-passkey.cjs
   O laboratório precisa de modo enforce, ops 'google off pk' e home/siteurl = http://lab.localhost (mapeado para o IP do contêiner; origem tratada como segura só neste navegador). */
const { chromium } = require('/mnt/dados-2tb/Projetos-Base/MundoMasculino/plugins/archgti-panel2/web/node_modules/playwright');
const { execFileSync, spawnSync } = require('child_process'); const fs = require('fs');
const LAB = process.env.LAB || 'mm-id229'; const IP = fs.readFileSync(`/tmp/${LAB}.env`, 'utf8').match(/LAB_URL=http:\/\/([^\s]+)/)[1]; const U = 'http://lab.localhost';
const ops = (...a) => spawnSync('docker', ['exec', '-u', 'www-data', `${LAB}-web`, 'php', '/tmp/ops.php', ...a], { encoding: 'utf8' }).stdout.trim();
let n = 0, fail = 0; const ck = (m, ok, x = '') => { n++; if (!ok) fail++; console.log(ok ? 'OK  ' : 'FAIL', m, ok ? '' : x); };
(async () => {
  ops('google', 'off', 'pk'); ops('home', U);
  const b = await chromium.launch({ args: [`--host-resolver-rules=MAP lab.localhost ${IP}`, `--unsafely-treat-insecure-origin-as-secure=${U}`] });
  try {
    const ctx = await b.newContext(); const page = await ctx.newPage(); page.on('dialog', d => d.accept('Notebook de teste'));
    const cdp = await ctx.newCDPSession(page); await cdp.send('WebAuthn.enable');
    const { authenticatorId } = await cdp.send('WebAuthn.addVirtualAuthenticator', { options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true } });
    await page.goto(U + '/my-account/'); await page.fill('#username', 'cli2'); await page.fill('#password', 'Senha-Cli-2!x'); await Promise.all([page.waitForNavigation(), page.click('button[name=login]')]);
    ck('login por senha', await page.locator('.woocommerce-MyAccount-navigation').count() > 0);
    await page.goto(U + '/my-account/seguranca/'); ck('Segurança mostra o botão de cadastrar passkey', await page.locator('#mm-pk-enroll:visible').count() === 1);
    await page.click('#mm-pk-enroll'); await page.waitForLoadState('networkidle'); await page.waitForTimeout(1500);
    ck('passkey cadastrada (credencial descobrível, UV obrigatória)', ops('passkeys', 'cli2') === '1', ops('passkeys', 'cli2'));
    const creds = (await cdp.send('WebAuthn.getCredentials', { authenticatorId })).credentials; ck('o autenticador guardou 1 credencial residente com userHandle', creds.length === 1 && creds[0].isResidentCredential && !!creds[0].userHandle);
    await ctx.clearCookies(); await page.goto(U + '/my-account/'); ck('sem sessão: botão de passkey visível', await page.locator('#mm-pk-login:visible').count() === 1);
    await Promise.all([page.waitForNavigation({ timeout: 15000 }).catch(() => {}), page.click('#mm-pk-login')]); await page.waitForTimeout(1500); await page.goto(U + '/my-account/');
    ck('entrou SEM senha com a passkey', await page.locator('.woocommerce-MyAccount-navigation').count() > 0);
    ck('a sessão do motor tem o método passkey', ops('amr', 'cli2') === 'passkey', ops('amr', 'cli2'));
    await page.goto(U + '/my-account/'); ck('a sessão persiste', await page.locator('.woocommerce-MyAccount-navigation').count() > 0);
    // sem verificação do usuário: o autenticador não "toca" a biometria
    await ctx.clearCookies(); await cdp.send('WebAuthn.setUserVerified', { authenticatorId, isUserVerified: false }); await page.goto(U + '/my-account/'); await page.click('#mm-pk-login'); await page.waitForTimeout(2500); await page.goto(U + '/my-account/');
    ck('sem verificação do usuário (biometria/PIN) a passkey NÃO entra', await page.locator('.woocommerce-MyAccount-navigation').count() === 0);
    await cdp.send('WebAuthn.setUserVerified', { authenticatorId, isUserVerified: true });
    // remover a passkey pelo motor e tentar de novo
    ops('rmpasskeys', 'cli2'); await ctx.clearCookies(); await page.goto(U + '/my-account/'); await page.click('#mm-pk-login'); await page.waitForTimeout(2500); await page.goto(U + '/my-account/');
    ck('passkey removida não entra mais', await page.locator('.woocommerce-MyAccount-navigation').count() === 0);
  } finally { await b.close(); ops('home', 'http://' + IP); ops('google', 'off'); }
  console.log(`\n${n} verificações, ${fail} falhas`); process.exit(fail ? 1 : 0);
})();
