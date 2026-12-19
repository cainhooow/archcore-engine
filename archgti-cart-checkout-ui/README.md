# ArchGTi — Carrinho e Checkout

Plugin: `archgti-cart-checkout-ui` · Autor: **ArchGTi/Cainhooow** · Versão: **1.1.4**.

Aplica a identidade do `account-manager` 2.3.2 ao carrinho, checkout e confirmação do pedido. Preserva o fundo do site e usa cartões escuros, campos com contraste, botões arredondados e foco visível. No desktop, formulário e resumo ocupam colunas independentes; em telas menores, o fluxo é empilhado.

## Integração

- WooCommerce 11.3.1, Fluid Checkout 5.0.1 e carrinho lateral MundoM 1.5.8 usados na validação.
- Mantém os shortcodes, campos, nonces, filtros e ações nativos. Não implementa endpoints, autenticação, cálculos de frete, parcelas, pagamentos ou criação de pedidos.
- Apresentação de cartão, boleto, Pix e pagamentos locais, incluindo seus campos e instruções. Configurações e disponibilidade dos gateways continuam nos plugins responsáveis.
- CSS comercial restrito a `.archgti-commerce-shell` e ao corpo comercial. CSS do drawer restrito a `#mundom-sidecart-menu` em todo o site.
- Os documentos Elementor de carrinho e checkout são preservados no banco. Nessas duas páginas, a renderização do conteúdo usa os shortcodes nativos para evitar wrappers e estilos legados; cabeçalho e rodapé continuam no tema. Personalizações editoriais futuras dessas páginas devem considerar essa integração.
- Quantidade usa o input nativo e dispara os eventos existentes. Atualização do carrinho, cupom e fragments continuam no WooCommerce.
- No celular/tablet, os próprios atalhos de carrinho e atendimento ficam depois dos cartões; voltam à posição original no desktop. Não duplica os controles nem troca os manipuladores de atendimento.

## Atualizações

Templates adaptados: `cart/cart.php` (11.3.0), `cart/cart-empty.php` (7.0.1) e `checkout/thankyou.php` (11.2.0). Ao atualizar WooCommerce, comparar esses três arquivos com os templates oficiais e acompanhar avisos de templates desatualizados. Ao atualizar Fluid Checkout, rever os seletores de etapas, edição, frete, pagamentos e resumo.

Nenhum arquivo de WooCommerce, Fluid Checkout, PagBank, Elementor ou dos plugins de regras de entrega/pagamentos locais é modificado.

## Instalação e reversão

Instalar o diretório em `wp-content/plugins/` e ativar **ArchGTi — Carrinho e Checkout**. Requer WooCommerce ativo. Não cria opções nem tabelas próprias.

Para reverter a apresentação, desativar somente este plugin:

```sh
wp plugin deactivate archgti-cart-checkout-ui
```

Os documentos originais do Elementor voltam a ser renderizados; dados de carrinho/pedidos continuam sob controle dos plugins existentes. Invalidar o cache das páginas comerciais após ativação/desativação. A versão dos assets acompanha a versão do plugin.

## Validação

Evidências e limites dos testes constam em `CART-CHECKOUT-IMPLEMENTATION-REPORT.md` no workspace do projeto. Compra e cobrança reais não fazem parte da validação visual: o teste de processamento intercepta o POST final; a confirmação usa objetos de pedido não salvos.
