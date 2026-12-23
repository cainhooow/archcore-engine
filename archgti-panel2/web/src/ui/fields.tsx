import { useEffect, useId, useRef, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '../api';
import { defaults, visible } from '../schema';
import type { Field, Values } from '../types';
import { Button, Dialog, useToast } from './core';
import { FlowEditor } from './flow';
import { Rules } from './rules';
import s from './ui.module.css';

type Item = { id: number; label: string; image?: string };
type Props = { field: Field; value: any; onChange: (v: any) => void; id: string; invalid?: boolean };

const useLookup = (source: string, search: string, ids: number[] = []) => useQuery({
  queryKey: ['lookup', source, search, ids.join()],
  queryFn: () => api<{ items: Item[] }>(`/lookup/${source}?search=${encodeURIComponent(search)}&ids=${ids.join()}`),
  placeholderData: (previous) => previous,
});

export async function uploadFile(file: File): Promise<Item> {
  const form = new FormData();
  form.append('file', file);
  return api<Item>('/upload', 'POST', form);
}

function Lookup({ field, value, onChange, id }: Props) {
  const [search, setSearch] = useState('');
  const selected: number[] = field.multiple ? (value ?? []) : value ? [value] : [];
  const chosen = useLookup(field.source!, '', selected.length ? selected : [-1]);
  const results = useLookup(field.source!, search);
  const pick = (item: number) => { onChange(field.multiple ? [...new Set([...selected, item])] : item); setSearch(''); };
  const name = (v: number) => chosen.data?.items.find((i) => i.id === v)?.label ?? `#${v}`;
  const place = (item: number, at: number) => { const next = selected.filter((x) => x !== item); next.splice(at, 0, item); onChange(next); };
  return (
    <div>
      {field.sortable && field.multiple
        ? <ol className={s.ordered}>{selected.map((v, i) => (
          <li key={v} draggable onDragStart={(e) => e.dataTransfer.setData('text/x-item', String(v))} onDragOver={(e) => e.preventDefault()}
            onDrop={(e) => { e.preventDefault(); const from = Number(e.dataTransfer.getData('text/x-item')); if (selected.includes(from)) place(from, i); }}>
            <span>{i + 1}. {name(v)}</span>
            <button type="button" aria-label={`Fixar no topo: ${name(v)}`} title="Fixar no topo" disabled={i === 0} onClick={() => place(v, 0)}>⤒</button>
            <button type="button" aria-label={`Subir: ${name(v)}`} disabled={i === 0} onClick={() => place(v, i - 1)}>↑</button>
            <button type="button" aria-label={`Descer: ${name(v)}`} disabled={i === selected.length - 1} onClick={() => place(v, i + 1)}>↓</button>
            <button type="button" aria-label={`Remover: ${name(v)}`} onClick={() => onChange(selected.filter((x) => x !== v))}>✕</button>
          </li>))}</ol>
        : <ul className={s.chips}>{selected.map((v) => <li key={v}>{name(v)}<button type="button" aria-label="Remover" onClick={() => onChange(field.multiple ? selected.filter((x) => x !== v) : 0)}>✕</button></li>)}</ul>}
      <input id={id} type="search" placeholder="Digite para buscar…" value={search} onChange={(e) => setSearch(e.target.value)} />
      {search && results.isPlaceholderData && <p>Buscando…</p>}
      {search && !results.isPlaceholderData && <ul className={s.results}>{results.data?.items.map((i) => <li key={i.id}><button type="button" onClick={() => pick(i.id)}>{i.image && <img src={i.image} alt="" />}{i.label}</button></li>)}{results.data?.items.length === 0 && <li>Nada encontrado.</li>}</ul>}
    </div>
  );
}

function MediaPicker({ multiple, onPick, onClose }: { multiple: boolean; onPick: (ids: number[]) => void; onClose: () => void }) {
  const [search, setSearch] = useState('');
  const [picked, setPicked] = useState<number[]>([]);
  const [busy, setBusy] = useState(false);
  const list = useLookup('media', search);
  const client = useQueryClient();
  const toast = useToast();
  const send = async (files: FileList | null) => {
    if (!files?.length) return;
    setBusy(true);
    try {
      for (const file of Array.from(files)) {
        const item = await uploadFile(file);
        setPicked((p) => (multiple ? [...p, item.id] : [item.id]));
      }
      await client.invalidateQueries({ queryKey: ['lookup', 'media'] });
    } catch (e) { toast((e as Error).message, true); }
    setBusy(false);
  };
  return (
    <Dialog title="Escolher imagem" onClose={onClose} footer={<><Button onClick={onClose}>Cancelar</Button><Button variant="primary" disabled={!picked.length} onClick={() => onPick(picked)}>Usar seleção</Button></>}>
      <label className={s.upload}>{busy ? 'Enviando…' : 'Enviar arquivo'}<input type="file" accept="image/*" multiple={multiple} disabled={busy} onChange={(e) => send(e.target.files)} /></label>
      <label className={`${s.upload} ${s.camera}`}>Tirar foto<input type="file" accept="image/*" capture="environment" disabled={busy} onChange={(e) => send(e.target.files)} /></label>
      <input type="search" aria-label="Buscar na biblioteca" placeholder="Buscar na biblioteca" value={search} onChange={(e) => setSearch(e.target.value)} />
      <div className={s.mediaGrid}>
        {list.data?.items.map((i) => (
          <button type="button" key={i.id} aria-pressed={picked.includes(i.id)} aria-label={i.label || `Arquivo ${i.id}`}
            onClick={() => setPicked((p) => (p.includes(i.id) ? p.filter((x) => x !== i.id) : multiple ? [...p, i.id] : [i.id]))}>
            {i.image ? <img src={i.image} alt="" /> : <span>{i.label}</span>}
          </button>
        ))}
      </div>
    </Dialog>
  );
}

function Media({ field, value, onChange, id }: Props) {
  const multiple = field.type === 'gallery';
  const ids: number[] = multiple ? (value ?? []) : value ? [value] : [];
  const chosen = useLookup('media', '', ids.length ? ids : [-1]);
  const [open, setOpen] = useState(false);
  return (
    <div>
      <div className={s.thumbs}>{ids.map((v) => { const item = chosen.data?.items.find((i) => i.id === v); return (
        <figure key={v}>{item?.image ? <img src={item.image} alt={item.label} /> : <span>#{v}</span>}<button type="button" aria-label="Remover imagem" onClick={() => onChange(multiple ? ids.filter((x) => x !== v) : 0)}>✕</button></figure>
      ); })}</div>
      <Button id={id} onClick={() => setOpen(true)}>{multiple ? 'Adicionar fotos' : 'Escolher imagem'}</Button>
      {open && <MediaPicker multiple={multiple} onClose={() => setOpen(false)} onPick={(p) => { onChange(multiple ? [...new Set([...ids, ...p])] : p[0]); setOpen(false); }} />}
    </div>
  );
}

function Tags({ value, onChange, id }: Props) {
  const list: string[] = value ?? [];
  const [text, setText] = useState('');
  const ref = useRef(list);
  ref.current = list;
  const add = () => { const next = text.split(',').map((t) => t.trim()).filter(Boolean); if (next.length) onChange([...new Set([...ref.current, ...next])]); setText(''); };
  return (
    <div>
      <ul className={s.chips}>{list.map((t) => <li key={t}>{t}<button type="button" aria-label={`Remover ${t}`} onClick={() => onChange(list.filter((x) => x !== t))}>✕</button></li>)}</ul>
      <input id={id} value={text} placeholder="Digite e pressione Enter" onChange={(e) => setText(e.target.value)} onBlur={add}
        onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); add(); } }} />
    </div>
  );
}

function Repeater({ field, value, onChange }: Props) {
  const rows: Values[] = value ?? [];
  const set = (index: number, key: string, v: unknown) => onChange(rows.map((row, i) => (i === index ? { ...row, [key]: v } : row)));
  const move = (index: number, by: number) => { const next = [...rows]; const [row] = next.splice(index, 1); next.splice(index + by, 0, row!); onChange(next); };
  return (
    <div className={`${s.repeater} ${field.compact ? s.compact : ''}`}>
      {rows.map((row, index) => (
        <fieldset key={index} data-row={index} aria-label={field.compact ? `${field.label} ${index + 1}` : undefined}>
          {!field.compact && <legend>{field.label} {index + 1}</legend>}
          {field.fields!.filter((f) => visible(f, row)).map((f) => f.static
            ? <strong key={f.key} className={s.dayName}>{f.options?.find((o) => o.value === String(row[f.key] ?? ''))?.label ?? String(row[f.key] ?? '')}</strong>
            : <FieldControl key={f.key} field={f} value={row[f.key] ?? f.default} onChange={(v) => set(index, f.key, v)} />)}
          {!field.fixed && <div className={s.rowTools}>
            {field.sortable && <><Button variant="ghost" disabled={index === 0} aria-label="Subir" onClick={() => move(index, -1)}>↑</Button><Button variant="ghost" disabled={index === rows.length - 1} aria-label="Descer" onClick={() => move(index, 1)}>↓</Button></>}
            <Button variant="ghost" onClick={() => onChange(rows.filter((_, i) => i !== index))}>Remover</Button>
          </div>}
        </fieldset>
      ))}
      {!field.fixed && <Button onClick={() => { const row = defaults(field.fields!.filter((f) => !f.hidden), {}); onChange([...rows, row]); }}>Adicionar {field.label.toLowerCase()}</Button>}
      {field.fixed && !rows.length && !field.compact && <p>Nenhuma ainda. Salve os atributos e use “Gerar variações”.</p>}
    </div>
  );
}

// O valor que sai daqui é sempre o da unidade da loja; a unidade escolhida é só como a pessoa digita e lê (sem conversão dupla).
const SCALE = { weight: { g: 1, kg: 1000 }, length: { mm: 1, cm: 10, m: 1000 } } as const;
const br = (n: number) => String(Math.round(n * 1000) / 1000).replace('.', ',');
const num = (v: unknown) => Number(String(v ?? '').trim().replace(',', '.'));
function Measure({ field, value, onChange, id, invalid }: Props) {
  const kind = field.type === 'weight' ? 'weight' : 'length';
  const scale: Record<string, number> = SCALE[kind];
  const storage = field.storage ?? (kind === 'weight' ? 'kg' : 'cm');
  const per = scale[storage];
  const key = `archpanel-${kind}-unit`;
  const [unit, setUnit] = useState(() => { try { const u = localStorage.getItem(key); if (u && scale[u]) return u; } catch { /* sem armazenamento */ } return kind === 'weight' ? 'g' : 'cm'; });
  const [text, setText] = useState<string | null>(null);
  const stored = String(value ?? '');
  // base: gramas ou milímetros
  const base = stored === '' || !per || Number.isNaN(num(stored)) ? null : num(stored) * per;
  const shown = base === null ? stored : br(base / scale[unit]);
  const type = (raw: string) => {
    setText(raw);
    const n = num(raw);
    onChange(raw.trim() === '' || Number.isNaN(n) || n < 0 ? raw.trim() : String(Math.round((n * scale[unit] / per) * 1e6) / 1e6));
  };
  const pick = (u: string) => { setUnit(u); setText(null); try { localStorage.setItem(key, u); } catch { /* sem armazenamento */ } };
  if (!per) return <input id={id} inputMode="decimal" aria-invalid={invalid || undefined} value={stored} onChange={(e) => onChange(e.target.value)} />;
  const warn = base === null || base <= 0 ? '' : kind === 'weight'
    ? base > 5000 ? 'Mais de 5 kg é incomum para roupa ou calçado. Confira a unidade; se o pacote pesa mesmo isso, pode salvar.' : base < 30 ? 'Menos de 30 g é muito leve para um pacote. Confira a unidade.' : ''
    : base < 10 ? 'Menos de 1 cm: parece que a medida foi digitada em metros. Confira a unidade.' : base > 1000 ? 'Mais de 1 m: transportadoras costumam limitar esse tamanho. Confira a unidade; se for isso mesmo, pode salvar.' : '';
  return (<>
    <span style={{ display: 'flex', gap: 8 }}>
      <input id={id} inputMode="decimal" aria-invalid={invalid || undefined} style={{ flex: 1, minWidth: 0 }} value={text ?? shown} onChange={(e) => type(e.target.value)} onBlur={() => setText(null)} />
      <select aria-label={`Unidade de ${field.label}`} style={{ width: 'auto' }} value={unit} onChange={(e) => pick(e.target.value)}>{Object.keys(scale).map((u) => <option key={u} value={u}>{u}</option>)}</select>
    </span>
    {base !== null && <small>Será salvo como {br(base / per)} {storage}.</small>}
    {warn && <small className={s.error} role="status">{warn}</small>}
    {field.illustration === 'box' && <BoxDrawing />}
  </>);
}
function BoxDrawing() {
  return (
    <svg viewBox="0 0 200 120" width="200" height="120" role="img" aria-label="Pacote fechado: comprimento é o lado maior, largura a profundidade e altura de baixo para cima" style={{ fill: 'none', stroke: 'currentColor', strokeWidth: 1.5, maxWidth: '100%' }}>
      <path d="M20 45h110v50H20zM20 45l30-25h110l-30 25M160 20v50l-30 25" />
      <g style={{ fill: 'currentColor', stroke: 'none', fontSize: 11 }}><text x="40" y="112">comprimento</text><text x="140" y="104">largura</text><text x="165" y="48">altura</text></g>
    </svg>
  );
}

function Control(props: Props) {
  const { field, value, onChange, id, invalid } = props;
  const common = { id, 'aria-invalid': invalid || undefined };
  switch (field.type) {
    case 'weight': case 'length': return <Measure {...props} />;
    case 'readonly': return <output id={id} className={s.readonly}>{field.options?.find((o) => o.value === String(value))?.label ?? String(value ?? '')}</output>;
    case 'boolean': return <input {...common} type="checkbox" role="switch" checked={!!value} onChange={(e) => onChange(e.target.checked)} />;
    case 'textarea': return <textarea {...common} rows={4} value={value ?? ''} onChange={(e) => onChange(e.target.value)} />;
    case 'html': case 'json': return <textarea {...common} rows={8} className={s.code} value={value ?? ''} onChange={(e) => onChange(e.target.value)} />;
    case 'select': {
      const selected = field.options?.find((o) => o.value === String(value ?? ''))?.label ?? '';
      const compact = (label: string) => label.length > 24 ? label.slice(0, 23).trimEnd() + '…' : label;
      return <><select {...common} aria-describedby={selected.length > 24 ? `${id}-choice` : undefined} value={value ?? ''} onChange={(e) => onChange(e.target.value)}>{value !== undefined && value !== '' && !field.options!.some((o) => o.value === value) && <option value={value} disabled>{String(value)} (atual)</option>}{field.options!.map((o) => <option key={o.value} value={o.value} title={o.label}>{compact(o.label)}</option>)}</select>{selected.length > 24 && <small id={`${id}-choice`}>{selected}</small>}</>;
    }
    case 'multiselect': return (
      <div className={s.checks} id={id} role="group">{field.options!.map((o) => (
        <label key={o.value}><input type="checkbox" checked={(value ?? []).includes(o.value)} onChange={(e) => onChange(e.target.checked ? [...(value ?? []), o.value] : (value ?? []).filter((v: string) => v !== o.value))} />{o.label}</label>
      ))}{!field.options!.length && <span>Nenhuma opção cadastrada.</span>}</div>);
    case 'tags': return <Tags {...props} />;
    case 'lookup': return <Lookup {...props} />;
    case 'media': case 'gallery': return <Media {...props} />;
    case 'repeater': return <Repeater {...props} />;
    case 'rules': return <Rules value={value} onChange={onChange} options={field.rule!} />;
    case 'flow': return <FlowEditor id={id} value={value} onChange={onChange} options={field.flow!} />;
    default: {
      const types: Record<string, string> = { email: 'email', tel: 'tel', url: 'text', password: 'password', date: 'date', datetime: 'datetime-local', integer: 'text', number: 'text', money: 'text' };
      return <input {...common} type={types[field.type] ?? 'text'} inputMode={['money', 'number'].includes(field.type) ? 'decimal' : field.type === 'integer' ? 'numeric' : field.type === 'url' ? 'url' : /(phone|telefone|whatsapp|celular)$/i.test(field.key) ? 'tel' : /(postcode|cep|cpf|cnpj)/i.test(field.key) ? 'numeric' : undefined} autoComplete={field.type === 'password' ? 'new-password' : undefined} maxLength={field.max || undefined} value={field.type === 'money' ? String(value ?? '').replace('.', ',') : (value ?? '')} onChange={(e) => onChange(e.target.value)} />;
    }
  }
}

export function FieldControl({ field, value, onChange, error }: { field: Field; value: unknown; onChange: (v: unknown) => void; error?: string }) {
  const id = useId();
  // Grupos de botões não recebem <label for>, que substituiria o nome acessível do botão.
  const group = ['repeater', 'multiselect', 'media', 'gallery', 'rules', 'flow'].includes(field.type);
  return (
    <div {...(group ? { role: 'group', 'aria-labelledby': `${id}-label` } : {})} className={`${s.field} ${['repeater', 'html', 'multiselect', 'gallery', 'json', 'rules', 'flow'].includes(field.type) ? s.wide : ''} ${field.type === 'boolean' ? s.inline : ''}`} data-field={field.key}>
      {group ? <span className={s.label} id={`${id}-label`}>{field.label}</span> : <label htmlFor={id} className={s.label}>{field.label}{field.required && <span aria-hidden="true"> *</span>}</label>}
      <Control id={id} field={field} value={value} onChange={onChange} invalid={!!error} />
      {field.help && <small>{field.help}</small>}
      {error && <small className={s.error} role="alert">{error}</small>}
    </div>
  );
}

export function FieldList({ fields, values, onChange, errors, tabs }: { fields: Field[]; values: Values; onChange: (key: string, v: unknown) => void; errors: Record<string, string>; tabs?: boolean }) {
  const shown = fields.filter((f) => visible(f, values));
  const sections = [...new Set(shown.map((f) => f.section ?? ''))];
  const [tab, setTab] = useState('');
  const active = sections.includes(tab) ? tab : sections[0] ?? '';
  const failing = shown.filter((f) => errors[f.key]).map((f) => f.section ?? '');
  // Erro em outra aba: abre a aba antes de levar o foco.
  useEffect(() => { if (tabs && failing.length && !failing.includes(active)) setTab(failing[0]!); }, [errors]);
  // Leva o foco ao primeiro erro para quem navega por teclado.
  useEffect(() => { if (Object.keys(errors).length) document.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(); }, [errors, active]);
  return <>
    {tabs && <div className={s.tabs} role="tablist" aria-label="Seções">{sections.map((x) => <button key={x} type="button" role="tab" aria-selected={x === active} data-failing={failing.includes(x) || undefined} onClick={() => setTab(x)}>{x}</button>)}</div>}
    {sections.filter((x) => !tabs || x === active).map((section) => (
    <section key={section} className={s.section} role={tabs ? 'tabpanel' : undefined} aria-label={tabs ? section : undefined}>
      {section && !tabs && <h2>{section}</h2>}
      <div className={s.grid}>{shown.filter((f) => (f.section ?? '') === section).map((f) => <FieldControl key={f.key} field={f} value={values[f.key]} onChange={(v) => onChange(f.key, v)} error={errors[f.key]} />)}</div>
    </section>
  ))}</>;
}
