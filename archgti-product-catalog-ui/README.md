# ArchGTi Produtos e Catálogo

Versão **1.0.7** · Autor **ArchGTi/Cainhooow**.

Apresentação de produtos, vitrines, filtros, busca e favoritos do Mundo Masculino. Referências: `account-manager` 2.3.2 e `archgti-cart-checkout-ui` 1.1.4. Requer WooCommerce; adaptadores Elementor foram validados com Elementor 4.4.1 e PRO Elements 4.4.0.

## Integração

- Cards Elementor 1677 e 628 preservam os wrappers de loop, AJAX e Swiper. Cards nativos conservam os cinco hooks do template WooCommerce `content-product.php` 9.4.0.
- Layouts 228, 2828, 2819 e página 1043 são organizados em memória. Seus estilos antigos deixam de ser impressos durante a apresentação; os documentos e configurações do Elementor não são sobrescritos. O editor mantém sua renderização original.
- Filtros usam o shortcode, controlador e consultas existentes. A antiga folha global do filtro é retirada por hook; os estilos novos são restritos ao componente.
- As respostas AJAX do carregamento incremental usam o mesmo card inicial. A verificação administrativa distingue `wp_doing_ajax()` de telas administrativas.
- Variações refletem os dados e eventos do WooCommerce. Não seleciona atributos automaticamente, não realiza requisições próprias de compra e não altera estoque, preços, frete ou parcelas.
- No carrinho/checkout, o gerenciador legado de quantidade do produto é retirado da fila: essas telas já têm seus controles próprios no plugin de checkout. Isso evita a reinicialização conjunta dos inputs de quantidade.
- Galeria sem superfície adicional, zoom/lightbox nativos e miniaturas acessíveis. Descrição, informação adicional, avaliações e recomendações são seções independentes.
- Favoritos mantêm o formulário, nonces, seleção e remoção do TI Wishlist. No celular, a tabela vira uma composição em cards.
- A busca instantânea conserva seu controlador; a hierarquia original de preço do WooCommerce é reapresentada a partir da mesma resposta, com uma lista permitida de tags inertes.

## Manutenção

Ao duplicar ou substituir templates Elementor, revisar os IDs nos adaptadores antes de acrescentá-los. Comparar o template nativo ao atualizar WooCommerce. Revalidar Swatches, TI Wishlist, Melhor Envio, carrinho MundoM e WP Dark Mode após suas atualizações. A versão dos assets acompanha a versão do plugin.

O shortcode completo `ryviu_widget` não está registrado no ambiente inspecionado. O texto literal foi substituído por uma mensagem de indisponibilidade; agregados existentes continuam sendo obtidos do plugin de estrelas. Não foram criadas avaliações ou ativadas regras de comentários.

## Reversão

Desativar somente esta apresentação:

```sh
wp plugin deactivate archgti-product-catalog-ui
```

Os documentos originais voltam a renderizar. Invalidar os caches de página e otimização após a reversão. Não restaurar banco de pedidos ou sessões.

O `modal-api` foi atualizado separadamente para 1.1.1. Para revertê-lo, restaurar `modal-api-before.tar.gz` do backup privado em `/home/u447830793/codex-backups/20261122-product-catalog-ui/` na raiz do WordPress. Conferir `modal-backup.sha256` antes da restauração.

O relatório técnico, manifesto e evidências estão em `PRODUCT-CATALOG-IMPLEMENTATION-REPORT.md` e `archgti-product-catalog-ui-evidence/`, ao lado deste diretório no workspace. Os scripts em `tools/` são utilitários de linha de comando para `wp eval-file`, sem endpoints públicos.
