# Continuidade administrativa — 05/12/2026

O ciclo financeiro está encerrado. O candidato aceito `20261205T052831Z`, sua
evidência selada e as melhorias locais de atestação permanecem preservados. V2
fica no backlog. Nenhum teste financeiro foi repetido nesta rodada.

## Paridade funcional priorizada

A matriz `feature-parity.csv` contém 196 entradas anteriores, das quais 159 são
renderizações históricas. Ausência de qualificação não prova função ausente.
As linhas RESUME e os relatórios posteriores delimitam as operações comprovadas.

| Prioridade | Lacuna e ação | Estado |
|---|---|---|
| 1 | Cadastro de clientes: API aceitava billing.email, mas formulário não oferecia o campo | Campo separado do e-mail da conta; criação, alteração, recarga, cancelamento, validação e revisão concorrente qualificados em navegador no laboratório |
| 1 | Lista de clientes perdia busca e página ao retornar pelo histórico | Busca por nome/e-mail/ID, página, retorno do cadastro e Voltar/Avançar qualificados; páginas inválidas usam 1; cancelamento anterior não encerra carregamento atual |
| 2 | Revisar ações avançadas de listas antes de criar novos controles | Catálogo e estoque agora transferem busca, status, tipo e disponibilidade para a lista completa; edição em lote nativa acessível com o resultado filtrado; não transportar página entre listas com tamanhos distintos |
| 3 | Importação/exportação WebP | Cobertura anterior preservada; qualificar no laboratório sem duplicar controles existentes |
| Estratégica | Substituição de TI Wishlist e Ryviu | Novos plugins independentes `archgti-wishlist` e `archgti-reviews`, candidato incremental local; priorizar migração/reconciliação e qualificação da troca |
| Backlog | Contrato financeiro v2 e migração do produtor | Adiados; ownership CE/Marketing de Claude; nenhuma implementação concorrente |

## Escopos preservados

Fiscal HTTP: qualificação sintética anterior mantida, sem homologação oficial.
Ryviu: configuração nativa preservada; SaaS remoto pendente. Wishlist/WebP:
configuração, permissões e layouts anteriores preservados. CSV Analytics pedidos
e estoque: evidências anteriores mantidas, sem ampliar o alcance para todos os
relatórios ou exportações massivas. Opportunities Center e integração Marketing:
rotas, controles e responsabilidades preservados.

## Verificação e próxima ação

### E-mail de cobrança

Criação e edição persistem e-mails distintos, confirmados por leitura WC_Customer
e recarga. Cancelar não cria conta; formato inválido impede envio; conflito de
revisão preserva dados. Consulta sem edição e recusa HTTP 403 verificadas.
Limite nativo reproduzido: a API WooCommerce rejeita billing.email vazio ao apagar
um valor existente; o cadastro anterior permanece. Não há suporte novo à remoção.

### Navegação por URL

Busca por nome/e-mail/ID, página 2, retorno do cadastro e Voltar/Avançar recarregam
resultados e controles. Páginas -1, fracionária, acima de 10000 e não numérica usam
1; modo desconhecido usa nome; busca por ID inválido permite recuperação.
Teste direcionado reproduziu aria-busy=false enquanto a nova busca ainda estava
pendente: o finally da requisição cancelada encerrava o carregamento atual.
Correção captura o signal por chamada e ignora conclusão cancelada. Cenário passou.

### Ações avançadas de listas

Evidência anterior já comprova acesso às superfícies nativas de produtos, pedidos
e cupons; não há motivo demonstrado para duplicar seus controles. Lacuna encontrada
no código: o link estático de catálogo/estoque perdia os filtros ao abrir a lista
completa. Implementada tradução dos filtros equivalentes para a URL nativa,
atualizada também pelo histórico e pela limpeza de filtros. Navegador confirmou
resultado filtrado e disponibilidade de edição em lote. A ação em lote não foi
executada novamente; não houve mudança em seu controlador.

Evidência desta rodada: `../../.codex-work/2026-12-05-administrative-parity/`.
Harness, resultados, capturas e relatório distinguem falhas iniciais de resultados
finais. Inspeção responsiva nas larguras 375/768/1366/1920, temas claro/escuro.
Somente testes direcionados às alterações; evidências anteriores mantidas.

## Repriorização estratégica — ARCH-NATIVE-WR-01

A exigência mais recente substitui a expansão de paridade dirigida a TI Wishlist
ou Ryviu pelo desenvolvimento de plugins próprios. Os adaptadores administrativos
e evidências anteriores continuam preservados; não ampliar essa paridade como
objetivo. WebP permanece no roadmap administrativo independente.

`archgti-wishlist` e `archgti-reviews` 0.1.0 são candidatos locais reutilizáveis.
Favoritos incluem visitante/conta, sincronização, produto/variação, estoque/preço
correntes, compartilhamento revogável, carrinho WooCommerce e rota ArchPanel.
Interesses de produto encaminham ao formulário CE existente, sujeito à política
do CE; nenhum alerta, consentimento ou infraestrutura de notificação é duplicado.

Reviews reutilizam comentários/estrelas/moderação/respostas nativas. Links de pedido
expiram, são revogáveis e invalidam após mudança do titular/itens. Fotos exigem
consentimento, ficam privadas até aprovação e podem ser retiradas sem apagar a
crítica. Pesquisa privada possui cinco dimensões, recomendação e atendimento.
Não há supressão por nota, nem verified baseado só na alegação do export/e-mail.

Ferramentas WP-CLI oferecem prévia, aplicação idempotente e rollback protegido
contra alterações posteriores. Preservam origem integral, vínculos, datas e status.
TI é lido sem alteração; listas migradas ficam privadas até decisão do titular.
Ryviu exige export individual real ou conexão autorizada: agregado não vira review.
Fotos/respostas remotas, listas anônimas e conflitos exigem reconciliação antes do
aceite definitivo. Terceiros permanecem instalados até qualificação completa.

Contratos v1 e instruções nos README/docs dos novos plugins. Ownership Codex:
Wishlist/Reviews; Claude: CE/Marketing. Coordenação persistida em
`.codex-work/cro-claude/CODEX-COORDENACAO.md`, sem presumir ciência/aceite.
Evidência: `.codex-work/2026-12-05-native-wishlist-reviews/`. O relatório da rodada
separa testes de laboratório de migração real, temas/blocos e release pendentes.
Nenhuma alteração em CE/Marketing/Core ou rotinas financeiras; v2 segue adiada.

Sem deploy. Publicação continua condicionada a candidato coordenado, aceite
independente e autorização do operador; manter backup, rollback e trava existentes.

## Continuidade local — ARCH-NATIVE-WR-02 — 05/12/2026

Wishlist/Reviews 0.2.0 implementam os contratos de serviços Marketing 0.11.0.
Wishlist passa a manter preferências explícitas por item e detectar preço/reposição
em lotes Action Scheduler; Marketing mantém envio, deduplicação e supressões.
Incluídos botões de catálogo/bloco WooCommerce, shortcode e Favoritos na conta.
ArchPanel tem detalhe das listas e moderação/resposta próprias de avaliações,
com permissões, nonce e proteção contra edição concorrente.

Migração ampliada: recuperação de lista anônima TI somente com cookie de titularidade
assinado e válido; respostas Ryviu como comentários filhos; fotos de pacote local
autorizado com prova de consentimento, reprocessamento e armazenamento privado.
Rollback cobre anexos e respostas, bloqueia edições posteriores e conserva
compatibilidade dos fingerprints intactos 0.1. Não altera tabelas dos terceiros.

Qualificação local usa os três plugins reais com a cópia preservada 0.11.0 em
`.codex-work/2026-12-05-native-wr-marketing/marketing-0.11.0` (a pasta ativa de
Marketing já avançou para 0.12.0). Evidências e limites no relatório dessa rodada.
Não equivale a migração real concluída: faltam export individual Ryviu e reconciliação
no clone da loja, tema/cache reais e transporte de e-mail. Sem deploy; financeiro
fechado e contrato v2 fora do escopo.

## Fechamento RC — ARCHPANEL-RC-20261205

Este registro prevalece sobre as próximas ações históricas acima. Implementado
workspace nativo Qualidade do catálogo (ver CATALOG-QUALITY.md), com auditoria
W18 conferida e prioridade por ID, dados atuais WC, edição individual/lote,
rascunhos factuais, prévia, aprovação explícita, histórico e reversão protegida.
Nenhum texto aplicado em produção.

WebP: gravação/restauração pelo formulário nativo, configurações e navegador de
conversão qualificados. Não existe import/export de configurações nessa versão;
a referência antiga combinava essa pendência com o TI Wishlist. Não foram criados
controles duplicados. Conversão/rewrites de hospedagem não homologados globalmente.

Wishlist/Reviews: W15–W18 revisados a partir dos backups 0.2.0, com aceite
independente dos deltas de compatibilidade, recuperação e exclusão de cache.
Ryviu não exige export: operador confirmou zero avaliações (MUNDO-82). TI real:
42 listas/14 itens importados em W17, preservados para rollback. Novos testes
sintéticos não são nova migração real. Corrigidas URLs REST em links simples nos
candidatos Wishlist 0.2.5 / Reviews 0.2.3. Shell corrige foco inicial do drawer.

Implementação e RC locais separados de publicação/piloto autorizado. Financeiro
v1 fechado, v2 adiada, sem novo gate ou deploy. Matriz atual, evidências, limites,
manifesto e instalação coordenada: `../../.codex-work/2026-12-05-archpanel-rc/`.
Handoffs/evidências históricos, inclusive os selados, permanecem intactos.

## Encerramento da rodada 1.x — ACCEPTANCE-ARCHPANEL-20261205

A produção foi conferida em rc.4; o rc.5 permanece candidato local, sem autorização
nova de publicação. Ele conserva o redesign e corrige criação guiada, revisão de
variações, localização de campos externos, navegação por teclado das amostras,
filtro/paginação de estoque e separação de contas/assinantes/compradores.
Diagnóstico e Biblioteca de mídia receberam orientação por tarefa, sem substituir
handlers nativos. Serviços WC, Business, Wishlist/Reviews e Marketing preservados.

Evidência e escopo final: `../../.codex-work/2026-12-05-archpanel-acceptance/`.
Consultar `RELATORIO.md`, `HANDOFF-CLAUDE.md` e `ROLLBACK.md` nessa pasta para
resultados efetivos, limites e instalação. Não reinterpretar testes históricos como
novas homologações. Piloto humano, dispositivos físicos e leitor de tela continuam
separados do aceite técnico. O aviso de compatibilidade HPOS não foi suprimido.

Esta rodada não inicia o ArchPanel 2.0. Claude recebeu do operador ownership
primário de runtime, design system, API, SDK e roteamento do 2.0. Reutilizar contratos
e evidências; não duplicar persistência comercial nem alterar o ciclo financeiro v1
encerrado. Contrato v2 continua adiado. Nova atuação Codex será no backlog e aceite
independente do 2.0, após este handoff.
