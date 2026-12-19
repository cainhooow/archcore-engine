import { useEffect, useMemo, useState } from 'react';
import { useForm } from 'react-hook-form';
import { useBlocker, useLocation } from 'react-router-dom';
import { ApiError } from '../api';
import { changed, defaults, formResolver } from '../schema';
import type { Field, Values } from '../types';
import { Button, Dialog, useToast } from './core';
import { FieldList } from './fields';
import { evaluate, type Check } from './wizard';
import s from './ui.module.css';

const secret = (fields: Field[], key: string) => { const f = fields.find((x) => x.key === key); return f?.type === 'password' || /pass|secret|token|senha|key$/i.test(key) || !!f?.fields?.some((x) => x.type === 'password'); };
function readDraft(key: string, base: string): Values | null {
  try { const d = JSON.parse(sessionStorage.getItem(key) ?? 'null'); return d?.base === base ? d.values : null; } catch { return null; }
}

export function Form({ fields, values, creating, canSave, submitLabel = 'Salvar', onSubmit, tabs, publish, checks }: {
  fields: Field[]; values: Values; creating: boolean; canSave: boolean; submitLabel?: string; onSubmit: (data: Values) => Promise<void>; tabs?: boolean; publish?: boolean; checks?: Check[];
}) {
  // Só redefine quando os valores dos campos mudam: uma recarga após ação não apaga o que está sendo digitado.
  const initialKey = JSON.stringify(defaults(fields, values));
  const initial = useMemo<Values>(() => JSON.parse(initialKey), [initialKey]);
  const form = useForm<Values>({ defaultValues: initial, resolver: formResolver(fields, creating) });
  const [serverErrors, setServerErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  const toast = useToast();
  const [restored, setRestored] = useState(false);
  const draftKey = 'ap-draft:' + useLocation().pathname;
  // Rascunho para interrupções (ligação, troca de app, aba descartada). Segredos nunca são guardados.
  useEffect(() => {
    form.reset(initial); setServerErrors({}); setRestored(false);
    const draft = readDraft(draftKey, initialKey);
    if (draft) { for (const [k, v] of Object.entries(draft)) form.setValue(k, v, { shouldDirty: true }); setRestored(true); }
  }, [initial, form]);
  const current = form.watch();
  const dirty = Object.keys(changed(fields, initial, { ...initial, ...current })).length > 0;
  const blocker = useBlocker(({ currentLocation, nextLocation }) => dirty && !saving && currentLocation.pathname !== nextLocation.pathname);
  const diff = JSON.stringify(Object.fromEntries(Object.entries(changed(fields, initial, { ...initial, ...current })).filter(([k]) => !secret(fields, k))));
  const [touched, setTouched] = useState(false);
  useEffect(() => {
    if (diff !== '{}') { sessionStorage.setItem(draftKey, JSON.stringify({ base: initialKey, values: JSON.parse(diff) })); setTouched(true); }
    else if (touched) { sessionStorage.removeItem(draftKey); setRestored(false); }
  }, [diff]);
  useEffect(() => {
    if (!dirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    addEventListener('beforeunload', warn);
    return () => removeEventListener('beforeunload', warn);
  }, [dirty]);

  const clientErrors = Object.fromEntries(Object.entries(form.formState.errors).map(([k, v]) => [k, String((v as any)?.message ?? 'Revise.')]));
  const errors = useMemo(() => ({ ...serverErrors, ...clientErrors }), [serverErrors, JSON.stringify(clientErrors)]);
  const send = async (data: Values) => {
    setSaving(true);
    setServerErrors({});
    try {
      const payload = creating ? Object.fromEntries(Object.entries(data).filter(([, v]) => v !== '' && v !== 0)) : changed(fields, initial, data);
      for (const field of fields) if (field.type === 'readonly') delete payload[field.key];
      await onSubmit(payload);
      form.reset(data);
      sessionStorage.removeItem(draftKey);
    } catch (e) {
      if (e instanceof ApiError) setServerErrors(e.fields);
      toast((e as Error).message, true);
    } finally { setSaving(false); }
  };
  const submit = form.handleSubmit(send);

  const state = { ...initial, ...current };
  const results = checks ? evaluate(checks, state) : [];
  const pending = results.filter((c) => !c.ok);
  const unpublished = !!publish && state.status !== 'publish';
  const release = () => {
    if (pending.some((c) => c.level === 'required')) { toast('Resolva as pendências obrigatórias antes de publicar.', true); return; }
    // Só o envio leva a nova situação: se falhar, o rascunho continua rascunho.
    form.handleSubmit((data) => send({ ...data, status: 'publish' }))();
  };

  return (
    <form onSubmit={submit} noValidate>
      {results.length > 0 && (
        <details className={s.quality}>
          <summary><span>Qualidade do cadastro: {results.length - pending.length} de {results.length}</span><progress max={results.length} value={results.length - pending.length} /></summary>
          <ul className={s.review} aria-label="Pendências">{pending.map((c) => <li key={c.label} data-ok={false} data-level={c.level}><span aria-hidden>{c.level === 'required' ? '✕' : '!'}</span><div><strong>{c.label}</strong><small>{c.hint}</small></div></li>)}{!pending.length && <li data-ok>Nada pendente.</li>}</ul>
        </details>
      )}
      {restored && dirty && <p className={s.note} role="status">Recuperamos o que você tinha digitado. Falta salvar. <Button onClick={() => { sessionStorage.removeItem(draftKey); form.reset(initial); setRestored(false); }}>Descartar</Button></p>}
      <fieldset disabled={!canSave} className={s.bare}>
        <FieldList tabs={tabs} fields={fields} values={state} errors={errors}
          onChange={(key, v) => { form.setValue(key, v, { shouldDirty: true }); setServerErrors((x) => { const { [key]: _, ...rest } = x; return rest; }); form.clearErrors(key); }} />
      </fieldset>
      {canSave && fields.some((f) => f.type !== 'readonly') && (
        <div className={s.saveBar}>
          <span>{dirty ? 'Há alterações não salvas.' : ''}</span>
          {unpublished ? <div className={s.actions}>
            <Button type="submit" busy={saving} disabled={!creating && !dirty}>Salvar rascunho</Button>
            <Button variant="primary" busy={saving} onClick={release}>Publicar</Button>
          </div> : <Button variant="primary" type="submit" busy={saving} disabled={!creating && !dirty}>{submitLabel}</Button>}
        </div>
      )}
      {blocker.state === 'blocked' && (
        <Dialog title="Sair sem salvar?" onClose={() => blocker.reset()} footer={<><Button onClick={() => blocker.reset()}>Continuar editando</Button><Button variant="danger" onClick={() => { sessionStorage.removeItem(draftKey); blocker.proceed(); }}>Descartar alterações</Button></>}>
          <p>As alterações desta tela serão perdidas.</p>
        </Dialog>
      )}
    </form>
  );
}
