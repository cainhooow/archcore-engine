import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import type { Block } from '../types';
import { Button, Empty, useToast } from './core';
import s from './ui.module.css';

export async function openLegacy(path: string, toast: (t: string, e?: boolean) => void) {
  try {
    const { url } = await api<{ url: string }>('/legacy/open', 'POST', { path });
    location.assign(url);
  } catch (e) { toast((e as Error).message, true); }
}

/** Planilha para abrir no Excel: separador ";" e BOM para acentos. */
export function downloadCsv(block: Block) {
  const cell = (v: string) => `"${String(v).replace(/"/g, '""')}"`;
  const text = [block.columns!, ...block.rows!.map((r) => r.cells)].map((r) => r.map(cell).join(';')).join('\r\n');
  const link = document.createElement('a');
  link.href = URL.createObjectURL(new Blob(['\ufeff' + text], { type: 'text/csv;charset=utf-8' }));
  link.download = ((block.title ?? 'tabela').toLowerCase().normalize('NFD').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'tabela') + '.csv';
  link.click();
  setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

function Preview({ block }: { block: Block }) {
  const [mode, setMode] = useState<'desktop' | 'mobile' | 'text'>('desktop');
  return (
    <div className={s.mailPreview}>
      <div className={s.actions} role="group" aria-label="Formato da pré-visualização">
        <Button onClick={() => setMode('desktop')} aria-pressed={mode === 'desktop'}>Computador</Button>
        <Button onClick={() => setMode('mobile')} aria-pressed={mode === 'mobile'}>Celular</Button>
        {block.text_alt !== undefined && <Button onClick={() => setMode('text')} aria-pressed={mode === 'text'}>Texto simples</Button>}
      </div>
      {mode === 'text' ? <pre className={s.pre}>{block.text_alt}</pre>
        : <iframe title={block.title ?? 'Pré-visualização'} sandbox="" srcDoc={block.html} style={{ width: mode === 'mobile' ? 375 : '100%', maxWidth: '100%', height: 640, border: '1px solid var(--ap2-border, #ddd)', borderRadius: 8, background: '#fff' }} />}
    </div>
  );
}

function Card({ block, children }: { block: Block; children: React.ReactNode }) {
  return block.collapsed
    ? <details className={s.card}><summary>{block.title}</summary>{children}</details>
    : <section className={s.card}>{block.title && <h2>{block.title}</h2>}{children}</section>;
}

export function Blocks({ blocks }: { blocks: Block[] }) {
  const toast = useToast();
  return <>{blocks.map((block, index) => (
    <Card key={index} block={block}>
      {block.type === 'lines' && <><ul className={s.lines}>{!block.items!.length && <li>Pedido sem itens.</li>}{block.items!.map((i, n) => <li key={n}>{i.icon ? <img src={i.icon} alt="" /> : <span aria-hidden />}<div><strong>{i.label}</strong><small>{i.note}</small></div><b>{i.value}</b></li>)}</ul>
        <dl className={s.totals}>{block.totals!.map((t) => <div key={t.label}><dt>{t.label}</dt><dd>{t.value}</dd></div>)}</dl></>}
      {block.type === 'stats' && <dl className={s.stats}>{block.items!.map((i) => <div key={i.label}><dt>{i.label}</dt><dd>{i.to ? <Link to={'/' + i.to}>{i.value}</Link> : i.value}</dd>{i.note && <small className={s.note}>{i.note}</small>}</div>)}</dl>}
      {block.type === 'alerts' && (block.items!.length ? <ul className={s.alerts}>{block.items!.map((i) => <li key={i.text}>{i.to ? <Link to={'/' + i.to}>{i.text}</Link> : i.text}</li>)}</ul> : <p>{block.empty}</p>)}
      {block.type === 'table' && (block.rows!.length ? (
        <div className={s.tableWrap}>{block.export && <p><Button onClick={() => downloadCsv(block)}>Baixar planilha (CSV)</Button></p>}<table className={s.table}>
          <thead><tr>{block.columns!.map((c) => <th key={c} scope="col">{c}</th>)}</tr></thead>
          <tbody>{block.rows!.map((row, r) => <tr key={r}>{row.cells.map((cell, c) => <td key={c} data-label={block.columns![c]}>{c === 0 && row.to ? <Link to={'/' + row.to}>{cell}</Link> : cell}</td>)}</tr>)}</tbody>
        </table></div>
      ) : <Empty>{block.empty ?? 'Nada para mostrar.'}</Empty>)}
      {block.type === 'chart' && (block.points!.every((p) => !p.value) ? <Empty>{block.empty ?? 'Nada no período.'}</Empty> : (
        <figure className={s.chart} role="img" aria-label={`${block.title}: ${block.points!.reduce((t, p) => t + p.value, 0)} no total`}>
          {block.points!.map((p) => <span key={p.label} title={`${p.label}: ${p.value}`}><i style={{ height: `${(p.value / Math.max(1, ...block.points!.map((x) => x.value))) * 100}%` }} /><small>{p.label}</small></span>)}
        </figure>
      ))}
      {block.type === 'text' && <p className={s.pre}>{block.text}</p>}
      {block.type === 'image' && <img className={s.preview} src={block.url} alt="Pré-visualização" />}
      {block.type === 'preview' && <Preview block={block} />}
      {block.type === 'legacy' && <div className={s.actions}>{block.links!.map((l) => <Button key={l.path} onClick={() => openLegacy(l.path, toast)}>{l.label}</Button>)}</div>}
      {block.note && <small className={s.note}>{block.note}</small>}
    </Card>
  ))}</>;
}
