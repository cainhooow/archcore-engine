import { describe, expect, it } from 'vitest';
import { arrange, insert, remove, type Flow } from '../../src/flow';
import { visible } from '../../src/schema';

const ports = { trigger: ['next'], delay: ['next'], branch: ['yes', 'no'], end: [] };
const base: Flow = { nodes: [{ id: 'n1', type: 'trigger', x: 24, y: 24, props: {}, next: 'n2' }, { id: 'n2', type: 'end', x: 324, y: 24, props: {} }] };

describe('fluxo', () => {
  it('insere sem perder a continuação', () => {
    const { flow, id } = insert(base, ports, 'n1', 'next', 'delay');
    expect(flow.nodes.find((n) => n.id === 'n1')!.next).toBe(id);
    expect(flow.nodes.find((n) => n.id === id)!.next).toBe('n2');
  });
  it('remove e religa; o gatilho não é removível', () => {
    const { flow, id } = insert(base, ports, 'n1', 'next', 'branch');
    expect(remove(flow, id).nodes.find((n) => n.id === 'n1')!.next).toBe('n2');
    expect(remove(flow, 'n1')).toBe(flow);
  });
  it('organiza em colunas e não trava com ciclo', () => {
    const looped: Flow = { nodes: [{ ...base.nodes[0]!, next: 'n3' }, { id: 'n3', type: 'delay', x: 0, y: 0, props: {}, next: 'n3' }] };
    expect(arrange(looped, ports).nodes[1]!.x).toBeGreaterThan(24);
  });
  it('showIf aceita lista', () => {
    expect(visible({ key: 'a', label: '', type: 'text', showIf: { t: ['x', 'y'] } }, { t: 'y' })).toBe(true);
  });
});
