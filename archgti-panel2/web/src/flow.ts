/* Operações puras sobre a definição do fluxo: {nodes:[{id,type,x,y,props,next|yes|no}], notes, meta}. */
export type Node = { id: string; type: string; x: number; y: number; props: any; title?: string; description?: string; note?: string; next?: string; yes?: string; no?: string };
export type Flow = { nodes: Node[]; notes?: unknown[]; meta?: unknown };
export type Ports = Record<string, string[]>;
export type Port = 'next' | 'yes' | 'no';

export const CARD = { w: 220, h: 96, gapX: 80, gapY: 40 };
export const newId = (flow: Flow) => { let n = flow.nodes.length + 1; while (flow.nodes.some((x) => x.id === 'n' + n)) n++; return 'n' + n; };

const PROPS: Record<string, object> = {
  delay: { amount: 1, unit: 'd' }, send: { template: 0 }, tag: { action: 'add', name: '' }, segment: { action: 'add', name: '' },
  condition: { rules: { match: 'all', rules: [] } }, branch: { rules: { match: 'all', rules: [] } }, stop: { rules: { match: 'all', rules: [] } },
};

/** Insere um bloco na saída `port` de `from`; o destino anterior passa a ser a continuação do novo bloco. */
export function insert(flow: Flow, ports: Ports, from: string, port: Port, type: string): { flow: Flow; id: string } {
  const source = flow.nodes.find((n) => n.id === from)!;
  const id = newId(flow);
  const previous = source[port] ?? '';
  const node: Node = { id, type, x: source.x + CARD.w + CARD.gapX, y: source.y + (port === 'no' ? CARD.h + CARD.gapY : 0), props: structuredClone(PROPS[type] ?? {}) };
  (ports[type] ?? []).forEach((p, i) => { node[p as Port] = i === 0 ? previous : ''; });
  const nodes = flow.nodes.map((n) => {
    let next = n.id === from ? { ...n, [port]: id } : n;
    // Abre espaço para o novo cartão empurrando para a direita o que vinha depois.
    if (previous && n.x >= node.x) next = { ...next, x: next.x + CARD.w + CARD.gapX };
    return next;
  });
  return { id, flow: { ...flow, nodes: [...nodes, node] } };
}

/** Remove um bloco e religa quem apontava para ele à sua primeira saída. */
export function remove(flow: Flow, id: string): Flow {
  const gone = flow.nodes.find((n) => n.id === id);
  if (!gone || gone.type === 'trigger') return flow;
  const to = gone.next || gone.yes || gone.no || '';
  return { ...flow, nodes: flow.nodes.filter((n) => n.id !== id).map((n) => {
    const out = { ...n };
    for (const p of ['next', 'yes', 'no'] as const) if (out[p] === id) out[p] = to;
    return out;
  }) };
}

export const update = (flow: Flow, id: string, patch: Partial<Node>): Flow => ({ ...flow, nodes: flow.nodes.map((n) => (n.id === id ? { ...n, ...patch } : n)) });

/** Reorganiza da esquerda para a direita conforme a distância do gatilho. */
export function arrange(flow: Flow, ports: Ports): Flow {
  const byId = new Map(flow.nodes.map((n) => [n.id, n]));
  const column = new Map<string, number>();
  const walk = (id: string, depth: number, seen: Set<string>) => {
    const node = byId.get(id);
    if (!node || seen.has(id)) return;
    column.set(id, Math.max(column.get(id) ?? 0, depth));
    seen.add(id);
    for (const p of ports[node.type] ?? []) walk(node[p as Port] ?? '', depth + 1, seen);
    seen.delete(id);
  };
  const trigger = flow.nodes.find((n) => n.type === 'trigger');
  if (trigger) walk(trigger.id, 0, new Set());
  const used = new Map<number, number>();
  return { ...flow, nodes: flow.nodes.map((n) => {
    const c = column.get(n.id) ?? 0;
    const r = used.get(c) ?? 0;
    used.set(c, r + 1);
    return { ...n, x: 24 + c * (CARD.w + CARD.gapX), y: 24 + r * (CARD.h + CARD.gapY) };
  }) };
}
