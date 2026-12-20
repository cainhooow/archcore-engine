import { lazy, Suspense, useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { ArrowDown, ArrowUp, ChevronRight, Settings2 } from 'lucide-react';
import { api, boot } from '../api';
import type { Block, Screen } from '../types';
import { Button, Dialog, Failure, Icon, Skeleton, Status } from '../ui/core';
import { Card, CardTitle } from '../ui/kit/card';
import { LineChart } from '../ui/kit/chart';
import { cn } from '../ui/kit/cn';
import { IconButton } from '../ui/kit/icon-button';
import { Favorites } from '../shell/Favorites';
import { NoticeItem } from './NoticeItem';
import { AgendaCard } from './AgendaCard';
import { useMarkRead, useNotices } from './notifications';
import { usePreferences } from '../shell/preferences';

// Carregado só quando há widgets de extensões, pelo mesmo arquivo das telas: não cria um download a mais nas demais rotas.
const Blocks = lazy(() => import('../screens/screens').then((m) => ({ default: m.Blocks })));

export const WIDGETS = { agenda: 'Minha agenda', kpis: 'Desempenho comercial', grafico: 'Gráfico de vendas', atencao: 'Central de atenção', avisos: 'Acontecimentos recentes', favoritos: 'Favoritos', pedidos: 'Pedidos recentes', vendidos: 'Mais vendidos', google: 'Google Shopping' } as const;
type Size = 'small' | 'medium' | 'large';
type Widget = { id: keyof typeof WIDGETS; on: boolean; size?: Size };
const SIZES: [Size, string, string][] = [['small', 'Pequeno (1/3)', ''], ['medium', 'Médio (2/3)', 'min-[901px]:col-span-2'], ['large', 'Largura total', 'col-span-full']];
const DEFAULT = (Object.keys(WIDGETS) as Widget['id'][]).map((id) => ({ id, on: true }));
/** A ordem salva manda; bloco novo (que a conta ainda não conhece) entra no fim, visível. */
export const layout = (saved?: { id: string; on: boolean; size?: string }[]): Widget[] => {
  const known = (saved ?? []).filter((w): w is Widget => w.id in WIDGETS && (!w.size || SIZES.some(([k]) => k === w.size)));
  return [...known, ...DEFAULT.filter((d) => !known.some((k) => k.id === d.id))];
};
export const greeting = (hour: number) => (hour < 5 ? 'Boa noite' : hour < 12 ? 'Bom dia' : hour < 18 ? 'Boa tarde' : 'Boa noite');
const SPAN: Record<Widget['id'], string> = { agenda: 'col-span-full', kpis: 'col-span-full', grafico: 'min-[901px]:col-span-2', atencao: '', avisos: 'col-span-full', favoritos: 'col-span-full', pedidos: 'col-span-full', vendidos: '', google: '' };
const MOBILE_ORDER: Record<Widget['id'], string> = { agenda: 'max-[900px]:order-2', kpis: 'max-[900px]:order-1', atencao: 'max-[900px]:order-2', favoritos: 'max-[900px]:order-3', grafico: 'max-[900px]:order-4', avisos: 'max-[900px]:order-5', pedidos: 'max-[900px]:order-6', vendidos: 'max-[900px]:order-7', google: 'max-[900px]:order-8' };
const PERIODS = [['hoje', 'Hoje · comparar com ontem'], ['7d', '7 dias · comparar'], ['30d', '30 dias · comparar']];

export function Dashboard({ screens }: { screens: Screen[] }) {
  const [params, setParams] = useSearchParams();
  const period = params.get('periodo') ?? 'hoje';
  const { preferences, save } = usePreferences();
  const [custom, setCustomState] = useState(() => params.has('personalizar')); // o menu da conta abre direto em "Personalizar"
  const setCustom = (open: boolean) => { setCustomState(open); if (!open && params.has('personalizar')) set({ personalizar: '' }); };
  const query = useQuery({ queryKey: ['view', 'painel', period], placeholderData: keepPreviousData, staleTime: 60_000, queryFn: () => api<{ blocks: Block[] }>('/view/painel?periodo=' + period) });
  const block = (id: string) => query.data?.blocks.find((b) => b.id === id);
  const kpis = block('kpis'), chart = block('grafico'), attention = block('atencao'), orders = block('pedidos'), top = block('vendidos'), google = block('google');
  const ship = attention?.items?.find((i) => i.key === 'enviar');
  const hasAgenda = screens.some((s) => s.id === 'agenda' || s.id === 'minhas-entregas');
  const widgets = layout(preferences.widgets).filter((w) => w.on && (w.id !== 'agenda' || hasAgenda));
  const set = (patch: Record<string, string>) => setParams((p) => { const next = new URLSearchParams(p); for (const [k, v] of Object.entries(patch)) v ? next.set(k, v) : next.delete(k); return next; }, { replace: true });

  const render: Record<Widget['id'], () => React.ReactNode> = {
    kpis: () => kpis && (
      <section data-slot="section"  aria-label={WIDGETS.kpis}>
        <div data-slot="bar" className="mb-2 flex flex-wrap items-center justify-between gap-2">
          <h2 data-slot="title" className="text-base font-bold">{WIDGETS.kpis}</h2>
          <select aria-label="Período" className="!w-auto text-sm" value={period} onChange={(e) => set({ periodo: e.target.value === 'hoje' ? '' : e.target.value })}>{PERIODS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
        </div>
        <div data-slot="grid" className="grid grid-cols-2 gap-3 min-[901px]:grid-cols-4">
          {[...kpis.items!, ...(ship ? [{ label: 'Aguardando envio', value: String(ship.value), to: ship.to, delta: '' }] : [])].map((k) => (
            <Link key={k.label} data-slot="card" to={'/' + k.to} className="min-w-0 rounded-xl border border-line bg-surface p-3 text-ink no-underline hover:border-accent">
              <span className="block text-xs text-muted">{k.label}</span>
              <b className="block text-xl break-words min-[901px]:text-2xl">{k.value}</b>
              <span className={cn('block min-h-4 text-xs', k.delta?.startsWith('−') ? 'text-bad' : 'text-good')}>{k.delta}</span>
            </Link>
          ))}
        </div>
        <p data-slot="text" className="mt-2 text-xs text-muted">{kpis.note}</p>
      </section>
    ),
    grafico: () => chart && <Card><CardTitle aside={chart.note}>{chart.title}</CardTitle><LineChart points={chart.points!} money={chart.money} title={chart.title!} /></Card>,
    atencao: () => attention && (
      <Card><CardTitle>{attention.title}</CardTitle>
        {!attention.items!.some((i) => Number(i.value) > 0) ? <p data-slot="text" className="text-sm text-muted">Nada pendente agora.</p>
          : <ul data-slot="list" className="list-none p-0">{attention.items!.filter((i) => Number(i.value) > 0).map((i) => {
            const body = <><span className="text-accent"><Icon name={i.icon!} /></span><span className="min-w-0 flex-1">{i.text}</span><b>{i.value}</b>{i.to && <ChevronRight className="size-4 shrink-0" />}</>;
            const row = 'flex min-h-11 items-center gap-2 border-b border-line text-sm text-ink no-underline';
            return <li key={i.key}>{i.to ? <Link data-slot="row" className={row} to={'/' + i.to}>{body}</Link> : <span data-slot="row" className={row}>{body}</span>}</li>;
          })}</ul>}
      </Card>
    ),
    agenda: () => (hasAgenda ? <AgendaCard /> : null),
    avisos: () => <Recent />,
    favoritos: () => <div className="[&>section]:mt-0"><Favorites screens={screens} manage={params.has('favoritos')} onManage={(open) => set({ favoritos: open ? '1' : '' })} /></div>,
    vendidos: () => top && (
      <Card><CardTitle aside={<Link to="/vendas-produtos" className="inline-flex min-h-11 items-center px-2">Ver análise</Link>}>{top.title}</CardTitle>
        {!top.rows!.length ? <p data-slot="text" className="text-sm text-muted">{top.empty}</p>
          : <ol data-slot="list" className="list-none p-0">{top.rows!.map((r, i) => {
            const body = <><b className="w-5 text-muted">{i + 1}</b><span className="min-w-0 flex-1 truncate">{r.cells[0]}</span><span className="text-muted">{r.cells[1]} un.</span><b>{r.cells[2]}</b></>;
            const row = 'flex min-h-11 items-center gap-2 border-b border-line text-sm text-ink no-underline';
            return <li key={i}>{r.to ? <Link data-slot="row" className={row} to={'/' + r.to}>{body}</Link> : <span data-slot="row" className={row}>{body}</span>}</li>;
          })}</ol>}
      </Card>
    ),
    google: () => google && (
      <Card><CardTitle>{google.title}</CardTitle>
        <ul data-slot="list" className="list-none p-0">{google.items!.map((i) => (
          <li key={i.key}><Link data-slot="row" className="flex min-h-11 items-center gap-2 border-b border-line text-sm text-ink no-underline" to={'/' + i.to}><span className="min-w-0 flex-1">{i.text}</span>{Number(i.value) > 0 || i.key !== 'g-go' ? <b>{i.value}</b> : null}<ChevronRight className="size-4 shrink-0" /></Link></li>
        ))}</ul>
        <p data-slot="text" className="mt-2 text-xs text-muted">{google.note}</p>
      </Card>
    ),
    pedidos: () => orders && (
      <Card><CardTitle aside={<Link to="/pedidos" className="inline-flex min-h-11 items-center px-2">Ver todos</Link>}>{orders.title}</CardTitle>
        {!orders.rows!.length ? <p data-slot="text" className="text-sm text-muted">{orders.empty}</p>
          : <ul data-slot="list" className="list-none p-0">{orders.rows!.map((r) => (
            <li key={r.to}><Link data-slot="row" to={'/' + r.to} className="grid min-h-14 grid-cols-[1fr_auto] items-center gap-x-3 border-b border-line py-2 text-sm text-ink no-underline min-[901px]:grid-cols-[110px_1fr_130px_150px]">
              <b>#{r.cells[0].replace(/^#/, '')}</b><span className="justify-self-end min-[901px]:order-3">{r.cells[2]}</span><span className="min-w-0 truncate text-muted">{r.cells[1]}</span><span className="justify-self-end min-[901px]:order-4"><Status>{r.cells[3]}</Status></span>
            </Link></li>
          ))}</ul>}
      </Card>
    ),
  };

  return (
    <>
      <div data-slot="bar" className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h1>{greeting(new Date().getHours())}, {boot.user.name.split(' ')[0]}!</h1>
          <p data-slot="text" className="text-sm text-muted max-[900px]:hidden">Veja o que aconteceu na sua loja e o que precisa de atenção.</p>
          <p data-slot="text" className="text-sm text-muted min-[901px]:hidden">Seu resumo de hoje.</p>
        </div>
        <Button aria-label="Personalizar painel" onClick={() => setCustom(true)}><Settings2 className="inline size-4 min-[901px]:mr-1" aria-hidden="true" /><span className="max-[900px]:hidden">Personalizar painel</span></Button>
      </div>
      {query.isError ? <Failure error={query.error} retry={() => query.refetch()} /> : !query.data ? <Skeleton /> : (
        <div data-slot="grid" aria-busy={query.isFetching} className="grid grid-cols-1 items-start gap-4 min-[901px]:grid-cols-3">{widgets.map((w) => <div key={w.id} className={cn('min-w-0', w.size ? SIZES.find(([k]) => k === w.size)![2] : SPAN[w.id], !preferences.widgets?.length && MOBILE_ORDER[w.id])}>{render[w.id]()}</div>)}</div>
      )}
      {!!query.data?.blocks.some((b) => b.ext) && <div className="mt-4"><Suspense fallback={<Skeleton />}><Blocks blocks={query.data.blocks.filter((b) => b.ext)} /></Suspense></div>}
      {custom && <Customize list={layout(preferences.widgets)} onClose={() => setCustom(false)} onSave={(widgets) => { save({ widgets }); setCustom(false); }} />}
    </>
  );
}

function Recent() {
  const query = useNotices('per_page=4');
  const mark = useMarkRead();
  return (
    <Card><CardTitle aside={<Link to="/notificacoes" className="inline-flex min-h-11 items-center px-2">Ver todas</Link>}>{WIDGETS.avisos}</CardTitle>
      {query.isError ? <Failure error={query.error} retry={() => query.refetch()} /> : !query.data ? <Skeleton /> : !query.data.items.length ? <p data-slot="text" className="text-sm text-muted">Nenhum aviso por aqui.</p>
        : <div className="grid gap-2">{query.data.items.map((n) => <NoticeItem key={n.id} notice={n} onOpen={() => { if (!n.read) mark({ id: n.id }); }} />)}</div>}
    </Card>
  );
}

/** Ordem por botões: não depende de arrastar. */
function Customize({ list, onClose, onSave }: { list: Widget[]; onClose: () => void; onSave: (next: Widget[]) => void }) {
  const [draft, setDraft] = useState(list);
  const move = (from: number, to: number) => setDraft((d) => { const next = [...d]; next.splice(to, 0, ...next.splice(from, 1)); return next; });
  return (
    <Dialog title="Personalizar painel" onClose={onClose} footer={<><Button onClick={() => setDraft(DEFAULT)}>Restaurar padrão</Button><Button variant="primary" onClick={() => onSave(draft)}>Salvar</Button></>}>
      {draft.map((w, n) => (
        <div key={w.id} data-slot="row" className="flex items-center gap-1 border-b border-line py-1">
          <label className="flex min-h-11 flex-1 items-center gap-2 text-sm"><input type="checkbox" checked={w.on} onChange={(e) => setDraft((d) => d.map((x) => (x.id === w.id ? { ...x, on: e.target.checked } : x)))} />{WIDGETS[w.id]}</label>
          <select aria-label={`Tamanho de ${WIDGETS[w.id]}`} className="!w-auto text-sm" value={w.size ?? ''} onChange={(e) => setDraft((d) => d.map((x) => (x.id === w.id ? { ...x, size: (e.target.value || undefined) as Size | undefined } : x)))}>
            <option value="">Padrão</option>{SIZES.map(([k, l]) => <option key={k} value={k}>{l}</option>)}
          </select>
          <IconButton aria-label={`Subir ${WIDGETS[w.id]}`} disabled={!n} className="disabled:opacity-30" onClick={() => move(n, n - 1)}><ArrowUp className="size-4" /></IconButton>
          <IconButton aria-label={`Descer ${WIDGETS[w.id]}`} disabled={n === draft.length - 1} className="disabled:opacity-30" onClick={() => move(n, n + 1)}><ArrowDown className="size-4" /></IconButton>
        </div>
      ))}
      <p data-slot="text" className="mt-2 text-xs text-muted">Preferências salvas na sua conta.</p>
    </Dialog>
  );
}
