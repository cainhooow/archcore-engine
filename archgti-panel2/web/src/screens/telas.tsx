import { useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { api, boot } from '../api';
import { Empty, Failure, Skeleton } from '../ui/core';
import s from '../ui/ui.module.css';

type Menu = { title: string; items: { label: string; path: string }[] };
/** Só caminhos relativos da própria administração; editores de arquivos ficam de fora. */
export const safePath = (p: string) => /^[a-z0-9_-]+\.php(\?[^#\s]*)?(#\S*)?$/i.test(p) && !/^(theme|plugin)-editor\.php/i.test(p) ? p : '';
export const relative = (href: string) => safePath(href.replace(/^.*?\/wp-admin\//, ''));
const open = (path: string) => api<{ url: string }>('/legacy/open', 'POST', { path }).then((r) => r.url);

/** Lê o menu que o WordPress monta para este usuário: cobre qualquer plugin ativo, já filtrado por permissão. */
export function parseMenu(html: string): Menu[] {
  const doc = new DOMParser().parseFromString(html, 'text/html');
  const label = (a: Element | null) => (a?.childNodes[0]?.textContent ?? '').trim();
  return [...doc.querySelectorAll('#adminmenu > li:not(.wp-menu-separator)')].map((li) => {
    const top = li.querySelector(':scope > a');
    const title = (li.querySelector('.wp-menu-name')?.childNodes[0]?.textContent ?? '').trim();
    const links = [...li.querySelectorAll('.wp-submenu a')];
    const items = (links.length ? links.map((a) => ({ label: label(a), path: relative(a.getAttribute('href') ?? '') })) : [{ label: title, path: relative(top?.getAttribute('href') ?? '') }])
      .filter((i) => i.label && i.path && !i.path.includes('page=archgti-panel') && !/upgrade|go-pro|welcome/i.test(i.path)); // propagandas de planos pagos saem para sites externos
    return { title, items };
  }).filter((m) => m.title && m.items.length);
}

/* Dentro da moldura ficam só o conteúdo da tela; o menu é o do ArchPanel. */
const FRAME_CSS = `#wpadminbar,#adminmenumain,#adminmenuback,#adminmenuwrap,#wpfooter,#ap-sidebar,.ap-topbar,.ap-bottom-nav,.ap-drawer-overlay,.ap-skip,.ap-fab-wrap,#ap-actions{display:none!important}
html.wp-toolbar{padding-top:0!important}
body.ap-enabled #wpcontent,body.ap-enabled.ap-native-page #wpcontent,#wpcontent{margin:0!important;margin-top:0!important;padding:12px 16px 24px!important;height:auto!important;min-height:0!important;left:0!important}
.woocommerce-layout__header{top:0!important;left:0!important;width:100%!important}`;

function Frame({ path }: { path: string }) {
  const url = useQuery({ queryKey: ['tela', path], queryFn: () => open(path), gcTime: 0 });
  if (url.isError) return <Failure error={url.error} retry={() => url.refetch()} />;
  if (!url.data) return <Skeleton />;
  return <iframe className={s.frame} title="Tela do plugin" src={url.data} onLoad={(e) => {
    const doc = e.currentTarget.contentDocument;
    if (doc?.head) doc.head.append(Object.assign(doc.createElement('style'), { textContent: FRAME_CSS }));
  }} />;
}

export function Screens() {
  const [params] = useSearchParams();
  const path = safePath(params.get('p') ?? '');
  const menu = useQuery({ queryKey: ['wp-menu'], enabled: !path && boot.user.legacy, staleTime: 300_000, queryFn: async () => {
    const url = await open('profile.php');
    const read = async () => parseMenu(await (await fetch(url, { credentials: 'same-origin' })).text());
    let items = await read();
    // Plugin recém-ativado desvia a primeira visita para o assistente dele; a seguinte já é a tela pedida.
    for (let i = 0; i < 3 && !items.length; i++) items = await read();
    if (!items.length) throw new Error('Não foi possível ler o menu. Entre novamente e tente de novo.');
    return items;
  } });
  if (!boot.user.legacy) return <Failure error={new Error('Estas telas exigem a autorização de administração legada no seu usuário.')} />;
  if (path) return <><p><Link to="/telas">← Todas as telas</Link></p><Frame key={path} path={path} /></>;
  return (
    <>
      <h1>Todas as telas</h1>
      <p>Telas originais do WordPress, da loja e dos plugins, abertas dentro do ArchPanel.</p>
      {menu.isError ? <Failure error={menu.error} retry={() => menu.refetch()} /> : !menu.data ? <Skeleton /> : !menu.data.length ? <Empty>Nada para mostrar.</Empty> : (
        <div className={s.screenMenu}>{menu.data.map((group) => (
          <section key={group.title} className={s.card}><h2>{group.title}</h2><ul>{group.items.map((i) => <li key={i.path}><Link to={'/telas?p=' + encodeURIComponent(i.path)}>{i.label}</Link></li>)}</ul></section>
        ))}</div>
      )}
    </>
  );
}
