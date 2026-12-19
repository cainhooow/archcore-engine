import { useEffect, useMemo, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Switch } from '@base-ui/react/switch';
import { ApiError, boot } from '../api';
import { Button, Dialog, Failure, Skeleton, Status, Steps, useToast } from '../ui/core';
import { Card, CardTitle } from '../ui/kit/card';

type Colors = Record<string, string>;
type Doc = { id: string; name: string; blurb?: string; baseline?: boolean; colors: { dark: Colors; light: Colors }; banner: { on: boolean; title: string; text: string; cta: string; url: string; art: string }; overlay: boolean; motion: boolean; fx?: string; ornament?: string };
type Sched = { start: string; end: string; priority: number; authorized: number };
type Theme = { id: string; base: string; rev: number; draft: Doc; live: Doc | null; revisions: { t: number; note: string; doc: Doc }[]; schedule: Sched; problems: string[] };
type View = { catalog: Doc[]; themes: Theme[]; state: { active: string; mode: string; since: number; manual_end: string; log: { t: number; why: string; to: string }[] }; timezone: string; now: string };

const LABELS: Record<string, string> = { bg: 'Moldura do banner', surface: 'Fundo do cartão', text: 'Título', muted: 'Texto de apoio', accent: 'Etiqueta e foco', 'accent-fill': 'Botão (texto branco)', line: 'Traço da ilustração' };
const FX: Record<string, string> = { none: 'Nenhum', snow: 'Neve caindo', confetti: 'Confete', sparks: 'Faíscas douradas', bubbles: 'Bolhas de luz' };
const ORN: Record<string, string> = { none: 'Nenhum', snowcap: 'Neve acumulada escorrendo nos cards' };
const ART: Record<string, string> = { none: 'Sem ilustração', natal: 'Ramo e estrela (Natal)', 'ano-novo': 'Brilho de fogos (Ano Novo)', 'black-friday': 'Três cortes (Black Friday)', verao: 'Sol e ondas (Verão)' };
const diff = (a: Doc, b: Doc): string[] => {
  const out: string[] = [];
  if (a.name !== b.name) out.push('Nome');
  (['dark', 'light'] as const).forEach((m) => Object.keys(LABELS).forEach((k) => { if (a.colors[m][k] !== b.colors[m][k]) out.push(`${LABELS[k]} (${m === 'dark' ? 'escuro' : 'claro'})`); }));
  ([['title', 'Título do banner'], ['text', 'Texto do banner'], ['cta', 'Botão'], ['url', 'Endereço da coleção'], ['art', 'Ilustração'], ['on', 'Banner ligado']] as const).forEach(([k, l]) => { if (a.banner[k] !== b.banner[k]) out.push(l); });
  if ((a.fx ?? 'none') !== (b.fx ?? 'none')) out.push('Efeito na tela'); if ((a.ornament ?? 'none') !== (b.ornament ?? 'none')) out.push('Enfeite nos cards'); if (a.overlay !== b.overlay) out.push('Brilho atrás da ilustração'); if (a.motion !== b.motion) out.push('Movimento de entrada');
  return out;
};

async function core<T = any>(path: string, method = 'GET', body?: unknown): Promise<T> {
  const r = await fetch(new URL((boot.core || '') + path, location.origin), { method, credentials: 'same-origin', headers: { 'X-WP-Nonce': boot.nonce, ...(body ? { 'Content-Type': 'application/json' } : {}) }, body: body ? JSON.stringify(body) : undefined }).catch(() => { throw new ApiError('Sem conexão com a loja. Confira a internet e tente de novo.', 0); });
  const data = await r.json().catch(() => null);
  if (!r.ok) throw new ApiError(data?.message || 'Não foi possível concluir (' + r.status + ').', r.status);
  return data as T;
}

const PATHS: Record<string, string> = {
  natal: 'M14 105L73 16M34 75L30 39M34 75L71 62M51 49L49 24M51 49L85 38M101 53L106 70L123 75L106 80L101 97L96 80L79 75L96 70Z',
  'ano-novo': 'M68 15V41M68 79V105M23 60H49M87 60H113M36 28L54 46M82 74L100 92M36 92L54 74M82 46L100 28M118 11V33M107 22H129',
  'black-friday': 'M17 95L53 25M52 95L88 25M87 95L123 25',
  verao: 'M43 58A27 27 0 0 1 97 58M12 73Q41 58 70 73T128 73M12 92Q41 77 70 92T128 92',
};
const MODE = { dark: 'escuro', light: 'claro' } as const;
const field = 'rounded-lg border border-line bg-transparent p-2 text-sm';

/** Miniatura fiel do banner: moldura, cartão, título, botão e ilustração com as cores do tema. */
function Thumb({ doc, mode = 'dark' }: { doc: Doc; mode?: 'dark' | 'light' }) {
  const c = doc.colors[mode];
  if (doc.baseline || !c.bg) return <div className="grid h-28 place-items-center rounded-lg border border-line text-xs text-muted" aria-hidden="true">Visual atual da loja</div>;
  return (
    <div className="rounded-xl p-2" style={{ background: c.bg }} role="img" aria-label={`Miniatura do tema ${doc.name}, modo ${MODE[mode]}`}>
      <div className="flex h-24 items-center justify-between gap-2 rounded-lg px-3" style={{ background: c.surface }}>
        <div className="grid gap-1.5"><span className="h-1.5 w-10 rounded" style={{ background: c.accent }} /><span className="h-3 w-24 rounded" style={{ background: c.text }} /><span className="h-1.5 w-16 rounded" style={{ background: c.muted }} /><span className="mt-1 h-4 w-16 rounded-full" style={{ background: c['accent-fill'] }} /></div>
        {PATHS[doc.banner.art] && <svg viewBox="0 0 140 120" className="h-16 w-[75px] shrink-0" aria-hidden="true"><path d={PATHS[doc.banner.art]} stroke={c.line} fill="none" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" /></svg>}
      </div>
    </div>
  );
}

type Pv = { css: string; html: string; bodyClass?: string; assets?: { css: string[]; js: string } };
function Mock({ pv, mobile, mode }: { pv: Pv; mobile: boolean; mode: 'dark' | 'light' }) {
  const { html, css } = pv; const links = (pv.assets?.css ?? []).map((u) => `<link rel="stylesheet" href="${u}">`).join(''); const js = pv.assets?.js ? `<script src="${pv.assets.js}"></script>` : '';
  const page = `<!doctype html><html lang="pt-BR" data-ag-theme="${mode}"><meta name="viewport" content="width=device-width,initial-scale=1">${links}<style>${css}body{margin:0;font:14px system-ui;background:${mode === 'dark' ? '#07090d' : '#f5f6f8'};color:${mode === 'dark' ? '#f3f5f9' : '#111'}}nav{padding:12px 16px;display:flex;justify-content:space-between;background:#1d4fd8;color:#fff}main{padding:12px 16px}.g{display:grid;grid-template-columns:repeat(${mobile ? 2 : 4},1fr);gap:12px}.c{border:1px solid #8884;border-radius:12px;padding:10px}.i{height:120px;background:#d9dcdf}.ac-card__body{padding:8px 10px}.p{font-weight:700}</style><body class="${pv.bodyClass ?? ''}"><nav><b>Mundo Masculino</b><span>Carrinho</span></nav><main>${html}<div class="g">${[1, 2, 3, 4].map((n) => `<article class="ac-card"><div class="ac-card__media"><div class="i"></div></div><div class="ac-card__body"><p>Produto ${n}</p><p class="p">R$ 129,90</p></div></article>`).join('')}</div></main>`;
  return <iframe title={`Prévia no ${mobile ? 'celular' : 'computador'}, modo ${MODE[mode]}`} sandbox="allow-scripts" srcDoc={page} className="mx-auto block rounded-lg border border-line bg-white" style={{ width: mobile ? 360 : '100%', maxWidth: '100%', height: 420 }} />;
}

function Editor({ theme, onClose, live, state }: { theme: Theme; onClose: () => void; live: boolean; state: View['state'] }) {
  const client = useQueryClient(); const toast = useToast();
  const [doc, setDoc] = useState<Doc>(theme.draft); const [sch, setSch] = useState<Sched>(theme.schedule);
  const [mode, setMode] = useState<'dark' | 'light'>('dark'); const [mobile, setMobile] = useState(true);
  const [pv, setPv] = useState<Pv>({ css: '', html: '' }); const [busy, setBusy] = useState('');
  const [confirm, setConfirm] = useState<'' | 'activate' | 'schedule'>(''); const [until, setUntil] = useState(''); const [cmp, setCmp] = useState(-1);
  const dirty = JSON.stringify(doc) !== JSON.stringify(theme.draft);
  useEffect(() => { core<Pv>(`/seasons/${theme.id}/preview`).then(setPv).catch(() => {}); }, [theme.id, theme.rev]);
  const run = async (key: string, fn: () => Promise<unknown>, ok: string) => { setBusy(key); try { await fn(); toast(ok); await client.invalidateQueries({ queryKey: ['season'] }); } catch (e) { toast((e as Error).message, true); } setBusy(''); };
  const save = () => core(`/seasons/${theme.id}`, 'PUT', { ...doc, rev: theme.rev });
  const set = (patch: Partial<Doc>) => setDoc((d) => ({ ...d, ...patch }));
  const ban = (patch: Partial<Doc['banner']>) => setDoc((d) => ({ ...d, banner: { ...d.banner, ...patch } }));
  const setColor = (k: string, v: string) => setDoc((d) => ({ ...d, colors: { ...d.colors, [mode]: { ...d.colors[mode], [k]: v } } }));
  const [section, setSection] = useState<'visual' | 'previa' | 'agenda' | 'historico'>('visual');
  return (
    <Dialog title={`Editar tema: ${theme.draft.name}`} onClose={onClose} footer={<>
      <Button onClick={() => run('save', save, 'Rascunho salvo. A loja ainda não mudou.')} busy={busy === 'save'} disabled={!dirty}>Salvar rascunho</Button>
      <Button variant="primary" busy={busy === 'pub'} onClick={() => run('pub', async () => { if (dirty) await save(); await core(`/seasons/${theme.id}/publish`, 'POST', { note: 'Publicado pelo painel' }); }, 'Tema publicado. Ele só vai ao ar quando você ativar ou agendar.')}>Publicar</Button>
      {live && state.mode === 'manual' ? <Button variant="danger" onClick={() => run('off', () => core('/seasons/deactivate', 'POST', { confirm: true }), 'Tema desativado.')}>Desativar</Button> : <Button variant="primary" disabled={!theme.live || live} onClick={() => setConfirm('activate')}>{live ? 'No ar agora' : 'Ativar agora'}</Button>}
    </>}>
      <>
        <Steps label="Etapas do tema" items={[['visual', 'Visual'], ['previa', 'Conferir'], ['agenda', 'Agenda']]} value={section === 'historico' ? '' : section} onChange={setSection}
          aside={<Button variant="ghost" aria-current={section === 'historico' ? 'page' : undefined} onClick={() => setSection('historico')}>Histórico</Button>} />
        {section === 'visual' && <div className="grid gap-4">
          {theme.problems.length > 0 && <div role="alert" className="rounded-lg border border-line p-3 text-sm">{theme.problems.join(' ')} Ajuste as cores para conseguir publicar.</div>}
          {(!doc.banner.on || !doc.banner.title) && <p className="rounded-lg border border-line p-3 text-sm">O banner só aparece com o botão ligado e um título aprovado por você. Sem ele, vão ao ar as cores, a faixa do topo e o efeito do tema.</p>}
          <label className="grid gap-1 text-sm">Nome do tema<input value={doc.name} maxLength={60} onChange={(e) => set({ name: e.target.value })} className={field} /></label>
          <Card><CardTitle aside="Um espaço, abaixo do menu e antes dos produtos">Banner da coleção</CardTitle>
            <label className="mb-3 flex items-center gap-2 text-sm"><Switch.Root checked={doc.banner.on} onCheckedChange={(v) => ban({ on: v })} aria-label="Mostrar banner" className="h-5 w-9 rounded-full border border-line data-[checked]:bg-current"><Switch.Thumb className="block h-4 w-4 rounded-full bg-white shadow" /></Switch.Root>Mostrar banner</label>
            <div className="grid gap-2">
              <label className="grid gap-1 text-xs">Título (até 80)<input value={doc.banner.title} maxLength={80} onChange={(e) => ban({ title: e.target.value })} className={field} /></label>
              <label className="grid gap-1 text-xs">Texto de apoio (até 160)<input value={doc.banner.text} maxLength={160} onChange={(e) => ban({ text: e.target.value })} className={field} /></label>
              <div className="grid grid-cols-1 gap-2 sm:grid-cols-2"><label className="grid gap-1 text-xs">Texto do botão<input value={doc.banner.cta} maxLength={30} onChange={(e) => ban({ cta: e.target.value })} className={field} /></label><label className="grid gap-1 text-xs">Endereço da coleção (da sua loja)<input value={doc.banner.url} placeholder="/categoria-produto/…" onChange={(e) => ban({ url: e.target.value })} className={field} /></label></div>
              <label className="grid gap-1 text-xs">Ilustração<select value={doc.banner.art} onChange={(e) => ban({ art: e.target.value })} className={field}>{Object.entries(ART).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
              <label className="grid gap-1 text-xs">Enfeite nos cards de produto<select value={doc.ornament ?? 'none'} onChange={(e) => set({ ornament: e.target.value })} className={field}>{Object.entries(ORN).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
              <label className="grid gap-1 text-xs">Efeito na tela (some para quem pediu menos movimento)<select value={doc.fx ?? 'none'} onChange={(e) => set({ fx: e.target.value })} className={field}>{Object.entries(FX).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
              <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={doc.overlay} onChange={(e) => set({ overlay: e.target.checked })} />Brilho suave atrás da ilustração</label>
              <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={doc.motion} onChange={(e) => set({ motion: e.target.checked })} />Entrada suave (uma vez, 0,24s; some para quem pediu menos movimento)</label>
            </div></Card>
          <div role="group" aria-label="Modo de cores" className="flex gap-2">{(['dark', 'light'] as const).map((m) => <Button key={m} variant={mode === m ? 'primary' : 'secondary'} aria-pressed={mode === m} onClick={() => setMode(m)}>{m === 'dark' ? 'Cores no modo escuro' : 'Cores no modo claro'}</Button>)}</div>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">{Object.keys(LABELS).map((k) => <label key={k} className="grid gap-1 text-xs">{LABELS[k]}<span className="flex items-center gap-2"><input type="color" value={doc.colors[mode][k] || '#000000'} onChange={(e) => setColor(k, e.target.value)} aria-label={`${LABELS[k]} (${MODE[mode]})`} className="h-8 w-10 rounded border border-line" /><code>{doc.colors[mode][k]}</code></span></label>)}</div>
          <p className="text-xs text-muted">As cores valem só dentro do banner. O resto da loja, os preços e os botões de compra seguem como estão.</p>
          <div className="flex flex-wrap gap-2"><Button onClick={() => run('dup', () => core('/seasons', 'POST', { from: theme.id }), 'Tema duplicado. Ele está em Meus temas.')}>Duplicar e personalizar</Button><Button onClick={() => run('reset', async () => { await core(`/seasons/${theme.id}/reset`, 'POST'); onClose(); }, 'Rascunho restaurado ao padrão do modelo.')}>Restaurar padrão</Button><Button variant="danger" disabled={live} onClick={() => run('del', async () => { await core(`/seasons/${theme.id}`, 'DELETE'); onClose(); }, 'Tema removido.')}>Excluir</Button></div>
        </div>}
        {section === 'previa' && <div className="grid gap-3">
          <div className="flex flex-wrap gap-2"><Button aria-pressed={mobile} variant={mobile ? 'primary' : 'secondary'} onClick={() => setMobile(true)}>Celular</Button><Button aria-pressed={!mobile} variant={!mobile ? 'primary' : 'secondary'} onClick={() => setMobile(false)}>Computador</Button><Button aria-pressed={mode === 'light'} onClick={() => setMode(mode === 'dark' ? 'light' : 'dark')}>{mode === 'dark' ? 'Ver no modo claro' : 'Ver no modo escuro'}</Button></div>
          <Mock pv={pv} mobile={mobile} mode={mode} />
          <p className="text-xs text-muted">Prévia privada do rascunho salvo: ninguém além de você vê. Salve o rascunho para ver as últimas mudanças. Nada vai ao ar por aqui.</p>
        </div>}
        {section === 'agenda' && <div className="grid gap-3">
          <p className="text-sm">Horários no fuso da loja. Quando o período acabar, a loja volta sozinha ao tema anterior que ainda valha, ou ao visual Normal.</p>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <label className="grid gap-1 text-sm">Começa em<input type="datetime-local" value={sch.start} onChange={(e) => setSch({ ...sch, start: e.target.value })} className={field} /></label>
            <label className="grid gap-1 text-sm">Termina em<input type="datetime-local" value={sch.end} onChange={(e) => setSch({ ...sch, end: e.target.value })} className={field} /></label>
            <label className="grid gap-1 text-sm">Prioridade (0–100)<input type="number" min={0} max={100} value={sch.priority} onChange={(e) => setSch({ ...sch, priority: +e.target.value })} className={field} /></label>
          </div>
          <p className="text-xs text-muted">Se duas datas se sobrepõem, vence a de maior prioridade; no empate, a que começou por último. Um tema ativado por você vale até você desativar ou até o fim que escolher.</p>
          <div className="flex flex-wrap gap-2"><Button variant="primary" disabled={!theme.live} onClick={() => setConfirm('schedule')}>{sch.authorized ? 'Atualizar agenda' : 'Autorizar e agendar'}</Button>{sch.authorized ? <Button onClick={() => run('unsch', () => core(`/seasons/${theme.id}/schedule`, 'PUT', { ...sch, authorize: false }), 'Agenda desligada.')}>Desligar agenda</Button> : null}</div>
          {!theme.live && <p className="text-xs text-muted">Publique o tema antes de agendar. Se preferir, só salve o rascunho e volte depois.</p>}
        </div>}
        {section === 'historico' && <div className="grid gap-2">
          {theme.revisions.length === 0 ? <p className="text-sm text-muted">Ainda não há versões anteriores. Elas aparecem a cada nova publicação.</p> : theme.revisions.map((r, i) => <div key={i} className="grid gap-1 rounded-lg border border-line p-2 text-sm"><div className="flex flex-wrap items-center justify-between gap-2"><span>{new Date(r.t * 1000).toLocaleString('pt-BR')} · {r.note || 'Versão anterior'}</span><span className="flex gap-2"><Button onClick={() => setCmp(cmp === i ? -1 : i)} aria-expanded={cmp === i}>Comparar</Button><Button onClick={() => run('rb' + i, () => core(`/seasons/${theme.id}/rollback`, 'POST', { index: i }), 'Versão restaurada e publicada.')}>Restaurar</Button></span></div>{cmp === i && <p className="text-xs text-muted">{(() => { const d = diff(r.doc, theme.live ?? theme.draft); return d.length ? 'Diferenças para a versão atual: ' + d.join(', ') + '.' : 'Igual à versão atual.'; })()}</p>}</div>)}
        </div>}
      </>
      {confirm && <Dialog title={confirm === 'activate' ? 'Colocar este tema no ar?' : 'Autorizar este agendamento?'} onClose={() => setConfirm('')} footer={<><Button onClick={() => setConfirm('')}>Cancelar</Button><Button variant="primary" busy={busy === 'ok'} onClick={() => run('ok', async () => { if (confirm === 'activate') await core(`/seasons/${theme.id}/activate`, 'POST', { confirm: true, end: until }); else await core(`/seasons/${theme.id}/schedule`, 'PUT', { ...sch, authorize: true, confirm: true }); setConfirm(''); }, confirm === 'activate' ? 'Tema no ar.' : 'Agenda autorizada.')}>{confirm === 'activate' ? 'Sim, ativar' : 'Sim, autorizar'}</Button></>}>
        <p className="text-sm">{confirm === 'activate' ? 'Os clientes passam a ver o banner deste tema agora. Preços, estoque, cupons, frete e pagamento não mudam.' : 'Este tema entrará e sairá sozinho nas datas escolhidas, no fuso da loja. Você pode desligar a agenda quando quiser.'}</p>
        {confirm === 'activate' && <label className="mt-3 grid gap-1 text-sm">Desativar sozinho em (opcional)<input type="datetime-local" value={until} onChange={(e) => setUntil(e.target.value)} className={field} /></label>}
      </Dialog>}
    </Dialog>
  );
}

export function SeasonScreen() {
  const client = useQueryClient(); const toast = useToast();
  const q = useQuery({ queryKey: ['season'], queryFn: () => core<View>('/seasons') });
  const [edit, setEdit] = useState(''); const [help, setHelp] = useState(() => localStorage.getItem('archpanel:season-help') !== '1');
  const [off, setOff] = useState(false);
  useEffect(() => { document.title = 'Temas sazonais · ArchPanel'; }, []);
  if (q.isError) return <Failure error={q.error} retry={() => q.refetch()} />;
  const v = q.data; if (!v) return <Skeleton />;
  const active = v.themes.find((t) => t.id === v.state.active);
  const use = async (from: string) => { try { const r = await core<{ theme: Theme }>('/seasons', 'POST', { from }); await client.invalidateQueries({ queryKey: ['season'] }); setEdit(r.theme.id); } catch (e) { toast((e as Error).message, true); } };
  const cur = v.themes.find((t) => t.id === edit);
  const steps = ['Escolha o visual', 'Duplique e personalize', 'Confira no celular e no computador', 'Agende ou salve o rascunho'];
  return (
    <>
      <header className="mb-4"><h1 tabIndex={-1} className="text-xl font-bold">Temas sazonais</h1><p className="text-sm text-muted">Dê à coleção a cara do Natal, do Ano Novo, da Black Friday ou do verão. Só muda o visual: preços, estoque, cupons, frete e pagamento ficam como estão.</p></header>
      {help && <Card className="mb-4"><CardTitle aside={<Button variant="ghost" style={{ minHeight: 44 }} onClick={() => { localStorage.setItem('archpanel:season-help', '1'); setHelp(false); }}>Entendi, ocultar</Button>}>Como funciona, em 4 passos</CardTitle><ol className="grid list-decimal gap-1 pl-5 text-sm">{steps.map((x) => <li key={x}>{x}</li>)}</ol><p className="mt-2 text-xs text-muted">A loja continua Normal até você ativar ou autorizar um período.</p></Card>}
      <Card className="mb-4" aria-live="polite"><CardTitle aside={`Fuso da loja: ${v.timezone}`}>Agora na loja</CardTitle><div className="flex flex-wrap items-center justify-between gap-2 text-sm"><span>{active ? <><b>{active.live?.name ?? active.draft.name}</b> <Status>{v.state.mode === 'manual' ? 'Ativado por você' : 'Pela agenda'}</Status>{v.state.manual_end && <span className="ml-2 text-xs text-muted">até {v.state.manual_end.replace('T', ' ')}</span>}</> : <><b>Normal</b> <Status>Sem tema sazonal</Status></>}</span>{active && <Button variant="danger" onClick={() => setOff(true)}>{v.state.mode === 'manual' ? 'Desativar' : 'Voltar ao visual Normal'}</Button>}</div></Card>
      <h2 className="mb-2 text-sm font-bold">1. Escolha o visual</h2>
      <div className="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">{v.catalog.filter((d) => !d.baseline).map((d) => <Card key={d.id}><Thumb doc={d} /><h3 className="mt-2 font-bold">{d.name}</h3><p className="mb-2 text-xs text-muted">{d.blurb}</p><Button variant="primary" onClick={() => use(d.id)}>{d.id === 'custom' ? 'Criar o meu' : 'Duplicar e personalizar'}</Button></Card>)}<Card><Thumb doc={v.catalog.find((d) => d.baseline)!} /><h3 className="mt-2 font-bold">Normal</h3><p className="text-xs text-muted">O visual de hoje. É para onde a loja volta quando um tema acaba.</p></Card></div>
      <h2 className="mb-2 text-sm font-bold">Meus temas</h2>
      {v.themes.length === 0 ? <p className="text-sm text-muted">Você ainda não criou nenhum tema. Escolha um visual acima para começar.</p> : <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">{v.themes.map((t) => <Card key={t.id}><Thumb doc={t.draft} /><div className="mt-2 flex items-center justify-between gap-2"><h3 className="font-bold">{t.draft.name}</h3><Status>{t.id === v.state.active ? 'No ar' : t.schedule.authorized ? 'Agendado' : t.live ? 'Publicado' : 'Rascunho'}</Status></div>{t.schedule.start && <p className="text-xs text-muted">{t.schedule.start.replace('T', ' ')} até {t.schedule.end.replace('T', ' ')}</p>}<div className="mt-2"><Button onClick={() => setEdit(t.id)}>Editar</Button></div></Card>)}</div>}
      {cur && <Editor key={cur.id + cur.rev} theme={cur} live={cur.id === v.state.active} state={v.state} onClose={() => setEdit('')} />}
      {off && <Dialog title={v.state.mode === 'manual' ? 'Desativar o tema?' : 'Voltar ao visual Normal?'} onClose={() => setOff(false)} footer={<><Button onClick={() => setOff(false)}>Cancelar</Button><Button variant="primary" onClick={async () => { try { await core('/seasons/deactivate', 'POST', { confirm: true }); await client.invalidateQueries({ queryKey: ['season'] }); toast('Pronto. A loja seguiu a agenda ou voltou ao Normal.'); } catch (e) { toast((e as Error).message, true); } setOff(false); }}>Sim, confirmar</Button></>}><p className="text-sm">Se houver outro tema agendado para agora, ele assume. Caso contrário, a loja volta ao visual Normal.</p></Dialog>}
    </>
  );
}
