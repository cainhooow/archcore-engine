import { useEffect, useState } from 'react';
import { Link, NavLink } from 'react-router-dom';
import { ChevronDown, ChevronRight, Search } from 'lucide-react';
import { boot } from '../api';
import { Icon } from '../ui/core';
import { listPath } from '../ui/mobile';
import { cn } from '../ui/kit/cn';
import type { Screen } from '../types';
import { navigation, screenPath, workspaceOf } from './nav';

const row = 'flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-left text-sm font-medium text-ink no-underline hover:bg-soft';

export function Sidebar({ screens, current, open, onSearch, className }: { screens: Screen[]; current?: Screen; open: boolean; onSearch: () => void; className: string }) {
  const active = current ? workspaceOf(current).id : '';
  const [expanded, setExpanded] = useState(active);
  useEffect(() => setExpanded(active), [active, open]);
  return (
    <nav id="navegacao" className={className} aria-label="Principal">
      <button type="button" data-slot="nav" className={cn(row, 'mb-2 border border-line text-muted min-[901px]:hidden')} onClick={onSearch}><Search className="size-4" />Buscar no painel</button>
      <p data-slot="text" className="px-3 pb-2 text-xs font-semibold tracking-wide text-muted uppercase">Espaço de trabalho</p>
      {/* Atalho fixo: o editor da loja não pode depender de abrir uma área para ser achado. */}
      {screens.filter((x) => x.id === 'studio').map((x) => <a key={x.id} data-slot="nav" className={cn(row, 'mb-2 border border-accent font-semibold text-accent')} href={x.href}><Icon name="store" />{x.label}</a>)}
      {navigation(screens).map((w) => {
        const single = w.id === 'visao';
        const isOpen = expanded === w.id;
        const highlight = w.id === active && 'bg-tint font-semibold text-accent hover:bg-tint';
        return (
          <div key={w.id}>
            {single ? <Link data-slot="nav" className={cn(row, highlight)} to="/" aria-current={highlight ? 'page' : undefined}><Icon name={w.icon} />{w.label}</Link>
              : <button type="button" data-slot="nav" className={cn(row, highlight)} aria-expanded={isOpen} onClick={() => setExpanded(isOpen ? '' : w.id)}>
                <Icon name={w.icon} /><span className="min-w-0 flex-1">{w.label}</span>{isOpen ? <ChevronDown className="size-4" /> : <ChevronRight className="size-4" />}
              </button>}
            {!single && isOpen && <div data-slot="group" className="mb-2 ml-5 border-l border-line pl-2">
              <NavLink data-slot="nav" to={'/area/' + w.id} className={({ isActive }) => cn(row, 'font-normal text-muted min-[901px]:min-h-9', isActive && 'active font-semibold text-accent')}>Tudo em {w.label}</NavLink>
              {w.groups.map(([group, list]) => (
                <div key={group}>
                  {w.groups.length > 1 && <p data-slot="text" className="px-3 pt-2 text-xs font-semibold text-muted">{group}</p>}
                  {list.map((x) => <NavLink key={x.id} data-slot="nav" to={screenPath(x.id) === '/' ? '/' : listPath(x.id)}
                    className={({ isActive }) => cn(row, 'font-normal text-muted min-[901px]:min-h-9', isActive && 'active font-semibold text-accent')}>{x.label}</NavLink>)}
                </div>
              ))}
            </div>}
          </div>
        );
      })}
      {boot.user.legacy && <NavLink data-slot="nav" className={cn(row, 'mt-2 border-t border-line text-muted')} to="/telas"><Icon name="external" />Todas as telas</NavLink>}
      <p data-slot="text" className="px-3 pt-4 text-xs text-muted">ArchPanel {boot.version}</p>
    </nav>
  );
}
