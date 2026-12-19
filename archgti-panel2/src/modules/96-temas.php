<?php
/** Temas sazonais: galeria, edição, agenda e histórico. A regra e os dados são do ArchCore (Seasonal); aqui só a entrada do menu. */
defined('ABSPATH') || exit;
if (!class_exists('\\ArchGTi\\MundoM\\Core\\Seasonal\\Module')) return;
archpanel2_view(['id' => 'temas-sazonais', 'component' => 'season', 'label' => 'Temas sazonais', 'module' => 'Marketing', 'workspace' => 'marketing', 'icon' => 'star', 'order' => 6,
    'cap' => 'manage_woocommerce', 'help' => 'Natal, Ano Novo, Black Friday e outras datas. Só muda o visual: preços, estoque, cupons, frete e pagamento não são tocados.',
    'blocks' => static fn() => []]);
