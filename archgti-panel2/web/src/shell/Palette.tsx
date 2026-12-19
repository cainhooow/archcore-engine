import { useEffect, useState } from 'react';
import { useQueries } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { Command } from '../ui/kit/command';
import { Dialog } from '@base-ui/react/dialog';
import { Search, X } from 'lucide-react';
import { api } from '../api';
import { Icon } from '../ui/core';
import { IconButton } from '../ui/kit/icon-button';
import type { Listing, Screen } from '../types';
import { baseId, favoritePath, favoriteTitle, normalize, novo, score, screenPath, workspaceOf } from './nav';
import { usePreferences } from './preferences';

// Registros são pesquisados no servidor, só nas listas que a conta já pode abrir; nada é pré-carregado.
const ENTITIES = ['pedidos', 'produtos', 'clientes', 'cupons', 'campanhas-loja', 'campanhas'];
const item = 'flex min-h-12 cursor-pointer items-center gap-3 rounded-lg px-3 py-1.5 text-sm text-ink data-[selected=true]:bg-tint';
const heading = '[&_[data-slot=group-heading]]:px-3 [&_[data-slot=group-heading]]:py-2 [&_[data-slot=group-heading]]:text-xs [&_[data-slot=group-heading]]:font-semibold [&_[data-slot=group-heading]]:text-muted [&_[data-slot=group-heading]]:uppercase';

export function Palette({ screens, open, onClose }: { screens: Screen[]; open: boolean; onClose: () => void }) {
  const navigate = useNavigate();
  const { favorites, recent } = usePreferences();
  const [text, setText] = useState('');
  const [term, setTerm] = useState('');
  useEffect(() => { const t = setTimeout(() => setTerm(text.trim()), 300); return () => clearTimeout(t); }, [text]);
  useEffect(() => { if (!open) { setText(''); setTerm(''); } }, [open]);
  const searchable = ENTITIES.map((id) => screens.find((s) => s.id === id)).filter((s): s is Screen => !!s);
  const records = useQueries({ queries: searchable.map((s) => ({
    queryKey: ['search', s.id, term], enabled: open && term.length >= 2, staleTime: 30_000,
    queryFn: () => api<Listing>(`/r/${s.id}?per_page=4&search=${encodeURIComponent(term)}`),
  })) });
  const go = (to: string) => { onClose(); navigate(to); };
  const byId = (id: string) => screens.find((s) => s.id === id);
  const query = text.trim();
  const matches = query ? screens.map((s) => [score(s, query), s] as const).filter(([n]) => n > 0).sort((a, b) => b[0] - a[0]).slice(0, 8).map(([, s]) => s) : [];
  type Row = { id: string; screen: Screen; to: string; title: string };
  const asRow = (id: string): Row | undefined => { const screen = byId(baseId(id)); return screen && { id, screen, to: favoritePath(id), title: favoriteTitle(id, screen) }; };
  const quick: [string, Row[]][] = [['Favoritos', favorites.map((f) => asRow(f.id)).filter((r): r is Row => !!r)], ['Acessados recentemente', recent.map(asRow).filter((r): r is Row => !!r)]];
  // Ações de criar ("Novo produto") aparecem quando o texto bate com o rótulo; só para telas em que a conta pode criar.
  const actions: Row[] = query ? screens.filter((x) => x.create).map((x) => asRow(x.id + '/novo')!).filter((r) => normalize(r.title).includes(normalize(query))).slice(0, 5) : [];
  const row = (r: Row, prefix: string) => (
    <Command.Item key={prefix + r.id} value={prefix + r.id} data-slot="command-item" className={item} onSelect={() => go(r.to)}>
      <Icon name={r.screen.icon} /><span className="min-w-0"><span className="block truncate font-medium">{r.title}</span><small className="block truncate text-muted">{workspaceOf(r.screen).label} / {r.screen.module}</small></span>
    </Command.Item>
  );
  // Ajuda contextual: a primeira frase da ajuda da tela explica "para que serve" já na busca, sem abrir a tela.
  const firstSentence = (h: string) => { const t = h.replace(/\s+/g, ' ').trim(); const i = t.search(/[.!?](\s|$)/); const f = i > 0 ? t.slice(0, i + 1) : t; return f.length > 110 ? f.slice(0, 107) + '…' : f; };
  const resource = (s: Screen, prefix: string) => (
    <Command.Item key={prefix + s.id} value={prefix + s.id} data-slot="command-item" className={item} onSelect={() => go(screenPath(s.id))}>
      <Icon name={s.icon} /><span className="min-w-0"><span className="block truncate font-medium">{s.label}</span><small className="block truncate text-muted">{workspaceOf(s).label} / {s.module}</small>{s.help && <small data-slot="help" className="block text-muted">{firstSentence(s.help)}</small>}</span>
    </Command.Item>
  );
  const loading = query.length >= 2 && (query !== term || records.some((r) => r.isFetching));
  const failed = records.some((r) => r.isError);
  return (
    <Dialog.Root open={open} onOpenChange={(v) => { if (!v) onClose(); }}>
      <Dialog.Portal>
        <Dialog.Backdrop data-slot="overlay" className="fixed inset-0 z-40 bg-black/50" />
        <Dialog.Popup data-slot="palette"
          className="fixed top-[10vh] left-1/2 z-50 flex max-h-[76vh] w-[min(640px,calc(100vw-24px))] -translate-x-1/2 flex-col overflow-hidden rounded-xl border border-line bg-surface shadow-2xl max-[640px]:inset-0 max-[640px]:h-dvh max-[640px]:max-h-none max-[640px]:w-screen max-[640px]:translate-x-0 max-[640px]:rounded-none max-[640px]:border-0">
          <Dialog.Title className="sr-only">Pesquisar no painel</Dialog.Title>
          <Command label="Pesquisar no painel" className="flex min-h-0 flex-1 flex-col">
            <div data-slot="bar" className="flex items-center gap-2 border-b border-line px-3 pt-[max(8px,env(safe-area-inset-top))] pb-2">
              <Search className="size-5 shrink-0 text-muted" />
              <Command.Input value={text} onValueChange={setText} placeholder="Recursos, pedidos, produtos, clientes…" data-slot="input" className="h-11 min-w-0 flex-1 bg-transparent text-base text-ink outline-none" />
              <IconButton aria-label="Fechar busca" onClick={onClose}><X className="size-5" /></IconButton>
            </div>
            <Command.List className="min-h-0 flex-1 overflow-y-auto p-2">
              {!query && quick.map(([title, list]) => list.length > 0 && <Command.Group key={title} heading={title} className={heading}>{list.map((r) => row(r, title + ':'))}</Command.Group>)}
              {!query && quick.every(([, l]) => !l.length) && <p data-slot="text" className="p-4 text-sm text-muted">Digite o que procura. Ex.: frete, cupom, número do pedido ou SKU.</p>}
              {actions.length > 0 && <Command.Group heading="Ações" className={heading}>{actions.map((r) => row(r, 'a:'))}</Command.Group>}
              {matches.length > 0 && <Command.Group heading="Recursos" className={heading}>{matches.map((s) => resource(s, 'r:'))}</Command.Group>}
              {query.length >= 2 && query === term && searchable.map((s, n) => (records[n].data?.items.length ?? 0) > 0 && (
                <Command.Group key={s.id} heading={s.label} className={heading}>
                  {records[n].data!.items.map((row) => { const [first, second] = records[n].data!.columns.filter((c) => c.type !== 'image'); return (
                    <Command.Item key={row.id} value={s.id + ':' + row.id} data-slot="command-item" className={item} onSelect={() => go(`/${s.id}/${row.id}`)}>
                      <Icon name={s.icon} /><span className="min-w-0"><span className="block truncate font-medium">{row[first.key]}</span>{second && <small className="block truncate text-muted">{row[second.key]}</small>}</span>
                    </Command.Item>); })}
                  {(records[n].data!.total > 4) && <Command.Item value={s.id + ':todos'} data-slot="command-item" className={item} onSelect={() => go(`/${s.id}?search=${encodeURIComponent(term)}`)}>Ver os {records[n].data!.total} resultados em {s.label}</Command.Item>}
                </Command.Group>))}
              {loading && <p data-slot="text" role="status" className="p-3 text-sm text-muted">Procurando registros…</p>}
              {failed && !loading && <p data-slot="text" role="status" className="p-3 text-sm text-bad">Parte da busca está indisponível agora.</p>}
              {query && !loading && !matches.length && !actions.length && !records.some((r) => r.data?.items.length) && <p data-slot="text" className="p-4 text-sm text-muted">Nada encontrado para “{query}”.</p>}
            </Command.List>
          </Command>
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
