# Cobertura das rotas administrativas

Inventário real por sessão administrativa no staging, com fontes dos plugins ativos de produção. “Renderização” registra abertura HTTP e presença do shell/adaptador; não equivale a executar todas as ações comerciais de cada integração. Endpoints de ações e configurações com efeitos externos não foram acionados automaticamente.

| Tela | Destino | Estratégia | Renderização |
|---|---|---|---|
|Regras de Frete Motoristas|`edit.php?post_type=motorista_regra`|shell e adaptador|HTTP 200|
|Adicionar post|`post-new.php?post_type=motorista_regra`|shell e adaptador|HTTP 200|
|Motoristas|`edit.php?post_type=motorista`|shell e adaptador|HTTP 200|
|Adicionar post|`post-new.php?post_type=motorista`|shell e adaptador|HTTP 200|
|Início|`admin.php?page=wc-admin`|shell e adaptador|HTTP 200|
|Pedidos|`admin.php?page=wc-orders`|fluxo dedicado|HTTP 200|
|Clientes|`admin.php?page=wc-admin&path=/customers`|shell e adaptador|HTTP 200|
|Checkout Form|`admin.php?page=checkout_form_designer`|shell e adaptador|HTTP 200|
|Cupons|`admin.php?page=coupons-moved`|shell e adaptador|HTTP 200|
|Melhor Envio|`admin.php?page=melhor-integrador`|shell e adaptador|HTTP 200|
|Relatórios|`admin.php?page=wc-reports`|shell e adaptador|HTTP 200|
|Campos do Checkout|`admin.php?page=woocommerce-extra-checkout-fields-for-brazil`|shell e adaptador|HTTP 200|
|Configurações|`admin.php?page=wc-settings`|shell e adaptador|HTTP 200|
|Status|`admin.php?page=wc-status`|shell e adaptador|HTTP 200|
|Destino do fornecedor|`admin.php?page=wc-addons`|shell e adaptador|HTTP 200|
|Extensões|`admin.php?page=wc-admin&path=/extensions`|shell e adaptador|HTTP 200|
|Variation Swatches|`admin.php?page=cfvsw_settings`|shell e adaptador|HTTP 200|
|Todos os produtos|`edit.php?post_type=product`|fluxo dedicado|HTTP 200|
|Adicionar novo produto|`post-new.php?post_type=product`|fluxo dedicado|HTTP 200|
|Marcas|`edit-tags.php?taxonomy=product_brand&post_type=product`|shell e adaptador|HTTP 200|
|Categorias|`edit-tags.php?taxonomy=product_cat&post_type=product`|shell e adaptador|HTTP 200|
|Tags|`edit-tags.php?taxonomy=product_tag&post_type=product`|shell e adaptador|HTTP 200|
|Atributos|`edit.php?post_type=product&page=product_attributes`|fluxo dedicado|HTTP 200|
|Avaliações|`edit.php?post_type=product&page=product-reviews`|fluxo dedicado|HTTP 200|
|Pagamentos|`admin.php?page=wc-settings&tab=checkout&from=PAYMENTS_MENU_ITEM`|shell e adaptador|HTTP 200|
|Visão geral|`admin.php?page=wc-admin&path=/analytics/overview`|shell e adaptador|HTTP 200|
|Produtos|`admin.php?page=wc-admin&path=/analytics/products`|shell e adaptador|HTTP 200|
|Receita|`admin.php?page=wc-admin&path=/analytics/revenue`|shell e adaptador|HTTP 200|
|Variações|`admin.php?page=wc-admin&path=/analytics/variations`|shell e adaptador|HTTP 200|
|Pedidos|`admin.php?page=wc-admin&path=/analytics/orders`|shell e adaptador|HTTP 200|
|Categorias|`admin.php?page=wc-admin&path=/analytics/categories`|shell e adaptador|HTTP 200|
|Cupons|`admin.php?page=wc-admin&path=/analytics/coupons`|shell e adaptador|HTTP 200|
|Downloads|`admin.php?page=wc-admin&path=/analytics/downloads`|shell e adaptador|HTTP 200|
|Impostos|`admin.php?page=wc-admin&path=/analytics/taxes`|shell e adaptador|HTTP 200|
|Estoque|`admin.php?page=wc-admin&path=/analytics/stock`|shell e adaptador|HTTP 200|
|Configurações|`admin.php?page=wc-admin&path=/analytics/settings`|shell e adaptador|HTTP 200|
|Visão geral|`admin.php?page=wc-admin&path=/marketing`|shell e adaptador|HTTP 200|
|Cupons|`edit.php?post_type=shop_coupon`|fluxo dedicado|HTTP 200|
|Google for WooCommerce|`admin.php?page=wc-admin&path=/google/start`|shell e adaptador|HTTP 200|
|Página inicial|`admin.php?page=elementor-home`|shell e adaptador|HTTP 200|
|Theme Builder|`admin.php?page=elementor-app&ver=4.4.2&return_to=%2Fwp-admin%2Fadmin.php%3Fpage%3Darchgti-panel%26route%3Ddiagnostics#/site-editor`|canvas nativo com retorno|HTTP 200|
|Início rápido|`admin.php?page=elementor`|shell e adaptador|HTTP 200|
|Elementor MCP|`admin.php?page=elementor-mcp`|shell e adaptador|HTTP 200|
|Submissions|`admin.php?page=e-form-submissions`|shell e adaptador|HTTP 200|
|Pronto para agentes|`admin.php?page=elementor-agents-ready`|shell e adaptador|HTTP 200|
|Todos os posts|`edit.php`|shell e adaptador|HTTP 200|
|Categorias|`edit-tags.php?taxonomy=category`|shell e adaptador|HTTP 200|
|Adicionar post|`post-new.php`|canvas nativo com retorno|HTTP 200|
|Tags|`edit-tags.php?taxonomy=post_tag`|shell e adaptador|HTTP 200|
|Adicionar arquivo de mídia|`media-new.php`|shell e adaptador|HTTP 200|
|Library|`upload.php`|shell e adaptador|HTTP 200|
|WebP Express|`upload.php?page=webp_express_conversion_page`|shell e adaptador|HTTP 200|
|Todas as páginas|`edit.php?post_type=page`|shell e adaptador|HTTP 200|
|Comentários|`edit-comments.php`|shell e adaptador|HTTP 200|
|Todos os modelos|`edit.php?post_type=elementor_library`|shell e adaptador|HTTP 200|
|Adicionar página|`post-new.php?post_type=page`|canvas nativo com retorno|HTTP 200|
|Adicionar novo modelo|`post-new.php?post_type=elementor_library`|shell e adaptador|HTTP 200|
|Categorias|`edit-tags.php?taxonomy=elementor_library_category&post_type=elementor_library`|shell e adaptador|HTTP 200|
|Temas|`themes.php`|shell e adaptador|HTTP 200|
|Design|`site-editor.php`|canvas nativo com retorno|HTTP 200|
|Personalizar|`customize.php?return=%2Fwp-admin%2Fadmin.php%3Fpage%3Darchgti-panel%26route%3Ddiagnostics`|canvas nativo com retorno|HTTP 200|
|Fontes|`font-library.php`|shell e adaptador|HTTP 200|
|Widgets|`widgets.php`|canvas nativo com retorno|HTTP 200|
|Editor de arquivos de tema|`theme-editor.php`|shell e adaptador|HTTP 200|
|Menus|`nav-menus.php`|shell e adaptador|HTTP 200|
|ArchPanel|`admin.php?page=archgti-panel`|fluxo dedicado|HTTP 200|
|ArchGTi|`admin.php?page=archgti-mundom`|shell e adaptador|HTTP 200|
|Ferramentas disponíveis|`tools.php`|shell e adaptador|HTTP 200|
|Importar|`import.php`|shell e adaptador|HTTP 200|
|Exportar|`export.php`|shell e adaptador|HTTP 200|
|Diagnóstico|`site-health.php`|shell e adaptador|HTTP 200|
|Exportar dados pessoais|`export-personal-data.php`|shell e adaptador|HTTP 200|
|Apagar dados pessoais|`erase-personal-data.php`|shell e adaptador|HTTP 200|
|Ações agendadas|`tools.php?page=action-scheduler`|shell e adaptador|HTTP 200|
|Sentry|`tools.php?page=wp-sentry`|shell e adaptador|HTTP 200|
|Ferramentas|`admin.php?page=hostinger-tools`|shell e adaptador|HTTP 200|
|Hostinger|`admin.php?page=hostinger`|shell e adaptador|HTTP 200|
|Reach|`admin.php?page=hostinger-reach`|shell e adaptador|HTTP 200|
|Criador de Conteúdo com IA|`admin.php?page=hostinger-ai-assistant`|shell e adaptador|HTTP 200; ocorrência de integração: ver relatório|
|Getting Started|`admin.php?page=mrm-admin#/getting-started`|shell e adaptador|HTTP 200|
|Contatos|`admin.php?page=mrm-admin#/contacts`|shell e adaptador|HTTP 200|
|Campanhas|`admin.php?page=mrm-admin#/campaigns`|shell e adaptador|HTTP 200|
|Automações|`admin.php?page=mrm-admin#/automations`|shell e adaptador|HTTP 200|
|Formulários|`admin.php?page=mrm-admin#/forms`|shell e adaptador|HTTP 200|
|E-mails|`admin.php?page=mrm-admin#/email-templates`|shell e adaptador|HTTP 200|
|Ferramentas|`admin.php?page=mrm-admin#/tools/link-triggers`|shell e adaptador|HTTP 200|
|Análise|`admin.php?page=mrm-admin#/analytics`|shell e adaptador|HTTP 200|
|Carrinho abandonado|`admin.php?page=mrm-admin#/abandoned-cart`|shell e adaptador|HTTP 200|
|Painel|`admin.php?page=mrm-admin`|shell e adaptador|HTTP 200|
|Integrações|`admin.php?page=mrm-admin#/integrations`|shell e adaptador|HTTP 200|
|Configurações|`admin.php?page=mrm-admin#/settings/business-info`|shell e adaptador|HTTP 200|
|AI Assistant|`admin.php?page=mrm-admin#/ai-assistant`|shell e adaptador|HTTP 200|
|Meu Jetpack|`admin.php?page=my-jetpack`|shell e adaptador|HTTP 200|
|Boost|`admin.php?page=jetpack-boost`|shell e adaptador|HTTP 200|
|Configurações Gerais|`admin.php?page=tinvwl`|shell e adaptador|HTTP 200|
|Lista de desejo|`admin.php?page=tinvwl-wishlists`|shell e adaptador|HTTP 200|
|Integrations|`admin.php?page=tinvwl-integrations-settings`|shell e adaptador|HTTP 200|
|Opções de estilo|`admin.php?page=tinvwl-style-settings`|shell e adaptador|HTTP 200|
|Painel de controle|`admin.php?page=fluid-checkout-dashboard`|shell e adaptador|HTTP 200|
|Upgrade|`admin.php?page=tinvwl-upgrade`|destino externo original|HTTP 200|
|Design|`admin.php?page=fluid-checkout-design-editor`|shell e adaptador|HTTP 200|
|Configurações|`admin.php?page=fluid-checkout`|shell e adaptador|HTTP 200|
|Home|`admin.php?page=hello-biz`|shell e adaptador|HTTP 200|
|Settings|`admin.php?page=hello-plus-settings`|shell e adaptador|HTTP 200|
|Theme Builder|`admin.php?page=elementor-app&ver=4.4.2#site-editor`|canvas nativo com retorno|HTTP 200|
|Todos os snippets|`admin.php?page=snippets`|shell e adaptador|HTTP 200|
|Stats|`admin.php?page=code-snippets-stats`|shell e adaptador|HTTP 200|
|Adicionar novo|`admin.php?page=add-snippet`|shell e adaptador|HTTP 200|
|O que há de novo|`admin.php?page=code-snippets-welcome`|shell e adaptador|HTTP 200|
|Configurações|`admin.php?page=snippets-settings`|shell e adaptador|HTTP 200|
|Backups|`admin.php?page=ai1wm_backups`|shell e adaptador|HTTP 200|
|Redefinir o Hub|`admin.php?page=ai1wm_reset`|shell e adaptador|HTTP 200|
|Destino do fornecedor|`admin.php?page=code_snippets_upgrade`|destino externo original|HTTP 200|
|Agendamentos|`admin.php?page=ai1wm_schedules`|shell e adaptador|HTTP 200|
|Configurações|`admin.php?page=relevanssi/relevanssi.php`|shell e adaptador|HTTP 200|
|Buscas dos usuários|`admin.php?page=relevanssi_user_searches`|shell e adaptador|HTTP 200|
|Pesquisa de administrador|`admin.php?page=relevanssi_admin_search`|shell e adaptador|HTTP 200|
|Painel|`admin.php?page=litespeed`|shell e adaptador|HTTP 200|
|Predefinições|`admin.php?page=litespeed-presets`|shell e adaptador|HTTP 200|
|Geral|`admin.php?page=litespeed-general`|shell e adaptador|HTTP 200|
|Cache|`admin.php?page=litespeed-cache`|shell e adaptador|HTTP 200|
|CDN|`admin.php?page=litespeed-cdn`|shell e adaptador|HTTP 200|
|Otimização de imagem|`admin.php?page=litespeed-img_optm`|shell e adaptador|HTTP 200|
|Otimização de página|`admin.php?page=litespeed-page_optm`|shell e adaptador|HTTP 200|
|Banco de dados|`admin.php?page=litespeed-db_optm`|shell e adaptador|HTTP 200|
|Rastreador|`admin.php?page=litespeed-crawler`|shell e adaptador|HTTP 200|
|Caixa de ferramentas|`admin.php?page=litespeed-toolbox`|shell e adaptador|HTTP 200|
|Meus pedidos|`admin.php?page=melhor-envio#/pedidos`|shell e adaptador|HTTP 200|
|Token|`admin.php?page=melhor-envio#/token`|shell e adaptador|HTTP 200|
|Configurações|`admin.php?page=melhor-envio#/configuracoes`|shell e adaptador|HTTP 200|
|InÍcio|`admin.php?page=loco`|shell e adaptador|HTTP 200; ocorrência de integração: ver relatório|
|Temas|`admin.php?page=loco-theme`|shell e adaptador|HTTP 200|
|Plugins|`admin.php?page=loco-plugin`|shell e adaptador|HTTP 200|
|WordPress|`admin.php?page=loco-core`|shell e adaptador|HTTP 200|
|Idiomas|`admin.php?page=loco-lang`|shell e adaptador|HTTP 200|
|Configurações|`admin.php?page=loco-config`|shell e adaptador|HTTP 200|
|Início|`index.php`|fluxo dedicado|HTTP 200|
|Atualizações|`update-core.php`|shell e adaptador|HTTP 200|
|Plugins instalados|`plugins.php`|shell e adaptador|HTTP 200|
|Adicionar plugin|`plugin-install.php`|shell e adaptador|HTTP 200|
|Editor de arquivos de plugin|`plugin-editor.php`|shell e adaptador|HTTP 200|
|Todos os usuários|`users.php`|shell e adaptador|HTTP 200|
|Adicionar usuário|`user-new.php`|shell e adaptador|HTTP 200|
|Perfil|`profile.php`|shell e adaptador|HTTP 200|
|Geral|`options-general.php`|shell e adaptador|HTTP 200|
|Conectores|`options-connectors.php`|shell e adaptador|HTTP 200|
|Escrita|`options-writing.php`|shell e adaptador|HTTP 200|
|Leitura|`options-reading.php`|shell e adaptador|HTTP 200|
|Discussão|`options-discussion.php`|shell e adaptador|HTTP 200|
|Mídia|`options-media.php`|shell e adaptador|HTTP 200|
|Links permanentes|`options-permalink.php`|shell e adaptador|HTTP 200|
|Privacidade|`options-privacy.php`|shell e adaptador|HTTP 200|
|FluentSMTP|`options-general.php?page=fluent-mail`|shell e adaptador|HTTP 200|
|Auth Form MM|`options-general.php?page=auth-form-mundom`|shell e adaptador|HTTP 200|
|Header Avançado|`options-general.php?page=advanced-header-settings`|shell e adaptador|HTTP 200|
|Parcelamento PagBank|`options-general.php?page=parcelamento-pagbank-custom`|shell e adaptador|HTTP 200|
|WC Parcelas|`options-general.php?page=wc-parcelas`|shell e adaptador|HTTP 200|
|WebP Express|`options-general.php?page=webp_express_settings_page`|shell e adaptador|HTTP 200|
|WP Compress|`options-general.php?page=wpcompress`|shell e adaptador|HTTP 200|
|Hub|`admin.php?page=hostinger-get-onboarding`|controlador original preservado|não executada: configuração/importação/exportação/ação|
|Export/Import Settings|`admin.php?page=tinvwl-export-import-settings`|controlador original preservado|não executada: configuração/importação/exportação/ação|
|Begin setup|`admin.php?page=hello-biz-setup`|controlador original preservado|não executada: configuração/importação/exportação/ação|
|Importar|`admin.php?page=import-code-snippets`|controlador original preservado|não executada: configuração/importação/exportação/ação|
|Exportar|`admin.php?page=ai1wm_export`|controlador original preservado|não executada: configuração/importação/exportação/ação|
|Importar|`admin.php?page=ai1wm_import`|controlador original preservado|não executada: configuração/importação/exportação/ação|
