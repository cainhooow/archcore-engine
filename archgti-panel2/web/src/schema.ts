import type { Resolver } from 'react-hook-form';
import type { Field, Values } from './types';

export function visible(field: Field, values: Values): boolean {
  return !field.hidden && Object.entries(field.showIf ?? {}).every(([key, expected]) => (Array.isArray(expected) ? expected.includes(values[key]) : values[key] === expected));
}

const filled = (v: unknown) => !(v === undefined || v === null || v === '' || v === 0 || (Array.isArray(v) && v.length === 0));

/** Validação imediata no navegador; o servidor valida tudo de novo. Devolve a mensagem por campo (vazio = válido). */
export function validate(fields: Field[], creating: boolean, values: Values): Record<string, string> {
  const errors: Record<string, string> = {};
  for (const field of fields) {
    if (field.type === 'readonly' || !visible(field, values)) continue;
    const value = values[field.key];
    if (field.required && !filled(value) && (creating || value !== undefined)) { errors[field.key] = 'Preencha este campo.'; continue; }
    if (!filled(value) || typeof value !== 'string') continue;
    if (['number', 'money', 'integer'].includes(field.type) && Number.isNaN(Number(value.replace(',', '.')))) errors[field.key] = 'Informe um número.';
    else if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) errors[field.key] = 'E-mail inválido.';
  }
  return errors;
}

/** Resolver do react-hook-form sobre validate(): sem biblioteca de esquemas. */
export function formResolver(fields: Field[], creating: boolean): Resolver<Values> {
  return async (values) => {
    const found = validate(fields, creating, values);
    return Object.keys(found).length
      ? { values: {}, errors: Object.fromEntries(Object.entries(found).map(([k, message]) => [k, { type: 'validate', message }])) as never }
      : { values, errors: {} };
  };
}

/** Somente os campos alterados são enviados, para não regravar o que não foi tocado. */
export function changed(fields: Field[], initial: Values, current: Values): Values {
  const out: Values = {};
  for (const field of fields) {
    if (field.type === 'readonly') continue;
    if (JSON.stringify(initial[field.key] ?? null) !== JSON.stringify(current[field.key] ?? null)) out[field.key] = current[field.key];
  }
  return out;
}

export function defaults(fields: Field[], values: Values): Values {
  const out: Values = {};
  for (const field of fields) {
    if (field.type === 'readonly') { out[field.key] = values[field.key] ?? ''; continue; }
    out[field.key] = values[field.key] ?? field.default ?? (field.type === 'boolean' ? false : ['tags', 'multiselect', 'gallery', 'repeater'].includes(field.type) || (field.type === 'lookup' && field.multiple) ? []
      : field.type === 'select' ? (field.options?.[0]?.value ?? '') : field.type === 'media' || field.type === 'lookup' ? 0 : '');
  }
  return out;
}
