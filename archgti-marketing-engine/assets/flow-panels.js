/* Painéis do editor: catálogo, ajuda dos blocos, simulação, diagnóstico e "Entenda esta automação". */
(() => {
'use strict';
const plain = (s) => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
const STATE = { current: '▶ Executando', done: '✓ Executado', waiting: '⏸ Aguardando', blocked: '⛔ Bloqueado', failed: '✕ Falhou', stopped: '■ Encerrou aqui', ignored: '⤼ Ignorado', next: '… Próximo' };

/* ---------- catálogo de componentes ---------- */
function catalog(ctx, { onPick, onNote }) {
  const { h, opt, icon } = ctx;
  const entries = Object.entries(opt.components).filter(([t]) => t !== 'trigger')
    .map(([type, c]) => ({ type, label: c.label, short: c.short, category: c.category, aliases: c.aliases }))
    .concat(opt.shortcuts);
  const list = h('div', { class: 'agf-catalog' });
  const draw = (term = '') => {
    const q = plain(term);
    const groups = Object.entries(opt.categories).map(([key, title]) => {
      const items = entries.filter((e) => e.category === key && (!q || plain(`${e.label} ${e.short} ${e.aliases}`).includes(q)));
      return items.length ? h('div', { role: 'group', 'aria-label': title }, h('h3', {}, title), items.map((e) => h('button', { type: 'button', role: 'menuitem', 'data-type': e.type, 'data-label': e.label, onclick: () => onPick(e.type, e.props) },
        icon(e.type), h('span', { class: 'agf-text' }, h('strong', {}, e.label), h('span', {}, e.short))))) : null;
    }).filter(Boolean);
    const note = onNote && (!q || plain('anotacao nota comentario').includes(q)) ? h('button', { type: 'button', role: 'menuitem', 'data-type': 'note', onclick: onNote }, h('span', { class: 'agf-text' }, h('strong', {}, 'Anotação'), h('span', {}, 'Texto no canvas. Não faz parte da execução.'))) : null;
    list.replaceChildren(...groups, ...(note ? [note] : []));
    if (!list.children.length) list.append(h('p', { class: 'agf-hint' }, 'Nenhum componente encontrado.'));
  };
  draw();
  return [h('input', { type: 'search', class: 'agf-search', placeholder: 'Buscar componente…', 'aria-label': 'Buscar componente', oninput: (e) => draw(e.target.value) }), list];
}

/* ---------- ajuda no painel de propriedades ---------- */
function help(ctx, node) {
  const { h, opt } = ctx;
  const c = opt.components[node.type];
  const t = node.type === 'trigger' ? opt.triggers[node.props.event] : null;
  const line = (title, text) => (text ? h('p', {}, h('strong', {}, title + ': '), text) : null);
  return h('div', { class: 'agf-help' }, h('p', {}, t ? t.detail : c.short),
    h('details', {}, h('summary', {}, 'Como funciona e exemplo'),
      line('O que faz', c.detail), line('Quando usar', c.when), line('Exemplo', t ? t.phrase + '.' : c.example), line('Recebe', c.input), line('Entrega', c.output),
      line('Efeito', c.effects), line('Consentimento', c.consent), line('Se algo falhar', c.failure), line('Novas tentativas', c.retry),
      line('Precisa de', [...new Set([...c.requires, ...(t ? t.requires : [])])].join(', ')),
      line('Na simulação', c.simulation === 'pure' ? 'avaliado com os dados do cenário.' : 'o efeito é apenas registrado, nada é executado.'),
      c.params.map((p) => line(p.label + (p.required ? ' (obrigatório)' : ''), p.help))));
}

/* ---------- diagnóstico ---------- */
async function diagnostics(ctx) {
  const { h, btn, api, cfg } = ctx;
  await ctx.save();
  const r = await api(`/workflows/${cfg.id}/diagnostics`);
  const group = (title, items, cls) => [h('h3', {}, `${title} (${items.length})`), items.length ? h('ul', { class: 'agf-history ' + cls }, items.map((i) => h('li', {}, h('span', {}, i.message), i.node ? btn('Ver bloco', () => ctx.focus(i.node)) : null))) : h('p', { class: 'agf-hint' }, 'Nada aqui.')];
  return [h('h2', {}, 'Diagnóstico'), h('p', { class: 'agf-hint' }, r.errors.length ? 'Corrija os erros para publicar.' : 'A estrutura permite publicar. Os alertas falam sobre a operação e não bloqueiam.'),
    ...group('Erros que impedem publicar', r.errors, 'agf-diag-error'), ...group('Alertas', r.warnings, 'agf-diag-warning'), ...group('Informações', r.info, 'agf-diag-info')];
}

/* ---------- entenda esta automação ---------- */
async function explain(ctx) {
  const { h, btn, api, cfg } = ctx;
  await ctx.save();
  const r = await api(`/workflows/${cfg.id}/explain`);
  const steps = (list) => h('ol', { class: 'agf-steps' }, list.map((s) => h('li', { value: s.number || null },
    s.title ? h('strong', {}, s.title + ' — ') : null, s.node ? btn(s.text, () => ctx.focus(s.node), { class: 'button-link' }) : h('span', {}, s.text),
    s.description ? h('p', { class: 'agf-hint' }, s.description) : null,
    s.yes ? h('div', { class: 'agf-path' }, h('em', {}, 'Se sim:'), steps(s.yes), h('em', {}, 'Se não:'), steps(s.no)) : null)));
  return [h('h2', {}, 'Entenda esta automação'), h('p', { class: 'agf-summary' }, r.summary), h('h3', {}, 'Passo a passo'), steps(r.steps),
    ...r.sections.flatMap(([title, items]) => [h('h3', {}, title), h('ul', { class: 'agf-bullets' }, items.map((i) => h('li', {}, i)))])];
}

/* ---------- simulação ---------- */
function simulator(ctx) {
  const { h, btn, select, field, api, cfg, guard } = ctx;
  let schema = null, outdated = false, values = {}, revision = 'draft', scenarioId = 0, result = null, cursor = 0, timer = null, inspected = -1, stale = false;
  const root = h('div', { class: 'agf-sim' });
  const stop = () => { clearInterval(timer); timer = null; };

  const marks = () => {
    const nodes = {}, edges = {};
    if (!result) return ctx.mark(null);
    const done = cursor >= result.executed;
    result.steps.slice(0, cursor).forEach((s, i) => {
      let state = s.status === 'waited' ? (i === cursor - 1 && !done ? 'waiting' : 'done') : s.status;
      if (state === 'done' && i === cursor - 1 && !done) state = 'current';
      nodes[s.node] = state;
      const after = result.steps[i + 1];
      if (i + 1 < cursor && after && after.node !== s.node) edges[s.node + ':' + (s.branch || 'next')] = 'taken';
      if (s.branch) edges[s.node + ':' + (s.branch === 'yes' ? 'no' : 'yes')] = 'skipped';
    });
    if (!done && result.steps[cursor] && !nodes[result.steps[cursor].node]) nodes[result.steps[cursor].node] = 'next';
    if (done) for (const id of result.ignored) nodes[id] = 'ignored';
    ctx.mark({ nodes, edges });
  };

  async function load() {
    if (revision === 'draft') await ctx.save();
    schema = await api(`/workflows/${cfg.id}/simulation`, { query: { revision } });
    outdated = false;
    values = { ...schema.defaults, ...values };
    draw();
  }
  async function run() {
    stop();
    // O fluxo mudou: os campos relevantes podem ser outros.
    if (outdated) await load();
    else if (revision === 'draft') await ctx.save();
    result = await api(`/workflows/${cfg.id}/simulation`, { method: 'POST', body: { revision, scenario: values } });
    cursor = 0; inspected = -1; stale = false;
  }
  const show = (n) => { cursor = Math.max(0, Math.min(result.executed, n)); inspected = cursor - 1; marks(); draw(); };
  const withRun = (fn) => guard(async () => { if (!result) await run(); fn(); });
  const nextStop = () => { let i = cursor; while (i < result.executed && result.steps[i].status !== 'waited') i++; return Math.min(result.executed, i + 1); };

  function input(def) {
    const set = (v) => { values[def.key] = v; result = null; stop(); ctx.mark(null); };
    const v = values[def.key];
    let control;
    if (def.options) control = select(def.options, v, (x) => { set(x); draw(); }, def.label);
    else control = h('input', { type: { int: 'number', number: 'number', datetime: 'datetime-local' }[def.type] || 'text', step: def.type === 'number' ? 'any' : null, min: def.type === 'int' || def.type === 'number' ? 0 : null,
      value: Array.isArray(v) ? v.join(', ') : v, oninput: (e) => set(e.target.value), onchange: () => draw() });
    return h('label', { class: 'agf-field' }, h('span', {}, def.label), control, def.help ? h('small', {}, def.help) : null);
  }

  function scenarioBar() {
    const saved = schema.scenarios;
    const store = (id, ask) => guard(async () => {
      const current = saved.find((s) => s.id === scenarioId);
      const name = ask || !id ? prompt('Nome do cenário', current ? current.name + (id ? '' : ' (cópia)') : '') : current.name;
      if (!name) return;
      const r = await api('/scenarios', { method: 'POST', body: { id, name, data: values } });
      schema.scenarios = r.scenarios; scenarioId = r.id; ctx.say('Cenário salvo.'); draw();
    });
    return [
      field('Cenário pronto', select([['', 'Escolha…'], ...schema.presets.map((p) => [p.key, p.label])], '', (key) => {
        const p = schema.presets.find((x) => x.key === key);
        if (!p) return;
        values = { ...schema.defaults, first_name: values.first_name, ...p.values }; result = null; scenarioId = 0; ctx.mark(null); draw();
      }, 'Cenário pronto')),
      field('Cenários salvos', select([[0, saved.length ? 'Escolha…' : 'Nenhum ainda'], ...saved.map((s) => [s.id, s.name])], scenarioId, (id) => {
        scenarioId = +id; const s = saved.find((x) => x.id === scenarioId);
        if (s) { values = { ...schema.defaults, ...s.data }; result = null; ctx.mark(null); }
        draw();
      }, 'Cenários salvos')),
      h('div', { class: 'agf-actions' },
        btn(scenarioId ? 'Salvar alterações' : 'Salvar cenário', store(scenarioId, false)),
        scenarioId ? btn('Renomear', store(scenarioId, true)) : null,
        scenarioId ? btn('Duplicar', store(0, true)) : null,
        scenarioId ? btn('Excluir cenário', guard(async () => { if (!confirm('Excluir o cenário salvo?')) return; schema.scenarios = (await api('/scenarios/' + scenarioId, { method: 'DELETE' })).scenarios; scenarioId = 0; draw(); })) : null),
    ];
  }

  function preview(m) {
    return h('div', { class: 'agf-mail' }, h('h3', {}, 'Prévia do e-mail simulado'),
      h('p', {}, h('strong', {}, m.subject)), h('p', { class: 'agf-hint' }, `De: ${m.from} · Para: ${m.recipient} (fictício)${m.reply_to ? ' · Resposta: ' + m.reply_to : ''}`),
      h('p', { class: m.decision ? 'agf-error' : 'agf-ok' }, m.decision ? 'Não seria enviada: ' + m.decision : 'Autorização: o contato poderia receber.'),
      m.html ? h('iframe', { sandbox: '', srcdoc: m.html, title: 'Prévia do e-mail: ' + m.subject, loading: 'lazy' }) : null,
      h('p', { class: 'agf-hint' }, 'Descadastro: ' + m.unsubscribe),
      m.unresolved.length ? h('p', { class: 'agf-error' }, 'Variáveis sem valor: ' + m.unresolved.join(', ')) : null,
      h('details', {}, h('summary', {}, 'Texto simples, variáveis e links'), h('pre', {}, m.text),
        h('ul', { class: 'agf-bullets' }, Object.entries(m.variables).map(([k, v]) => h('li', {}, `${k}: ${v}`))),
        h('p', { class: 'agf-hint' }, 'Links desativados na prévia:'), h('ul', { class: 'agf-bullets' }, m.links.map((l) => h('li', {}, l)))));
  }

  function inspector() {
    const s = result.steps[inspected];
    if (!s) return null;
    const pairs = (o) => h('dl', { class: 'agf-data' }, Object.entries(o).flatMap(([k, v]) => [h('dt', {}, k), h('dd', {}, v)]));
    const mail = result.messages.find((m) => m.node === s.node);
    return h('section', { class: 'agf-inspector', 'aria-label': 'Inspetor do passo' }, h('h3', {}, `Passo ${inspected + 1}: ${s.label}`),
      h('p', {}, s.summary), h('p', { class: 'agf-hint' }, `${s.kind} · ${s.at}`),
      s.output ? h('p', {}, h('strong', {}, 'Resultado: '), s.output) : null,
      s.branch ? h('p', {}, h('strong', {}, 'Caminho escolhido: '), s.branch === 'yes' ? 'Sim' : 'Não') : null,
      s.evaluated.length ? h('ul', { class: 'agf-bullets' }, s.evaluated.map((e) => h('li', {}, e.text))) : null,
      s.effect ? h('p', {}, h('strong', {}, 'Efeito que aconteceria: '), s.effect) : null,
      s.reason ? h('p', {}, h('strong', {}, 'Motivo: '), s.reason) : null,
      s.wait ? h('p', {}, h('strong', {}, 'Espera virtual: '), duration(s.wait)) : null,
      s.attempt ? h('p', {}, h('strong', {}, 'Tentativa: '), String(s.attempt)) : null,
      h('details', {}, h('summary', {}, 'Dados de entrada'), pairs(s.input)),
      mail && s.type === 'send' && s.status === 'done' ? preview(mail) : null);
  }
  const duration = (sec) => (sec >= 86400 ? `${+(sec / 86400).toFixed(1)} dia(s)` : sec >= 3600 ? `${+(sec / 3600).toFixed(1)} h` : `${Math.round(sec / 60)} min`);

  function report() {
    const list = (title, items) => (items.length ? [h('h3', {}, title), h('ul', { class: 'agf-bullets' }, items.map((i) => h('li', {}, i)))] : []);
    const i = result.isolation;
    return h('section', { class: 'agf-report', 'aria-label': 'Relatório da simulação' }, h('h3', {}, 'Resultado da simulação'),
      h('dl', { class: 'agf-data' }, [['Automação', result.automation], ['Versão', result.revision], ['Gatilho', `${result.trigger.label}: ${result.trigger.fired ? 'aconteceu' : 'não aconteceu'}. ${result.trigger.reason}`],
        ['Situação final', result.final.label + (result.final.detail ? ' (' + result.final.detail + ')' : '')], ['Passos executados', String(result.executed)], ['Blocos ignorados', String(result.ignored.length)],
        ['Tempo virtual', `${result.elapsed_label || '0'} · de ${result.started} a ${result.ended} (${result.timezone})`], ['Mensagens simuladas', String(result.messages.length)]].flatMap(([k, v]) => [h('dt', {}, k), h('dd', {}, v)])),
      ...list('Efeitos simulados', result.effects.map((e) => `${e.at} · ${e.text}`)),
      ...list('Bloqueios de autorização', result.blocks), ...list('Falhas', result.failures), ...list('Avisos', result.warnings), ...list('Dependências', result.requires),
      h('div', { class: 'agf-isolation' }, h('p', {}, `Mensagens reais enviadas: ${i.messages_sent}`), h('p', {}, `Registros comerciais alterados: ${i.records_changed}`), h('p', {}, `Entradas reais na fila: ${i.queue_entries}`), h('p', {}, `Efeitos externos executados: ${i.external_calls}`)));
  }

  function controls() {
    const last = result && cursor ? result.steps[cursor - 1] : null;
    const waiting = last && last.wait && cursor < result.executed;
    const finished = result && cursor >= result.executed;
    return h('div', { class: 'agf-actions agf-controls' },
      btn('Executar tudo', withRun(() => show(result.executed)), { class: 'button button-primary' }),
      btn('Próximo passo', withRun(() => show(cursor + 1)), { disabled: finished }),
      btn('Até a próxima espera', withRun(() => show(nextStop())), { disabled: finished }),
      btn(waiting ? `Avançar o tempo (${duration(last.wait)})` : 'Avançar o tempo', () => show(cursor + 1), { disabled: !waiting }),
      btn(timer ? 'Pausar' : cursor && !finished ? 'Retomar' : 'Reproduzir', timer ? () => { stop(); draw(); } : withRun(() => {
        if (cursor >= result.executed) cursor = 0;
        timer = setInterval(() => { show(cursor + 1); if (cursor >= result.executed) { stop(); draw(); } }, 900); show(cursor + 1);
      })),
      btn('Reiniciar', () => { stop(); show(0); }, { disabled: !result || !cursor }),
      btn('Encerrar simulação', () => { stop(); result = null; cursor = 0; ctx.mark(null); draw(); }, { disabled: !result }));
  }

  function compare() {
    const box = h('div', {});
    let a = 'published', b = 'draft';
    if (schema.revisions.length < 2) return h('p', { class: 'agf-hint' }, 'Publique uma versão para comparar com o rascunho.');
    return h('details', {}, h('summary', {}, 'Comparar versões com este cenário'),
      field('Versão A', select(schema.revisions, a, (v) => { a = v; }, 'Versão A')), field('Versão B', select(schema.revisions, b, (v) => { b = v; }, 'Versão B')),
      btn('Comparar', guard(async () => {
        await ctx.save();
        const r = await api(`/workflows/${cfg.id}/compare`, { method: 'POST', body: { a, b, scenario: values } });
        box.replaceChildren(h('p', {}, `${r.a} × ${r.b}`), ...r.sections.map((s) => h('details', { open: s.changed || null }, h('summary', {}, `${s.title}: ${s.changed ? 'mudou' : 'igual'}`),
          h('div', { class: 'agf-columns' }, [s.a, s.b].map((l, i) => h('div', {}, h('strong', {}, i ? 'B' : 'A'), h('ul', { class: 'agf-bullets' }, (l.length ? l : ['—']).map((x) => h('li', {}, x)))))))),
          r.new_warnings.length ? h('p', { class: 'agf-error' }, 'Avisos novos em B: ' + r.new_warnings.join(' ')) : null);
      })), box);
  }

  function draw() {
    if (!schema) return;
    const next = result && cursor < result.executed ? result.steps[cursor] : null;
    const clock = result && cursor ? result.steps[cursor - 1].at : null;
    root.replaceChildren(...[
      h('h2', {}, 'Simular'), h('p', { class: 'agf-hint' }, 'Contato e dados fictícios. Nada é enviado nem gravado, e a automação não é publicada nem ativada.'),
      stale ? h('p', { class: 'agf-error' }, 'O fluxo mudou: execute novamente.') : null,
      field('Versão', select(schema.revisions, revision, guard(async (v) => { revision = v; result = null; ctx.mark(null); await load(); }), 'Versão simulada')),
      ...scenarioBar(),
      h('details', { open: !result || null }, h('summary', {}, 'Dados do cenário'), schema.inputs.map(input)),
      controls(),
      clock ? h('p', { class: 'agf-clock', role: 'status' }, `Relógio virtual: ${clock} · passo ${cursor} de ${result.executed}`) : null,
      next ? h('p', { class: 'agf-next' }, h('strong', {}, 'Próximo: '), `${next.label} — ${next.summary}`, h('details', {}, h('summary', {}, 'Dados que ele vai receber'), h('ul', { class: 'agf-bullets' }, Object.entries(next.input).map(([k, v]) => h('li', {}, `${k}: ${v}`))))) : null,
      result && cursor ? h('ol', { class: 'agf-trace' }, result.steps.slice(0, cursor).map((s, i) => h('li', {}, btn(`${STATE[s.status === 'waited' ? (i === cursor - 1 && cursor < result.executed ? 'waiting' : 'done') : s.status]} · ${s.label}`, () => { inspected = i; draw(); ctx.reveal(s.node); }, { class: 'button agf-step', 'aria-current': String(i === inspected) })))) : null,
      result && cursor ? inspector() : null,
      result && cursor >= result.executed ? report() : null,
      result && cursor >= result.executed ? result.messages.map(preview) : null,
      compare(),
    ].flat().filter(Boolean));
  }

  return {
    el: root,
    async open() { root.replaceChildren(h('p', {}, 'Carregando…')); await load(); marks(); },
    close() { stop(); ctx.mark(null); },
    invalidate() { outdated = true; if (result) { stop(); result = null; cursor = 0; stale = true; ctx.mark(null); draw(); } },
    inspect(node) { if (!result) return false; for (let i = cursor - 1; i >= 0; i--) if (result.steps[i].node === node) { inspected = i; draw(); return true; } return false; },
  };
}

window.AGMEPanels = { catalog, help, diagnostics, explain, simulator, STATE };
})();
