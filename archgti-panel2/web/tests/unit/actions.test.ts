import { afterEach, expect, it } from 'vitest';
import { createElement } from 'react';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { Actions } from '../../src/ui/actions';
import { ToastProvider } from '../../src/ui/core';
Object.defineProperty(HTMLDialogElement.prototype, 'showModal', { configurable: true, value() { this.setAttribute('open', ''); } });
const action = { id: 'gerar', label: 'Gerar', confirm: '', danger: false, bulk: false, fields: [] };
afterEach(cleanup);
it('preserva o campo Link no retorno de avaliação', async () => {
  render(createElement(ToastProvider, null, createElement(Actions, { actions: [action], run: async () => ({ secretLink: 'https://example.invalid/#token=qa' }), after: () => {} })));
  fireEvent.click(screen.getByRole('button', { name: 'Gerar' }));
  await waitFor(() => expect((screen.getByRole('textbox', { name: 'Link' }) as HTMLInputElement).value).toContain('#token=qa'));
});
it('credenciais de API têm diálogo e campo próprios', async () => {
  render(createElement(ToastProvider, null, createElement(Actions, { actions: [action], run: async () => ({ secret: 'ck_sintetico\ncs_sintetico' }), after: () => {} })));
  fireEvent.click(screen.getByRole('button', { name: 'Gerar' }));
  await waitFor(() => expect((screen.getByRole('textbox', { name: 'Informação gerada' }) as HTMLTextAreaElement).value).toContain('cs_sintetico'));
  expect(screen.queryByRole('textbox', { name: 'Link' })).toBeNull();
});
