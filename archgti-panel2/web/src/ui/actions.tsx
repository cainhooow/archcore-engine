import { useState } from 'react';
import { ApiError } from '../api';
import { defaults, validate } from '../schema';
import type { Action, Values } from '../types';
import { Button, Dialog, useToast } from './core';
import { FieldList } from './fields';
import s from './ui.module.css';

type Result = { message?: string; secretLink?: string; secret?: string; download?: { name: string; mime: string; base64: string }; done?: number; failed?: string[] };

export function Actions({ actions, run, after }: { actions: Action[]; run: (action: Action, values: Values, confirm: boolean) => Promise<Result>; after: () => void }) {
  const [open, setOpen] = useState<Action | null>(null);
  const [values, setValues] = useState<Values>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState('');
  const [secret, setSecret] = useState('');
  const [secretIsLink, setSecretIsLink] = useState(true);
  const toast = useToast();
  const execute = async (action: Action, data: Values) => {
    setBusy(action.id);
    try {
      const result = await run(action, data, !!action.confirm);
      if (result.failed?.length) toast(`${result.done} concluído(s). Falhas: ${result.failed.join('; ')}`, true);
      else toast(result.message ?? 'Concluído.');
      if (result.secretLink || result.secret) { setSecretIsLink(!!result.secretLink); setSecret(result.secretLink || result.secret || ""); }
      if (result.download) {
        const file = result.download;
        const bytes = Uint8Array.from(atob(file.base64), (c) => c.charCodeAt(0));
        const url = URL.createObjectURL(new Blob([bytes], { type: file.mime }));
        const link = document.createElement('a'); link.href = url; link.download = file.name; link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
      }
      setOpen(null);
      after();
    } catch (e) {
      if (e instanceof ApiError) setErrors(e.fields);
      toast((e as Error).message, true);
    }
    setBusy('');
  };
  const start = (action: Action) => {
    if (!action.confirm && !action.fields.length) return void execute(action, {});
    setValues(defaults(action.fields, {}));
    setErrors({});
    setOpen(action);
  };
  const submit = () => {
    const found = validate(open!.fields, true, values);
    if (Object.keys(found).length) return setErrors(found);
    void execute(open!, values);
  };
  return (
    <>
      {actions.length > 0 && <div className={s.actions}>{actions.map((a) => <Button key={a.id} variant={a.danger ? 'danger' : 'secondary'} busy={busy === a.id} onClick={() => start(a)}>{a.label}</Button>)}</div>}
      {open && (
        <Dialog title={open.label} onClose={() => setOpen(null)} footer={<><Button onClick={() => setOpen(null)}>Cancelar</Button><Button variant={open.danger ? 'danger' : 'primary'} busy={!!busy} onClick={submit}>Confirmar</Button></>}>
          {open.confirm && <p>{open.confirm}</p>}
          <FieldList fields={open.fields} values={values} errors={errors} onChange={(k, v) => setValues((x) => ({ ...x, [k]: v }))} />
        </Dialog>
      )}
      {secret && <Dialog title={secretIsLink ? "Link gerado" : "Informação exibida uma única vez"} onClose={() => setSecret('')}>{secretIsLink ? <input readOnly aria-label="Link" value={secret} onFocus={(e) => e.target.select()} /> : <textarea readOnly aria-label="Informação gerada" value={secret} onFocus={(e) => e.target.select()} />}</Dialog>}
    </>
  );
}
