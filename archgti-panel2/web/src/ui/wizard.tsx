import { useEffect, useMemo, useState } from 'react';
import { useForm } from 'react-hook-form';
import { ApiError } from '../api';
import { changed, defaults, formResolver } from '../schema';
import type { Field, Values } from '../types';
import { Button, useToast } from './core';
import { FieldList } from './fields';
import s from './ui.module.css';

export type Check = { label: string; field: string; sub?: string; level: 'required' | 'warn'; hint: string; showIf?: Record<string, unknown> };
export type Step = { id: string; title: string; intro: string; keys: string[]; tips?: string[]; showIf?: Record<string, unknown>; stage?: 'saved'; optional?: boolean; review?: boolean; checks?: Check[] };
export type WizardDef = { steps: Step[] };

const matches = (rule: Record<string, unknown> | undefined, values: Values) => Object.entries(rule ?? {}).every(([k, v]) => values[k] === v);
const filled = (v: unknown) => !(v === undefined || v === null || v === '' || v === 0 || v === '0' || (Array.isArray(v) && v.length === 0));

/** Passa a limpo o que falta: obrigatório bloqueia a publicação, aviso só orienta. */
export function evaluate(checks: Check[], values: Values) {
  return checks.filter((c) => matches(c.showIf, values)).map((c) => {
    const rows = values[c.field];
    const ok = c.sub ? Array.isArray(rows) && rows.length > 0 && rows.every((r) => filled((r as Values)[c.sub!])) : filled(values[c.field]);
    return { ...c, ok };
  });
}

export function Wizard({ fields, values, creating, def, startId, onSave, onDone }: {
  fields: Field[]; values: Values; creating: boolean; def: WizardDef; startId?: string;
  onSave: (payload: Values, next: string | null) => Promise<void>; onDone: () => void;
}) {
  const initialKey = JSON.stringify(defaults(fields, values));
  const initial = useMemo<Values>(() => JSON.parse(initialKey), [initialKey]);
  const form = useForm<Values>({ defaultValues: initial, resolver: formResolver(fields, creating) });
  const toast = useToast();
  const [saving, setSaving] = useState(false);
  const [serverErrors, setServerErrors] = useState<Record<string, string>>({});
  const [stepId, setStepId] = useState(startId ?? def.steps[0].id);
  useEffect(() => { form.reset(initial); }, [initial, form]);
  const current = { ...initial, ...form.watch() };
  const all = def.steps.filter((st) => matches(st.showIf, current));
  // Criando, só as etapas anteriores à primeira que exige o produto salvo (variações).
  const firstSaved = all.findIndex((st) => st.stage === 'saved');
  const flow = creating && firstSaved >= 0 ? all.slice(0, firstSaved) : all;
  const index = Math.max(0, flow.findIndex((st) => st.id === stepId));
  const step = flow[index];
  const last = index === flow.length - 1;
  const hasMoreAfterCreate = creating && firstSaved >= 0;
  const stepFields = fields.filter((f) => step.keys.includes(f.key)).map((f) => ({ ...f, section: '' }));
  const clientErrors = Object.fromEntries(Object.entries(form.formState.errors).map(([k, v]) => [k, String((v as any)?.message ?? 'Revise.')]));
  const errors = { ...serverErrors, ...clientErrors };
  const checks = step.review ? evaluate(step.checks ?? [], current) : [];
  const blocked = checks.some((c) => c.level === 'required' && !c.ok) && current.status === 'publish';
  const dirty = Object.keys(changed(fields, initial, current)).length > 0;
  useEffect(() => {
    if (!dirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    addEventListener('beforeunload', warn);
    return () => removeEventListener('beforeunload', warn);
  }, [dirty]);

  const payload = (data: Values) => {
    const out = creating ? Object.fromEntries(Object.entries(data).filter(([, v]) => v !== '' && v !== 0)) : changed(fields, initial, data);
    for (const f of fields) if (f.type === 'readonly') delete out[f.key];
    return out;
  };
  const persist = async (next: string | null) => {
    setSaving(true); setServerErrors({});
    try { await onSave(payload(form.getValues()), next); form.reset(form.getValues()); return true; }
    catch (e) {
      if (e instanceof ApiError) {
        setServerErrors(e.fields);
        const bad = def.steps.find((st) => Object.keys(e.fields).some((k) => st.keys.includes(k)));
        if (bad && flow.some((st) => st.id === bad.id)) setStepId(bad.id);
      }
      toast((e as Error).message, true);
      return false;
    } finally { setSaving(false); }
  };
  const go = (id: string) => { setStepId(id); scrollTo(0, 0); };
  const forward = async () => {
    if (!(await form.trigger(stepFields.map((f) => f.key)))) return;
    const next = flow[index + 1]?.id ?? (hasMoreAfterCreate ? all[firstSaved].id : null);
    if (creating) {
      if (!last) return go(next!);
      await persist(hasMoreAfterCreate ? all[firstSaved].id : null);
      return;
    }
    if (dirty && !(await persist(null))) return;
    if (last) onDone(); else go(next!);
  };
  const draft = async () => { if (await form.trigger(['name'])) await persist(null); };
  const label = last
    ? (hasMoreAfterCreate ? 'Criar produto e continuar' : creating || step.review ? (current.status === 'publish' ? 'Publicar produto' : 'Salvar produto') : 'Concluir')
    : 'Continuar';

  return (
    <div className={s.wizard} data-wizard={step.id}>
      <p className={s.wizardCount} aria-live="polite">Passo {index + 1} de {flow.length}{hasMoreAfterCreate ? '+' : ''}: <strong>{step.title}</strong></p>
      <div className={s.wizardBar} role="progressbar" aria-valuemin={1} aria-valuemax={flow.length} aria-valuenow={index + 1} aria-label="Progresso"><i style={{ width: `${((index + 1) / flow.length) * 100}%` }} /></div>
      <ol className={s.wizardSteps}>{flow.map((st, i) => (
        <li key={st.id}><button type="button" className={`${s.wizardStep} ${i === index ? s.current : ''} ${i < index ? s.done : ''}`} aria-current={i === index ? 'step' : undefined} disabled={i > index} onClick={() => go(st.id)}><b>{i < index ? '✓' : i + 1}</b>{st.title}</button></li>
      ))}</ol>
      <section className={s.card}>
        <h2>{step.title}{step.optional ? ' (opcional)' : ''}</h2>
        <p>{step.intro}</p>
        {(step.tips ?? []).length > 0 && <ul className={s.tips} aria-label="Dicas">{step.tips!.map((t) => <li key={t}>{t}</li>)}</ul>}
        <FieldList fields={stepFields} values={current} errors={errors}
          onChange={(key, v) => { form.setValue(key, v, { shouldDirty: true }); setServerErrors((x) => { const { [key]: _, ...rest } = x; return rest; }); form.clearErrors(key); }} />
        {step.review && (
          <ul className={s.review} aria-label="Conferência">{checks.map((c) => (
            <li key={c.label} data-ok={c.ok} data-level={c.level}><span aria-hidden>{c.ok ? '✓' : c.level === 'required' ? '✕' : '!'}</span><div><strong>{c.label}</strong>{!c.ok && <small>{c.hint}</small>}</div></li>
          ))}</ul>
        )}
        {blocked && <p role="alert" className={s.wizardAlert}>Resolva os itens obrigatórios (✕) ou salve como rascunho.</p>}
      </section>
      <div className={s.saveBar}>
        <div>{index > 0 && <Button onClick={() => go(flow[index - 1].id)}>Voltar</Button>}</div>
        <div className={s.wizardActions}>
          {creating && !step.review && <Button onClick={draft} busy={saving}>Salvar rascunho e sair</Button>}
          <Button variant="primary" onClick={forward} busy={saving} disabled={blocked}>{label}</Button>
        </div>
      </div>
    </div>
  );
}
