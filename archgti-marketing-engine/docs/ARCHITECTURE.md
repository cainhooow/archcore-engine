# ArchGTi Marketing Engine

Camada reutilizável que substituirá o Mail Mint. Versão 0.7.0 (automações e segmentos; ver final): contatos, consentimento, supressão, **transporte, fila, confirmação de inscrição e área na ArchPanel**. Instalada em produção em **modo de teste** (só envia aos endereços autorizados). Inclui editor visual e biblioteca de modelos. Inclui campanhas (em modo de teste são ensaios restritos à lista de teste). 

## Divisão de responsabilidades
- Marketing Engine: contatos, consentimento, supressão, descadastro; depois transporte, fila, modelos, campanhas, automações.
- Conversion Engine: campanhas na loja, interesses por produto/variação (continuam na tabela dele), medição, pagamentos.
- ArchPanel: apresentação.

## Tabelas (`{prefix}agme_*`)
`contacts` (um por e-mail), `consents` (histórico só de acréscimo, com prova), `suppressions` (hash HMAC do e-mail; sobrevive à eliminação), `groups` (listas e etiquetas).

## Contrato
| Função | Uso |
|---|---|
| `agme_upsert_contact($email, $data)` | cria/completa; nunca concede consentimento |
| `agme_subscribe($id, $source, $evidence)` | adesão explícita do titular; desfaz descadastro, nunca devolução/reclamação |
| `agme_record_consent()`, `agme_consent_state()`, `agme_timeline()` | evidência |
| `agme_suppress()`, `agme_suppressions()` | supressão |
| `agme_can_market($email)` | obrigatório imediatamente antes de cada envio promocional |
| `agme_unsubscribe_url()`, `agme_unsubscribe_headers()` | link visível e RFC 8058 |
| `agme_search_contacts()` | busca paginada |

Ganchos: `agme_can_market` (só restringe), `agme_suppressed_email`. Integração já presente: soma-se ao filtro `agce_suppressed`.

## Migração do Mail Mint
`wp agme migrate-mint` (simulação) / `--apply`. Ver `includes/migrate-mint.php`. Importados ficam com `review_required=1`: inelegíveis até revisão. Falta antes do corte: ação de revisão, rotas para links antigos de descadastro, formulários próprios, transporte e fila.

## Antes de ativar em produção
Política de privacidade publicada; revisar a simulação; capacidade administrativa e telas no ArchPanel.

## Envio (0.2.x)
- `agme_enqueue($contato, $chave, $conteudo, $finalidade, $quando)`: chave única = idempotência. Finalidades `marketing`, `optin`, `test`.
- Conteúdo é gravado em blocos (`heading`, `text`, `products`, `coupon`, `button`) e renderizado no momento do envio: preço e estoque atuais. É o formato de saída previsto para o editor visual.
- Estados: queued → sending → accepted | retry (5 min, 30 min, 2 h, 12 h) | failed | ambiguous; suppressed, held, cancelled. `ambiguous` nunca é reenviado sem decisão humana.
- Autorização é conferida imediatamente antes de cada envio. Modo `test` é o padrão; não há controle de interface que ligue o modo real.
- Transportes: `wp_mail` (usa o FluentSMTP da loja) e `smtp` (constantes `AGME_SMTP_HOST/PORT/USER/PASS/SECURE` no wp-config). APIs: filtro `agme_transports`.
- Action Scheduler: uma única ação `agme_process_queue` para o próximo vencimento. Lote, limite por hora e limite diário de teste em `agme_settings`.
- Rotas públicas: `agme/v1/unsubscribe`, `agme/v1/confirm` (GET mostra, POST aplica; token assinado). Não há rota pública de inscrição.
- Motor de conversão: ação `agce_preferences_changed($email, $dados, confirm|manage|cancel)`.
- Pendente: retorno de devoluções/reclamações (o SMTP atual não informa), rotas para links antigos do Mail Mint, ação de revisão de importados, editor, modelos, campanhas, automações.
- Eliminação de privacidade apaga também as mensagens do contato.
- Saúde de DKIM: confere somente o seletor configurado (`dkim_selector`), o `s=` do cabeçalho real.
- **Regra do operador:** diagnósticos e relatórios não aparecem em telas nem em mensagens. `wp agme deliverability [cabecalho.txt]`.
- Preferências do contato: `agme/v1/preferences` (token próprio, assuntos em `groups.type=topic`). `agme_rotate_tokens($id)` invalida links emitidos.
- Identidade (`includes/brand.php`): logo, seis cores e assinatura em `agme_settings`, editáveis na ArchPanel; usada nos e-mails e nas páginas de confirmação/descadastro. Sem marca fixa no código.
- Assinatura institucional: texto literal com link no último trecho (decisão do operador). Filtros punem texto com cara de domínio que aponta para outro (medido: 12,29 contra 3,69 pontos); `brand_signature_separate` mostra o endereço ao lado.
- Nos demais conteúdos, a verificação do modelo avisa quando o texto do link mostra um domínio diferente do destino.

## Editor e modelos (0.5.0)
- Base: SortableJS 1.15.7 (MIT, local) + compilador próprio em `includes/template.php`. MJML (MIT) exige Node, indisponível no envio; compilar no navegador obrigaria aceitar HTML do cliente; GrapesJS (BSD-3) manteria um segundo estado voltado a páginas web.
- Fonte editável: `agme_templates.doc` (JSON `{subject,preheader,campaign,settings,header,footer,blocks[{id,type,props,cols}]}`). `compiled` é derivado no salvamento manual e nunca relido.
- Novo bloco: acrescentar em `agme_block_types()` (valida no servidor e monta o painel) e um `case` em `agme_block_html()`.
- Variáveis: `AGME_TEXT_VARS` e `AGME_URL_VARS`; uma passagem, escapadas; em HTML livre, dentro de marcação só um `href` inteiro de endereço.
- Envio: `agme_enqueue()` aceita o próprio documento mais `vars` (`product_ids`, `link_carrinho`…). Bloco que não pode ser cumprido (cupom expirado, campanha inativa, produto indisponível) cancela a mensagem.
- Concorrência: `version` otimista (409). Revisões: 40 por modelo; automáticos em 5 min viram um ponto.
- REST (`manage_woocommerce` + nonce): `agme/v1/templates[/id[/duplicate|revisions|restore|export|test]]`, `templates/import`, `render`, `catalog`.
- ArchPanel: só `archpanel/register` (rota `marketing`); nenhum arquivo do painel alterado. Telas `view=templates|editor|health`.
- "Saúde de entrega" mostra estados simples (pedido do operador); detalhes técnicos continuam em `wp agme deliverability`.

## Campanhas (0.6.0, `includes/campaigns.php`, tabela `agme_campaigns`)
draft → approved → sending → done; paused; cancelled. Conteúdo copiado na aprovação (com cabeçalho/rodapé reutilizáveis incorporados); confirmação do número exato de destinatários; lotes de 100 por Action Scheduler; chave `camp:{id}:{contato}`; consentimento reconferido no envio. Campanha aprovada num modo é pausada se o modo mudar. Pendente: segmentos por comportamento/compra, automações, deduplicação com campanhas do Mail Mint no corte.

## Automações e segmentos (0.7.0, esquema 6)
Módulos: `rules` (compilador único de condições), `segments`, `orders` (compras confirmadas), `workflows` (definição, validação, revisões, ativação), `runtime` (execução), `triggers`, `recipes`, `automation-api`; interface em `assets/flow.{js,css}`.

- Tabelas: `workflows`, `workflow_revisions`, `executions` (único por fluxo+contato+evento), `execution_log`, `segments`, `orders`, `order_items`.
- Definição: `{nodes:[{id,type,x,y,props,next|yes|no}]}`. Publicar valida (um gatilho, sem ciclos, tudo ligado) e copia os modelos de e-mail para a revisão; execuções ficam presas a ela. Publicar não ativa.
- Execução: reserva atômica por `claim`; uma ação `agme_wf_run` no Action Scheduler; recuperação após 10 min; até 5 tentativas; máximo de 60 passos.
- Envio somente por `agme_enqueue`, chave `wf:{fluxo}:{execução}:{bloco}`; elegibilidade conferida ao enfileirar e no despacho (`agme_dispatch_veto`). Finalidade `alert` para avisos pedidos sobre produto.
- Modo de teste: somente a lista de teste entra nos fluxos; a lista é conferida de novo quando a execução agendada acorda e no despacho.
- Gatilhos: `agme_subscribed`, pedido de inscrição, `agce_alert_handled` (Conversion Engine 0.9.3), carrinho de cliente logado, primeira publicação de produto, `wc_after_products_starting_sales`, `agme_order_paid`, data marcada.
- Compra confirmada: três estados em `agme_payment_state` (ver [PAYMENTS.md](PAYMENTS.md)); só `confirmed` conta. Carga histórica: `wp agme orders-backfill --limit=100 --offset=0` (não dispara fluxos).
- Segmentos: dinâmicos, grupos E/OU (3 níveis, 20 condições). Em campanhas as regras são copiadas ao salvar. "Recebeu a campanha" significa aceite pelo provedor: aberturas e cliques por contato não são medidos.
- Biblioteca de grafos: nenhuma (HTML + SVG próprios), para manter foco, teclado e visão em lista sem dependência.
- Limites conhecidos: carrinho de visitante não é recuperado; promoção sem agendamento não dispara oferta relâmpago.

## Operação das automações (0.8.0, esquema 7)

- **Registro** de componentes: ver [COMPONENTS.md](COMPONENTS.md).
- **Um motor, dois ambientes**: `agme_flow_run()` (`engine.php`) recebe um `AGME_Flow_Env`. `AGME_Live_Env` usa banco, fila e Action Scheduler; `AGME_Sim_Env` usa dados sintéticos, relógio virtual e efeitos em memória. Elegibilidade, supressão, público e repetição são as mesmas funções.
- **Condições na simulação**: o mesmo compilador de `rules.php`, com tabelas derivadas (`SELECT … UNION`) no lugar das reais. Só há leitura.
- **Barreira de isolamento** (`agme_sim_guard`, só na requisição da simulação): bloqueia SQL que não seja leitura, `wp_mail` e HTTP, e conta as tentativas; fila, envio, inscrição e execução reais recusam chamadas. Tentativa barrada aparece como aviso no relatório. Não protege contra código que grave por fora do `$wpdb` ou de `WP_Http` (os componentes atuais não fazem isso).
- **Trace**: o servidor calcula a execução inteira de uma vez; passo, pausa, avanço do tempo e reprodução do editor apenas percorrem esse resultado. Não há execução suspensa no servidor.
- **Limites**: contato sempre fictício (`cliente.simulado@exemplo.invalid`); não há leitura de contato real. Corpo de até 30 000 bytes, 400 dias virtuais, 60 passos, 100 cenários salvos (`agme_scenarios`). Entrega, abertura e clique não são simulados.
- **Prévia**: o HTML real do `agme_render`, sem `href`, em `iframe sandbox` sem permissões. Imagens do e-mail são carregadas pelo navegador de quem opera.
- **REST** (`agme/v1`, `manage_woocommerce` + nonce): `workflows/{id}/simulation|compare|diagnostics|explain`, `scenarios`.
- **Rascunho**: guarda condições incompletas (a validação aponta), título/descrição/nota por bloco, anotações e objetivo do fluxo. Nada disso é executado.
- **Testes**: `lab02/lab.sh simulation.php` (isolamento e decisões) e `w7/e2e.cjs` com `w7/hook.sh` (editor em 1920/1366/768/375 e banco inalterado).

## 0.10.0 (AGME_DB 8)
- `includes/feedback.php`: devoluções/reclamações por aviso colado no painel (Fila de envio), `wp agme feedback <arquivo>` ou
  `do_action('agme_delivery_feedback', $tipo, $ref, $origem)`. Sem coleta automática. Colunas `feedback`, `feedback_at`;
  a situação da mensagem não muda.
- `includes/indicators.php`: indicadores por campanha. Descadastro atribuído pelo parâmetro `m` (não autoriza nada).
- `includes/mint-links.php`: inclui `?action=mint_action` (destino externo só com assinatura válida; depende do mesmo
  `AUTH_KEY`) e `route=confirmation` (não concede consentimento).
- `includes/cutover.php`: `wp agme cutover status | apply --yes | rollback --yes`. Não apaga dados nem muda o modo de envio.
  O retorno grava em `mint_contacts.status` apenas restrições, antes de religar.

## 0.11.0 (sem mudança de esquema)
- `includes/delivery.php`: entrega explícita, gatilho `order_delivered` (finalidade promocional: exige consentimento),
  bloqueio por avaliação/cancelamento/pagamento a cada passo, na fila e no despacho; alerta interno (finalidade `internal`).
- `includes/wishlist.php`: avisos da lista de desejos pelos gatilhos de preço/reposição.
- `includes/forms.php`: `[agme_inscricao]` (dupla adesão; exige política de privacidade publicada; em teste, só equipe).
- Receitas novas: avaliação (3 dias + lembrete 7 dias, editável), satisfação, recompra em 45 dias.
- Contratos: [SERVICE-CONTRACTS.md](SERVICE-CONTRACTS.md).

## Reversão da importação do Mail Mint (0.12.1)
`wp agme migrate-mint --rollback --yes` remove somente contatos criados pela importação e sem uso posterior
(consentimento de outra origem, mensagem ou revisão concluída preservam o contato). Supressões ficam. Importações
feitas antes da 0.12.1 não são registradas.
