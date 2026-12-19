import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from '../api';
import { Button, Dialog, Failure, Skeleton, useToast } from '../ui/core';
import s from '../ui/ui.module.css';

type Content = { title: string; excerpt: string; content: string };
type History = {
  items: { id:number; date:string; author:string; autosave:boolean }[];
  pages:number; version:string; selectedVersion?:string; restorable:boolean; current?:Content; selected?:Content;
};
const labels = { title: 'Título', excerpt: 'Resumo', content: 'Conteúdo' };

export function Revisions({ path, close, restored }: { path:string; close:()=>void; restored:()=>void }) {
  const [page,setPage] = useState(1);
  const [id,setId] = useState(0);
  const [confirm,setConfirm] = useState(false);
  const [busy,setBusy] = useState(false);
  const [error,setError] = useState('');
  const toast = useToast();
  const query = useQuery({queryKey:['revisions',path,page,id], queryFn:()=>api<History>(path+'/revisoes?page='+page+'&revision='+id), refetchOnWindowFocus:false, staleTime:0});
  const data = query.data;
  const restore = async () => {
    if (!data || busy) return;
    setBusy(true);
    setError('');
    try {
      await api(path+'/revisoes','POST',{revision:id,version:data.version,selectedVersion:data.selectedVersion,confirm:true});
      restored();
      toast('Revisão restaurada.');
    } catch (e) { setError((e as Error).message); setConfirm(false); }
    finally { setBusy(false); }
  };
  const select = (id:number) => { setId(id); setConfirm(false); setError(''); };
  return <Dialog title="Histórico de revisões" onClose={()=>{if (!busy) close();}}>
    {query.isError ? <Failure error={query.error} retry={()=>query.refetch()}/> : !data ? <Skeleton/> : <>
      <label>Versão para comparar <select value={id} disabled={busy} onChange={e=>select(Number(e.target.value))}>
        <option value={0}>Escolha uma revisão</option>
        {data.items.map(r=><option key={r.id} value={r.id}>{r.date} · {r.author} · {r.autosave ? 'Salvamento automático' : 'Revisão'} #{r.id}</option>)}
      </select></label>
      {!data.items.length && <p>Nenhuma revisão disponível.</p>}
      {data.pages>1 && <nav aria-label="Páginas de revisões" className={s.pagination}>
        <Button disabled={busy||page<=1} onClick={()=>{select(0);setPage(page-1);}}>Anterior</Button>
        <span>{page} de {data.pages}</span>
        <Button disabled={busy||page>=data.pages} onClick={()=>{select(0);setPage(page+1);}}>Próxima</Button>
      </nav>}
      {data.current && data.selected && <>
        {(Object.keys(labels) as (keyof Content)[]).map(key=><details key={key} open={data.current![key]!==data.selected![key]}>
          <summary>{labels[key]} · {data.current![key]===data.selected![key]?'igual':'alterado'}</summary>
          <h3>Atual</h3><p className={s.pre}>{data.current![key]||'Vazio'}</p>
          <h3>Na revisão</h3><p className={s.pre}>{data.selected![key]||'Vazio'}</p>
        </details>)}
        {data.restorable ? confirm ? <>
          <p>Substituir a versão salva por esta revisão? A restauração pode alterar o conteúdo publicado.</p>
          <div className={s.actions}><Button disabled={busy} onClick={()=>setConfirm(false)}>Cancelar</Button>
          <Button variant="danger" busy={busy} onClick={restore}>Confirmar restauração</Button></div>
        </> : <Button onClick={()=>setConfirm(true)}>Restaurar esta revisão</Button>
        : <p>A restauração está indisponível para este conteúdo ou para a política de revisões do site.</p>}
      </>}
      {error && <p role="alert">{error} <Button onClick={()=>{setError('');query.refetch();}}>Atualizar comparação</Button></p>}
    </>}
  </Dialog>;
}
