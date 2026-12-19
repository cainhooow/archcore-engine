// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, useLocation } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { Palette } from '../../src/shell/Palette';
import type { Screen } from '../../src/types';

const screens: Screen[] = [
  { id: 'pedidos', type: 'resource', label: 'Pedidos', module: 'Vendas', icon: 'package', nav: true, help: 'lista de pedidos', workspace: 'loja' },
  { id: 'cupons', type: 'resource', label: 'Cupons', module: 'Vendas', icon: 'tag', nav: true, help: 'descontos', workspace: 'loja' },
];
const Where = () => <i data-testid="where">{useLocation().pathname}</i>;
function mount(onClose = vi.fn(), open = true) {
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  qc.setQueryData(['schema'], { screens, preferences: { favorites: [{ id: 'cupons' }] } });
  const ui = (o: boolean) => <QueryClientProvider client={qc}><MemoryRouter><Where /><button type="button">trigger</button><Palette screens={screens} open={o} onClose={onClose} /></MemoryRouter></QueryClientProvider>;
  const r = render(ui(open)); return { ...r, onClose, reopen: (o: boolean) => r.rerender(ui(o)) };
}
beforeEach(() => { vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} }); Element.prototype.scrollIntoView = () => {}; vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response('{"items":[],"columns":[],"total":0}', { status: 200, headers: { 'content-type': 'application/json' } })))); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Palette: Base UI Dialog + command list', () => {
  it('is a labelled modal dialog, the search input is focused first', async () => {
    mount();
    const dlg = await screen.findByRole('dialog');
    expect(dlg.getAttribute('aria-labelledby')).toBeTruthy();
    expect(document.getElementById(dlg.getAttribute('aria-labelledby')!)?.textContent).toBe('Pesquisar no painel');
    await waitFor(() => expect(document.activeElement).toBe(screen.getByRole('combobox')));
    expect(document.querySelector('[data-slot="overlay"]')).not.toBeNull();
  });
  it('the command list still lists favorites and filters/selects with the keyboard', async () => {
    const { onClose } = mount(); await screen.findByRole('dialog');
    expect(screen.getByText('Favoritos')).toBeTruthy();
    const input = screen.getByRole('combobox');
    fireEvent.change(input, { target: { value: 'pedid' } });
    const opt = await screen.findByRole('option', { name: /Pedidos/ });
    fireEvent.keyDown(input, { key: 'Enter' });
    await waitFor(() => expect(screen.getByTestId('where').textContent).toBe('/pedidos'));
    expect(onClose).toHaveBeenCalled(); expect(opt).toBeTruthy();
  });
  it('Escape asks to close; the close button too; closed state renders nothing', async () => {
    const { onClose, reopen } = mount(); const dlg = await screen.findByRole('dialog');
    fireEvent.keyDown(dlg, { key: 'Escape' }); await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
    fireEvent.click(screen.getByRole('button', { name: 'Fechar busca' })); expect(onClose).toHaveBeenCalledTimes(2);
    reopen(false); await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
  });
});
