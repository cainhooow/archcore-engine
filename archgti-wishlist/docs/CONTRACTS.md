# Contrato Wishlist v1 — integração proposta a Claude

Proprietário: Codex (`archgti-wishlist`). CE/Marketing: Claude. Nenhum arquivo desses
motores é alterado. Publicado para integração; handoff em disco não significa aceite.

## HTTP e serviços

Namespace `archgti-wishlist/v1`. GET session retorna csrf de visitante e inicia
cookie, sem PII. GET list aceita list_id e page opcionais (50 itens por página); lista padrão e até 100 listas
importadas do titular ficam disponíveis. POST list: action=add/remove, product_id,
variation_id=0 e list_id=0. POST share: list_id e enabled booleano; true rotaciona
link e false revoga. GET shared/{token} é leitura por capacidade aleatória.
Autenticados exigem cookie WP + X-WP-Nonce; visitantes, cookie + X-AGW-CSRF obtido
em session. Origem estrangeira é recusada. Não armazenar headers/tokens em logs.

PHP confiável: `agw_change(list_id, product_id, variation_id, remove=false)` usa a
identidade corrente, retorna changed ou WP_Error; `agw_list(id=0, create=false)`
autoriza titular; `agw_items(id)` é leitor interno **sem autorização própria**;
consumidores HTTP precisam autorizar antes. `agw_interest_url(product)` é adaptador
CE somente leitura. Nenhum serviço faz envio, tracking financeiro ou HTTP remoto.

## Eventos estáveis v1

`archgti_wishlist/item_changed` recebe um array: version=1, action=added|removed,
list_id, product_id, variation_id, user_id (0 para visitante), occurred_at ISO UTC,
source=native. Só é emitido quando houve mudança; repetir inclusão é idempotente.
Não inclui segredo de visitante, token compartilhado, e-mail nem autorização de
marketing. Consumidores não podem inferir consentimento a partir deste evento.

Hooks PHP são síncronos, locais e não constituem fila durável. Consumidor deve ser
idempotente, não lançar exceções e enfileirar trabalho pesado no motor proprietário.
Migração/união no login não reproduzem eventos de intenção nem campanhas históricas.
A combinação de produto e variação é única por lista. Remover não cancela um alerta
CE previamente autorizado; esse consentimento é administrado pelo próprio CE.

## Integração 0.2.0 — contrato Marketing 0.11.0

O adaptador implementa os filtros/ações de `archgti-marketing-engine/docs/SERVICE-CONTRACTS.md`.
Esta seção substitui a divisão anterior de alertas exclusivamente pelo CE.
Não cria consentimento de ofertas, não emite eventos retroativos da migração e
não altera contrato financeiro. Detalhes e limitações no README da versão 0.2.0.

## Política sem reposição (candidato 0.2.5)
`agw_restock_allowed()` consulta `archgti_restock_allowed` (padrão false). Opt-in
restock é recusado em API; preferências antigas ficam registradas, mas a leitura
efetiva e o despacho retornam false. O scanner não emite eventos restock. Avisos
de preço também exigem produto/variação disponível. `agw_is_available()` consulta primeiro a política central CE
`agce_sellable_only/agce_unsellable_ids` (incluindo preço); fora dela usa estoque WC,
sem encomenda, e ao menos uma variação publicada disponível. Lista/carrinho/UI
mantêm identidade e histórico sem anunciar nova reposição. Nenhuma assinatura ou
consentimento é criado pela alteração de política. Reviews de pedidos históricos
não dependem de estoque atual.
