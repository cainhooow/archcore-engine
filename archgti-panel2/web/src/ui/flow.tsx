/* Editor visual de automações: cartões da esquerda para a direita, ligações curvas, "+" e painel lateral. */
import { useRef, useState } from 'react';
import { arrange, CARD, insert, remove, update, type Flow, type Node, type Port } from '../flow';
import { Button } from './core';
import { Rules, type RuleOptions } from './rules';
import s from './ui.module.css';

export type FlowOptions = RuleOptions & {
  events: Record<string, string>; templates: [string, string][]; segments: [string, string][];
  components: Record<string, { label: string; short: string; ports: string[] }>;
};

const portLabel: Record<string, string> = { next: 'Depois', yes: 'Sim', no: 'Não' };
const units: Record<string, string> = { m: 'minutos', h: 'horas', d: 'dias' };

function summary(n: Node, o: FlowOptions): string {
  const p = n.props ?? {};
  if (n.type === 'trigger') return o.events[p.event] ?? 'Escolha o acontecimento';
  if (n.type === 'delay') return `Esperar ${p.amount} ${units[p.unit] ?? ''}`;
  if (n.type === 'send') return o.templates.find(([k]) => Number(k) === p.template)?.[1] ?? 'Escolha o modelo';
  if (n.type === 'tag' || n.type === 'segment') return `${p.action === 'remove' ? 'Remover' : 'Adicionar'} ${p.name || '…'}`;
  if (p.rules) return p.rules.rules.length ? `${p.rules.rules.length} condição(ões)` : 'Defina as condições';
  return o.components[n.type]?.short ?? '';
}

export function FlowEditor({ value, onChange, options, id }: { value: Flow; onChange: (f: Flow) => void; options: FlowOptions; id: string }) {
  const flow: Flow = value?.nodes ? value : { nodes: [] };
  const ports = Object.fromEntries(Object.entries(options.components).map(([k, c]) => [k, c.ports]));
  const [selected, setSelected] = useState('');
  const [adding, setAdding] = useState<{ from: string; port: Port } | null>(null);
  const drag = useRef<{ id: string; dx: number; dy: number } | null>(null);
  const node = flow.nodes.find((n) => n.id === selected);
  const name = (n: Node) => n.title || options.components[n.type]?.label || n.type;
  const width = Math.max(600, ...flow.nodes.map((n) => n.x + CARD.w + 120));
  const height = Math.max(320, ...flow.nodes.map((n) => n.y + CARD.h + 80));
  const patch = (change: Partial<Node>) => onChange(update(flow, selected, change));
  const prop = (change: object) => patch({ props: { ...node!.props, ...change } });

  return (
    <div className={s.flow} id={id}>
      <div className={s.flowBar}>
        <Button onClick={() => onChange(arrange(flow, ports))}>Organizar</Button>
        <span>Arraste um cartão ou use as setas do teclado. “+” acrescenta uma etapa.</span>
      </div>
      <div className={s.flowBody}>
        <div className={s.canvas} tabIndex={0} aria-label="Desenho do fluxo">
          <div style={{ width, height, position: 'relative' }}>
            <svg width={width} height={height} aria-hidden="true">
              {flow.nodes.flatMap((n) => (ports[n.type] ?? []).map((p) => {
                const to = flow.nodes.find((x) => x.id === n[p as Port]);
                if (!to) return null;
                const x1 = n.x + CARD.w, y1 = n.y + (p === 'no' ? 70 : p === 'yes' ? 30 : CARD.h / 2), x2 = to.x, y2 = to.y + CARD.h / 2;
                const bend = Math.max(40, Math.abs(x2 - x1) / 2);
                return <path key={n.id + p} d={`M${x1},${y1} C${x1 + bend},${y1} ${x2 - bend},${y2} ${x2},${y2}`} />;
              }))}
            </svg>
            {flow.nodes.map((n) => (
              <div key={n.id} className={s.nodeWrap} style={{ left: n.x, top: n.y, width: CARD.w }}>
                <button type="button" className={s.node} data-node={n.id} data-type={n.type} aria-pressed={selected === n.id} style={{ height: CARD.h }}
                  onClick={() => setSelected(n.id)}
                  onPointerDown={(e) => { drag.current = { id: n.id, dx: e.clientX - n.x, dy: e.clientY - n.y }; e.currentTarget.setPointerCapture(e.pointerId); }}
                  onPointerMove={(e) => { const d = drag.current; if (d?.id === n.id && (Math.abs(e.clientX - d.dx - n.x) > 4 || Math.abs(e.clientY - d.dy - n.y) > 4)) onChange(update(flow, n.id, { x: Math.max(0, Math.round(e.clientX - d.dx)), y: Math.max(0, Math.round(e.clientY - d.dy)) })); }}
                  onPointerUp={() => { drag.current = null; }}
                  onKeyDown={(e) => {
                    const step: Record<string, [number, number]> = { ArrowLeft: [-20, 0], ArrowRight: [20, 0], ArrowUp: [0, -20], ArrowDown: [0, 20] };
                    const move = step[e.key];
                    if (move) { e.preventDefault(); onChange(update(flow, n.id, { x: Math.max(0, n.x + move[0]), y: Math.max(0, n.y + move[1]) })); }
                  }}>
                  <small>{options.components[n.type]?.label}</small><strong>{name(n)}</strong><span>{summary(n, options)}</span>
                </button>
                <div className={s.adds}>{(ports[n.type] ?? []).map((p) => <button type="button" key={p} aria-label={`Adicionar etapa em "${portLabel[p]}" de ${name(n)} (${n.id})`} onClick={() => setAdding({ from: n.id, port: p as Port })}>{ports[n.type]!.length > 1 ? portLabel[p] + ' ' : ''}+</button>)}</div>
              </div>
            ))}
          </div>
        </div>
        <aside className={s.flowPanel} aria-label="Etapa">
          {adding && (
            <div role="group" aria-label="Nova etapa">
              <h3>Nova etapa</h3>
              {Object.entries(options.components).filter(([k]) => k !== 'trigger').map(([type, c]) => (
                <button type="button" key={type} className={s.choice} onClick={() => { const r = insert(flow, ports, adding.from, adding.port, type); onChange(r.flow); setSelected(r.id); setAdding(null); }}><strong>{c.label}</strong><small>{c.short}</small></button>
              ))}
              <Button variant="ghost" onClick={() => setAdding(null)}>Cancelar</Button>
            </div>
          )}
          {!adding && !node && <p>Selecione um cartão para editar.</p>}
          {!adding && node && (
            <div className={s.flowForm} key={node.id}>
              <h3>{options.components[node.type]?.label}</h3>
              <p>{options.components[node.type]?.short}</p>
              <label>Nome do bloco<input data-node-field="title" maxLength={80} value={node.title ?? ''} onChange={(e) => patch({ title: e.target.value })} /></label>
              {node.type === 'trigger' && <label>Acontecimento<select data-node-field="event" value={node.props.event} onChange={(e) => prop({ event: e.target.value })}>{Object.entries(options.events).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>}
              {node.type === 'trigger' && node.props.event === 'cart_abandoned' && <label>Minutos sem finalizar<input data-node-field="minutes" type="number" min={15} max={10080} value={node.props.minutes ?? 60} onChange={(e) => prop({ minutes: Number(e.target.value) })} /></label>}
              {node.type === 'trigger' && node.props.event === 'scheduled' && <>
                <label>Início<input data-node-field="start" type="datetime-local" value={node.props.start ?? ''} onChange={(e) => prop({ start: e.target.value })} /></label>
                <label>Fim<input data-node-field="end" type="datetime-local" value={node.props.end ?? ''} onChange={(e) => prop({ end: e.target.value })} /></label>
                <label>Segmento<select data-node-field="segment" value={node.props.segment ?? 0} onChange={(e) => prop({ segment: Number(e.target.value) })}><option value={0}>Escolha…</option>{options.segments.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
              </>}
              {node.type === 'delay' && <>
                <label>Quantidade<input data-node-field="amount" type="number" min={1} value={node.props.amount} onChange={(e) => prop({ amount: Number(e.target.value) })} /></label>
                <label>Unidade<select data-node-field="unit" value={node.props.unit} onChange={(e) => prop({ unit: e.target.value })}>{Object.entries(units).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>
              </>}
              {node.type === 'send' && <label>Modelo de e-mail<select data-node-field="template" value={node.props.template} onChange={(e) => prop({ template: Number(e.target.value) })}><option value={0}>Escolha…</option>{options.templates.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select></label>}
              {(node.type === 'tag' || node.type === 'segment') && <>
                <label>Ação<select data-node-field="action" value={node.props.action} onChange={(e) => prop({ action: e.target.value })}><option value="add">Adicionar</option><option value="remove">Remover</option></select></label>
                <label>Nome<input data-node-field="name" maxLength={150} value={node.props.name} onChange={(e) => prop({ name: e.target.value })} /></label>
              </>}
              {node.props.rules && <Rules value={node.props.rules} onChange={(rules) => prop({ rules })} options={options} />}
              {(ports[node.type] ?? []).map((p) => (
                <label key={p}>{portLabel[p]}: ligar em<select data-node-field={p} value={node[p as Port] ?? ''} onChange={(e) => patch({ [p]: e.target.value })}>
                  <option value="">Sem ligação</option>
                  {flow.nodes.filter((x) => x.id !== node.id && x.type !== 'trigger').map((x) => <option key={x.id} value={x.id}>{name(x)} ({x.id})</option>)}
                </select></label>
              ))}
              <label>Anotação<textarea data-node-field="note" maxLength={1000} value={node.note ?? ''} onChange={(e) => patch({ note: e.target.value })} /></label>
              {node.type !== 'trigger' && <Button variant="danger" onClick={() => { onChange(remove(flow, node.id)); setSelected(''); }}>Remover etapa</Button>}
            </div>
          )}
        </aside>
      </div>
    </div>
  );
}
