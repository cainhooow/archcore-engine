import { describe, expect, it } from 'vitest';
import { changed, defaults, validate, visible } from '../../src/schema';
import type { Field } from '../../src/types';

const fields: Field[] = [
  { key: 'name', label: 'Nome', type: 'text', required: true },
  { key: 'price', label: 'Preço', type: 'money' },
  { key: 'manage', label: 'Estoque', type: 'boolean' },
  { key: 'qty', label: 'Qtd', type: 'integer', required: true, showIf: { manage: true } },
  { key: 'mail', label: 'E-mail', type: 'email' },
  { key: 'ro', label: 'Fixo', type: 'readonly' },
];

describe('formulários', () => {
  it('exige campos visíveis e ignora os ocultos', () => {
    expect(Object.keys(validate(fields, true, { name: 'x', manage: false })).length === 0).toBe(true);
    expect(Object.keys(validate(fields, true, { name: 'x', manage: true })).length === 0).toBe(false);
    expect(Object.keys(validate(fields, true, { name: '' })).length === 0).toBe(false);
  });
  it('valida número com vírgula e e-mail', () => {
    expect(Object.keys(validate(fields, true, { name: 'x', price: '10,5' })).length === 0).toBe(true);
    expect(Object.keys(validate(fields, true, { name: 'x', price: 'abc' })).length === 0).toBe(false);
    expect(Object.keys(validate(fields, true, { name: 'x', mail: 'x@' })).length === 0).toBe(false);
  });
  it('envia somente o que mudou', () => {
    const initial = defaults(fields, { name: 'a', ro: 'z' });
    expect(changed(fields, initial, { ...initial, price: '2', ro: 'outro' })).toEqual({ price: '2' });
  });
  it('aplica condição de exibição', () => expect(visible(fields[3]!, { manage: true })).toBe(true));
});
