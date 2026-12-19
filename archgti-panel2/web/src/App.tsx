import { Component, Suspense, lazy, useEffect, useState, type ReactNode } from 'react';
import { Link, Outlet, RouterProvider, createBrowserRouter, ScrollRestoration, useLocation, useNavigate, useParams, useRouteError } from 'react-router-dom';
import { api, boot, SESSION_EVENT } from './api';
import type { Screen } from './types';
import { Button, Dialog, Failure, Skeleton, ToastProvider } from './ui/core';
import { BottomNav, listPath } from './ui/mobile';
import { Header } from './shell/Header';
import { Sidebar } from './shell/Sidebar';
import { FavoriteButton } from './shell/Favorites';
import { usePreferences, useSchema } from './shell/preferences';
import { TABS, workspaceOf } from './shell/nav';
import s from './ui/ui.module.css';

// Cada área carrega só quando aberta: o início não baixa formulários, editores nem busca.
const screens_ = () => import('./screens/screens');
const ListScreen = lazy(() => screens_().then((m) => ({ default: m.ListScreen })));
const RecordScreen = lazy(() => screens_().then((m) => ({ default: m.RecordScreen })));
const SettingsScreen = lazy(() => screens_().then((m) => ({ default: m.SettingsScreen })));
const SeasonScreen = lazy(() => import('./screens/season').then((m) => ({ default: m.SeasonScreen })));
const ViewScreen = lazy(() => screens_().then((m) => ({ default: m.ViewScreen })));
const Screens = lazy(() => import('./screens/telas').then((m) => ({ default: m.Screens })));
const Dashboard = lazy(() => import('./workspaces/Dashboard').then((m) => ({ default: m.Dashboard })));
const Analytics = lazy(() => import('./workspaces/Analytics').then((m) => ({ default: m.Analytics })));
const NotificationCenter = lazy(() => import('./workspaces/NotificationCenter').then((m) => ({ default: m.NotificationCenter })));
const Area = lazy(() => import('./workspaces/Area').then((m) => ({ default: m.Area })));
const Palette = lazy(() => import('./shell/Palette').then((m) => ({ default: m.Palette })));

class Boundary extends Component<{ children: ReactNode; reset: string }, { error: Error | null; reset: string }> {
  state = { error: null as Error | null, reset: this.props.reset };
  static getDerivedStateFromError(error: Error) { return { error }; }
  static getDerivedStateFromProps(p: { reset: string }, st: { reset: string }) { return p.reset !== st.reset ? { error: null, reset: p.reset } : null; }
  render() { return this.state.error ? <Failure error={new Error('Esta tela encontrou um problema.')} retry={() => this.setState({ error: null })} /> : this.props.children; }
}

function Shell() {
  const schema = useSchema();
  const location = useLocation();
  const [menu, setMenu] = useState(false);
  const [search, setSearch] = useState(false);
  const [theme, setTheme] = useState(localStorage.getItem('archpanel-theme') ?? 'system');
  const { preferences, recent, save } = usePreferences();
  const [expired, setExpired] = useState(false);
  useEffect(() => { const on = () => setExpired(true); addEventListener(SESSION_EVENT, on); return () => removeEventListener(SESSION_EVENT, on); }, []);
  useEffect(() => { if (schema.data?.preferences.theme) setTheme(schema.data.preferences.theme); }, [schema.data?.preferences.theme]);
  useEffect(() => {
    const dark = theme === 'dark' || (theme === 'system' && matchMedia?.('(prefers-color-scheme: dark)').matches);
    document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    localStorage.setItem('archpanel-theme', theme);
  }, [theme]);
  useEffect(() => { setMenu(false); setSearch(false); }, [location.pathname, location.search]);
  useEffect(() => {
    const on = (e: KeyboardEvent) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); setSearch((v) => !v); } };
    addEventListener('keydown', on); return () => removeEventListener('keydown', on);
  }, []);
  const navigate = useNavigate();

  const screens = schema.data?.screens ?? [];
  const [, id, item] = location.pathname.split('/');
  const current = screens.find((x) => x.id === (id || 'inicio'));
  const back = () => (window.history.state?.idx > 0 ? navigate(-1) : navigate(item && current ? listPath(current.id) : '/'));
  const visited = schema.data && current && current.id !== 'inicio' ? current.id : '';
  // "Recentes" é gravado depois que a pessoa fica na tela (4 s), fora do caminho de carregamento; visitas relâmpago não entram na lista.
  useEffect(() => {
    if (!visited || recent[0] === visited) return;
    const t = setTimeout(() => save({ recent: [visited, ...recent.filter((x) => x !== visited)].slice(0, 8) }, { quiet: true }), 4000);
    return () => clearTimeout(t);
  }, [visited]);
  const changeTheme = (next: string) => { setTheme(next); save({ theme: next }); };

  return (
    <div className={s.shell}>
      <a className={s.skip} href="#conteudo">Ir para o conteúdo</a>
      <Header className={s.topbar} screens={screens} back={id && id !== 'inicio' ? back : undefined} onSearch={() => setSearch(true)} theme={theme} onTheme={changeTheme} />
      <Sidebar className={`${s.sidebar} ${menu ? s.open : ''}`} screens={screens} current={current} open={menu} onSearch={() => setSearch(true)} />
      {search && <Suspense fallback={null}><Palette screens={screens} open onClose={() => setSearch(false)} /></Suspense>}
      {menu && <button type="button" className={s.scrim} aria-label="Fechar menu" onClick={() => setMenu(false)} />}
      <main id="conteudo" className={s.main} tabIndex={-1}>
        {current && current.id !== 'inicio' && (
          <div className={s.crumbRow}>
            <ol className={s.crumbs} aria-label="Trilha">
              <li><Link to="/">Início</Link></li>{workspaceOf(current).label !== current.label && <li>{workspaceOf(current).label}</li>}
              <li>{item ? <Link to={listPath(current.id)}>{current.label}</Link> : <span aria-current="page">{current.label}</span>}</li>
              {item && <li aria-current="page">{item === 'novo' ? 'Novo' : '#' + item.slice(0, 12)}</li>}
            </ol>
            <FavoriteButton screen={current} />
          </div>
        )}
        {schema.isError ? <Failure error={schema.error} retry={() => schema.refetch()} /> : !schema.data ? <Skeleton /> : <Boundary reset={location.pathname}><Suspense fallback={<Skeleton />}><Outlet /></Suspense></Boundary>}
      </main>
      <BottomNav screens={screens} open={menu} onMore={() => setMenu(!menu)} />
      <ScrollRestoration getKey={(l) => l.pathname + l.search} />
      {expired && <Dialog title="Sessão encerrada" onClose={() => setExpired(false)} footer={<Button variant="primary" onClick={() => window.location.reload()}>Entrar novamente</Button>}><p>Por segurança, entre outra vez. Você volta para esta tela.</p></Dialog>}
    </div>
  );
}

function ScreenRoute() {
  const { screen = 'inicio', item } = useParams();
  const schema = useSchema();
  const found = schema.data?.screens.find((x) => x.id === screen);
  if (screen === 'inicio' && found) return <Dashboard screens={schema.data!.screens} />;
  if (!item && (screen === 'analises' || TABS.some((t) => t.id === screen && found))) return <Analytics screens={schema.data?.screens ?? []} current={screen} />;
  if (!found || (item && found.type !== 'resource')) return <Failure error={new Error('Tela não encontrada ou sem permissão de acesso.')} />;
  const key = found.id;
  if (found.component === 'season') return <SeasonScreen key={key} />;
  if (found.type === 'settings') return <SettingsScreen key={key} screen={found} />;
  // Editores visuais abrem em documento próprio (estúdio), preservando o registro escolhido.
  if (found.href) { location.replace(found.href + (item && item !== 'novo' ? '?id=' + encodeURIComponent(item) : '')); return null; }
  if (found.type === 'view') return <ViewScreen key={key} screen={found} />;
  return item ? <RecordScreen key={key + item} screen={found} /> : <ListScreen key={key} screen={found} />;
}

const AreaRoute = () => <Area screens={useSchema().data?.screens ?? []} />;

const RouteError = () => { useRouteError(); return <Failure error={new Error('Esta tela encontrou um problema.')} retry={() => location.reload()} />; };

export const makeRouter = (basename: string) => createBrowserRouter([
  { path: '/', element: <Shell />, children: [{ errorElement: <RouteError />, children: [
    { index: true, element: <ScreenRoute /> },
    { path: 'telas', element: <Screens /> },
    { path: 'notificacoes', element: <NotificationCenter /> },
    { path: 'area/:area', element: <AreaRoute /> },
    { path: ':screen', element: <ScreenRoute /> },
    { path: ':screen/:item', element: <ScreenRoute /> },
    { path: '*', element: <Failure error={new Error('Página não encontrada.')} /> },
  ] }] },
], { basename });

export function App() {
  const [router] = useState(() => makeRouter(boot.base || '/'));
  return <ToastProvider><RouterProvider router={router} /></ToastProvider>;
}
