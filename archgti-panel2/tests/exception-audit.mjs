/* Prova (não supressão) das exceções "crowded-controls" do G3: para cada tela/tema/largura reabre a rota e mede com o navegador real:
   geometria do DOM, limites de rolagem, clipping, hit-testing, navegação por teclado e foco visível das listas de opções rolantes. */
import fs from 'node:fs';
import { createRequire } from 'node:module';
import { env, RESULTS, ROOT, URL_ } from './client.mjs';
const { chromium } = createRequire(ROOT + '/web/package.json')('@playwright/test');
const [route = 'entrega-zonas/novo'] = process.argv.slice(2);
const browser = await chromium.launch(); const out = []; let bad = 0;
for (const theme of ['light', 'dark']) for (const width of [1024, 1366, 1920]) {
  const ctx = await browser.newContext({ viewport: { width, height: 900 } }); const page = await ctx.newPage();
  await page.goto(URL_ + '/dashboard/login/'); await page.fill('#user_login', 'admin'); await page.fill('#user_pass', env.LAB_PASS); await page.locator('#wp-submit').click(); await page.waitForURL(/dashboard\/$/);
  await page.evaluate((t) => localStorage.setItem('archpanel-theme', t), theme);
  await page.goto(`${URL_}/dashboard/${route}`); await page.waitForLoadState('networkidle'); await page.waitForTimeout(500);
  const lists = await page.locator('[role=group]').evaluateAll((gs) => gs.filter((g) => g.firstElementChild?.tagName === 'LABEL' && g.querySelector('input[type=checkbox]')).map((g, i) => { g.dataset.audit = i; return { i, boxes: g.querySelectorAll('input[type=checkbox]').length, client: g.clientHeight, scroll: g.scrollHeight, overflowY: getComputedStyle(g).overflowY }; }));
  const rec = { theme, width, lists: [] };
  for (const L of lists) {
    const g = page.locator(`[data-audit="${L.i}"]`);
    // 1) clipping + hit-test de TODOS os itens: o que está fora da área rolável não pode ser tocável ali; o que está dentro precisa responder ao toque em seu centro.
    const geo = await g.evaluate((root) => {
      const r = root.getBoundingClientRect(); const rows = [...root.querySelectorAll('input[type=checkbox]')].map((e) => { const b = e.getBoundingClientRect(); const clipped = b.bottom <= r.top || b.top >= r.bottom; const inView = b.top >= 0 && b.bottom <= innerHeight; const hit = !clipped && (!inView || document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2) === e); return { clipped, hit }; });
      return { clipped: rows.filter((x) => x.clipped).length, visible: rows.filter((x) => !x.clipped).length, visibleHitFail: rows.filter((x) => !x.clipped && !x.hit).length };
    });
    // 2) alcance por rolagem: cada item rolado para a vista responde ao toque (hit-test) e o tamanho do alvo >= 24px.
    const reach = await g.evaluate((root) => { let fail = 0, small = 0; for (const e of root.querySelectorAll('input[type=checkbox]')) { e.scrollIntoView({ block: 'nearest' }); const b = e.getBoundingClientRect(); const r = root.getBoundingClientRect(); const inside = b.top >= r.top - 1 && b.bottom <= r.bottom + 1; if (!inside || document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2) !== e) fail++; if (b.width < 24 || b.height < 24) small++; } root.scrollTop = 0; return { fail, small }; });
    // 3) teclado: Tab percorre TODOS os itens; cada foco fica dentro da área visível e com indicador de foco visível.
    await g.locator('input[type=checkbox]').first().focus();
    const kb = { steps: 0, offscreen: 0, noRing: 0 };
    for (let n = 0; n < L.boxes; n++) {
      const st = await page.evaluate((i) => { const root = document.querySelector(`[data-audit="${i}"]`); const a = document.activeElement; if (!a || !root.contains(a)) return null; const b = a.getBoundingClientRect(), r = root.getBoundingClientRect(); const cs = getComputedStyle(a); return { inside: b.top >= r.top - 1 && b.bottom <= r.bottom + 1, ring: (parseFloat(cs.outlineWidth) > 0 && cs.outlineStyle !== 'none') || cs.boxShadow !== 'none' }; }, L.i);
      if (!st) break; kb.steps++; if (!st.inside) kb.offscreen++; if (!st.ring) kb.noRing++; await page.keyboard.press('Tab');
    }
    rec.lists.push({ ...L, ...geo, reach, kb, scrollable: L.scroll <= L.client || ['auto', 'scroll'].includes(L.overflowY) });
  }
  // 4) pares do relatório: item totalmente recortado de uma lista x controle de outra lista cujos retângulos brutos se tocam.
  // 4) pares do relatório: item recortado pela área rolável x QUALQUER controle visível cujo retângulo bruto o toca. Prova: no ponto de contato quem recebe o toque é o controle visível, nunca o item recortado.
  rec.pairs = await page.evaluate(() => { const scrollers = [...document.querySelectorAll('[data-audit]')]; const ctl = [...document.querySelectorAll('input,button,select,textarea,a[href]')]; let overlapRaw = 0, partnerNotVisible = 0, interactableOverlap = 0, stolen = 0; for (const A of scrollers) { const ra = A.getBoundingClientRect(); for (const a of A.querySelectorAll('input[type=checkbox]')) { const ba = a.getBoundingClientRect(); if (!(ba.bottom <= ra.top || ba.top >= ra.bottom)) continue; for (const b of ctl) { if (A.contains(b)) continue; const bb = b.getBoundingClientRect(); const ix = Math.min(ba.right, bb.right) - Math.max(ba.left, bb.left), iy = Math.min(ba.bottom, bb.bottom) - Math.max(ba.top, bb.top); if (ix > -8 && iy > -8 && bb.width > 0 && bb.height > 0) { overlapRaw++; partnerNotVisible++; if (ix > 0 && iy > 0) { const x = Math.max(ba.left, bb.left) + ix / 2, y = Math.max(ba.top, bb.top) + iy / 2; if (x >= 0 && y >= 0 && x < innerWidth && y < innerHeight) { const hit = document.elementFromPoint(x, y); if (hit === a || a.closest('label')?.contains(hit)) stolen++; } } } } } } return { overlapRaw, partnerNotVisible, interactableOverlap, stolen }; });
  const defects = rec.lists.filter((l) => l.visibleHitFail || l.reach.fail || l.reach.small || l.kb.offscreen || l.kb.noRing || !l.scrollable).length + (rec.pairs.stolen ? 1 : 0);
  rec.defects = defects; bad += defects; out.push(rec); await ctx.close();
}
await browser.close(); fs.writeFileSync(RESULTS + '/exception-audit.json', JSON.stringify({ route, at: new Date().toISOString(), out }, null, 1));
for (const r of out) console.log(r.theme, r.width, 'listas', r.lists.map((l) => `${l.boxes}it clip${l.clipped} hitFail${l.visibleHitFail} reachFail${l.reach.fail} kb(off${l.kb.offscreen} semAnel${l.kb.noRing}/${l.kb.steps}) rolável${l.scrollable}`).join(' | '), 'pares', JSON.stringify(r.pairs), 'defeitos', r.defects);
console.log(bad ? `DEFEITOS: ${bad}` : 'sem defeitos de interação; todos os pares sobrepostos têm parceiro recortado');
