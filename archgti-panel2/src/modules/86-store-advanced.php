<?php
/** MUNDO-145: opções avançadas do WooCommerce que ainda não tinham campo no painel. Só opções nativas; nada aqui altera pedidos nem armazenamento (HPOS fica no procedimento de qualificação). */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

ap2_option_settings(['id' => 'config-loja-avancado', 'label' => 'Opções avançadas da loja', 'module' => 'Configurações', 'icon' => 'gear', 'order' => 73, 'cap' => 'manage_woocommerce',
    'help' => 'Ajustes técnicos do WooCommerce. Se não souber para que serve, deixe como está: os valores atuais já funcionam.'], [
    'tracking' => ['woocommerce_allow_tracking', ['label' => 'Compartilhar dados de uso com o WooCommerce', 'type' => 'boolean', 'section' => 'Privacidade']],
    'market' => ['woocommerce_show_marketplace_suggestions', ['label' => 'Mostrar sugestões de extensões no painel antigo', 'type' => 'boolean']],
    'autocomplete' => ['woocommerce_address_autocomplete_enabled', ['label' => 'Sugerir endereço ao digitar no checkout', 'type' => 'boolean', 'section' => 'Checkout']],
    'lookup' => ['woocommerce_attribute_lookup_enabled', ['label' => 'Tabela de consulta de atributos (filtros mais rápidos)', 'type' => 'boolean', 'section' => 'Catálogo']],
    'lookup_direct' => ['woocommerce_attribute_lookup_direct_updates', ['label' => 'Atualizar a consulta de atributos na hora', 'type' => 'boolean']],
    'lookup_optimized' => ['woocommerce_attribute_lookup_optimized_updates', ['label' => 'Atualização otimizada da consulta de atributos', 'type' => 'boolean']],
    'sku_image' => ['woocommerce_product_match_featured_image_by_sku', ['label' => 'Associar imagem destacada ao produto pelo código (SKU) na importação', 'type' => 'boolean']],
]);
