import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

/** Regressão (rc.41): duas regras de nível superior para a mesma classe de um CSS Module se fundem silenciosamente
 *  (ex.: `.checks` da lista de opções recebeu o `display:grid` e a rolagem da lista de pendências, e as caixas ficavam cortadas). */
const files = (dir: string): string[] => readdirSync(dir).flatMap((f) => { const p = join(dir, f); return statSync(p).isDirectory() ? files(p) : p.endsWith('.module.css') ? [p] : []; });
function topLevelClasses(css: string) {
  const out: string[] = []; let depth = 0; let buf = '';
  for (const ch of css.replace(/\/\*[\s\S]*?\*\//g, '')) {
    if (ch === '{') { if (depth === 0) { const m = /^\s*\.([\w-]+)\s*$/.exec(buf); if (m) out.push(m[1]); } depth++; buf = ''; }
    else if (ch === '}') { depth--; buf = ''; }
    else if (depth === 0) buf += ch === ',' ? '\u0000' : ch;
  }
  return out;
}
describe('CSS Modules', () => {
  for (const file of files('src')) {
    it(`${file}: nenhuma classe simples definida duas vezes no nível superior`, () => {
      const seen = new Map<string, number>(); for (const c of topLevelClasses(readFileSync(file, 'utf8'))) seen.set(c, (seen.get(c) ?? 0) + 1);
      expect([...seen].filter(([, n]) => n > 1).map(([c]) => c)).toEqual([]);
    });
  }
});
