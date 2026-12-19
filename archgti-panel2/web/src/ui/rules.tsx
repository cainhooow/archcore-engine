/* Condições com grupos E/OU (até 3 níveis), no formato do motor: {match, rules:[regra|grupo]}. */
import { Button } from './core';
import s from './ui.module.css';

export type RuleOptions = { fields: Record<string, { label: string; ops: Record<string, string>; type: string; help: string }>; values: Record<string, [string, string][]> };
export type Group = { match: 'all' | 'any'; rules: any[] };

const empty = (options: RuleOptions) => { const field = Object.keys(options.fields)[0]!; return { field, op: Object.keys(options.fields[field]!.ops)[0], value: '' }; };

export function Rules({ value, onChange, options, depth = 1 }: { value: Group | undefined; onChange: (g: Group) => void; options: RuleOptions; depth?: number }) {
  const group: Group = value?.rules ? value : { match: 'all', rules: [] };
  const set = (index: number, rule: unknown) => onChange({ ...group, rules: group.rules.map((r, i) => (i === index ? rule : r)) });
  const add = (rule: unknown) => onChange({ ...group, rules: [...group.rules, rule] });
  return (
    <div className={s.rules}>
      <label className={s.ruleMatch}>Atender
        <select data-rule="match" value={group.match} onChange={(e) => onChange({ ...group, match: e.target.value as Group['match'] })}><option value="all">todas as condições (E)</option><option value="any">qualquer condição (OU)</option></select>
      </label>
      {group.rules.map((rule, index) => {
        const remove = <Button variant="ghost" onClick={() => onChange({ ...group, rules: group.rules.filter((_, i) => i !== index) })}>Remover</Button>;
        if (rule.rules) return <fieldset key={index} data-group={index}><legend>Grupo</legend><Rules value={rule} onChange={(g) => set(index, g)} options={options} depth={depth + 1} />{remove}</fieldset>;
        const info = options.fields[rule.field];
        const choices = info ? options.values[info.type] : undefined;
        return (
          <div key={index} className={s.ruleRow} data-row={index}>
            <select aria-label="Informação" data-rule="field" value={rule.field} onChange={(e) => set(index, { field: e.target.value, op: Object.keys(options.fields[e.target.value]!.ops)[0], value: '' })}>
              {Object.entries(options.fields).map(([k, f]) => <option key={k} value={k}>{f.label}</option>)}
            </select>
            <select aria-label="Comparação" data-rule="op" value={rule.op} onChange={(e) => set(index, { ...rule, op: e.target.value })}>
              {Object.entries(info?.ops ?? {}).map(([k, label]) => <option key={k} value={k}>{label}</option>)}
            </select>
            {info?.type === 'none' ? <span /> : choices?.length ? (
              <select aria-label="Valor" data-rule="value" value={rule.value} onChange={(e) => set(index, { ...rule, value: e.target.value })}><option value="">Escolha…</option>{choices.map(([k, label]) => <option key={k} value={k}>{label}</option>)}</select>
            ) : <input aria-label="Valor" data-rule="value" inputMode={info?.type === 'number' ? 'decimal' : undefined} value={rule.value ?? ''} onChange={(e) => set(index, { ...rule, value: e.target.value })} />}
            {rule.field === 'received' && <input aria-label="Nos últimos (dias)" type="number" min={1} max={730} value={rule.days ?? 90} onChange={(e) => set(index, { ...rule, days: Number(e.target.value) })} />}
            {remove}
          </div>
        );
      })}
      <div className={s.rowTools}>
        <Button onClick={() => add(empty(options))}>Adicionar condição</Button>
        {depth < 3 && <Button variant="ghost" onClick={() => add({ match: 'any', rules: [empty(options)] })}>Adicionar grupo</Button>}
      </div>
    </div>
  );
}
