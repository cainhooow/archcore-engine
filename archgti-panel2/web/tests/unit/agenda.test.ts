import { describe, expect, it } from 'vitest';
import { dayLabel, groupByDay, shiftDay, monthCells, shiftMonth } from '../../src/workspaces/AgendaCard';
import { navigation } from '../../src/shell/nav';
import type { Screen } from '../../src/types';

describe('Minha agenda', () => {
  it('monta o mês com deslocamento do primeiro dia e todos os dias', () => {
    const c = monthCells('2026-12'); // 1º de dezembro de 2026 é terça-feira
    expect(c.slice(0, 2)).toEqual([null, null]); expect(c[2]).toBe('2026-12-01'); expect(c.filter(Boolean)).toHaveLength(31); expect(c.at(-1)).toBe('2026-12-31');
  });
  it('navega entre meses cruzando o ano', () => { expect(shiftMonth('2026-12', 1)).toBe('2027-01'); expect(shiftMonth('2026-01', -1)).toBe('2025-12'); });
  it('agrupa compromissos por dia e rotula o dia da semana', () => {
    const e = (day: string, id: string) => ({ day, time: '', type: 'Retirada', kind: 'pickup' as const, order: '#1', who: '—', status: 'Aguardando', screen: 'agenda', id });
    const g = groupByDay([e('2026-12-10', 'a'), e('2026-12-10', 'b'), e('2026-12-11', 'c')]);
    expect(g['2026-12-10']).toHaveLength(2); expect(dayLabel('2026-12-10')).toBe('quinta, 10/12');
  });
});
it('navega entre dias cruzando mês', () => { expect(shiftDay('2026-12-31', 1)).toBe('2027-01-01'); expect(shiftDay('2026-03-01', -1)).toBe('2026-02-28'); });
describe('menu Entregas e retirada', () => {
  const s = (id: string, group: string, workspace = 'entrega'): Screen => ({ id, type: 'resource', label: id, module: 'Entrega', icon: 'truck', nav: true, help: '', workspace, group });
  it('reúne tudo de frete numa área própria, separada em subgrupos', () => {
    const nav = navigation([s('agenda', 'Dia a dia'), s('motoristas', 'Cadastros'), s('entrega-zonas', 'Configuração'), { ...s('pedidos', ''), module: 'Vendas', workspace: 'vendas' }]);
    const e = nav.find((w) => w.id === 'entrega')!;
    expect(e.groups.map(([g]) => g)).toEqual(['Dia a dia', 'Cadastros', 'Configuração']);
    expect(nav.find((w) => w.id === 'config')).toBeUndefined();
  });
});
