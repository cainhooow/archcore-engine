import { useEffect } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ChevronRight } from 'lucide-react';
import { Failure, Icon } from '../ui/core';
import { listPath } from '../ui/mobile';
import { navigation, screenPath } from '../shell/nav';
import type { Screen } from '../types';
import s from '../ui/ui.module.css';

/** Entrada de uma área (blueprint p.14, 16 e 17): o que dá para fazer, agrupado por objetivo, com a explicação de cada tela. */
export function Area({ screens }: { screens: Screen[] }) {
  const { area = '' } = useParams();
  const found = navigation(screens).find((w) => w.id === area);
  useEffect(() => { if (found) document.title = `${found.label} · ArchPanel`; }, [found?.label]);
  if (!found) return <Failure error={new Error('Área não encontrada ou sem permissão de acesso.')} />;
  return (
    <>
      <header className={s.head}><div><h1 tabIndex={-1}>{found.label}</h1></div></header>
      {found.groups.map(([group, list]) => (
        <section key={group} className={s.card}>
          {found.groups.length > 1 && <h2>{group}</h2>}
          <ul className="m-0 grid list-none gap-2 p-0 md:grid-cols-2">
            {list.map((x) => {
              const body = <><Icon name={x.icon} /><span className="min-w-0 flex-1"><strong className="block">{x.label}</strong>{x.help && <small className="block text-muted">{x.help}</small>}</span><ChevronRight className="size-4 flex-none" /></>;
              const row = 'flex h-full min-h-14 items-center gap-3 rounded-lg border border-line p-3 text-ink no-underline hover:bg-soft';
              return <li key={x.id}>{x.href ? <a className={row} href={x.href}>{body}</a> : <Link className={row} to={screenPath(x.id) === '/' ? '/' : listPath(x.id)}>{body}</Link>}</li>;
            })}
          </ul>
        </section>
      ))}
    </>
  );
}
