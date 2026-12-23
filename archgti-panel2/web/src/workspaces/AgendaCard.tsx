import { useMemo, useState } from 'react';
import { useQuery, keepPreviousData } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { ArrowLeft, ChevronLeft, ChevronRight } from 'lucide-react';
import { api } from '../api';
import { Dialog, Failure, Skeleton } from '../ui/core';
import { Card, CardTitle } from '../ui/kit/card';
import { cn } from '../ui/kit/cn';

export type AgendaItem = { day: string; time: string; type: string; kind: 'pickup' | 'own'; order: string; who: string; status: string; done?: boolean; place?: string; screen: string; id: string };
type Month = { month: string; today: string; items: AgendaItem[]; queue: number; queue_screen: string };
const WEEK = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S'];
const WEEK_FULL = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];

/** Células do mês (domingo primeiro). `null` = dia fora do mês. Funções puras para teste. */
export function monthCells(month: string): (string | null)[] {
  const [y, m] = month.split('-').map(Number);
  const first = new Date(Date.UTC(y, m - 1, 1)).getUTCDay(), days = new Date(Date.UTC(y, m, 0)).getUTCDate();
  return [...Array(first).fill(null), ...Array.from({ length: days }, (_, i) => `${month}-${String(i + 1).padStart(2, '0')}`)];
}
export const shiftMonth = (month: string, by: number) => { const [y, m] = month.split('-').map(Number); const d = new Date(Date.UTC(y, m - 1 + by, 1)); return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`; };
export const monthLabel = (month: string) => { const t = new Date(month + '-01T12:00:00Z').toLocaleDateString('pt-BR', { month: 'long', year: 'numeric', timeZone: 'UTC' }); return t.charAt(0).toUpperCase() + t.slice(1); };
export const dayLabel = (day: string) => { const d = new Date(day + 'T12:00:00Z'); return `${WEEK_FULL[d.getUTCDay()]}, ${String(d.getUTCDate()).padStart(2, '0')}/${String(d.getUTCMonth() + 1).padStart(2, '0')}`; };
export const shiftDay = (day: string, by: number) => { const d = new Date(day + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + by); return d.toISOString().slice(0, 10); };
export const cap = (t: string) => t.charAt(0).toUpperCase() + t.slice(1);
export const groupByDay = (items: AgendaItem[]) => items.reduce<Record<string, AgendaItem[]>>((acc, i) => ((acc[i.day] ??= []).push(i), acc), {});

export function AgendaCard() {
  const [month, setMonth] = useState<string | null>(null);
  const [picked, setPicked] = useState<string | null>(null);
  const [event, setEvent] = useState<AgendaItem | null>(null);
  const query = useQuery({ queryKey: ['agenda-month', month], placeholderData: keepPreviousData, staleTime: 30_000, queryFn: () => api<Month>('/agenda/month' + (month ? '?month=' + month : '')) });
  const data = query.data, shown = month ?? data?.month ?? '';
  const byDay = useMemo(() => groupByDay(data?.items ?? []), [data]);
  const day = picked;
  return (
    <Card aria-label="Minha agenda">
      <CardTitle aside={data?.queue ? <Link to={'/' + data.queue_screen + (data.queue_screen === 'agenda' ? '?range=queue' : '')} className="inline-flex min-h-11 items-center px-2">{data.queue} sem data</Link> : undefined}>Minha agenda</CardTitle>
      {query.isError ? <Failure error={query.error} retry={() => query.refetch()} /> : !data ? <Skeleton /> : (
        <div>
          <div>
            <div className="mb-2 flex items-center justify-between">
              <button type="button" aria-label="Mês anterior" className="inline-flex size-11 items-center justify-center rounded-lg border border-line bg-surface text-ink shadow-none hover:bg-line" onClick={() => { setMonth(shiftMonth(shown, -1)); setPicked(null); }}><ChevronLeft className="size-4" /></button>
              <b className="text-sm" aria-live="polite">{monthLabel(shown)}</b>
              <button type="button" aria-label="Próximo mês" className="inline-flex size-11 items-center justify-center rounded-lg border border-line bg-surface text-ink shadow-none hover:bg-line" onClick={() => { setMonth(shiftMonth(shown, 1)); setPicked(null); }}><ChevronRight className="size-4" /></button>
            </div>
            <div className="overflow-x-auto" role="region" aria-label="Calendário do mês, role para ver todos os dias" tabIndex={0}><div role="grid" aria-label={monthLabel(shown)} className="grid min-w-[300px] grid-cols-7 gap-1 text-center text-sm">
              {WEEK.map((w, i) => <span key={i} role="columnheader" aria-hidden="true" className="text-xs text-muted">{w}</span>)}
              {monthCells(shown).map((d, i) => {
                if (!d) return <span key={'x' + i} />;
                const list = byDay[d] ?? [], n = list.length, open = list.filter((e) => !e.done), sel = d === day;
                return (
                  <button key={d} type="button" role="gridcell" aria-selected={sel} aria-label={`${dayLabel(d)}${n ? `, ${n} compromisso${n > 1 ? 's' : ''}${n - open.length ? `, ${n - open.length} concluído${n - open.length > 1 ? 's' : ''}` : ''}` : ', sem compromissos'}`} onClick={() => { setEvent(null); setPicked(d); }}
                    className={cn('relative flex min-h-11 flex-col items-center justify-center rounded-lg border text-ink shadow-none', sel ? 'border-accent bg-accent/10 font-bold' : 'border-line bg-surface hover:bg-line', d === data.today && 'ring-1 ring-accent')}>
                    {Number(d.slice(8))}
                    {n > 0 && <span className="mt-0.5 flex items-center gap-0.5" aria-hidden="true">{open.some((e) => e.kind === 'pickup') && <i className="size-1.5 rounded-full bg-accent" />}{open.some((e) => e.kind === 'own') && <i className="size-1.5 rounded-full bg-good" />}{!open.length && <small className="text-[10px] leading-none text-good">✓</small>}<small className="text-[10px] leading-none text-muted">{n}</small></span>}
                  </button>
                );
              })}
            </div></div>
            <p className="mt-2 flex gap-3 text-xs text-muted"><span><i className="mr-1 inline-block size-2 rounded-full bg-accent" />Retirada</span><span><i className="mr-1 inline-block size-2 rounded-full bg-good" />Entrega da loja</span><span className="text-good">✓ Concluída</span></p>
          </div>
          {day && (
            <Dialog title={event ? `${event.type} · ${event.order}` : cap(dayLabel(day))} onClose={() => { setPicked(null); setEvent(null); }}>
              {event ? (
                <div className="grid gap-3 text-sm">
                  <button type="button" className="inline-flex min-h-11 items-center gap-1 self-start border-0 bg-transparent p-0 text-accent shadow-none" onClick={() => setEvent(null)}><ArrowLeft className="size-4" aria-hidden="true" />Voltar para {cap(dayLabel(day))}</button>
                  <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                    <dt className="text-muted">Dia</dt><dd>{cap(dayLabel(event.day))}</dd>
                    <dt className="text-muted">Horário</dt><dd>{event.time || 'Sem horário definido'}</dd>
                    <dt className="text-muted">Tipo</dt><dd>{event.type}</dd>
                    <dt className="text-muted">Pedido</dt><dd>{event.order}</dd>
                    {event.who !== '—' && <><dt className="text-muted">Responsável</dt><dd>{event.who}</dd></>}
                    {event.place && <><dt className="text-muted">Local</dt><dd>{event.place}</dd></>}
                    <dt className="text-muted">Situação</dt><dd className={cn('font-medium', event.done && 'text-good')}>{event.status}</dd>
                  </dl>
                  <Link to={`/${event.screen}/${event.id}`} className="inline-flex min-h-11 items-center justify-center rounded-lg bg-accent px-4 font-medium text-white no-underline" onClick={() => { setPicked(null); setEvent(null); }}>Abrir e gerenciar</Link>
                </div>
              ) : (
                <>
                  <div className="mb-2 flex items-center justify-between">
                    <button type="button" aria-label="Dia anterior" className="inline-flex size-11 items-center justify-center rounded-lg border border-line bg-surface text-ink shadow-none hover:bg-line" onClick={() => { const d = shiftDay(day, -1); if (d.slice(0, 7) !== shown) setMonth(d.slice(0, 7)); setPicked(d); }}><ChevronLeft className="size-4" /></button>
                    <span className="text-xs text-muted">{(byDay[day] ?? []).length} compromisso(s)</span>
                    <button type="button" aria-label="Próximo dia" className="inline-flex size-11 items-center justify-center rounded-lg border border-line bg-surface text-ink shadow-none hover:bg-line" onClick={() => { const d = shiftDay(day, 1); if (d.slice(0, 7) !== shown) setMonth(d.slice(0, 7)); setPicked(d); }}><ChevronRight className="size-4" /></button>
                  </div>
                  {!(byDay[day] ?? []).length ? <p className="text-sm text-muted">Nada marcado para este dia.</p>
                    : <ul className="list-none p-0">{byDay[day].map((e) => (
                      <li key={e.screen + e.id}><button type="button" onClick={() => setEvent(e)} className="grid min-h-14 w-full grid-cols-[auto_1fr_auto] items-center gap-x-3 rounded-none border-0 border-b border-line bg-transparent py-2 text-left text-sm text-ink shadow-none hover:bg-line/40">
                        <b className={cn('w-12 tabular-nums', e.done && 'text-muted')}>{e.time || '—'}</b><span className="min-w-0"><span className={cn('block truncate font-medium', e.done && 'text-muted line-through')}>{e.type} · {e.order}</span><span className={cn('block truncate text-xs', e.done ? 'font-medium text-good' : 'text-muted')}>{e.who !== '—' ? e.who + ' · ' : ''}{e.status}</span></span><ChevronRight className="size-4" />
                      </button></li>))}</ul>}
                </>
              )}
            </Dialog>
          )}
        </div>
      )}
    </Card>
  );
}
