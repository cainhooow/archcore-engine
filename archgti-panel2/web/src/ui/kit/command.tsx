import { createContext, useCallback, useContext, useEffect, useId, useLayoutEffect, useRef, useState, type HTMLAttributes, type InputHTMLAttributes, type ReactNode } from 'react';

/** Lista de comandos acessível (combobox + listbox) para a paleta: setas com volta, Home/End, Enter e ponteiro. O foco permanece no campo; a opção ativa vai em aria-activedescendant. */
type Ctx = { listId: string; active: string; setActive: (id: string) => void; move: (to: 'next' | 'prev' | 'first' | 'last') => void; choose: () => void; register: () => void };
const Command_ = createContext<Ctx | null>(null);
const use = () => { const c = useContext(Command_); if (!c) throw new Error('Command.* fora de <Command>'); return c; };
const options = (root: HTMLElement | null) => Array.from(root?.querySelectorAll<HTMLElement>('[role="option"]:not([aria-disabled="true"])') ?? []);

function Root({ label, className, children }: { label: string; className?: string; children: ReactNode }) {
  const listId = useId(); const root = useRef<HTMLDivElement>(null); const [active, setActive] = useState(''); const [tick, setTick] = useState(0);
  const register = useCallback(() => setTick((n) => n + 1), []);
  // Mantém uma opção ativa: a primeira, ou a que continua existindo depois de a lista mudar.
  useLayoutEffect(() => { const list = options(root.current); if (!list.length) { if (active) setActive(''); return; } if (!list.some((o) => o.id === active)) setActive(list[0]!.id); });
  useEffect(() => { document.getElementById(active)?.scrollIntoView?.({ block: 'nearest' }); }, [active, tick]);
  const move = (to: 'next' | 'prev' | 'first' | 'last') => {
    const list = options(root.current); if (!list.length) return; const at = list.findIndex((o) => o.id === active);
    setActive(list[to === 'first' ? 0 : to === 'last' ? list.length - 1 : to === 'next' ? (at + 1) % list.length : (at - 1 + list.length) % list.length]!.id);
  };
  const choose = () => document.getElementById(active)?.click();
  return <Command_.Provider value={{ listId, active, setActive, move, choose, register }}><div ref={root} aria-label={label} className={className}>{children}</div></Command_.Provider>;
}
function Input({ value, onValueChange, onKeyDown, ...rest }: Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange'> & { value: string; onValueChange: (v: string) => void }) {
  const c = use();
  return <input {...rest} value={value} role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls={c.listId} aria-activedescendant={c.active || undefined} autoComplete="off" spellCheck={false}
    onChange={(e) => onValueChange(e.target.value)}
    onKeyDown={(e) => { onKeyDown?.(e); if (e.defaultPrevented || e.nativeEvent.isComposing) return;
      const key: Record<string, () => void> = { ArrowDown: () => c.move('next'), ArrowUp: () => c.move('prev'), Home: () => c.move('first'), End: () => c.move('last'), Enter: c.choose };
      if (key[e.key]) { e.preventDefault(); key[e.key]!(); } }} />;
}
const List = ({ className, children }: { className?: string; children: ReactNode }) => <div id={use().listId} role="listbox" className={className}>{children}</div>;
function Group({ heading, className, children }: { heading: string; className?: string; children: ReactNode }) {
  const id = useId();
  return <div role="group" aria-labelledby={id} className={className}><div id={id} data-slot="group-heading">{heading}</div>{children}</div>;
}
function Item({ value, onSelect, className, children, ...rest }: Omit<HTMLAttributes<HTMLDivElement>, 'onSelect'> & { value: string; onSelect: () => void }) {
  const c = use(); const id = useId(); const on = c.active === id;
  useEffect(() => { c.register(); }, []);
  return <div {...rest} id={id} role="option" aria-selected={on} data-selected={on} data-value={value} className={className} onPointerMove={() => c.setActive(id)} onClick={onSelect}>{children}</div>;
}
export const Command = Object.assign(Root, { Input, List, Group, Item });
