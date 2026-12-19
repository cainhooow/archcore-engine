# Evidência financeira — contrato versão 1 (produtor)

Estado: Conversion Engine 0.9.5 local, com transporte do provedor simulado; sem sandbox oficial. Os testes de aceite do
ArchPanel passaram em CPT e HPOS (executados por Claude); o aceite arquitetural é do Codex e está pendente. Não publicado.
Compatível com o consumidor de `archgti-panel/docs/FINANCIAL-CONFIRMATION.md`.

## Princípios
- Um único verificador: `agce_pagbank_verify()`. Toda leitura dele grava a evidência (`includes/evidence.php`).
- `agce_financial_confirmation_read(WC_Order): array` é local: sem HTTP, sem gravação, sem hooks comerciais.
- `state` (situação financeira) e `freshness` (atualidade) são independentes.
- Falha de consulta (timeout, 429, resposta inválida) não altera estado, `checked_at` nem `expires_at`.
- Persistência por CRUD do pedido (CPT e HPOS): `_agce_financial`, `_agce_charge_attempts`, `_agce_attestation`. Sem PII.

## Resposta
| Chave | Valores |
|---|---|
| version | 1 |
| state | confirmed, unconfirmed, unknown |
| freshness | current, stale, missing |
| available | há evidência utilizável |
| source | pagbank, manual |
| checked_at / expires_at | UTC Unix; null quando missing; validade 900 s (conclusivo) ou 300 s (aberto) |
| provider / provider_ids | pagbank; order_id e charge_id da tentativa que decide |
| method | provider_charge_read, manual_attestation |
| charge_status | status bruto do provedor |
| amount_minor / currency | valor conferido (sem juros do comprador); só em confirmed |
| refund | state none/partial/full/unknown, amount_minor, currency, source, checked_at |

## Regras
- confirmed: alguma tentativa conhecida paga, com ID, referência assinada, valor (tolerância 1 centavo) e moeda conferidos.
- unconfirmed: cobrança pendente, em análise, recusada ou cancelada.
- unknown: sem leitura, tentativa conhecida sem resposta, divergência, referência ilegível ou sem identificador.
- Reembolso é dimensão separada: estorno integral (CANCELED com `amount.summary` pago e estornado) segue confirmed + refund full.
- Mudança de meio, ambiente, total, moeda ou cobrança atual invalida a leitura (missing) até nova consulta.
- Manual com atestação: `checked_at` é o instante da atestação e `expires_at` = `checked_at` + 900; depois disso a leitura é
  `confirmed`/`stale` até nova atestação. O Marketing segue tratando a atestação não revogada como compra confirmada.
- Estorno integral só é confirmado com referência, moeda, valor e total pago conferidos; sem isso é `unknown`.
- A assinatura de referência faz parte do vínculo.
- Manual: só com atestação (`agce_financial_attest/revoke`, capacidade `manage_woocommerce`, ou
  `wp agce financial attest <pedido> --reference=... --user=...`). Nome do gateway ou status não bastam.

## Atualização
Webhook, conclusão e reembolso agendam `agce_financial_refresh` (1 min). A reconciliação existente, com o que sobra do
orçamento (até 5 por execução, total 15), renova confirmações vencidas de pedidos em `processing` com até 10 dias que
já tenham evidência. Para em 429 ou três falhas. Resultado em `agce_reconcile_last.evidence`. Sem carga histórica.

## Consumidores
| Consumidor | Semântica |
|---|---|
| ArchPanel | leitor local |
| Marketing 0.8.1 | mesma verificação; aceita atestação manual; sem identificador = unknown; exige ainda pedido pago no WooCommerce |
| GA4 | mesma verificação; deduplicação e consentimento inalterados; não envia purchase por atestação manual |

## Elegibilidade nos consumidores
GA4 e Marketing consultam a cobrança; se a resposta não for "paga", `agce_financial_confirms($order)` decide pela evidência
vigente (falha de consulta não apaga; outra tentativa paga a mantém), nunca com estorno integral. A reconciliação usa a
mesma função para não marcar como recusado um pedido com outra tentativa paga (anota para conferência). Não chamar em telas.
O pedido ainda precisa estar pago no WooCommerce e ter ID de transação.

## Revogação e estorno
- `agce_financial_revoked` (ação, ato do operador): o Marketing retira a compra, sem disparar fluxo.
- Publicar evidência não dispara ação comercial. Estorno integral feito só no PagBank sai do Marketing quando o pedido
  registrado for reavaliado (mudança de status ou reembolso).

## Mudança de comportamento
Cobrança PAID sem referência legível, ou com assinatura diferente da gravada no pedido, deixa de confirmar
(antes confirmava). Vale também para reconciliação e GA4.

## Limitações
- Campos `amount.summary` e `reference_id` do GET de cobrança não foram conferidos em sandbox oficial.
- Tentativas anteriores à publicação não são conhecidas (só a cobrança atual).
- Checkout PagBank sem ID de cobrança fica missing.
- Reembolso feito só no PagBank não reduz o livro de compras já gravado; GA4 não envia refund.
- Pedidos fora do critério de renovação ficam stale, de propósito.
- Sem tela de atestação.
- Atestar não reavalia o pedido sozinho: o Marketing registra no próximo acontecimento do pedido.
- A gravação da evidência não usa trava própria; leituras simultâneas fora da trava por pedido podem sobrescrever uma à outra.
- GA4: no servidor só o filtro `agce_ga4_consent` (agora recebe o pedido) barra o envio; a recusa individual feita depois da
  coleta não é registrada no pedido.
- Meio incluído em `agce_ga4_trusted_gateways` conta no GA4 e no Marketing sem atestação; o leitor segue `unknown`.
