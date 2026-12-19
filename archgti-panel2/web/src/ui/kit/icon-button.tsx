import type { ComponentProps } from 'react';
import { cn } from './cn';

/** Alvo de toque de 44 px, usado no cabeçalho e nos cabeçalhos de página. */
export function IconButton({ className, ...props }: ComponentProps<'button'>) {
  return <button type="button" data-slot="icon-button" {...props} className={cn('relative inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-ink hover:bg-soft', className)} />;
}
export function Avatar({ name, className }: { name: string; className?: string }) {
  const parts = name.trim().split(/\s+/);
  const initials = (parts.length > 1 ? parts[0][0] + parts[parts.length - 1][0] : name.slice(0, 2)).toUpperCase();
  return <span data-slot="avatar" aria-hidden="true" className={cn('inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-tint text-xs font-bold text-accent', className)}>{initials}</span>;
}
