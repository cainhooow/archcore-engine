// Round 9: início do OAuth do Google exige POST, mesma origem e desafio verificado no servidor.
// Laboratório com Siteverify simulado (ok-<ação>-<n> passa; outro valor é recusado). LAB_URL=http://<lab>
const base = process.env.LAB_URL;
if (!/^http:\/\/(10|172\.(1[6-9]|2\d|3[01])|192\.168)\./.test(base || '')) { console.error('FAIL somente laboratório'); process.exit(1); }
let n = 0, fail = 0;
const ck = (name, ok, extra = '') => { n++; if (!ok) fail++; console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok || !extra ? '' : ' ' + extra)); };
const uniq = () => `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 8)}`;
const post = (fields, headers = {}) => fetch(`${base}/?mm-google=start`, {
    method: 'POST',
    redirect: 'manual',
    headers: { 'content-type': 'application/x-www-form-urlencoded', origin: base, ...headers },
    body: new URLSearchParams({ purpose: 'login', ...fields }),
});
const where = (r) => r.headers.get('location') || '';
const toGoogle = (r) => r.status === 302 && where(r).startsWith('https://accounts.google.com/');
const refused = (r) => r.status === 302 && where(r).includes('mm-g=challenge');

let r = await fetch(`${base}/?mm-google=start&purpose=login`, { redirect: 'manual' });
ck('GET direto, sem desafio, não inicia o OAuth', refused(r), `${r.status} ${where(r)}`);

r = await post({});
ck('POST sem resposta do desafio é recusado', refused(r), `${r.status} ${where(r)}`);

r = await post({ 'cf-turnstile-response': 'lixo' });
ck('POST com resposta inválida é recusado', refused(r), `${r.status} ${where(r)}`);

r = await post({ 'cf-turnstile-response': `ok-login-${uniq()}` });
ck('resposta gerada para OUTRA ação (login) é recusada', refused(r), `${r.status} ${where(r)}`);

r = await post({ 'cf-turnstile-response': 'x'.repeat(3000) });
ck('resposta gigante é recusada', refused(r), `${r.status} ${where(r)}`);

r = await post({ 'cf-turnstile-response': `ok-google-${uniq()}` }, { origin: 'https://evil.example' });
ck('origem de outro site é recusada (403)', r.status === 403, `${r.status}`);

r = await post({ 'cf-turnstile-response': `ok-google-${uniq()}` }, { 'sec-fetch-site': 'cross-site' });
ck('Sec-Fetch-Site cross-site é recusado (403)', r.status === 403, `${r.status}`);

r = await post({ 'cf-turnstile-response': `ok-google-${uniq()}` }, { 'sec-purpose': 'prefetch' });
ck('prefetch/prerender é negado (403), sem consumir a resposta', r.status === 403, `${r.status}`);

const token = `ok-google-${uniq()}`;
r = await post({ 'cf-turnstile-response': token });
ck('POST com desafio válido inicia o OAuth (302 para o Google)', toGoogle(r), `${r.status} ${where(r).slice(0, 80)}`);
const loc = where(r);
ck('redirect_uri exato, escopo mínimo e state/nonce presentes', loc.includes('redirect_uri=' + encodeURIComponent(`${base}/?mm-google=callback`)) && /scope=openid(\+|%20)email/.test(loc) && /state=[a-f0-9]{64}/.test(loc) && /nonce=/.test(loc), loc.slice(0, 200));
ck('estado único vai em cookie httpOnly', /mm_g_[a-f0-9]{16}=.*HttpOnly/i.test(r.headers.get('set-cookie') || ''));

r = await post({ 'cf-turnstile-response': token });
ck('a mesma resposta não vale duas vezes (replay)', refused(r), `${r.status} ${where(r)}`);

const shared = `ok-google-${uniq()}`;
const rs = await Promise.all([post({ 'cf-turnstile-response': shared }), post({ 'cf-turnstile-response': shared }), post({ 'cf-turnstile-response': shared }), post({ 'cf-turnstile-response': shared })]);
const won = rs.filter(toGoogle).length;
ck('4 envios simultâneos com a mesma resposta: exatamente 1 inicia', won === 1, `${won}`);

r = await post({ 'cf-turnstile-response': `ok-google-${uniq()}`, redirect_to: 'https://evil.example/x' });
ck('destino de retorno externo é descartado (OAuth segue)', toGoogle(r), `${r.status}`);

const cb = await fetch(`${base}/?mm-google=callback&code=x&state=${'a'.repeat(64)}`, { redirect: 'manual' });
ck('retorno com estado inventado falha sem pedir outro desafio', cb.status === 302 && where(cb).includes('mm-g=fail'), `${cb.status} ${where(cb)}`);

const home = await (await fetch(`${base}/my-account/`)).text();
ck('a página de entrada não tem mais link direto para o início do Google', !/href="[^"]*mm-google=start/.test(home));
ck('a página não carrega chave secreta nem diagnóstico', !/lab-only|MUNDOM_TURNSTILE_SECRET|siteverify/i.test(home));

console.log(`\n${n} verificações, ${fail} falhas`);
process.exit(fail ? 1 : 0);
