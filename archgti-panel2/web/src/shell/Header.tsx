import { Link, useNavigate } from 'react-router-dom';
import { ArrowLeft, Bell as BellIcon, ExternalLink, LogOut, Monitor, Moon, Search, Settings2, ShieldCheck, Star, Sun, User } from 'lucide-react';
import { boot } from '../api';
import { Bell } from './Bell';
import { cn } from '../ui/kit/cn';
import { Avatar, IconButton } from '../ui/kit/icon-button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuTrigger } from '../ui/kit/dropdown-menu';
import type { Screen } from '../types';

export function Header({ screens, back, onSearch, theme, onTheme, className }: { screens: Screen[]; back?: () => void; onSearch: () => void; theme: string; onTheme: (t: string) => void; className: string }) {
  const navigate = useNavigate();
  const has = (id: string) => screens.some((s) => s.id === id);
  return (
    <header className={className}>
      {back && <IconButton className="min-[901px]:hidden" aria-label="Voltar" onClick={back}><ArrowLeft className="size-5" /></IconButton>}
      <Link to="/" data-slot="brand" className="flex min-h-11 min-w-0 items-center gap-2 text-ink no-underline min-[901px]:w-56">
        <span className={cn('inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-accent font-extrabold text-accent-ink', back && 'max-[420px]:hidden')}>A</span>
        <span className="min-w-0 leading-tight"><b className="block truncate">ArchPanel</b><small className="block truncate text-xs text-muted max-[640px]:hidden">{boot.site.name}</small></span>
      </Link>
      <button type="button" data-slot="search-trigger" aria-keyshortcuts="Control+K" onClick={onSearch}
        className="mx-auto flex h-10 w-full max-w-md items-center gap-2 rounded-lg border border-line bg-soft px-3 text-left text-sm text-muted max-[900px]:hidden">
        <Search className="size-4 shrink-0" /><span className="min-w-0 flex-1 truncate">Buscar recursos, pedidos, produtos…</span><kbd className="rounded border border-line bg-surface px-1.5 text-xs">Ctrl K</kbd>
      </button>
      <div className="ml-auto flex shrink-0 items-center gap-1">
        <IconButton className="min-[901px]:hidden" aria-label="Buscar" onClick={onSearch}><Search className="size-5" /></IconButton>
        <Bell />
        <DropdownMenu>
          <DropdownMenuTrigger asChild><IconButton className="rounded-full" aria-label={`Conta de ${boot.user.name}`}><Avatar name={boot.user.name} /></IconButton></DropdownMenuTrigger>
          <DropdownMenuContent>
            <DropdownMenuLabel>{boot.user.name}</DropdownMenuLabel>
            {has('meu-perfil') && <DropdownMenuItem onSelect={() => navigate('/meu-perfil')}><User />Meu perfil e segurança</DropdownMenuItem>}
            <DropdownMenuItem onSelect={() => navigate('/notificacoes')}><BellIcon />Notificações</DropdownMenuItem>
            <DropdownMenuItem onSelect={() => navigate('/?favoritos=1')}><Star />Meus favoritos</DropdownMenuItem>
            <DropdownMenuItem onSelect={() => navigate('/?personalizar=1')}><Settings2 />Personalizar início</DropdownMenuItem>
            {has('usuarios') && <DropdownMenuItem onSelect={() => navigate('/usuarios')}><ShieldCheck />Usuários e acesso</DropdownMenuItem>}
            <DropdownMenuSeparator />
            <DropdownMenuLabel>Aparência</DropdownMenuLabel>
            <DropdownMenuRadioGroup value={theme} onValueChange={onTheme}>
              <DropdownMenuRadioItem value="light"><Sun />Clara</DropdownMenuRadioItem>
              <DropdownMenuRadioItem value="dark"><Moon />Escura</DropdownMenuRadioItem>
              <DropdownMenuRadioItem value="system"><Monitor />Do aparelho</DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild><a href={boot.site.url} target="_blank" rel="noopener"><ExternalLink />Visitar loja</a></DropdownMenuItem>
            <DropdownMenuItem asChild><a href={boot.logout}><LogOut />Sair</a></DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    </header>
  );
}
