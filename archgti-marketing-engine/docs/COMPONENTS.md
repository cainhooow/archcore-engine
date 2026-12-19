# Componentes de automação

`includes/components.php` é a única declaração de blocos, gatilhos e campos de condição. Validação, catálogo,
ajuda, cartões, diagnóstico, "Entenda esta automação" e simulador leem daqui; o motor é o mesmo para produção e simulação.

## Registro

| Função | Conteúdo |
|---|---|
| `agme_node_components()` | blocos: rótulo, categoria, saídas, parâmetros, textos de ajuda, efeitos, consentimento, falha, repetição, apelidos de busca, modo de simulação (`pure` ou `adapter`) |
| `agme_node_shortcuts()` | atalhos do catálogo (um bloco real já preenchido) |
| `agme_trigger_components()` | gatilhos: finalidade (autorização), frase, detalhe, chave de deduplicação, origem, dependências |
| `agme_field_components()` | campos de condição: operadores, tipo, ajuda |
| `agme_wf_summary()` | texto do cartão, gerado da configuração validada |

## Acrescentar um bloco

1. Declarar em `agme_node_components()` com todos os textos (em linguagem de operador).
2. `agme_wf_clean()` (`workflows.php`): aceitar somente os parâmetros declarados; `agme_wf_validate()`: o que impede publicar.
3. `agme_flow_run()` (`engine.php`): acrescentar o `case`. Efeito externo vira método de `AGME_Flow_Env`, nunca chamada direta.
4. Implementar o método em `AGME_Live_Env` (`runtime.php`) **e** em `AGME_Sim_Env` (`simulate.php`). O simulado só registra em memória.
5. `agme_wf_summary()`, a frase em `agme_wf_explain()` e, se houver risco operacional, uma regra em `agme_wf_diagnose()`.
6. `assets/flow.js` (formulário das propriedades) e o ícone. Catálogo e ajuda aparecem sozinhos.
7. Testar em `.codex-work/cro-claude/lab02/simulation.php`: decisão, efeito simulado e ausência de escrita.

Tipo sem `case` no motor encerra a execução como falha ("componente não suportado"); nunca é pulado.

## Acrescentar um campo de condição

Declarar em `agme_field_components()`, compilar em `rules.php` (sempre por `$src()`, para o simulador substituir a
tabela), dar frase em `agme_rule_phrase()` e entrada do cenário em `agme_sim_inputs()`/`AGME_Sim_Env`.
Condição sem valor é falsa.

## Gatilhos

Além do registro: gancho em `triggers.php`, verificação em `agme_sim_trigger()` e campos relevantes em `agme_sim_relevant()`.
