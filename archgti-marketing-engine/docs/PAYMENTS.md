# Contrato de confirmação de pagamento

| Responsabilidade | Dono | Onde |
|---|---|---|
| Criar a cobrança | plugin PagBank (terceiro, não alterado) | `pagbank-for-woocommerce` |
| Validar parcelas, juros e totais antes da cobrança (PAY-01, WC-PARC-01) | Codex | `parcelamento-pagbank-custom`, `wc-mundom-pagamento` |
| Ler a cobrança no provedor, trava por pedido, reconciliação, GA4 | Conversion Engine (Claude) | `includes/payments.php`, `includes/ga4.php` |
| Decidir se a compra entra nos segmentos e fluxos | Marketing Engine (Claude) | `includes/orders.php` |

Ninguém mais consulta o PagBank para confirmar pagamento: use `agce_pagbank_verify($order)` (somente GET) ou
`agme_payment_state($order)`. Nenhum dos dois altera pedido ou cobrança.

## Três estados (`agme_payment_state`)

| Estado | Quando | Nova consulta |
|---|---|---|
| `confirmed` | PagBank: pedido pago, com identificador, e cobrança `paid` com mesmo valor, moeda e referência. Outro meio: listado em `agce_ga4_trusted_gateways` e com data de pagamento | não |
| `confirmed` | consulta sem resposta "paga", mas evidência vigente confirmada e sem estorno integral (`agce_financial_confirms`) | não |
| `unconfirmed` | cancelado, recusado, reembolsado; sem pagamento; sem identificador; cobrança cancelada, recusada ou divergente | não |
| `unconfirmed` | cobrança ainda pendente ou em análise | sim |
| `unknown` | sem resposta, resposta inválida, tempo esgotado, limite de consultas, pedido travado, integração ausente | sim |
| `unknown` | meio de pagamento sem confirmação automática (ex.: pagamento na loja) | não |

Somente `confirmed` grava a compra. Esgotadas as tentativas (5 min, 30 min, 2 h, 12 h, 24 h) a compra **não** é
registrada e fica um aviso no registro do WooCommerce (`agme-payments`), sem dados pessoais.

- Repetição e concorrência: gravação única por pedido; o fluxo pós-compra é inscrito uma vez; um acontecimento novo substitui a sequência de consultas anterior; a trava é a mesma do aviso do PagBank.
- Reembolso total, cancelamento e recusa removem a compra. Reembolso parcial atualiza o valor.
- Estorno integral registrado só no PagBank retira a compra quando o pedido é reavaliado. Revogar uma atestação manual retira na hora. Nenhum dos dois dispara fluxo.
- Limites: uma compra já confirmada só é revista quando o pedido muda de status ou é reembolsado. Contestação que não mude o pedido não é percebida. O estado não é gravado no pedido.
