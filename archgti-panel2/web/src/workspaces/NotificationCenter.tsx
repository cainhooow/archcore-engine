import { useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { Settings2 } from 'lucide-react';
import { api } from '../api';
import { Button, Empty, Failure, Skeleton, useToast } from '../ui/core';
import { Card } from '../ui/kit/card';
import { cn } from '../ui/kit/cn';
import { Devices } from './Devices';
import { NoticeItem } from './NoticeItem';
import { useMarkRead, useNotices, type Notice } from './notifications';

/** Histórico e preferências. No celular ocupa a tela; no computador o sino abre o resumo e leva aqui. */
export function NotificationCenter() {
  const [params, setParams] = useSearchParams();
  const prefs = params.get('aba') === 'preferencias';
  return (
    <div className="mx-auto max-w-3xl">
      <div data-slot="bar" className="mb-2 flex items-center justify-between gap-3">
        <h1>{prefs ? 'Preferências de avisos' : 'Notificações'}</h1>
        {prefs ? <Link to="/notificacoes" className="inline-flex min-h-11 items-center px-2">Voltar aos avisos</Link>
          : <Button aria-label="Preferências de avisos" onClick={() => setParams({ aba: 'preferencias' })}><Settings2 className="inline size-4" aria-hidden="true" /></Button>}
      </div>
      {prefs ? <Preferences /> : <History />}
    </div>
  );
}

function History() {
  const [params, setParams] = useSearchParams();
  const query = useNotices(params.toString());
  const mark = useMarkRead();
  const set = (patch: Record<string, string>) => setParams((p) => { const next = new URLSearchParams(p); next.delete('page'); for (const [k, v] of Object.entries(patch)) v ? next.set(k, v) : next.delete(k); return next; }, { replace: true });
  const data = query.data;
  const open = (n: Notice) => { if (!n.read) mark({ id: n.id }); };
  return (
    <>
      <div data-slot="bar" className="mb-2 flex flex-wrap items-center gap-1 border-b border-line">
        {[['', 'Todas'], ['1', `Não lidas${data ? ` (${data.unread})` : ''}`]].map(([value, label]) => (
          <button key={label} type="button" data-slot="tab" aria-pressed={(params.get('unread') ?? '') === value} onClick={() => set({ unread: value })}
            className={cn('min-h-11 border-b-2 border-transparent px-3 text-sm font-semibold text-muted', (params.get('unread') ?? '') === value && '!border-accent !text-accent')}>{label}</button>
        ))}
        <button type="button" data-slot="link" className="ml-auto min-h-11 px-2 text-sm font-semibold text-accent disabled:opacity-40" disabled={!data?.unread} onClick={() => mark({ all: true })}>Marcar como lidas</button>
      </div>
      <div className="mb-3 grid grid-cols-2 gap-2">
        <select aria-label="Categoria" value={params.get('category') ?? ''} onChange={(e) => set({ category: e.target.value })}><option value="">Categorias</option>{data?.categories.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}</select>
        <select aria-label="Prioridade" value={params.get('priority') ?? ''} onChange={(e) => set({ priority: e.target.value })}><option value="">Prioridade</option><option value="2">Normal e alta</option><option value="3">Só alta</option></select>
      </div>
      {query.isError ? <Failure error={query.error} retry={() => query.refetch()} /> : !data ? <Skeleton /> : !data.items.length ? <Empty>Nenhum aviso por aqui.</Empty> : (
        <ul data-slot="list" className="grid list-none gap-2 p-0">
          {data.items.map((n) => <li key={n.id}><NoticeItem notice={n} onOpen={open} />
            <button type="button" data-slot="link" className="min-h-11 px-3 text-xs text-muted" onClick={() => mark({ id: n.id, read: !n.read })}>{n.read ? 'Marcar como não lida' : 'Marcar como lida'}</button></li>)}
        </ul>
      )}
      {data && data.total > 20 && <div className="flex items-center justify-between gap-2 py-3">
        <Button disabled={data.page < 2} onClick={() => set({ page: String(data.page - 1) })}>Anteriores</Button>
        <span className="text-sm text-muted">Página {data.page}</span>
        <Button disabled={data.page * 20 >= data.total} onClick={() => set({ page: String(data.page + 1) })}>Próximas</Button>
      </div>}
    </>
  );
}

type Values = { in_app: boolean; push: boolean; muted: string[]; min_priority: number; quiet: boolean; quiet_from: string; quiet_to: string; low_stock: number; summary: string };

function Preferences() {
  const client = useQueryClient();
  const toast = useToast();
  const query = useQuery({ queryKey: ['notice-preferences'], queryFn: () => api<{ values: Values; categories: { value: string; label: string }[] }>('/notifications/preferences') });
  const [draft, setDraft] = useState<Values | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (query.data) setDraft(query.data.values); }, [query.data]);
  if (query.isError) return <Failure error={query.error} retry={() => query.refetch()} />;
  if (!draft || !query.data) return <Skeleton />;
  const set = <K extends keyof Values>(key: K, value: Values[K]) => setDraft((d) => d && { ...d, [key]: value });
  const check = (label: string, checked: boolean, change: (v: boolean) => void) => <label key={label} className="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" checked={checked} onChange={(e) => change(e.target.checked)} />{label}</label>;
  const save = async () => {
    setBusy(true);
    try { await api('/notifications/preferences', 'POST', draft); client.invalidateQueries({ queryKey: ['notice-preferences'] }); toast('Preferências salvas.'); } catch (e) { toast((e as Error).message, true); }
    setBusy(false);
  };
  return (
    <div className="grid gap-3">
      <Card>{check('Receber avisos no painel', draft.in_app, (v) => set('in_app', v))}{check('Receber avisos no celular ou computador', draft.push, (v) => set('push', v))}</Card>
      <Card><h2>Assuntos</h2>{query.data.categories.map((c) => check(c.label, !draft.muted.includes(c.value), (v) => set('muted', v ? draft.muted.filter((m) => m !== c.value) : [...draft.muted, c.value])))}</Card>
      <Card className="grid gap-3">
        <label className="text-sm">Prioridade mínima<select value={draft.min_priority} onChange={(e) => set('min_priority', Number(e.target.value))}><option value={1}>Todas</option><option value={2}>Normal e alta</option><option value={3}>Só alta</option></select></label>
        <label className="text-sm">Avisar estoque baixo com até (unidades)<input type="number" inputMode="numeric" min={0} max={20} value={draft.low_stock} onChange={(e) => set('low_stock', Number(e.target.value))} /></label>
        <label className="text-sm">Resumo de vendas<select value={draft.summary} onChange={(e) => set('summary', e.target.value)}><option value="diario">Diário</option><option value="semanal">Semanal (segunda)</option><option value="nunca">Não receber</option></select></label>
      </Card>
      <Card className="grid gap-2">
        {check('Silenciar avisos no aparelho em um horário', draft.quiet, (v) => set('quiet', v))}
        {draft.quiet && <div className="grid grid-cols-2 gap-2"><label className="text-sm">Das<input type="time" value={draft.quiet_from} onChange={(e) => set('quiet_from', e.target.value)} /></label><label className="text-sm">Até<input type="time" value={draft.quiet_to} onChange={(e) => set('quiet_to', e.target.value)} /></label></div>}
      </Card>
      <Button variant="primary" busy={busy} onClick={save}>Salvar</Button>
      <Devices />
    </div>
  );
}
