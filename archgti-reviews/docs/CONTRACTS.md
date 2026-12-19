# Contrato Reviews v1 — integração proposta a Claude

Codex: reviews/surveys/moderação/migração. Claude: CE/Marketing/filas de campanhas.
Contrato financeiro fechado, v2 adiada. Não interpretar verified como atestação de
receita ou consentimento para comunicação. Eventos privados não podem alimentar
conteúdo público nem seleção tendenciosa de quem pode deixar review.

## Serviços e rotas

Namespace `archgti-reviews/v1`: GET context, POST review (multipart com photos[]
opcional e photo_consent=yes), POST survey, POST photos/revoke. Exigem
X-AGR-Token do link ou cookie WP + X-WP-Nonce e order_id pertencente ao cliente.
Context retorna produtos do pedido, pesquisa já respondida e IDs com consentimento
revogável, sem identidade/e-mail. Review recebe product_id, rating e comment.
Survey recebe product/service/delivery/packaging/overall (1–5), recommend (0|1),
feedback. Fotos por GET photos/{id}: públicas apenas após aprovação/consentimento,
ou moderador autenticado com nonce para inspecionar antes. Todas as respostas
private/no-store, no-referrer/noindex; nunca registrar headers/tokens/fotos em logs.

POST links e links/revoke exigem nonce, manage_woocommerce e autorização do pedido.
Criar mostra link uma vez; revogar invalida todos os links daquele pedido. Não
há endpoint de leitura pública de pesquisas, notas internas ou indicadores.

PHP confiável: `agr_context(token='',order_id=0)` valida credencial e retorna
WC_Order ou WP_Error; `agr_submit_review(order,raw,photos=[])` e
`agr_submit_survey(order,raw)` exigem **contexto previamente autorizado**. São
serviços internos, não endpoints sem permissão. `agr_issue_link(order_id,days=30)`
exige autorização administrativa. Cada review permite uma nota pública de produto;
variantes são vinculadas via pedido, review público pertence ao produto pai nativo.

## Eventos v1

Todos recebem um único array, version=1 e occurred_at ISO UTC:

| Hook | Dados adicionais |
|---|---|
| archgti_reviews/review_submitted | comment_id, product_id, order_id, rating, verified, status=pending |
| archgti_reviews/survey_submitted | survey_id, order_id, overall, recommend, visibility=private |
| archgti_reviews/complaint_updated | survey_id, order_id, status=open/in_progress/resolved, actor_id |

Sem texto do cliente, e-mail, token ou foto. Publicação/reprovação e respostas
seguem hooks nativos WordPress, como transition_comment_status; consumir ID e reler
a avaliação nativa quando autorizado. Eventos nativos importados não equivalem a
nova intenção do cliente. Importações não emitem os eventos ArchGTi de submissão.

Hooks síncronos não são entrega garantida: consumidores idempotentes, rápidos e sem
exceções; tarefas pesadas pertencem às filas existentes do Marketing. O motor deve
revalidar permissões/consentimento e estado corrente antes de agir. Não enviar
campanha automaticamente como efeito de avaliar, favoritar ou reclamar.

## Integração 0.2.0 — contrato Marketing 0.11.0

O adaptador implementa os filtros/ações de `archgti-marketing-engine/docs/SERVICE-CONTRACTS.md`.
Esta seção substitui a divisão anterior de alertas exclusivamente pelo CE.
Não cria consentimento de ofertas, não emite eventos retroativos da migração e
não altera contrato financeiro. Detalhes e limitações no README da versão 0.2.0.
