import { useState } from 'react';

type Point = { label: string; value: number };
const format = (v: number, money?: boolean) => (money ? v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) : v.toLocaleString('pt-BR'));

/** Área + linha em SVG (sem biblioteca de gráficos). Toque ou foco num ponto mostra o valor; a tabela é a alternativa acessível. */
export function LineChart({ points, money, title }: { points: Point[]; money?: boolean; title: string }) {
  const [active, setActive] = useState<number | null>(null);
  const max = Math.max(1, ...points.map((p) => p.value));
  const x = (i: number) => (points.length < 2 ? 50 : (i / (points.length - 1)) * 100);
  const y = (v: number) => 100 - (v / max) * 92;
  const line = points.map((p, i) => `${i ? 'L' : 'M'}${x(i)} ${y(p.value)}`).join('');
  const step = Math.max(1, Math.ceil(points.length / 7));
  const shown = active ?? points.length - 1;
  const [table, setTable] = useState(false);
  // Toque em qualquer lugar da área escolhe o ponto mais próximo; não há alvos minúsculos.
  const pick = (e: React.PointerEvent<HTMLDivElement>) => { const r = e.currentTarget.getBoundingClientRect(); setActive(Math.round(Math.min(1, Math.max(0, (e.clientX - r.left) / (r.width || 1))) * (points.length - 1))); };
  return (
    <div data-slot="chart">
      <p data-slot="text" className="mb-2 text-xs text-muted" aria-live="polite">{points[shown] ? <>{points[shown].label}: <b className="text-ink">{format(points[shown].value, money)}</b></> : 'Sem dados'}</p>
      <div data-slot="plot" className="relative mx-2 h-44 touch-pan-y" onPointerDown={pick} onPointerMove={pick}>
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label={title} className="absolute inset-0 size-full overflow-visible text-accent">
          {[8, 39, 70, 100].map((g) => <line key={g} x1="0" x2="100" y1={g} y2={g} stroke="var(--line)" vectorEffect="non-scaling-stroke" />)}
          <path d={`${line}L${x(points.length - 1)} 100L${x(0)} 100Z`} fill="currentColor" opacity=".12" />
          <path d={line} fill="none" stroke="currentColor" strokeWidth="2" vectorEffect="non-scaling-stroke" />
        </svg>
        {points.map((p, i) => ((points.length <= 12 || i === shown) && <span key={i} aria-hidden="true" className="pointer-events-none absolute size-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-accent" style={{ left: `${x(i)}%`, top: `${y(p.value)}%` }} />))}
      </div>
      <div data-slot="axis" aria-hidden="true" className="relative mx-2 mt-1 h-4 text-[11px] text-muted">
        {points.map((p, i) => ((points.length - 1 - i) % step ? null : <span key={i} className="absolute -translate-x-1/2 whitespace-nowrap" style={{ left: `${x(i)}%` }}>{p.label}</span>))}
      </div>
      <button type="button" data-slot="link" aria-expanded={table} className="mt-1 min-h-11 text-xs font-semibold text-accent" onClick={() => setTable(!table)}>{table ? 'Ocultar tabela' : 'Ver em tabela'}</button>
      {table && <ul data-slot="list" className="list-none p-0 text-xs">{points.map((p, i) => <li key={i} className="flex justify-between border-b border-line py-1"><span>{p.label}</span><span>{format(p.value, money)}</span></li>)}</ul>}
    </div>
  );
}

/** Categorias (canal, hora, situação): barras horizontais legíveis no celular. */
export function BarList({ points, money }: { points: Point[]; money?: boolean }) {
  const max = Math.max(1, ...points.map((p) => p.value));
  return (
    <ul data-slot="list" className="list-none p-0">
      {points.map((p) => (
        <li key={p.label} className="py-1.5 text-sm">
          <div className="flex justify-between gap-3"><span className="min-w-0 break-words">{p.label}</span><b className="shrink-0">{format(p.value, money)}</b></div>
          <div className="mt-1 h-1.5 rounded bg-soft"><div className="h-full rounded bg-accent" style={{ width: `${(p.value / max) * 100}%` }} /></div>
        </li>
      ))}
    </ul>
  );
}
