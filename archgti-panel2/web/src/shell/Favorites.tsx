import { useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowDown, ArrowUp, Star, Trash2 } from 'lucide-react';
import { Button, Dialog, Icon } from '../ui/core';
import { cn } from '../ui/kit/cn';
import { IconButton } from '../ui/kit/icon-button';
import type { Favorite, Screen } from '../types';
import { screenPath } from './nav';
import { usePreferences } from './preferences';

export function FavoriteButton({ screen }: { screen: Screen }) {
  const { favorites, toggle } = usePreferences();
  const on = favorites.some((f) => f.id === screen.id);
  return <IconButton aria-pressed={on} aria-label={on ? `Remover ${screen.label} dos favoritos` : `Favoritar ${screen.label}`} onClick={() => toggle(screen.id)}>
    <Star className={cn('size-5', on && 'fill-current text-accent')} />
  </IconButton>;
}

export function Favorites({ screens, manage, onManage }: { screens: Screen[]; manage: boolean; onManage: (open: boolean) => void }) {
  const { favorites, save } = usePreferences();
  const list = favorites.map((f) => ({ ...f, screen: screens.find((s) => s.id === f.id)! })).filter((f) => f.screen);
  return (
    <section data-slot="section" className="mt-6" aria-labelledby="favoritos-titulo">
      <div data-slot="bar" className="flex items-center justify-between gap-3">
        <h2 id="favoritos-titulo" data-slot="title" className="text-base font-bold">Seus favoritos</h2>
        {list.length > 0 && <button type="button" data-slot="link" className="min-h-11 px-2 text-sm font-semibold text-accent" onClick={() => onManage(true)}>Gerenciar</button>}
      </div>
      {!list.length ? <p data-slot="text" className="text-sm text-muted">Toque na estrela no topo de qualquer tela para guardar um atalho aqui.</p>
        : <div data-slot="grid" className="grid grid-cols-[repeat(auto-fill,minmax(140px,1fr))] gap-3">
          {list.map((f) => <Link key={f.id} data-slot="card" to={screenPath(f.id)} className="flex min-h-22 flex-col justify-between gap-3 rounded-xl border border-line bg-surface p-3 text-sm font-medium break-words text-ink no-underline hover:border-accent">
            <span className="text-accent"><Icon name={f.screen.icon} /></span>{f.label ?? f.screen.label}
          </Link>)}
        </div>}
      {manage && <Manage list={list} onClose={() => onManage(false)} onSave={(next) => { save({ favorites: next }); onManage(false); }} />}
    </section>
  );
}

/** Ordem por botões (não depende de arrastar) e nome opcional. */
function Manage({ list, onClose, onSave }: { list: (Favorite & { screen: Screen })[]; onClose: () => void; onSave: (next: Favorite[]) => void }) {
  const [draft, setDraft] = useState(list);
  const move = (from: number, to: number) => setDraft((d) => { const next = [...d]; next.splice(to, 0, ...next.splice(from, 1)); return next; });
  return (
    <Dialog title="Meus favoritos" onClose={onClose} footer={<Button variant="primary" onClick={() => onSave(draft.map(({ id, label }) => (label?.trim() ? { id, label: label.trim() } : { id })))}>Salvar</Button>}>
      {!draft.length && <p>Nenhum favorito.</p>}
      {draft.map((f, n) => (
        <div key={f.id} data-slot="row" className="flex items-center gap-1 border-b border-line py-2">
          <input aria-label={`Nome do atalho ${f.screen.label}`} maxLength={40} placeholder={f.screen.label} value={f.label ?? ''} onChange={(e) => setDraft((d) => d.map((x) => (x.id === f.id ? { ...x, label: e.target.value } : x)))} />
          <IconButton aria-label={`Subir ${f.screen.label}`} disabled={!n} className="disabled:opacity-30" onClick={() => move(n, n - 1)}><ArrowUp className="size-4" /></IconButton>
          <IconButton aria-label={`Descer ${f.screen.label}`} disabled={n === draft.length - 1} className="disabled:opacity-30" onClick={() => move(n, n + 1)}><ArrowDown className="size-4" /></IconButton>
          <IconButton aria-label={`Remover ${f.screen.label}`} onClick={() => setDraft((d) => d.filter((x) => x.id !== f.id))}><Trash2 className="size-4" /></IconButton>
        </div>
      ))}
    </Dialog>
  );
}
