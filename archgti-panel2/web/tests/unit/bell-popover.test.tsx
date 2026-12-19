// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';

const mark = vi.fn();
vi.mock('../../src/workspaces/notifications', () => ({
  useNotices: () => ({ data: { unread: 2, items: [] }, isError: false, refetch: vi.fn() }),
  useMarkRead: () => mark,
}));
import { Bell } from '../../src/shell/Bell';

beforeEach(() => { vi.stubGlobal('matchMedia', () => ({ matches: false })); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); mark.mockClear(); });
const mount = () => render(<MemoryRouter><Bell /><button type="button">outside</button></MemoryRouter>);

describe('Bell popover (Base UI)', () => {
  it('trigger keeps the accessible name with unread count and toggles the popup', async () => {
    mount(); const t = screen.getByRole('button', { name: 'Notificações: 2 não lidas' });
    expect(t.getAttribute('aria-expanded')).toBe('false');
    fireEvent.click(t);
    const pop = await screen.findByLabelText('Notificações recentes');
    expect(t.getAttribute('aria-expanded')).toBe('true');
    expect(document.body.contains(pop)).toBe(true);
    expect(screen.getByText('Nenhum aviso por aqui.')).toBeTruthy();
  });
  it('mark all as read works from inside the popup', async () => {
    mount(); fireEvent.click(screen.getByRole('button', { name: /Notificações/ }));
    fireEvent.click(await screen.findByRole('button', { name: 'Marcar como lidas' }));
    expect(mark).toHaveBeenCalledWith({ all: true });
  });
  it('Escape closes and focus returns to the trigger; "Ver todas" closes it', async () => {
    mount(); const t = screen.getByRole('button', { name: /Notificações/ }); t.focus(); fireEvent.click(t);
    const pop = await screen.findByLabelText('Notificações recentes');
    fireEvent.keyDown(pop, { key: 'Escape' });
    await waitFor(() => expect(screen.queryByLabelText('Notificações recentes')).toBeNull());
    await waitFor(() => expect(document.activeElement).toBe(t));
    fireEvent.click(t); fireEvent.click(await screen.findByRole('link', { name: 'Ver todas' }));
    await waitFor(() => expect(screen.queryByLabelText('Notificações recentes')).toBeNull());
  });
});
