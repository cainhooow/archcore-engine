// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { act, renderHook } from '@testing-library/react';
import { useForm } from 'react-hook-form';
import { formResolver } from '../../src/schema';
import type { Field, Values } from '../../src/types';

const fields: Field[] = [
  { key: 'name', label: 'Nome', type: 'text', required: true },
  { key: 'mail', label: 'E-mail', type: 'email' },
  { key: 'price', label: 'Preço', type: 'money' },
  { key: 'manage', label: 'Estoque', type: 'boolean' },
  { key: 'qty', label: 'Qtd', type: 'integer', required: true, showIf: { manage: true } },
];
const setup = (initial: Values, creating = true) => renderHook(() => { const f = useForm<Values>({ defaultValues: initial, resolver: formResolver(fields, creating) }); void f.formState.errors; return f; });

describe('formResolver (paridade com o antigo zodResolver)', () => {
  it('trigger(campos) só marca erro nos campos pedidos, como no resolver anterior', async () => {
    const { result } = setup({ name: '', mail: 'x@', price: 'abc', manage: false, qty: '' });
    await act(async () => { await result.current.trigger(['name']); });
    expect(Object.keys(result.current.formState.errors)).toEqual(['name']);
    expect((result.current.formState.errors.name as any).message).toBe('Preencha este campo.');
  });
  it('handleSubmit bloqueia com todos os erros visíveis e não chama o envio', async () => {
    const { result } = setup({ name: '', mail: 'x@', price: 'abc', manage: false, qty: '' });
    let sent = false;
    await act(async () => { await result.current.handleSubmit(() => { sent = true; })(); });
    expect(sent).toBe(false);
    expect(Object.keys(result.current.formState.errors).sort()).toEqual(['mail', 'name', 'price']);
  });
  it('campo oculto não é exigido e passa a ser exigido quando a condição liga', async () => {
    const { result } = setup({ name: 'a', manage: false, qty: '' });
    let sent = 0; const go = () => result.current.handleSubmit(() => { sent++; })();
    await act(async () => { await go(); }); expect(sent).toBe(1);
    act(() => { result.current.setValue('manage', true); });
    await act(async () => { await go(); }); expect(sent).toBe(1);
    expect((result.current.formState.errors.qty as any).message).toBe('Preencha este campo.');
  });
  it('edição: campo obrigatório ausente (undefined) não bloqueia; vazio bloqueia', async () => {
    const { result } = setup({ name: 'a', manage: false }, false);
    let sent = 0; await act(async () => { await result.current.handleSubmit(() => { sent++; })(); }); expect(sent).toBe(1);
    act(() => { result.current.setValue('name', ''); });
    await act(async () => { await result.current.handleSubmit(() => { sent++; })(); }); expect(sent).toBe(1);
  });
  it('valores válidos seguem sem alteração para o envio', async () => {
    const { result } = setup({ name: 'Camisa', mail: 'a@b.co', price: '10,5', manage: false });
    let got: Values | null = null; await act(async () => { await result.current.handleSubmit((v) => { got = v; })(); });
    expect(got).toMatchObject({ name: 'Camisa', mail: 'a@b.co', price: '10,5' });
  });
});
