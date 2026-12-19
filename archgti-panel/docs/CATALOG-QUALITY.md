# Qualidade do catálogo

Em Produtos → Qualidade do catálogo, os indicadores e filtros vêm dos produtos
publicados que a conta pode editar no WooCommerce. A referência W18 (05/12/2026)
é histórica: 224 publicados, 174 sem descrição textual, 219 sem resumo. O CSV
completo e seu hash ficam na evidência do RC. Os 172 IDs do CSV de prioridade
ordenam a fila; produtos novos seguem por ID. A auditoria não substitui dados WC.

Selecione até 20 produtos ou abra um cadastro individual. Prepare adições à
descrição/resumo, um novo atributo informado e textos alternativos por imagem.
Atributos existentes, vínculos de variações e substituição/remoção de conteúdo
continuam disponíveis no editor completo. As adições preservam integralmente o
HTML existente, inclusive imagens, tabelas de medidas, shortcodes e formatação.

“Gerar rascunhos” preenche somente descrições sem texto e resumos ausentes,
utilizando nome, SKU e atributos persistidos. Não infere composição, marca,
caimento, benefícios ou medidas. O lojista deve revisar a prévia, marcar o aceite
e confirmar a gravação. Preparar ou recuperar uma prévia nunca publica conteúdo.
O status do produto não muda. Imagens compartilhadas usam o mesmo alt nativo.

A prévia sanitiza adições HTML, mantém o original e usa iframe sem scripts,
formulários ou navegação, com política restrita de recursos. Toda gravação exige
sessão, nonce, capacidades por produto/anexo e, em publicados, publish_products.
Revisões incluem os campos envolvidos, nome/SKU/status e referências de mídia.

O histórico privado guarda autor, horário UTC, metadados usados, antes/depois,
aprovação, progresso, falha e reversão. O lote possui trava e deduplicação.
Falha tenta compensar os itens já tentados e registra o resultado. Uma queda
abrupta deixa estado applying/reverting: conferir o registro e os dados antes de
intervenção; não há repetição automática de uma operação interrompida.

“Reverter lote” restaura apenas descrições, atributos e alt do lote. Qualquer
edição posterior nos campos/referências protegidos bloqueia a reversão inteira
antes da primeira escrita. Preço, estoque, imagens/galeria e status não são
restaurados de snapshots antigos. Não use restauração integral de banco sobre
vendas recebidas depois da publicação.

Validação do candidato: `.codex-work/2026-12-05-archpanel-rc/`. Sem aplicação de
textos aos produtos de produção nem publicação de plugins nesta rodada.

## Política sem reposição — decisão do lojista

Catálogo e estoque mostram disponibilidade total/parcial/esgotada e os filhos
variáveis disponíveis/indisponíveis, sem apagar registros ou mudar o status
editorial. Esgotado é projeção do estoque WC, não metadado permanente de exclusão;
correções administrativas de estoque podem devolver o item à fila. A fila de
qualidade exclui esgotados por padrão e oferece inclusão explícita do histórico.
Produtos em estoque sem preço continuam na melhoria; falta de preço não equivale
a descontinuação. A prioridade W18 é aplicada depois da seleção de disponibilidade.

Estoque permanece editável. Encomenda/reposição não são ações oferecidas para
novas mutações no ArchPanel. Valores legados podem ser consultados por filtro;
controladores próprios recusam novas encomendas. Vitrine/checkout e cadastros
nativos pertencem à política de disponibilidade do Conversion Engine (Claude).
`Availability` projeta estoque WC e lê `agce_sellable_only/agce_unsellable_ids`
para indicar a vendabilidade central da vitrine. Produto com estoque, mas sem
preço, continua na fila de melhoria e recebe indicação para conferir cadastro. A gestão administrativa não
filtra nem apaga o cadastro original.

Wishlist preserva favoritos e preferências históricas; o filtro
`archgti_restock_allowed` tem padrão false para esta decisão. API, UI, detecção e
revalidação de despacho impedem avisos de reposição. Itens sem disponibilidade
não oferecem carrinho/interesse nem notificações de preço. Reviews preserva
compras passadas e aceita avaliação autorizada mesmo depois do esgotamento.
