import type { HTMLAttributes } from 'react';
import { cn } from './cn';

export function Card({ className, ...props }: HTMLAttributes<HTMLElement>) {
  return <section data-slot="card" className={cn('min-w-0 rounded-xl border border-line bg-surface p-4 text-ink', className)} {...props} />;
}
export const CardTitle = ({ children, aside }: { children: React.ReactNode; aside?: React.ReactNode }) => (
  <div data-slot="bar" className="mb-3 flex flex-wrap items-center justify-between gap-2">
    <h2 data-slot="title" className="text-sm font-bold">{children}</h2>
    {aside && <span data-slot="aside" className="text-xs text-muted">{aside}</span>}
  </div>
);
