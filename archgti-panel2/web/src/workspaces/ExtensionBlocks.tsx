// Widgets registrados por extensões (archpanel2_widget) na tela inicial.
// Renderizador próprio e pequeno de propósito: importar o das telas faria a inicial baixar as telas de cadastro
// (ou criaria um download a mais na lista de registros).
import { Link } from 'react-router-dom';
import type { Block } from '../types';
import { Card, CardTitle } from '../ui/kit/card';
import { LineChart } from '../ui/kit/chart';
import css from '../ui/ui.module.css';

const muted = 'text-sm text-muted';

function Body({ block }: { block: Block }) {
  // Mesmas classes das telas (ui.module.css): áreas de toque e empilhamento no celular já resolvidos lá.
  if (block.type === 'stats') return <dl className={css.stats}>{block.items!.map((i) => <div key={i.label}><dt>{i.label}</dt><dd>{i.to ? <Link to={'/' + i.to}>{i.value}</Link> : i.value}</dd>{i.note && <small className={css.note}>{i.note}</small>}</div>)}</dl>;
  if (block.type === 'table' && block.rows!.length) return <div className={css.tableWrap}><table className={css.table}><thead><tr>{block.columns!.map((c) => <th key={c} scope="col">{c}</th>)}</tr></thead><tbody>{block.rows!.map((r, n) => <tr key={n}>{r.cells.map((cell, c) => <td key={c} data-label={block.columns![c]}>{c === 0 && r.to ? <Link to={'/' + r.to}>{cell}</Link> : cell}</td>)}</tr>)}</tbody></table></div>;
  if (block.type === 'alerts' && block.items!.length) return <ul className={css.alerts}>{block.items!.map((i) => <li key={i.text}>{i.to ? <Link to={'/' + i.to}>{i.text}</Link> : i.text}</li>)}</ul>;
  if (block.type === 'chart') return <LineChart points={block.points!} money={block.money} title={block.title!} />;
  const text = (block as Block & { text?: string }).text;
  return <p data-slot="text" className={muted}>{text ?? block.empty ?? 'Nada para mostrar.'}</p>;
}

export function ExtensionBlocks({ blocks }: { blocks: Block[] }) {
  return <div className="mt-4 grid gap-4">{blocks.map((block, n) => <Card key={n}>{block.title && <CardTitle aside={block.note}>{block.title}</CardTitle>}<Body block={block} /></Card>)}</div>;
}
