# ArchGTi Reviews — 0.2.0

Candidato incremental local. Reutiliza comentários tipo `review`, metadado `rating`,
agregação de notas, moderação e respostas nativas WooCommerce/WordPress. Não altera
arquivos de terceiros. PHP 8.1+, WooCommerce; integração Core API 1.x e ArchPanel.

## Avaliações e pesquisas

Área de pedido da conta exibe os formulários ao titular. Alternativa:
`[archgti_reviews order_id="123"]` (o ID nunca concede acesso por si). Loja pode
emitir link de 30 dias na rota ArchPanel `native-reviews`; capacidade
manage_woocommerce + autorização do pedido. A emissão apenas mostra o link; não
manda e-mail automaticamente. Segredo aleatório fica no fragmento URL e só seu hash
é armazenado. Expiração, revogação e associação ao pedido são verificadas a cada
operação. Mudança do titular/e-mail ou dos itens/quantidades invalida o link. Considerar o link um segredo: quem o possui tem autorização para avaliar
produtos daquele pedido e responder sua pesquisa; sem dados de endereço/e-mail.

O fluxo por pedido exige status WooCommerce processing/completed e produto presente
no pedido local. Isso é comprovação de associação de compra para avaliação, sem
reabrir o contrato de confirmação financeira. Não representa receita validada para
Marketing. O flag importado de compra verificada é apenas procedência; nunca prova.
Na submissão nativa comum, digitar e-mail não prova identidade: só cliente
WP autenticado com compra local ganha verified=1.

Avaliações recebidas pelo fluxo de pedido ficam pendentes, qualquer que seja a
nota. Moderação e respostas possuem formulários próprios na rota ArchPanel, com nonce,
permissões por comentário e fingerprint contra sobrescrita concorrente. A superfície
WooCommerce permanece disponível. Não há
filtro por sentimento, supressão de crítica ou fabricação de reviews. Duplicatas
por cliente/e-mail e produto são recusadas sob lock, inclusive no formulário nativo.
Uma pesquisa por pedido; notas independentes de produto, atendimento, entrega,
embalagem e experiência geral (1–5), recomendação sim/não e comentário privado.
Pesquisas não criam comentários públicos. ArchPanel oferece médias por dimensão,
percentual de recomendação, contagem, atendimento aberto/em andamento/resolvido,
nota interna e proteção contra sobrescrita concorrente.

Até 3 fotos opcionais por review, cada uma até 1 MiB e 16 megapixels, JPEG/PNG/WebP.
Consentimento explícito é obrigatório. WordPress reprocessa como JPEG, descarta EXIF
e limita a 1600px. Blobs privados no banco não possuem URL pública de uploads.
Só reviews aprovadas com consentimento e produto publicado exibem fotos públicas;
moderadores autenticados com nonce podem inspecionar antes de aprovar. O mesmo link
ou titular pode retirar autorização e remover as fotos, preservando a crítica.
Expirado o link, o titular autenticado mantém essa opção no pedido elegível.

## Ryviu: export autorizado e migração reversível

Dados locais `ryviu_product_reviews_info`/total/média são agregados e **não**
permitem reconstruir comentários. O SaaS completo não está disponível neste
workspace. É necessário export real autorizado do Ryviu (JSON/CSV da conta da loja)
ou conexão autorizada com leitura das avaliações individuais, IDs estáveis,
produto/variação/pedido, autor/e-mail, datas e timezone, nota, conteúdo, status de
moderação, respostas, fotos e evidência de consentimento. Não adivinhar endpoints,
credenciais, associações nem reviews ausentes. Não remover Ryviu ou TI Wishlist.

Normalizar uma cópia preservando o export original. Envelope aceito:

```json
{"schema":1,"source":"ryviu","reviews":[{"id":"ID-ORIGINAL","product_id":123,"email":"cliente@example.invalid","author":"Cliente","rating":1,"comment":"Comentário real","created_at_gmt":"2021-02-03 04:05:06","status":"approved"}]}
```

Campos adicionais (variação, pedido, fotos, respostas, status original e claimed
verified) permanecem integralmente em raw_data privado. Associações precisam ser
reconciliadas com IDs WooCommerce reais. Status aceitos approved/pending/spam/trash;
mapear explicitamente o status do fornecedor, sem assumir publicação. Datas UTC
obrigatórias; preservar também timestamp/timezone originais em campos adicionais.
Até 100 registros/16 MiB por arquivo. Registros inválidos, agregados ou possíveis
duplicatas são recusados. Não mesclar automaticamente autores/produtos coincidentes.

```sh
wp archgti-reviews import-ryviu /caminho-restrito/ryviu-normalizado.json
wp archgti-reviews import-ryviu /caminho-restrito/ryviu-normalizado.json --apply
wp archgti-reviews rollback-ryviu ID-ORIGINAL
wp archgti-reviews rollback-ryviu ID-ORIGINAL --apply
```

Prévia é padrão. Aplicação é incremental por registro: se um registro falha, os
anteriores continuam rastreáveis por source_key e podem ser revertidos um a um;
repetição idêntica os ignora. Origem diferente com o mesmo ID exige reconciliação.
Timestamp, aprovação inclusive negativa e conteúdo original são preservados na
procedência; conteúdo exibido passa pelo sanitizador WordPress. Compra verificada
só é marcada se houver order_id local elegível, e-mail correspondente e item real.
Sem isso verified=0, mantendo a alegação original no raw_data.

Respostas podem ser migradas em `replies`: até 100 objetos com `id`, `author`,
`comment`, `created_at_gmt` e `status` explícitos, seguindo os formatos do review.
São comentários filhos nativos; autor, timestamp e moderação são preservados.

Fotos autorizadas usam `photo_package`: até três objetos com `authorized: true`,
`consent_reference` (referência à prova original), `consent_at_gmt` e `base64`.
O operador deve empacotar somente arquivos obtidos por export/download autorizado.
A prévia já valida e reprocessa as imagens com o editor WordPress; a aplicação usa
blobs privados, descarta EXIF e obedece à aprovação e retirada de consentimento.
Não há download arbitrário de URLs nem publicação de fotos sem prova. Campos
remotos antigos continuam integralmente na procedência, aguardando reconciliação.

Rollback inclui fotos e respostas importadas. Fingerprint cobre texto das respostas
e conteúdo das fotos; alterações posteriores bloqueiam exclusão. Falhas de exclusão
revertem a transação no banco. Fingerprints intactos da versão 0.1 permanecem
compatíveis. Preservar backup verificado, export e terceiros até aceite completo.

## Marketing Engine 0.11.0

Filtros reais `agme_review_links` e `agme_review_submitted`, ações reais
`agme_review_received`. O agendador obtém os dois links HTTPS assinados, sem HTTP e
sem usuário logado, válidos por pelo menos 30 dias. São capacidades com hash no
banco, expiração, revogação e vínculo ao titular/itens do pedido. O link de satisfação
prioriza o formulário privado; ambos mantêm acesso à avaliação pública, sem filtragem
por nota. Reviews e pesquisas nativas notificam Marketing somente após persistir;
a migração histórica não emite esses eventos. Marketing cancela lembretes e decide
alertas internos. Submissões WooCommerce sem pedido explicitamente associado não
inventam associação a um pedido. Nenhuma regra financeira é alterada.

Contratos: [docs/CONTRACTS.md](docs/CONTRACTS.md). Testes e checkpoint em
`../.codex-work/2026-12-05-native-wishlist-reviews/`. A qualificação atual é de
laboratório; não inclui dados reais Ryviu, todos os temas/blocos ou publicação.

## 0.2.1

`[ryviu_shortcode_loop]`, `[ryviu_shortcode_stars]` e `[ryviu_widget]` atendidos somente quando nenhum fornecedor os
registra (`includes/compat.php`), com notas reais do WooCommerce.

## 0.2.3 — candidato local
Corrige parâmetros de consulta REST em instalações com links permanentes simples; preserva URLs amigáveis, permissões e contratos. Qualificação independente em `.codex-work/2026-12-05-archpanel-rc/`. Sem deploy nesta rodada.
