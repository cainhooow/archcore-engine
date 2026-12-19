// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { Command } from '../../src/ui/kit/command';

beforeEach(() => { Element.prototype.scrollIntoView = () => {}; });
afterEach(cleanup);

function Demo({ onPick, empty = false }: { onPick: (v: string) => void; empty?: boolean }) {
  const [t, setT] = useState('');
  return (
    <Command label="Buscar">
      <Command.Input value={t} onValueChange={setT} placeholder="buscar" />
      <Command.List>
        {!empty && <Command.Group heading="Grupo A"><Command.Item value="a" onSelect={() => onPick('a')}>Alfa</Command.Item><Command.Item value="b" onSelect={() => onPick('b')}>Beta</Command.Item></Command.Group>}
        {!empty && <Command.Group heading="Grupo B"><Command.Item value="c" onSelect={() => onPick('c')}>Gama</Command.Item></Command.Group>}
        {empty && <p>Nada encontrado</p>}
      </Command.List>
    </Command>
  );
}
const active = () => document.querySelector('[role="option"][aria-selected="true"]')?.textContent;

describe('Command (lista de comandos acessível)', () => {
  it('semântica ARIA: combobox controla um listbox, grupos rotulados, opção ativa em aria-activedescendant', () => {
    render(<Demo onPick={() => {}} />);
    const input = screen.getByRole('combobox'); const list = screen.getByRole('listbox');
    expect(input.getAttribute('aria-controls')).toBe(list.id);
    expect(screen.getAllByRole('group').map((g) => document.getElementById(g.getAttribute('aria-labelledby')!)?.textContent)).toEqual(['Grupo A', 'Grupo B']);
    const first = screen.getAllByRole('option')[0]!; expect(input.getAttribute('aria-activedescendant')).toBe(first.id); expect(active()).toBe('Alfa');
  });
  it('setas movem com volta ao fim e ao começo; Home e End saltam; foco permanece no campo', () => {
    render(<Demo onPick={() => {}} />); const input = screen.getByRole('combobox'); input.focus();
    fireEvent.keyDown(input, { key: 'ArrowDown' }); expect(active()).toBe('Beta');
    fireEvent.keyDown(input, { key: 'ArrowDown' }); expect(active()).toBe('Gama');
    fireEvent.keyDown(input, { key: 'ArrowDown' }); expect(active()).toBe('Alfa');
    fireEvent.keyDown(input, { key: 'ArrowUp' }); expect(active()).toBe('Gama');
    fireEvent.keyDown(input, { key: 'Home' }); expect(active()).toBe('Alfa');
    fireEvent.keyDown(input, { key: 'End' }); expect(active()).toBe('Gama');
    expect(document.activeElement).toBe(input);
  });
  it('Enter escolhe a opção ativa; clique e ponteiro funcionam', () => {
    const picks: string[] = []; render(<Demo onPick={(v) => picks.push(v)} />); const input = screen.getByRole('combobox');
    fireEvent.keyDown(input, { key: 'ArrowDown' }); fireEvent.keyDown(input, { key: 'Enter' });
    fireEvent.pointerMove(screen.getByText('Gama')); expect(active()).toBe('Gama'); fireEvent.click(screen.getByText('Gama'));
    expect(picks).toEqual(['b', 'c']);
  });
  it('durante composição de IME as teclas não movem nem escolhem', () => {
    const picks: string[] = []; render(<Demo onPick={(v) => picks.push(v)} />); const input = screen.getByRole('combobox');
    fireEvent.keyDown(input, { key: 'Enter', isComposing: true }); fireEvent.keyDown(input, { key: 'ArrowDown', isComposing: true });
    expect(picks).toEqual([]); expect(active()).toBe('Alfa');
  });
  it('lista vazia: sem opção ativa, sem aria-activedescendant e Enter não faz nada', () => {
    const picks: string[] = []; render(<Demo onPick={(v) => picks.push(v)} empty />); const input = screen.getByRole('combobox');
    fireEvent.keyDown(input, { key: 'Enter' }); expect(picks).toEqual([]); expect(input.getAttribute('aria-activedescendant')).toBeNull();
  });
});
