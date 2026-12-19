import { render, screen, fireEvent, cleanup } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import { createElement } from 'react';
import { FieldControl } from '../../src/ui/fields';

afterEach(() => { cleanup(); localStorage.clear(); });
const f = (type: string, storage: string) => ({ key: 'x', label: 'Medida', type, storage });

test('peso digitado em gramas é salvo em kg, com vírgula', () => {
  const on = vi.fn();
  render(createElement(FieldControl, { field: f('weight', 'kg'), value: "", onChange: on }));
  fireEvent.change(screen.getByLabelText('Medida'), { target: { value: '1050,5' } });
  expect(on).toHaveBeenLastCalledWith('1.0505');
});

test('0,35 m é salvo como 35 cm e trocar a unidade não muda o valor', () => {
  const on = vi.fn();
  render(createElement(FieldControl, { field: f('length', 'cm'), value: "", onChange: on }));
  fireEvent.change(screen.getByLabelText('Unidade de Medida'), { target: { value: 'm' } });
  fireEvent.change(screen.getByLabelText('Medida'), { target: { value: '0,35' } });
  expect(on).toHaveBeenLastCalledWith('35');
  expect(on).toHaveBeenCalledTimes(1);
});

test('valor já salvo é só exibido: abrir e trocar unidade não grava nada', () => {
  const on = vi.fn();
  render(createElement(FieldControl, { field: f('weight', 'kg'), value: "1.050", onChange: on }));
  expect((screen.getByLabelText('Medida') as HTMLInputElement).value).toBe('1050');
  fireEvent.change(screen.getByLabelText('Unidade de Medida'), { target: { value: 'kg' } });
  expect((screen.getByLabelText('Medida') as HTMLInputElement).value).toBe('1,05');
  expect(on).not.toHaveBeenCalled();
});
