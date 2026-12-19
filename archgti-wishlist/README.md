# ArchGTi Wishlist — 0.2.0

Candidato incremental local, independente de TI Wishlist. WooCommerce e PHP 8.1+;
Core API 1.x, Modal API e ArchPanel usam os registros públicos existentes. Sem
instalação, ativação ou desativação automática de terceiros. Sem deploy autorizado.

## Uso

Ativar somente no laboratório. Inserir `[archgti_wishlist]` em uma página da loja.
Produtos em templates clássicos WooCommerce recebem o botão de favoritos.
O plugin não altera templates de terceiros. Blocos de outros fornecedores precisam de adaptador e qualificação específicos.
A lista mostra preço/estoque atuais, link para o produto e controles de carrinho
renderizados pelo WooCommerce. Variações escolhidas são preservadas. Produtos
removidos continuam identificáveis na lista para permitir remoção pelo titular.

Visitante recebe segredo aleatório em cookie HttpOnly, SameSite=Lax, por 30 dias;
CSRF vinculado à sessão e verificação de origem protegem as mutações. No login,
mesclar com a lista autenticada sob lock e transação, conservando a data mais antiga
para duplicatas. Falhas conservam dados/cookie para tentativa posterior. Limite:
500 itens por lista, com leitura paginada de 50 itens; união acima disso exige reconciliação, sem truncamento.
Sem conta, perder o cookie impede recuperar a lista privada. Não há coleta de e-mail.

Compartilhar é explícito: link aleatório de leitura, revogável/rotacionável. Não
expõe identidade, procedência ou e-mail. Quem recebe pode adicionar produtos ao
próprio carrinho. Links de listas nunca autorizam edição nem alertas. Responses
REST são private/no-store; páginas compartilhadas recebem no-referrer/noindex.

ArchPanel: rota `native-wishlist`, capacidade `manage_woocommerce`, listagem
paginada de listas e procedência. Titulares controlam o compartilhamento. Migrações
são operações WP-CLI documentadas, sem botão destrutivo em listagens.

## Alertas e Marketing Engine 0.11.0

Salvar favorito nunca concede autorização. O titular autenticado escolhe preço e/ou
reposição em cada item, para o e-mail atual da conta. Visitantes podem manter e
compartilhar favoritos; precisam entrar na conta para ativar avisos. A preferência
não concede inscrição em ofertas. O Action Scheduler percorre até 100 preferências
por lote a cada cinco minutos, com cursor, preço de referência e transição de estoque.
Nenhuma detecção ou emissão ocorre no fluxo do visitante. Marketing recebe
`agme_wishlist_alert`; `agme_wishlist_active` reconfere posse, item e preferência.
O despacho também verifica o destinatário. Remoção do item, revogação ou mudança do
e-mail bloqueiam mensagens pendentes. Marketing é dono de fila, supressões, deduplicação
e prioridade dos leads CE. O link ao formulário CE continua disponível como alternativa.

A loja tem botões no produto e catálogo clássico, adaptador do bloco
`woocommerce/product-button`, shortcode `[archgti_wishlist_button product_id="123"]`
e item Favoritos em Minha conta. Blocos de outros fornecedores exigem seu adaptador.
ArchPanel permite examinar itens e preferências sem assumir a identidade do cliente.

## Migração e rollback

Backup verificado de banco/arquivos e export restrito antes de operar em dados
reais. Terceiros ficam instalados até reconciliação completa e aceite da troca.

```sh
wp archgti-wishlist export-ti --after=0 --limit=50 > /caminho-restrito/ti.json
wp archgti-wishlist import-ti /caminho-restrito/ti.json
wp archgti-wishlist import-ti /caminho-restrito/ti.json --apply
wp archgti-wishlist rollback-ti ID_DO_LOTE
wp archgti-wishlist rollback-ti ID_DO_LOTE --apply
```

Prévia por padrão; `--apply` grava. Export lê `tinvwl_lists/items` sem modificá-los;
paginar `--after` pelo último ID. Até 100 listas/500 itens por lista por lote,
arquivo até 16 MiB. Conteúdo original integral, IDs, autor, quantidade, preço
histórico, formdata, status, share_key e timestamps ficam na procedência privada.
Datas operacionais são convertidas da timezone declarada para UTC. Datas ausentes,
inválidas, pares duplicados ou lotes incompatíveis são recusados, sem inventar dados.
Produtos ausentes não são descartados. Importações idênticas são idempotentes;
origem alterada exige reconciliação. Listas e itens são criados atomicamente.

Listas importadas ficam separadas e privadas; autor autenticado original pode
acessá-las. Listas de visitante podem ser recuperadas no navegador original pelo controle
“Recuperar lista TI”: exige cookie TI assinado, válido e vinculado à lista importada.
O login conserva essa lista separada. Sem esse comprovante, exigem reconciliação;
conhecer um ID/share_key antigo não concede edição. Os links compartilhados antigos
não são habilitados automaticamente. Rollback apaga somente cópias criadas pelo
lote se seu fingerprint integral permanecer intacto; qualquer edição bloqueia a
operação. Export, fonte e backups permanecem. Não há uninstall destrutivo.

Contratos: [docs/CONTRACTS.md](docs/CONTRACTS.md). Evidências e limitações desta
rodada: `../.codex-work/2026-12-05-native-wishlist-reviews/`.

## 0.2.1

Shortcodes `[ti_wishlists_addtowishlist]` e `[ti_wishlistsview]` atendidos somente quando o TI não os registra
(`includes/compat.php`). Recuperação de lista antiga oferecida apenas a quem tem o cookie do TI (identificador lido
dele, em `session.ti_list`). ArchPanel mostra titular e produtos mais salvos. Corte e rollback:
`../.codex-work/cro-claude/w15/INVENTARIO-E-CORTE.md`.

## 0.2.2

Botões de favoritar voltam marcados após recarregar (`GET /saved`, sem criar sessão; visitante que nunca salvou não faz a requisição).

## 0.2.5 — candidato local
Corrige parâmetros de consulta REST em instalações com links permanentes simples; preserva URLs amigáveis, permissões e contratos. Qualificação independente em `.codex-work/2026-12-05-archpanel-rc/`. Sem deploy nesta rodada.
