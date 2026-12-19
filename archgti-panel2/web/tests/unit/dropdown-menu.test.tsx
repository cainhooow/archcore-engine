// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import * as kit from '../../src/ui/kit/dropdown-menu';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuTrigger } from '../../src/ui/kit/dropdown-menu';

afterEach(cleanup);
const setup = (onSelect = vi.fn(), onTheme = vi.fn()) => render(
  <DropdownMenu>
    <DropdownMenuTrigger asChild><button type="button" aria-label="Conta">avatar</button></DropdownMenuTrigger>
    <DropdownMenuContent>
      <DropdownMenuLabel>Ana</DropdownMenuLabel>
      <DropdownMenuItem onSelect={onSelect}>Perfil</DropdownMenuItem>
      <DropdownMenuSeparator />
      <DropdownMenuRadioGroup value="light" onValueChange={onTheme}>
        <DropdownMenuRadioItem value="light">Clara</DropdownMenuRadioItem>
        <DropdownMenuRadioItem value="dark">Escura</DropdownMenuRadioItem>
      </DropdownMenuRadioGroup>
      <DropdownMenuItem asChild><a href="https://example.test/sair">Sair</a></DropdownMenuItem>
    </DropdownMenuContent>
  </DropdownMenu>);
const open = async () => { const t = screen.getByRole('button', { name: 'Conta' }); fireEvent.click(t); await screen.findByRole('menu'); return t; };

describe('DropdownMenu (Base UI) keeps the public contract of the Radix version', () => {
  it('exports the same parts', () => {
    expect(Object.keys(kit).sort()).toEqual(['DropdownMenu', 'DropdownMenuContent', 'DropdownMenuItem', 'DropdownMenuLabel', 'DropdownMenuRadioGroup', 'DropdownMenuRadioItem', 'DropdownMenuSeparator', 'DropdownMenuTrigger']);
  });
  it('asChild trigger keeps the consumer element and its label', async () => {
    setup(); const t = await open();
    expect(t.tagName).toBe('BUTTON'); expect(t.getAttribute('aria-label')).toBe('Conta'); expect(t.textContent).toBe('avatar');
    expect(t.getAttribute('aria-expanded')).toBe('true');
  });
  it('renders menu semantics, portal content, slots and checked radio', async () => {
    setup(); await open();
    expect(screen.getAllByRole('menuitem').length).toBe(2); // Perfil + Sair
    const radios = screen.getAllByRole('menuitemradio');
    expect(radios.map((r) => r.getAttribute('aria-checked'))).toEqual(['true', 'false']);
    expect(document.querySelector('[data-slot="dropdown"]')?.closest('[data-slot="dropdown-positioner"]')).not.toBeNull();
    expect(document.body.contains(screen.getByRole('menu'))).toBe(true);
  });
  it('onSelect fires on click and closes the menu', async () => {
    const onSelect = vi.fn(); setup(onSelect); await open();
    fireEvent.click(screen.getByRole('menuitem', { name: 'Perfil' }));
    expect(onSelect).toHaveBeenCalledTimes(1);
    await waitFor(() => expect(screen.queryByRole('menu')).toBeNull());
  });
  it('asChild item renders a real link', async () => {
    setup(); await open();
    const link = screen.getByRole('menuitem', { name: 'Sair' });
    expect(link.tagName).toBe('A'); expect(link.getAttribute('href')).toBe('https://example.test/sair');
  });
  it('radio selection reports the new value', async () => {
    const onTheme = vi.fn(); setup(vi.fn(), onTheme); await open();
    fireEvent.click(screen.getByRole('menuitemradio', { name: 'Escura' }));
    expect(onTheme.mock.calls[0][0]).toBe('dark');
  });
  it('Escape closes the menu and returns focus to the trigger; arrows move the highlight', async () => {
    setup(); const t = await open();
    fireEvent.keyDown(screen.getByRole('menu'), { key: 'ArrowDown' });
    await waitFor(() => expect(document.querySelector('[data-highlighted]')).not.toBeNull());
    fireEvent.keyDown(screen.getByRole('menu'), { key: 'Escape' });
    await waitFor(() => expect(screen.queryByRole('menu')).toBeNull());
    await waitFor(() => expect(document.activeElement).toBe(t));
  });
});
