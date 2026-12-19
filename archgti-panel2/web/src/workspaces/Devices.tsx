import { useCallback, useEffect, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api, boot } from '../api';
import { Button, Failure, Skeleton, useToast } from '../ui/core';
import { Card } from '../ui/kit/card';

type Status = { supported: boolean; publicKey: string; devices: { id: string; label: string; last_ok: string; error: string }[]; sent?: number };
const bytes = (key: string) => Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
export const isIos = (ua: string, touch: number) => /iPad|iPhone|iPod/.test(ua) || (/Macintosh/.test(ua) && touch > 1);
const deviceName = () => (/Android/.test(navigator.userAgent) ? 'Celular Android' : isIos(navigator.userAgent, navigator.maxTouchPoints) ? 'iPhone ou iPad' : 'Computador');

const endpointId = async (endpoint: string) => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(endpoint))), (b) => b.toString(16).padStart(2, '0')).join('').slice(0, 24);
const within = <T,>(task: Promise<T>, message: string) => Promise.race([task, new Promise<never>((_, reject) => setTimeout(() => reject(new Error(message)), 45000))]);
const sameKey = (current: ArrayBuffer | null | undefined, wanted: Uint8Array) => !current || (current.byteLength === wanted.length && new Uint8Array(current).every((v, i) => v === wanted[i]));

/** A permissão só é pedida no toque do botão. Sem suporte ou negada, os avisos continuam no painel. */
export function Devices() {
  const client = useQueryClient();
  const toast = useToast();
  const query = useQuery({ queryKey: ['push'], queryFn: () => api<Status>('/push') });
  const [busy, setBusy] = useState(false);
  const capable = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const needsInstall = isIos(navigator.userAgent, navigator.maxTouchPoints) && !matchMedia('(display-mode: standalone)').matches;
  const [local, setLocal] = useState<{ id: string; permission: string }>({ id: '', permission: capable ? Notification.permission : '' });
  const inspect = useCallback(async () => {
    if (!capable) return;
    const registration = await navigator.serviceWorker.getRegistration(boot.base + '/');
    const subscription = await registration?.pushManager.getSubscription();
    setLocal({ id: subscription ? await endpointId(subscription.endpoint) : '', permission: Notification.permission });
  }, [capable]);
  useEffect(() => { inspect().catch(() => {}); }, [inspect]);
  const run = async (task: () => Promise<unknown>) => {
    setBusy(true);
    try { await task(); } catch (e) { toast((e as Error).message, true); }
    await inspect().catch(() => {});
    await client.invalidateQueries({ queryKey: ['push'] });
    setBusy(false);
  };
  const enable = () => run(async () => {
    let step = 'permissao';
    try {
      if ((await Notification.requestPermission()) !== 'granted') throw new Error('Permissão não concedida. Os avisos continuam aparecendo aqui no painel.');
      step = 'service-worker';
      const scope = boot.base + '/';
      await navigator.serviceWorker.register(scope + 'sw.js', { scope });
      const registration = await within(navigator.serviceWorker.ready, 'O navegador não ativou o serviço de avisos. Recarregue a página e tente de novo.');
      step = 'inscricao';
      const key = bytes(query.data!.publicKey);
      let subscription = await registration.pushManager.getSubscription();
      if (subscription && !sameKey(subscription.options?.applicationServerKey, key)) { await subscription.unsubscribe(); subscription = null; }
      subscription ??= await within(registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key }), 'O serviço de avisos do navegador não respondeu.');
      step = 'registro';
      await api('/push/subscribe', 'POST', { ...subscription.toJSON(), label: deviceName() });
      toast('Avisos ativados neste aparelho.');
    } catch (e) {
      const error = e as Error;
      api('/push/diag', 'POST', { step, error: `${error.name}: ${error.message}` }).catch(() => {});
      if (error.name === 'AbortError') throw new Error('O navegador não conseguiu contatar o serviço de avisos. No Brave, ligue “Usar serviços do Google para mensagens push”; depois tente de novo.');
      throw error;
    }
  });
  const remove = (id: string) => run(async () => {
    await api('/push/revoke', 'POST', { id });
    if (id === local.id) await (await (await navigator.serviceWorker.getRegistration(boot.base + '/'))?.pushManager.getSubscription())?.unsubscribe();
  });
  const test = () => run(async () => { const r = await api<Status>('/push/test', 'POST', {}); toast(r.sent ? 'Aviso de teste enviado.' : 'Nenhum aparelho recebeu o teste.', !r.sent); });
  const registered = query.data?.devices.find((d) => d.id === local.id);
  return (
    <Card className="grid gap-2">
      <h2>Avisos no aparelho</h2>
      {query.isError ? <Failure error={query.error} retry={() => query.refetch()} /> : !query.data ? <Skeleton /> : (
        <>
          {needsInstall && <p data-slot="text" className="text-sm text-muted">No iPhone: abra no Safari, toque em <b>Compartilhar</b> e em <b>Adicionar à Tela de Início</b>. Depois abra o ArchPanel pelo ícone e volte aqui.</p>}
          {!query.data.supported || (!capable && !needsInstall) ? <p data-slot="text" className="text-sm text-muted">Este navegador não recebe avisos no aparelho. Eles continuam aqui no painel.</p>
            : capable && Notification.permission === 'denied' ? <p data-slot="text" className="text-sm text-muted">As notificações estão bloqueadas nas configurações do navegador.</p>
            : capable && (
              <>
                <ul data-slot="text" className="text-sm text-muted" aria-label="Situação deste aparelho">
                  <li>Permissão do navegador: <b>{local.permission === 'granted' ? 'concedida' : 'não pedida'}</b></li>
                  <li>Inscrição neste aparelho: <b>{local.id ? 'criada' : 'não criada'}</b></li>
                  <li>Registro no servidor: <b>{registered ? 'feito' : 'não feito'}</b></li>
                  <li>Entrega: <b>{registered?.error || (registered?.last_ok ? 'último envio aceito' : 'ainda não confirmada')}</b></li>
                </ul>
                {registered && local.permission === 'granted' ? <p role="status" className="text-sm">Avisos ativos neste aparelho.</p>
                  : <Button variant="primary" busy={busy} onClick={enable}>{local.permission === 'granted' ? 'Concluir ativação' : 'Ativar neste aparelho'}</Button>}
              </>
            )}
          {query.data.devices.map((d) => (
            <div key={d.id} data-slot="row" className="flex items-center justify-between gap-3 border-b border-line py-2 text-sm">
              <span className="min-w-0">{d.label}<small className="block text-muted">{d.error || (d.last_ok ? 'Último envio: ' + new Date(d.last_ok).toLocaleString('pt-BR') : 'Ainda sem envios')}</small></span>
              <Button disabled={busy} aria-label={`Remover ${d.label}`} onClick={() => remove(d.id)}>Remover</Button>
            </div>
          ))}
          {query.data.devices.length > 0 && <Button disabled={busy} onClick={test}>Enviar aviso de teste</Button>}
        </>
      )}
    </Card>
  );
}
