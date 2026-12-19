import fs from 'node:fs';
import path from 'node:path';
export const ROOT = path.resolve(import.meta.dirname, '..');
export const EVIDENCE = path.resolve(ROOT, '../.codex-work/cro-claude/archpanel2');
export const RESULTS = EVIDENCE + '/tests' + (process.env.AP2_MODE ? '/' + process.env.AP2_MODE : '');
fs.mkdirSync(RESULTS, { recursive: true });
export const env = Object.fromEntries(fs.readFileSync((process.env.LAB_ENV_FILE || EVIDENCE + '/lab/.env'), 'utf8').trim().split('\n').map((l) => l.split('=')));
export const URL_ = env.LAB_URL;
// Contêiner do laboratório: arquivo de ambiente > LAB_NAME > padrão; os testes nunca fixam nomes.
export const LAB = process.env.LAB_NAME || env.LAB_NAME || 'mm-ap2';

export class Client {
  jar = new Map();
  cookie(path) { return [...this.jar.values()].filter((c) => path.startsWith(c.path)).map((c) => `${c.name}=${c.value}`).join('; '); }
  async raw(url, options = {}) {
    const u = new URL(url, URL_);
    const send = () => fetch(u, { redirect: 'manual', ...options, headers: { ...(options.headers || {}), cookie: this.cookie(u.pathname) } });
    // Conexão reaproveitada que o servidor fechou (ex.: troca de arquivos do plugin): uma nova tentativa.
    const response = await send().catch((e) => (e.cause?.code === 'UND_ERR_SOCKET' || /fetch failed/.test(e.message) ? send() : Promise.reject(e)));
    for (const line of response.headers.getSetCookie()) {
      const [pair, ...attrs] = line.split(';');
      const i = pair.indexOf('=');
      const name = pair.slice(0, i); const value = pair.slice(i + 1);
      const p = attrs.map((a) => a.trim()).find((a) => /^path=/i.test(a))?.slice(5) || '/';
      if (!value.trim() || value === '%20') this.jar.delete(name + p); else this.jar.set(name + p, { name, value, path: p });
    }
    return response;
  }
  async login(user, pass = env.LAB_PASS) {
    this.jar.clear();
    await this.raw('/wp-login.php', { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ log: user, pwd: pass, redirect_to: URL_ + '/dashboard/' }) });
    const page = await (await this.raw('/dashboard/')).text();
    const m = page.match(/id="archpanel-boot">(.*?)<\/script>/s);
    this.boot = m ? JSON.parse(m[1]) : null;
    return this;
  }
  async api(route, method = 'GET', body, headers = {}) {
    const form = body instanceof FormData;
    const response = await this.raw('/wp-json/archpanel/v2' + route, { method, headers: { ...(this.boot ? { 'X-WP-Nonce': this.boot.nonce } : {}), ...(body && !form ? { 'content-type': 'application/json' } : {}), ...headers }, body: form ? body : body ? JSON.stringify(body) : undefined });
    const text = await response.text();
    let data; try { data = JSON.parse(text); } catch { data = text.slice(0, 300); }
    return { status: response.status, data, headers: response.headers };
  }
}
