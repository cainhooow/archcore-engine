import { Link, NavLink, useLocation } from 'react-router-dom';
import type { Screen } from '../types';
import { Icon } from './core';
import s from './ui.module.css';

// Filtros, busca e página da última visita a cada lista: voltar de um registro não perde o contexto.
export const rememberList = (id: string, query: string) => sessionStorage.setItem('ap-list:' + id, query);
export const listPath = (id: string) => { const q = sessionStorage.getItem('ap-list:' + id); return '/' + id + (q ? '?' + q : ''); };

const QUICK = [
  { label: 'Início', icon: 'home', ids: ['inicio'] },
  { label: 'Pedidos', icon: 'cart', ids: ['pedidos'] },
  { label: 'Produtos', icon: 'box', ids: ['produtos'] },
  { label: 'Marketing', icon: 'send', ids: ['marketing-area'] }, // blueprint p.7: Início, Pedidos, Produtos, Marketing e Mais; Análises fica em Mais
];

export function BottomNav({ screens, open, onMore }: { screens: Screen[]; open: boolean; onMore: () => void }) {
  const here = useLocation().pathname;
  const marketing = here === '/area/marketing' || screens.some((sc) => sc.workspace === 'marketing' && here === '/' + sc.id);
  return (
    <nav className={s.bottomNav} aria-label="Atalhos">
      {QUICK.map((q) => {
        if (q.ids[0] === 'marketing-area') return screens.some((sc) => sc.workspace === 'marketing') ? <Link key={q.label} to="/area/marketing" className={marketing ? 'active' : undefined} aria-current={marketing ? 'page' : undefined}><Icon name={q.icon} /><span>{q.label}</span></Link> : null;
        const id = q.ids.find((x) => screens.some((sc) => sc.id === x));;
        return id ? <NavLink key={q.label} to={id === 'inicio' ? '/' : listPath(id)} end={id === 'inicio'}><Icon name={q.icon} /><span>{q.label}</span></NavLink> : null;
      })}
      <button type="button" aria-expanded={open} aria-controls="navegacao" onClick={onMore}><Icon name="menu" /><span>Mais</span></button>
    </nav>
  );
}

