# Contratos de serviço e eventos (Marketing Engine 0.12.0)

Para ArchGTi Wishlist, ArchGTi Reviews e integrações de transporte. Aceitos e implementados pelo Codex em Reviews/Wishlist 0.2.0
(ARCH-NATIVE-WR-02); verificados com os três plugins reais no Marketing 0.12.0.
Tudo falha fechado: sem resposta do serviço, nada é enviado. O Marketing não guarda lista, item, avaliação, texto nem nota
(só `_agme_reviewed` no pedido e a mensagem do alerta interno).

## Entrega (transportadora ou integração → Marketing)
`do_action('agme_shipment_delivered', int $order_id, ['source' => 'transportadora', 'reference' => 'comprovante/rastreio', 'delivered_at' => timestamp]);`
- `source` e `reference` obrigatórios; só emitir com prova de ENTREGA (não postagem, pagamento ou "Concluído").
- O primeiro registro vale. Meta do pedido `_agme_delivered`. Entrega com mais de 30 dias é registrada sem disparar fluxo.
- Manual: ação do pedido no WooCommerce ou `wp agme delivery <pedido> --reference=... [--source=] [--at=]`.
- Leitura por outros: `agme_delivery(WC_Order): ?array{at,source,reference}`.

## Avaliações (ArchGTi Reviews)
| Sentido | Contrato |
|---|---|
| Reviews responde | filtro `agme_review_links($links, $order_id)` → `['product' => url, 'order' => url]`, os dois https, assinados e válidos por ≥ 30 dias. Chamado em requisições e no agendador: sem HTTP, sem usuário logado |
| Reviews responde | filtro `agme_review_submitted(false, $order_id)` → true se o pedido já tem qualquer avaliação |
| Reviews avisa | `do_action('agme_review_received', ['review_id' => string único, 'order_id' => int, 'kind' => 'product'\|'order', 'rating' => 1..5, 'product_id' => int])` |

Qualquer avaliação do pedido (produto ou geral) encerra pedidos e lembretes dele e cancela o que está na fila.
Nota até `review_alert_max` (padrão 2) gera um alerta por `review_id`. Em modo de teste o destino é sempre
suporte@archgti.com.br; em modo real, `review_alert_to` (vazio = desligado).

**0.12.0:** pedidos de avaliação exigem a preferência própria `review_request` (nunca deduzida de compra, adesão
promocional, importação ou favorito), concedida pelo titular no checkout (opção desligada por padrão) ou na página de
preferências. Finalidade de mensagem `review`; o descadastro do e-mail revoga só essa preferência. Testes de integração
de terceiros precisam registrar essa autorização para que algo seja enviado.

## Lista de desejos (ArchGTi Wishlist)
A wishlist é dona da detecção (preço de referência, reposição) e da preferência por item.

| Sentido | Contrato |
|---|---|
| Wishlist avisa | `do_action('agme_wishlist_alert', ['type' => 'price_drop'\|'restock', 'item_id' => int, 'email', 'product_id', 'variation_id' => 0, 'price' => preço novo (só price_drop)])` |
| Wishlist responde | filtro `agme_wishlist_active(false, $item_id, $type)` → `true` somente se o item continua na lista E a pessoa ligou esse aviso explicitamente. Chamado ao inscrever e ao enviar |

- Emitir a partir do Action Scheduler, em lotes; nunca em requisição de visitante.
- Usa os gatilhos `price_drop`, `restock`, `variation_restock`: só envia com a automação correspondente ligada.
- Sem duplicidade: um por produto/preço (ou produto/dia na reposição) por contato; pedido ativo no Conversion Engine para o
  mesmo produto tem prioridade.

## Eventos que o Marketing emite
`agme_order_paid($order_id)`, `agme_message_status($id, $status)`, `agme_subscribed($contact_id)`.
