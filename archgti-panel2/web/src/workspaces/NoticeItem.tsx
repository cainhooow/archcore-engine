import { Link } from 'react-router-dom';
import { Bell, ChartNoAxesColumn, CircleCheck, Megaphone, Package, ShieldAlert, ShoppingBag, Star, TriangleAlert, User } from 'lucide-react';
import { cn } from '../ui/kit/cn';
import { ago, type Notice } from './notifications';

const ICONS = { pedidos: ShoppingBag, pagamentos: CircleCheck, estoque: Package, clientes: User, avaliacoes: Star, marketing: Megaphone, resumo: ChartNoAxesColumn, sistema: ShieldAlert } as const;

/** Cartão do mockup: ícone por categoria, título, detalhe, tempo e ponto azul quando não lido. */
export function NoticeItem({ notice, onOpen }: { notice: Notice; onOpen: (n: Notice) => void }) {
  const Icon = notice.priority > 2 && notice.category === 'pagamentos' ? TriangleAlert : ICONS[notice.category as keyof typeof ICONS] ?? Bell;
  const tone = notice.priority > 2 || notice.category === 'estoque' ? 'bg-warn-bg text-warn' : notice.category === 'pagamentos' ? 'bg-good-bg text-good' : 'bg-tint text-accent';
  const body = <>
    <span className={cn('inline-flex size-10 shrink-0 items-center justify-center rounded-lg', tone)}><Icon className="size-5" aria-hidden="true" /></span>
    <span className="min-w-0 flex-1">
      <b className="block text-sm break-words">{notice.title}</b>
      {notice.body && <span className="block text-sm break-words text-muted">{notice.body}</span>}
      <span className="block text-xs text-muted">{ago(notice.created)}</span>
    </span>
    {!notice.read && <span className="mt-1 size-2 shrink-0 rounded-full bg-accent" role="img" aria-label="Não lida" />}
  </>;
  const className = cn('flex w-full min-h-16 items-start gap-3 rounded-xl p-3 text-left text-ink no-underline', notice.read ? 'bg-surface' : 'bg-tint/60');
  return notice.link
    ? <Link data-slot="notice" className={className} to={'/' + notice.link} onClick={() => onOpen(notice)}>{body}</Link>
    : <button type="button" data-slot="notice" className={className} onClick={() => onOpen(notice)}>{body}</button>;
}
