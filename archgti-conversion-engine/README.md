# ArchGTi Conversion Engine

Campanhas em *WooCommerce → Campanhas*; resultados em *WooCommerce → Resultados de campanhas*.

## Contrato para o ArchPanel (somente `manage_woocommerce`)
- CRUD: `wp/v2/agce-campaigns` (estado `draft`/`publish`; regras em `meta._agce_*`, ver `agce_meta_schema()`).
- Leitura: `GET agce/v1/report` — estado derivado, contadores, pedidos pagos, receita, desconto e leads agregados.
- Regras comerciais de cupom continuam exclusivamente no WooCommerce.

## CRO-11 (0.4.0)
- Tipos em `AGCE_TYPES`, locais em `AGCE_PLACEMENTS`; `_agce_placement` aceita vários, separados por vírgula.
- Shortcodes: `[agce_central]` (oportunidades + preferências), `[agce_preferencias]`, `[agce_slot]`.
- Apresentação (0.5.0): atalho compacto + diálogo da Modal API. `_agce_open`: `auto` (uma vez; home, categoria, produto, shortcode) ou `click`. Carrinho, variação e central só por clique. Sem a Modal API o conteúdo abre no próprio local.
- Desligado por padrão: formulários (`enabled`, exige política publicada), avisos (`alerts`), Mail Mint (`mint`).

### Contrato REST para o ArchPanel (`manage_woocommerce`, nonce `wp_rest`)
| Método e rota | Uso |
|---|---|
| `GET wp/v2/agce-campaigns`, `POST`/`DELETE` | criar e editar (`status` `draft`/`publish`, regras em `meta._agce_*`) |
| `GET agce/v1/options` | tipos, locais, preferências, chaves de meta e ativações |
| `GET agce/v1/campaigns` | listagem com estado derivado, motivo de bloqueio e `preview_url` |
| `POST agce/v1/campaigns/{id}/pause` `{"paused":true}` | pausar/ativar |
| `GET agce/v1/report` | desempenho por campanha, pedidos pagos e receita atribuída |
| `GET agce/v1/interests` | interesses por produto e preferências, agregados (sem e-mail) |
| `GET agce/v1/health` | última reconciliação e último webhook |

**ArchPanel (0.6.0):** tela *Oportunidades* em `archgti-panel/src/Opportunities.php`; gravações em `includes/admin.php`. Documentação: `docs/ARCHPANEL.md`.

Fora do escopo: disparo automático de campanhas para quem escolheu preferências (usar o Mail Mint, segmentando pelas etiquetas).

## GA4 e Mail Mint (0.2.0)
- GA4: `view_item`, `add_to_cart`, `remove_from_cart`, `view_cart`, `begin_checkout`, `purchase` (só pago), promoções e `generate_lead`. ID em *Resultados de campanhas*.
- Mail Mint: nonce renovado para formulários em páginas cacheadas; campanha pode embutir um formulário.

## Pagamentos e Measurement Protocol (0.3.0)
- `agce_pagbank_reconcile` (Action Scheduler, 10 min): pedidos PagBank "Aguardando" há mais de 10 min (Pix) ou 1 h são conferidos por GET da cobrança; registro em `agce-payments`.
- `purchase` no servidor: só pagamento confirmado, reserva única por pedido, até 4 tentativas, registro em `agce-ga4`. Segredo em *Resultados de campanhas* ou na constante `AGCE_GA4_API_SECRET`.
- Receita GA4 = total do pedido menos frete e impostos (`shipping` e `tax` à parte).

## Confirmação financeira (0.3.1)
- `agce_pagbank_verify()` é a única leitura do provedor (status, cobrança, pedido, valor, moeda); usada pela reconciliação e pelo GA4.
- Webhook e reconciliação compartilham uma trava por pedido.
- GA4 `purchase`: PagBank só após consulta confirmar `PAID`; outros meios apenas se listados no filtro `agce_ga4_trusted_gateways`.

## 0.7.0–0.8.0 (04/12/2026)
- GA4: `view_item_list`/`select_item` (cards com `post_class`; itens carregados por AJAX ficam fora), `add_shipping_info`/`add_payment_info`. O segredo do Measurement Protocol vale apenas para o ID com que foi salvo; trocar o ID grava `since` e compras anteriores não são reenviadas. Sem segredo, o navegador envia `purchase` após consultar o PagBank.
- Cartão `IN_ANALYSIS`: pedido mantido aguardando (filtro `woocommerce_payment_complete_order_status`; desligar com `agce_pagbank_hold_analysis`).
- `includes/catalog-search.php`: busca administrativa, duplicação e saúde do Analytics.

## Central de oportunidades (0.9.x)
`[agce_central]` (`includes/center.php`): campanhas com local "Central", produtos realmente em promoção e em estoque (12 por página, `?categoria=` e `?pagina=`), disponibilidade por variação em diálogo, novidades e interesse salvo apenas no navegador. Página igual para todos (cacheável, etiqueta `agce`). Formulários seguem desligados sem política de privacidade publicada.

## 0.9.4
- Evidência financeira persistente e leitor local (`docs/FINANCIAL-EVIDENCE.md`). Cobrança PAID sem referência verificável não confirma.
- Campanhas novas abrem só por clique; as já salvas mantêm a escolha. Condições reais do cupom no editor.
- "Menu de promoções": destino ou ocultação do item quando a categoria está vazia. Desligado por padrão.
