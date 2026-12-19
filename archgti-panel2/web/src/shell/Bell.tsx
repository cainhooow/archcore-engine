import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Popover } from '@base-ui/react/popover';
import { Bell as BellIcon } from 'lucide-react';
import { Empty, Failure, Skeleton } from '../ui/core';
import { IconButton } from '../ui/kit/icon-button';
import { NoticeItem } from '../workspaces/NoticeItem';
import { useMarkRead, useNotices } from '../workspaces/notifications';

export function Bell() {
  const [open, setOpen] = useState(false);
  const navigate = useNavigate();
  const query = useNotices('per_page=5');
  const mark = useMarkRead();
  const unread = query.data?.unread ?? 0;
  const button = (props: React.ButtonHTMLAttributes<HTMLButtonElement>) => (
    <IconButton {...props} className="relative" aria-label={unread ? `Notificações: ${unread} não lidas` : 'Notificações'}>
      <BellIcon className="size-5" aria-hidden="true" />
      {unread > 0 && <b aria-hidden="true" className="absolute top-1 right-1 min-w-4 rounded-full bg-accent px-1 text-center text-[10px] leading-4 text-accent-ink">{unread > 99 ? '99+' : unread}</b>}
    </IconButton>
  );
  // Celular: tela inteira. Computador: resumo suspenso com atalho para o histórico.
  if (matchMedia?.('(max-width: 900px)').matches) return button({ onClick: () => navigate('/notificacoes') });
  return (
    <Popover.Root open={open} onOpenChange={setOpen}>
      <Popover.Trigger render={button({})} />
      <Popover.Portal>
        <Popover.Positioner positionMethod="fixed" align="end" sideOffset={8} collisionPadding={8} className="z-50">
        <Popover.Popup aria-label="Notificações recentes" className="max-h-[70vh] w-96 overflow-auto rounded-xl border border-line bg-surface p-3 text-ink shadow-xl outline-none">
          <div className="flex items-center justify-between gap-2">
            <b>Notificações</b>
            <button type="button" data-slot="link" className="min-h-11 px-2 text-sm font-semibold text-accent disabled:opacity-40" disabled={!unread} onClick={() => mark({ all: true })}>Marcar como lidas</button>
          </div>
          {query.isError ? <Failure error={query.error} retry={() => query.refetch()} /> : !query.data ? <Skeleton /> : !query.data.items.length ? <Empty>Nenhum aviso por aqui.</Empty>
            : <div className="grid gap-2">{query.data.items.map((n) => <NoticeItem key={n.id} notice={n} onOpen={() => { if (!n.read) mark({ id: n.id }); setOpen(false); }} />)}</div>}
          <Link to="/notificacoes" className="block min-h-11 content-center text-center text-sm font-semibold" onClick={() => setOpen(false)}>Ver todas</Link>
        </Popover.Popup>
        </Popover.Positioner>
      </Popover.Portal>
    </Popover.Root>
  );
}
