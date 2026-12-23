import { useEffect, useState } from 'react';
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { api } from '../api';
import type { Listing, RecordData, Screen, Block, Action, Field, Values } from '../types';
import { Actions } from '../ui/actions';
import { Blocks, openLegacy } from '../ui/blocks';
import { Button, Dialog, Empty, Failure, Skeleton, Status, useToast } from '../ui/core';
import { FieldControl, uploadFile } from '../ui/fields';
import { visible } from '../schema';
import { Revisions } from './revisions';
import { Form } from '../ui/form';
import { Wizard } from '../ui/wizard';
import { listPath, rememberList } from '../ui/mobile';
import s from '../ui/ui.module.css';
import { novo } from '../shell/nav';
import { ActionStar } from '../shell/Favorites';

function Head({ title, help, children }: { title: string; help?: string; children?: React.ReactNode }) {
  useEffect(() => { document.title = `${title} · ArchPanel`; }, [title]);
  return <header className={s.head}><div><h1 tabIndex={-1}>{title}</h1>{help && <p>{help}</p>}</div><div className={s.actions}>{children}</div></header>;
}

// Concordância de gênero dos substantivos usados pelas telas.

export function ListScreen({ screen }: { screen: Screen }) {
  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useState(params.get('search') ?? '');
  const [selected, setSelected] = useState<string[]>([]);
  const [uploading, setUploading] = useState(false);
  const client = useQueryClient();
  const toast = useToast();
  const navigate = useNavigate();
  const query = useQuery({ queryKey: ['list', screen.id, params.toString()], queryFn: () => api<Listing>(`/r/${screen.id}?${params}`), placeholderData: keepPreviousData });
  const update = (key: string, value: string) => {
    const next = new URLSearchParams(params);
    value ? next.set(key, value) : next.delete(key);
    if (key !== 'page') next.delete('page');
    setParams(next, { replace: true });
    setSelected([]);
  };
  const apply = (values: Record<string, string>) => {
    const next = new URLSearchParams(params);
    for (const [key, value] of Object.entries(values)) value ? next.set(key, value) : next.delete(key);
    next.delete('page');
    setParams(next, { replace: true });
    setSelected([]);
  };
  useEffect(() => {
    const t = setTimeout(() => { if ((params.get('search') ?? '') !== search) update('search', search); }, 350);
    return () => clearTimeout(t);
  }, [search]);
  const [sheet, setSheet] = useState(false);
  useEffect(() => { rememberList(screen.id, params.toString()); }, [screen.id, params]);
  const refresh = () => { setSelected([]); client.invalidateQueries(); };
  const send = async (files: FileList | null) => {
    if (!files?.length) return;
    setUploading(true);
    try { for (const f of Array.from(files)) await uploadFile(f); toast('Arquivo enviado.'); refresh(); }
    catch (e) { toast((e as Error).message, true); }
    setUploading(false);
  };
  if (query.isError) return <Failure error={query.error} retry={() => query.refetch()} />;
  const data = query.data;
  if (!data) return <Skeleton />;
  const active = data.filters.filter((f) => params.get(f.key)).length;
  const selects = data.filters.map((f) => <select key={f.key} aria-label={f.label} value={params.get(f.key) ?? ''} onChange={(e) => update(f.key, e.target.value)}><option value="">{f.label}: todos</option>{f.options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select>);
  const pages = Math.max(1, Math.ceil(data.total / data.per_page));
  return (
    <>
      <Head title={data.label} help={data.help}>
        {data.upload && <label className={s.upload}>{uploading ? 'Enviando…' : 'Enviar arquivo'}<input type="file" multiple disabled={uploading} onChange={(e) => { send(e.target.files); e.target.value = ''; }} /></label>}
        {data.can.create && <div className="flex items-center gap-2">
          <Button variant="primary" onClick={() => navigate(`/${screen.id}/novo`)}>{novo(data.singular)}</Button>
          <ActionStar id={`${screen.id}/novo`} label={novo(data.singular)} />
        </div>}
      </Head>
      {!!data.summary?.length && (
        <div className="mb-3 grid grid-cols-2 gap-2 md:grid-cols-4" aria-label="Resumo">
          {data.summary.map((card) => {
            const on = Object.entries(card.set).every(([key, value]) => (params.get(key) ?? '') === value) && Object.values(card.set).some(Boolean);
            return (
              <button key={card.label} type="button" aria-pressed={on} onClick={() => apply(on ? Object.fromEntries(Object.keys(card.set).map((k) => [k, ''])) : card.set)}
                className={`min-h-11 rounded-lg border bg-surface p-3 text-left ${on ? 'border-accent' : 'border-line'}`}>
                <span className="block text-xs text-muted">{card.label}</span><strong className="block text-2xl">{card.value}</strong><span className="block text-xs text-muted">{card.note}</span>
              </button>
            );
          })}
        </div>
      )}
      <div className={`${s.filters} ${s.listFilters}`} role="search">
        <input type="search" aria-label="Buscar" placeholder={`Buscar ${data.label.toLowerCase()}`} value={search} onChange={(e) => setSearch(e.target.value)} />
        {data.filters.length > 0 && <><div className={s.inlineFilters}>{selects}</div>
          <Button className={s.filterButton} onClick={() => setSheet(true)}>Filtros{active ? ` (${active})` : ''}</Button></>}
      </div>
      {sheet && <Dialog title="Filtros" onClose={() => setSheet(false)} footer={<Button variant="primary" onClick={() => setSheet(false)}>Ver {data.total} resultado(s)</Button>}><div className={`${s.filters} ${s.sheetFilters}`}>{selects}</div></Dialog>}
      {selected.length > 0 && data.bulk.length > 0 && (
        <div className={s.bulk}><strong>{selected.length} selecionado(s)</strong>
          <Actions actions={data.bulk} after={refresh} run={(a: Action, values: Values, confirm) => api(`/r/${screen.id}/bulk`, 'POST', { action: a.id, ids: selected, values, confirm })} />
        </div>
      )}
      <p className={s.count} aria-live="polite">{data.total} registro(s)</p>
      {!data.items.length ? <Empty>Nenhum registro encontrado.</Empty> : (
        <div className={s.tableWrap}><table className={`${s.table} ${s.list}`}>
          <thead><tr>
            {data.bulk.length > 0 && <th className={s.check}><label className={s.hit}><input type="checkbox" aria-label="Selecionar todos" checked={selected.length === data.items.length} onChange={(e) => setSelected(e.target.checked ? data.items.map((i) => i.id!) : [])} /></label></th>}
            {data.columns.map((c) => <th key={c.key} scope="col">{c.label}</th>)}
          </tr></thead>
          <tbody>{data.items.map((item) => (
            <tr key={item.id}>
              {data.bulk.length > 0 && <td className={s.check}><label className={s.hit}><input type="checkbox" aria-label={`Selecionar ${item.id}`} checked={selected.includes(item.id!)} onChange={(e) => setSelected((x) => (e.target.checked ? [...x, item.id!] : x.filter((v) => v !== item.id)))} /></label></td>}
              {data.columns.map((c, index) => {
                const value = item[c.key] ?? '';
                const first = index === (data.columns[0]!.type === 'image' ? 1 : 0);
                return <td key={c.key} data-label={c.label} data-role={c.type === 'image' ? 'image' : c.type === 'status' ? 'status' : first ? 'title' : 'meta'}>{c.type === 'image' ? (value ? <img className={s.thumb} src={value} alt="" /> : <span className={s.thumb} />) : c.type === 'status' ? <Status>{value}</Status>
                  : first && data.can.open ? <Link to={`/${screen.id}/${item.id}`}>{value || '(sem nome)'}</Link> : value}</td>;
              })}
            </tr>
          ))}</tbody>
        </table></div>
      )}
      {pages > 1 && <nav className={s.pagination} aria-label="Páginas">
        <Button disabled={data.page <= 1} onClick={() => update('page', String(data.page - 1))}>Anterior</Button>
        <span>Página {data.page} de {pages}</span>
        <Button disabled={data.page >= pages} onClick={() => update('page', String(data.page + 1))}>Próxima</Button>
      </nav>}
    </>
  );
}

export function RecordScreen({ screen }: { screen: Screen }) {
  const { item = '' } = useParams();
  const creating = item === 'novo';
  const client = useQueryClient();
  const navigate = useNavigate();
  const toast = useToast();
  const [history, setHistory] = useState(false);
  const [removing, setRemoving] = useState(false);
  const [gone, setGone] = useState(false);
  const [params] = useSearchParams();
  const path = `/r/${screen.id}/${creating ? 'new' : item}`;
  const query = useQuery({ queryKey: ['record', screen.id, item], queryFn: () => api<RecordData>(path), enabled: !gone, refetchOnWindowFocus: false });
  useEffect(() => { if (gone) navigate(listPath(screen.id)); }, [gone]);
  if (query.isError) return <Failure error={query.error} retry={() => query.refetch()} />;
  const data = query.data;
  if (!data) return <Skeleton />;
  const save = async (values: Values) => {
    if (creating) {
      const { id } = await api<{ id: string }>(`/r/${screen.id}`, 'POST', { values });
      toast('Criado com sucesso.');
      client.removeQueries({ queryKey: ['record', screen.id, 'novo'] });
      setTimeout(() => navigate(`/${screen.id}/${id}`, { replace: true }));
    } else {
      const next = await api<RecordData>(path, 'PUT', { values, revision: data.revision });
      client.setQueryData(['record', screen.id, item], next);
      toast('Alterações salvas.');
    }
    client.invalidateQueries({ queryKey: ['list'] });
  };
  const remove = async () => {
    try {
      await api(path + '?confirm=1', 'DELETE');
      toast('Excluído.');
      client.removeQueries({ queryKey: ['record', screen.id, item] });
      client.invalidateQueries({ queryKey: ['list'] });
      setGone(true);
    } catch (e) { toast((e as Error).message, true); setRemoving(false); }
  };
  const guided = !!data.wizard && (creating ? params.get('completo') !== '1' : params.has('guiado'));
  const saveGuided = async (values: Values, next: string | null) => {
    if (creating) {
      const { id } = await api<{ id: string }>(`/r/${screen.id}`, 'POST', { values });
      toast('Produto criado.');
      client.removeQueries({ queryKey: ['record', screen.id, 'novo'] });
      client.invalidateQueries({ queryKey: ['list'] });
      setTimeout(() => navigate(`/${screen.id}/${id}${next ? '?guiado=' + next : ''}`, { replace: true }));
    } else if (Object.keys(values).length) await save(values);
  };
  const toggle = data.wizard ? (guided
    ? <Link className={s.linkButton} to={creating ? `/${screen.id}/novo?completo=1` : `/${screen.id}/${item}`}>Usar formulário completo</Link>
    : <Link className={s.linkButton} to={creating ? `/${screen.id}/novo` : `/${screen.id}/${item}?guiado=${data.wizard.steps[0].id}`}>{creating ? 'Cadastro passo a passo' : 'Editar passo a passo'}</Link>) : null;
  // Muitos comandos juntos viram um menu: à vista ficam o primeiro link e até duas ações.
  const crowded = !guided && !creating && (data.actions?.length ?? 0) + (data.links?.length ?? 0) + (data.can?.delete ? 1 : 0) > 3;
  const extra = crowded ? [
    ...(data.links ?? []).slice(1).map((l) => ({ label: l.label, onSelect: () => { if (l.legacy) openLegacy(l.legacy, toast); else if (l.to) navigate('/' + l.to); else window.open(l.url, '_blank', 'noopener,noreferrer'); } })),
    ...(data.can?.delete ? [{ label: 'Excluir', danger: true, onSelect: () => setRemoving(true) }] : []),
  ] : [];
  return (
    <>
      <Head title={creating ? novo(data.singular) : data.title}>
        {toggle}
        {!creating && data.can?.update && ['paginas','posts','padroes-sincronizados','menus-de-blocos'].includes(screen.id) && <Button onClick={()=>setHistory(true)}>Revisões</Button>}
        {(data.links ?? []).slice(0, crowded ? 1 : undefined).map((l) => l.legacy ? <Button key={l.label} onClick={() => openLegacy(l.legacy!, toast)}>{l.label} ↗</Button>
          : l.to ? <Link key={l.label} className={s.linkButton} to={'/' + l.to}>{l.label}</Link>
          : <a key={l.label} className={s.linkButton} href={l.url} target="_blank" rel="noopener noreferrer">{l.label} ↗</a>)}
        {data.can?.delete && !crowded && <Button variant="danger" onClick={() => setRemoving(true)}>Excluir</Button>}
      </Head>
      {!guided && !creating && <Actions collapse actions={data.actions} extra={extra} after={() => { client.invalidateQueries({ queryKey: ['record', screen.id, item] }); client.invalidateQueries({ queryKey: ['list'] }); }}
        run={(a, values, confirm) => api(`${path}/actions/${a.id}`, 'POST', { values, confirm })} />}
      {!guided && !creating && !data.panelsLast && <Blocks blocks={data.panels as Block[]} />}
      {guided && <Wizard key={item + (params.get('guiado') ?? '')} fields={data.fields} values={data.values} creating={creating} def={data.wizard!} startId={params.get('guiado') || undefined} onSave={saveGuided} onDone={() => navigate(`/${screen.id}/${item}`)} />}
      {!guided && data.fields.length > 0 && (data.editor?.form && !creating
        ? <details className={s.card}><summary>{data.editor.form}</summary><Form tabs={data.editor?.tabs} publish={data.editor?.publish} checks={data.editor?.publish ? data.wizard?.steps.find((x) => x.review)?.checks : undefined} key={item} fields={data.fields} values={data.values} creating={creating} canSave={creating || data.can.update} submitLabel={creating ? 'Criar' : 'Salvar'} onSubmit={save} /></details>
        : <Form tabs={data.editor?.tabs} publish={data.editor?.publish} checks={data.editor?.publish ? data.wizard?.steps.find((x) => x.review)?.checks : undefined} key={item} fields={data.fields} values={data.values} creating={creating} canSave={creating || data.can.update} submitLabel={creating ? 'Criar' : 'Salvar'} onSubmit={save} />)}
      {!guided && !creating && data.panelsLast && <Blocks blocks={data.panels as Block[]} />}
      {history && <Revisions key={path} path={path} close={()=>setHistory(false)} restored={()=>{
        setHistory(false);
        client.invalidateQueries({queryKey:['record', screen.id, item]});
        client.invalidateQueries({queryKey:['list', screen.id]});
        client.invalidateQueries({queryKey:['revisions',path]});
      }}/>}
      {removing && <Dialog title="Excluir?" onClose={() => setRemoving(false)} footer={<><Button onClick={() => setRemoving(false)}>Cancelar</Button><Button variant="danger" onClick={remove}>Excluir definitivamente</Button></>}><p>Esta ação pode não ter volta.</p></Dialog>}
    </>
  );
}

export function SettingsScreen({ screen }: { screen: Screen }) {
  const toast = useToast();
  const client = useQueryClient();
  type Data = { label: string; help: string; fields: Field[]; values: Values; revision: string };
  const query = useQuery({ queryKey: ['settings', screen.id], queryFn: () => api<Data>(`/settings/${screen.id}`), refetchOnWindowFocus: false });
  if (query.isError) return <Failure error={query.error} retry={() => query.refetch()} />;
  const data = query.data;
  if (!data) return <Skeleton />;
  return (
    <>
      <Head title={data.label} help={data.help} />
      <Form fields={data.fields} values={data.values} creating={false} canSave onSubmit={async (values) => {
        const next = await api<Data>(`/settings/${screen.id}`, 'PUT', { values, revision: data.revision });
        client.setQueryData(['settings', screen.id], next);
        toast('Configurações salvas.');
      }} />
    </>
  );
}

export function ViewScreen({ screen }: { screen: Screen }) {
  const client = useQueryClient();
  const [params, setParams] = useSearchParams();
  const [term, setTerm] = useState('');
  const query = useQuery({
    queryKey: ['view', screen.id, params.toString()], placeholderData: keepPreviousData,
    queryFn: () => api<{ label: string; help: string; blocks: Block[]; actions: Action[]; filters: Field[] }>(`/view/${screen.id}${params.toString() ? '?' + params : ''}`),
  });
  if (query.isError) return <Failure error={query.error} retry={() => query.refetch()} />;
  const data = query.data;
  if (!data) return <Skeleton />;
  const current: Values = Object.fromEntries(data.filters.map((f) => [f.key, params.get(f.key) ?? f.default ?? '']));
  const set = (key: string, value: unknown) => setParams((p) => { const next = new URLSearchParams(p); if (value === '' || value == null) next.delete(key); else next.set(key, String(value)); return next; }, { replace: true });
  return (
    <>
      <Head title={data.label} help={data.help}><Button onClick={() => query.refetch()}>Atualizar</Button></Head>
      {data.filters.length > 0 && (
        <form className={s.filterBar} aria-label="Filtros" onSubmit={(e) => e.preventDefault()}>
          {data.filters.filter((f) => visible(f, current)).map((f) => {
            // Filtro com opções é sempre uma lista pronta (com "Todos"); o lojista nunca digita valor de filtro.
            const asSelect = f.options?.length && (!f.type || f.type === 'text');
            const field = asSelect ? { ...f, type: 'select' as const, options: [{ value: '', label: 'Todos' }, ...f.options!.filter((o) => o.value !== '')] } : f;
            return <FieldControl key={f.key} field={{ ...field, required: false }} value={current[f.key]} onChange={(v) => set(f.key, v)} />;
          })}
        </form>
      )}
      {data.blocks.some((b) => b.type === 'table' && b.rows?.length) && (
        <div className={s.filterBar} role="search"><label className={s.field}><span className={s.label}>Buscar nas tabelas</span><input type="search" value={term} placeholder="Digite parte do que procura" onChange={(e) => setTerm(e.target.value)} /></label></div>
      )}
      <div aria-busy={query.isFetching} className={query.isFetching ? s.loading : undefined}>
        <Actions actions={data.actions} after={() => client.invalidateQueries({ queryKey: ['view', screen.id] })} run={(a, values, confirm) => api(`/view/${screen.id}/actions/${a.id}`, 'POST', { values, confirm })} />
        <Blocks blocks={term.trim() ? data.blocks.map((b) => b.type === 'table' && b.rows ? { ...b, rows: b.rows.filter((r) => r.cells.join(' ').toLowerCase().includes(term.trim().toLowerCase())) } : b) : data.blocks} />
      </div>
    </>
  );
}
