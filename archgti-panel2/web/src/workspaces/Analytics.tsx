import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { ChevronRight, Download } from 'lucide-react';
import { api } from '../api';
import type { Block, Field, Screen, Values } from '../types';
import { downloadCsv } from '../ui/blocks';
import { Button, Failure, Icon, Skeleton } from '../ui/core';
import { FieldControl } from '../ui/fields';
import { visible } from '../schema';
import { Card, CardTitle } from '../ui/kit/card';
import { BarList, LineChart } from '../ui/kit/chart';
import { cn } from '../ui/kit/cn';
import { TABS } from '../shell/nav';

const ADVANCED = ['base', 'comparar'];
const SHARED = ['periodo', 'de', 'ate', 'base', 'comparar'];

/** Um só espaço para os relatórios comerciais: os cálculos continuam sendo os das telas vendas-* do servidor. */
export function Analytics({ screens, current }: { screens: Screen[]; current: string }) {
  const [params, setParams] = useSearchParams();
  const [more, setMore] = useState(ADVANCED.some((k) => params.has(k)));
  const tabs = TABS.filter((t) => screens.some((s) => s.id === t.id));
  const id = screens.some((s) => s.id === current) ? current : tabs[0]?.id;
  const shared = new URLSearchParams([...params].filter(([k]) => SHARED.includes(k))).toString();
  const query = useQuery({ enabled: !!id, queryKey: ['view', id, shared], placeholderData: keepPreviousData, queryFn: () => api<{ label: string; help: string; blocks: Block[]; filters: Field[] }>(`/view/${id}${shared ? '?' + shared : ''}`) });
  const data = query.data;
  const values: Values = Object.fromEntries((data?.filters ?? []).map((f) => [f.key, params.get(f.key) ?? f.default ?? '']));
  const set = (key: string, value: unknown) => setParams((p) => { const next = new URLSearchParams(p); if (value === '' || value == null) next.delete(key); else next.set(key, String(value)); return next; }, { replace: true });
  const others = screens.filter((s) => s.workspace === 'analises' && s.nav && !TABS.some((t) => t.id === s.id));
  if (!id) return <Failure error={new Error('Sem permissão para ver análises.')} />;
  return (
    <>
      <h1>Desempenho comercial</h1>
      <p data-slot="text" className="mb-3 text-sm text-muted">Compare períodos e identifique tendências.</p>
      <nav data-slot="tabs" aria-label="Análises" className="mb-3 flex gap-1 overflow-x-auto border-b border-line">
        {tabs.map((t) => <Link key={t.id} to={`/${t.id}${shared ? '?' + shared : ''}`} aria-current={t.id === id ? 'page' : undefined}
          className={cn('flex min-h-11 shrink-0 items-center border-b-2 border-transparent px-3 text-sm font-semibold text-muted no-underline', t.id === id && '!border-accent !text-accent')}>{t.label}</Link>)}
      </nav>
      {query.isError ? <Failure error={query.error} retry={() => query.refetch()} /> : !data ? <Skeleton /> : (
        <div aria-busy={query.isFetching} className={cn(query.isFetching && 'opacity-60')}>
          <form data-slot="filters" aria-label="Filtros" className="mb-3" onSubmit={(e) => e.preventDefault()}>
            {/* Período sempre à vista; o restante é avançado e não deve empurrar os números para fora da tela. */}
            <Filters list={data.filters.filter((f) => !ADVANCED.includes(f.key) && visible(f, values))} values={values} set={set} />
            <button type="button" data-slot="link" aria-expanded={more} className="min-h-11 text-sm font-semibold text-accent" onClick={() => setMore(!more)}>{more ? 'Menos filtros' : 'Mais filtros'}</button>
            {more && <Filters list={data.filters.filter((f) => ADVANCED.includes(f.key))} values={values} set={set} />}
          </form>
          <div data-slot="grid" className="grid grid-cols-1 gap-3 min-[1100px]:grid-cols-2">{data.blocks.map((b, i) => <Report key={id + i} block={b} />)}</div>
        </div>
      )}
      {others.length > 0 && (
        <Card className="mt-4"><CardTitle>Outros relatórios</CardTitle>
          <ul data-slot="list" className="list-none p-0">{others.map((s) => <li key={s.id}><Link data-slot="row" to={'/' + s.id} className="flex min-h-11 items-center gap-2 border-b border-line text-sm text-ink no-underline"><span className="text-accent"><Icon name={s.icon} /></span><span className="flex-1">{s.label}</span><ChevronRight className="size-4" /></Link></li>)}</ul>
        </Card>
      )}
    </>
  );
}

const Filters = ({ list, values, set }: { list: Field[]; values: Values; set: (key: string, value: unknown) => void }) => (
  <div className="grid grid-cols-1 gap-2 min-[640px]:grid-cols-3">{list.map((f) => <FieldControl key={f.key} field={{ ...f, required: false, help: undefined }} value={values[f.key]} onChange={(v) => set(f.key, v)} />)}</div>
);

function Report({ block }: { block: Block }) {
  if (block.type === 'stats') return (
    <div data-slot="grid" className="col-span-full grid grid-cols-2 gap-3 min-[901px]:grid-cols-4">
      {block.items!.map((i) => {
        const inner = <><span className="block text-xs text-muted">{i.label}</span><b className="block text-xl break-words">{i.value}</b>{i.note && <span className={cn('block text-xs', i.note.startsWith('▲') ? 'text-good' : i.note.startsWith('▼') ? 'text-bad' : 'text-muted')}>{i.note}</span>}</>;
        const card = 'min-w-0 rounded-xl border border-line bg-surface p-3 text-ink no-underline';
        return i.to ? <Link key={i.label} data-slot="card" className={card} to={'/' + i.to}>{inner}</Link> : <div key={i.label} data-slot="card" className={card}>{inner}</div>;
      })}
    </div>
  );
  if (block.type === 'chart') return <Card><CardTitle>{block.title}</CardTitle>{block.kind === 'line' ? <LineChart points={block.points!} money={block.money} title={block.title!} /> : <BarList points={block.points!} money={block.title?.startsWith('Receita')} />}</Card>;
  if (block.type === 'table') return <Table block={block} />;
  if (block.type === 'alerts') return <Card className="col-span-full"><CardTitle>{block.title}</CardTitle><ul data-slot="list" className="list-none p-0 text-sm">{block.items!.map((i) => <li key={i.text} className="py-1">{i.to ? <Link className="flex min-h-11 items-center" to={'/' + i.to}>{i.text}</Link> : i.text}</li>)}</ul></Card>;
  return <Card className="col-span-full">{block.title && <CardTitle>{block.title}</CardTitle>}<p data-slot="text" className="text-sm text-muted">{block.text}</p></Card>;
}

/** Computador: tabela. Celular: uma linha por registro, com os rótulos. Mostra 10 e expande. */
function Table({ block }: { block: Block }) {
  const rows = block.rows!;
  const [all, setAll] = useState(false);
  const body = (list: typeof rows) => (
    <table data-slot="table" className="w-full border-collapse text-sm max-[640px]:block">
      <thead className="max-[640px]:hidden"><tr>{block.columns!.map((c) => <th key={c} scope="col" className="border-b border-line p-2 text-left text-xs font-semibold text-muted">{c}</th>)}</tr></thead>
      <tbody className="max-[640px]:block">{list.map((r, n) => <tr key={n} className="max-[640px]:block max-[640px]:border-b max-[640px]:border-line max-[640px]:py-2">
        {r.cells.map((cell, c) => <td key={c} data-label={block.columns![c]} className={cn('border-b border-line p-2 align-top break-words max-[640px]:flex max-[640px]:justify-between max-[640px]:gap-3 max-[640px]:border-0 max-[640px]:px-0 max-[640px]:py-0.5', c === 0 ? 'font-semibold' : 'max-[640px]:before:shrink-0 max-[640px]:before:text-muted max-[640px]:before:content-[attr(data-label)]')}>
          {c === 0 && r.to ? <Link to={'/' + r.to}>{cell}</Link> : cell}</td>)}
      </tr>)}</tbody>
    </table>
  );
  return (
    <Card className="col-span-full">
      <CardTitle aside={block.export && rows.length > 0 && <Button onClick={() => downloadCsv(block)}><Download className="mr-1 inline size-4" aria-hidden="true" />CSV</Button>}>{block.title}</CardTitle>
      {!rows.length ? <p data-slot="text" className="text-sm text-muted">{block.empty ?? 'Nada para mostrar.'}</p> : body(all ? rows : rows.slice(0, 10))}
      {rows.length > 10 && <button type="button" data-slot="link" aria-expanded={all} className="min-h-11 text-sm font-semibold text-accent" onClick={() => setAll(!all)}>{all ? 'Mostrar menos' : `Mostrar mais ${rows.length - 10}`}</button>}
    </Card>
  );
}
