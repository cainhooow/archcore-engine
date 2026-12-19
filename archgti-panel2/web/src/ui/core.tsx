import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import s from './ui.module.css';

const paths: Record<string, string> = {
  home: 'M3 11l9-8 9 8M5 10v10h14V10', box: 'M3 7l9-4 9 4-9 4-9-4zm0 0v10l9 4 9-4V7M12 11v10', cart: 'M3 4h2l2.5 12h11L21 7H6M9 20h.01M17 20h.01',
  users: 'M16 20a6 6 0 00-12 0M10 11a4 4 0 100-8 4 4 0 000 8zm10 9a5 5 0 00-4-5', ticket: 'M3 7h18v4a2 2 0 000 4v3H3v-3a2 2 0 000-4z',
  tag: 'M3 12V4h8l10 10-8 8zM7 8h.01', check: 'M4 12l5 5L20 6', page: 'M6 3h9l4 4v14H6zM9 12h6M9 16h6', chat: 'M4 5h16v11H9l-5 4z',
  menu: 'M4 6h16M4 12h16M4 18h16', image: 'M3 5h18v14H3zM3 16l5-5 5 5 3-3 5 5', mail: 'M3 6h18v12H3zM3 7l9 7 9-7', filter: 'M3 5h18l-7 8v6l-4-2v-4z',
  layout: 'M3 4h18v16H3zM3 10h18M9 10v10', send: 'M3 11l18-8-8 18-2-8z', flow: 'M5 5h6v4H5zM13 15h6v4h-6zM8 9v8h5', shield: 'M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z',
  chart: 'M4 20V10M10 20V4M16 20v-7M22 20H2', heart: 'M12 20S3 14 3 8.5A4.5 4.5 0 0112 6a4.5 4.5 0 019 2.500C21 14 12 20 12 20z', star: 'M12 3l3 6 6 1-4.500 4.500 1 6.500-5.500-3-5.500 3 1-6.500L3 10l6-1z',
  smile: 'M12 21a9 9 0 100-18 9 9 0 000 18zM8 14s1.500 2 4 2 4-2 4-2M9 9h.01M15 9h.01', gear: 'M12 15a3 3 0 100-6 3 3 0 000 6zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2',
  book: 'M4 4h7v16H4zM13 4h7v16h-7z', link: 'M10 14l4-4M8 12l-3 3a3 3 0 004 4l3-3M16 12l3-3a3 3 0 00-4-4l-3 3', store: 'M4 9l1-5h14l1 5M5 10v10h14V10M9 20v-6h6v6',
  pin: 'M12 21s-7-6-7-11a7 7 0 0114 0c0 5-7 11-7 11zM12 12a2 2 0 100-4 2 2 0 000 4z', tool: 'M14 6a4 4 0 015 5l-9 9-4-4 9-9z', lock: 'M6 11h12v10H6zM9 11V7a3 3 0 016 0v4',
  truck: 'M2 6h11v10H2zM13 9h5l3 3v4h-8zM6 18a2 2 0 100 .01M17 18a2 2 0 100 .01', plug: 'M9 3v5M15 3v5M6 8h12v3a6 6 0 01-12 0zM12 17v4', brush: 'M14 4l6 6-8 8-6-6zM6 12l-3 9 9-3', refresh: 'M20 12a8 8 0 11-2-5M20 4v5h-5', pulse: 'M3 12h4l3-8 4 16 3-8h4',
  list: 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01', external: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
};
export function Icon({ name }: { name: string }) {
  return <svg className={s.icon} viewBox="0 0 24 24" aria-hidden="true"><path d={paths[name] ?? paths.box} /></svg>;
}

/** Trilha de etapas no padrão do painel (.crumbs): cada etapa é um botão-link; a atual marca aria-current="step". `aside` fica à direita, na mesma linha. */
export function Steps<T extends string>({ label, items, value, onChange, aside }: { label: string; items: [T, string][]; value: T | ''; onChange: (v: T) => void; aside?: ReactNode }) {
  return (
    <div className={s.stepsRow}>
      <nav aria-label={label}>
        <ol className={s.steps}>{items.map(([v, l]) => <li key={v}><button type="button" className={s.stepBtn} aria-current={value === v ? 'step' : undefined} onClick={() => onChange(v)}>{l}</button></li>)}</ol>
      </nav>
      {aside}
    </div>
  );
}

export function Button({ variant = 'secondary', busy, children, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { variant?: 'primary' | 'secondary' | 'danger' | 'ghost'; busy?: boolean }) {
  return <button type="button" {...props} className={`${s.button} ${s[variant]} ${props.className ?? ''}`} disabled={props.disabled || busy} aria-busy={busy || undefined}>{busy ? 'Aguarde…' : children}</button>;
}

export function Dialog({ title, onClose, children, footer }: { title: string; onClose: () => void; children: ReactNode; footer?: ReactNode }) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    const opener = document.activeElement as HTMLElement | null;
    ref.current?.showModal?.();
    return () => opener?.focus?.();
  }, []);
  return (
    <dialog ref={ref} className={s.dialog} aria-label={title} onCancel={(e) => { e.preventDefault(); onClose(); }}>
      <header><h2>{title}</h2><Button variant="ghost" aria-label="Fechar" onClick={onClose}>✕</Button></header>
      <div className={s.dialogBody}>{children}</div>
      {footer && <footer>{footer}</footer>}
    </dialog>
  );
}

type Toast = { id: number; text: string; error: boolean };
const ToastContext = createContext<(text: string, error?: boolean) => void>(() => {});
export const useToast = () => useContext(ToastContext);
export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<Toast[]>([]);
  const push = useCallback((text: string, error = false) => {
    const id = Date.now() + Math.random();
    setItems((list) => [...list.slice(-3), { id, text, error }]);
    setTimeout(() => setItems((list) => list.filter((t) => t.id !== id)), error ? 9000 : 5000);
  }, []);
  return (
    <ToastContext.Provider value={push}>
      {children}
      <div className={s.toasts} aria-live="polite">{items.map((t) => <div key={t.id} role={t.error ? 'alert' : 'status'} className={`${s.toast} ${t.error ? s.toastError : ''}`}>{t.text}</div>)}</div>
    </ToastContext.Provider>
  );
}

export const Skeleton = () => <div className={s.skeleton} aria-busy="true" aria-label="Carregando"><span /><span /><span /><span /></div>;
export const Empty = ({ children }: { children: ReactNode }) => <div className={s.empty}>{children}</div>;
export function Failure({ error, retry }: { error: unknown; retry?: () => void }) {
  return <div className={s.failure} role="alert"><p>{error instanceof Error ? error.message : 'Algo deu errado.'}</p>{retry && <Button onClick={() => retry()}>Tentar de novo</Button>}</div>;
}
export function Status({ children }: { children: string }) {
  const tone = /^comprador|publicad|ativ[oa]|aprovad|conclu|consentiu|em uso|operacional|ligad/i.test(children) ? s.good : /rascunho|pendente|aguard|revis|pausad|atenção/i.test(children) ? s.warn : /cancel|falh|spam|lixeira|revogad|expirad|inativ/i.test(children) ? s.bad : '';
  return <span className={`${s.status} ${tone}`}>{children}</span>;
}
