# Informações das lojas (CE 0.10.0)

Fonte única: opção `agce_business` (padrões verificados em `agce_business_defaults()`), filtro `agce_business`.
Fuso `America/Sao_Paulo`. Compra online nunca depende destes dados.

| Função | Retorno |
|---|---|
| `agce_business()` | `{locations: {id: Loja}, messages: {greeting_closed, cta_open, cta_closed}}` |
| `agce_business_location($id)` | Loja ou null |
| `agce_business_status($id, 'store'\|'service', $now)` | `{state: open\|closed\|unknown, closes_at, next_open, special}` |
| `agce_business_schedule($id, $kind)` | `{open: [[de, até]], special: {data: rótulo}, until, tz}` ou null |
| `agce_business_save(array)` | valida, grava e limpa cache; **conferir permissão antes** (`manage_woocommerce`) |

Loja: `name, street, district, city, state, zip, phone, email, instagram, hours, service_hours, exceptions, closure`.
`hours`: `{mon..sun: [["09:30","18:00"]]}`; null = horário não informado. `service_hours` null = igual à loja.
`exceptions`: `{date: "AAAA-MM-DD"|"MM-DD", hours: [], label}`. `closure`: `{from, to, message}`.
Prioridade: fechamento temporário, exceção, semana. Shortcode `[agce_lojas]`. JS: `window.agceStatus(id, kind)`.
Admin: WooCommerce → Lojas e horários; ArchPanel rota `store-hours`.

## 0.10.1 (extensão compatível, pedida pelo ArchPanel)

`identity = {trade_name, legal_name, tax_id, state_registration}`; por loja `whatsapp, legal_name, tax_id, social_links`;
`messages.greeting_open`; exceção com `service_hours` próprio (null = herda). Campo ausente na entrada mantém o gravado.
Semana de listas vazias = fechada (null = não informada). Fechamento temporário vale mesmo sem horário semanal.
`greeting_open` e os novos campos de identidade são apenas armazenados: a vitrine ainda não os exibe.
