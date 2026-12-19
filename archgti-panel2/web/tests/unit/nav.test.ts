import { describe, expect, it } from 'vitest';
import { navigation, score } from '../../src/shell/nav';
import type { Screen } from '../../src/types';

const screen = (id: string, label: string, module: string, workspace: string, help = ''): Screen => ({ id, label, module, workspace, help, type: 'resource', icon: 'box', nav: true });
const all = [screen('entrega-zonas', 'Zonas e formas de entrega', 'Entrega', 'config'), screen('melhor-envio-config', 'Melhor Envio: configuração', 'Entrega', 'config'),
  screen('motoristas', 'Motoristas da loja', 'Entrega', 'vendas'), screen('produtos', 'Produtos', 'Catálogo', 'catalogo')];

describe('busca e menu', () => {
  it('"frete" descobre zonas, Melhor Envio e motoristas, sem trazer produtos', () => {
    expect(all.filter((s) => score(s, 'frete') > 0).map((s) => s.id)).toEqual(['entrega-zonas', 'melhor-envio-config', 'motoristas']);
  });
  it('ignora acentos e tolera letra faltando no nome', () => {
    expect(score(all[1], 'configuracao')).toBeGreaterThan(0);
    expect(score(all[3], 'prdutos')).toBeGreaterThan(0);
    expect(score(all[3], 'xyz')).toBe(0);
  });
  it('só cria áreas com telas permitidas', () => {
    expect(navigation(all).map((w) => w.id)).toEqual(['vendas', 'catalogo', 'config']);
  });
});
