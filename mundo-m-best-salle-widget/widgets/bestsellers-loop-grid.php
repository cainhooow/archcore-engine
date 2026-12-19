<?php

/**
 * Widget Class: Best Sellers Loop Grid
 */

if (!defined('ABSPATH')) {
    exit;
}

class Elementor_BestSellers_Loop_Widget extends \Elementor\Widget_Base
{

    public function get_name()
    {
        return 'bestsellers_loop_grid';
    }

    public function get_title()
    {
        return esc_html__('Produtos Mais Vendidos Loop', 'elementor-bestsellers-loop');
    }

    public function get_icon()
    {
        return 'eicon-products';
    }

    public function get_categories()
    {
        return ['woocommerce-custom'];
    }

    public function get_keywords()
    {
        return ['woocommerce', 'products', 'bestsellers', 'mais vendidos', 'loop', 'grid'];
    }

    protected function register_controls()
    {

        // Seção de Conteúdo
        $this->start_controls_section(
            'content_section',
            [
                'label' => esc_html__('Configurações do Loop', 'elementor-bestsellers-loop'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        // Template do Elementor
        $templates = $this->get_elementor_templates();
        $this->add_control(
            'loop_template',
            [
                'label' => esc_html__('Template do Loop', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => $templates,
                'default' => '',
                'description' => esc_html__('Selecione um template do Elementor para usar no loop. Deixe vazio para usar o template padrão.', 'elementor-bestsellers-loop'),
            ]
        );

        // Número de produtos
        $this->add_control(
            'posts_per_page',
            [
                'label' => esc_html__('Número de Produtos', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::NUMBER,
                'default' => 8,
                'min' => 1,
                'max' => 100,
            ]
        );

        $this->add_control(
            'infinite_scroll',
            [
                'label' => esc_html__('Carregamento infinito', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => esc_html__('Ativado', 'elementor-bestsellers-loop'),
                'label_off' => esc_html__('Desativado', 'elementor-bestsellers-loop'),
                'return_value' => 'yes',
                'default' => 'yes',
                'description' => esc_html__('Carrega o próximo lote quando o visitante se aproxima do fim da grade.', 'elementor-bestsellers-loop'),
            ]
        );

        // Colunas
        $this->add_responsive_control(
            'columns',
            [
                'label' => esc_html__('Colunas', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => '4',
                'tablet_default' => '2',
                'mobile_default' => '1',
                'options' => [
                    '1' => '1',
                    '2' => '2',
                    '3' => '3',
                    '4' => '4',
                    '5' => '5',
                    '6' => '6',
                ],
                'selectors' => [
                    '{{WRAPPER}} .bestsellers-loop-grid' => 'grid-template-columns: repeat({{VALUE}}, 1fr);',
                ],
            ]
        );

        // Período de tempo
        $this->add_control(
            'time_period',
            [
                'label' => esc_html__('Período das vendas', 'elementor-bestsellers-loop'),
                'description' => esc_html__('Quantidade líquida nos pedidos pagos, pela data de pagamento. Depende do Analytics WooCommerce atualizado. Aleatório: até 1.000 produtos; paginação: até 100 páginas.', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'all_time' => esc_html__('Todo o Tempo', 'elementor-bestsellers-loop'),
                    '30_days' => esc_html__('Últimos 30 Dias', 'elementor-bestsellers-loop'),
                    '90_days' => esc_html__('Últimos 90 Dias', 'elementor-bestsellers-loop'),
                    '365_days' => esc_html__('Último Ano', 'elementor-bestsellers-loop'),
                ],
                'default' => 'all_time',
            ]
        );

        // Excluir produtos fora de estoque
        $this->add_control(
            'exclude_out_of_stock',
            [
                'label' => esc_html__('Excluir Fora de Estoque', 'elementor-bestsellers-loop'),
                'description' => esc_html__('Exibe somente produtos disponíveis e com preço. Produtos sob encomenda continuam elegíveis; os ocultados permanecem nas suas categorias.', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SWITCHER,
                'label_on' => esc_html__('Sim', 'elementor-bestsellers-loop'),
                'label_off' => esc_html__('Não', 'elementor-bestsellers-loop'),
                'return_value' => 'yes',
                'default' => 'yes',
            ]
        );

        // Filtro por categoria
        $this->add_control(
            'category',
            [
                'label' => esc_html__('Filtrar por Categoria', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SELECT2,
                'multiple' => true,
                'options' => $this->get_product_categories(),
                'default' => [],
                'label_block' => true,
            ]
        );

        // Ordenação
        $this->add_control(
            'orderby',
            [
                'label' => esc_html__('Ordenar Por', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'sales' => esc_html__('Mais Vendidos', 'elementor-bestsellers-loop'),
                    'title' => esc_html__('Título', 'elementor-bestsellers-loop'),
                    'date' => esc_html__('Data', 'elementor-bestsellers-loop'),
                    'price' => esc_html__('Preço', 'elementor-bestsellers-loop'),
                    'rand' => esc_html__('Aleatório', 'elementor-bestsellers-loop'),
                ],
                'default' => 'sales',
            ]
        );

        $this->add_control(
            'order',
            [
                'label' => esc_html__('Ordem', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'DESC' => esc_html__('Decrescente', 'elementor-bestsellers-loop'),
                    'ASC' => esc_html__('Crescente', 'elementor-bestsellers-loop'),
                ],
                'default' => 'DESC',
                'condition' => [
                    'orderby!' => 'rand',
                ],
            ]
        );

        $this->end_controls_section();

        // Seção de Estilo
        $this->start_controls_section(
            'style_section',
            [
                'label' => esc_html__('Grade', 'elementor-bestsellers-loop'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_responsive_control(
            'column_gap',
            [
                'label' => esc_html__('Espaçamento entre Colunas', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', '%', 'em'],
                'range' => [
                    'px' => [
                        'min' => 0,
                        'max' => 100,
                    ],
                ],
                'default' => [
                    'unit' => 'px',
                    'size' => 20,
                ],
                'selectors' => [
                    '{{WRAPPER}} .bestsellers-loop-grid' => 'column-gap: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'row_gap',
            [
                'label' => esc_html__('Espaçamento entre Linhas', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', '%', 'em'],
                'range' => [
                    'px' => [
                        'min' => 0,
                        'max' => 100,
                    ],
                ],
                'default' => [
                    'unit' => 'px',
                    'size' => 20,
                ],
                'selectors' => [
                    '{{WRAPPER}} .bestsellers-loop-grid' => 'row-gap: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'alignment',
            [
                'label' => esc_html__('Alinhamento', 'elementor-bestsellers-loop'),
                'type' => \Elementor\Controls_Manager::CHOOSE,
                'options' => [
                    'left' => [
                        'title' => esc_html__('Esquerda', 'elementor-bestsellers-loop'),
                        'icon' => 'eicon-text-align-left',
                    ],
                    'center' => [
                        'title' => esc_html__('Centro', 'elementor-bestsellers-loop'),
                        'icon' => 'eicon-text-align-center',
                    ],
                    'right' => [
                        'title' => esc_html__('Direita', 'elementor-bestsellers-loop'),
                        'icon' => 'eicon-text-align-right',
                    ],
                ],
                'default' => 'center',
                'selectors' => [
                    '{{WRAPPER}} .bestsellers-loop-grid' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();
    }

    protected function get_elementor_templates()
    {
        $templates = ['' => esc_html__('Padrão', 'elementor-bestsellers-loop')];

        $elementor_templates = get_posts([
            'post_type' => 'elementor_library',
            'posts_per_page' => 200,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        foreach ($elementor_templates as $template) {
            $templates[$template->ID] = $template->post_title;
        }

        return $templates;
    }

    protected function get_product_categories()
    {
        $categories = [];
        $terms = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'number' => 200,
        ]);

        if (!empty($terms) && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                $categories[$term->term_id] = $term->name;
            }
        }

        return $categories;
    }

    protected function render()
    {
        $display_settings = $this->get_settings_for_display();
        $display_settings['seed'] = (crc32(gmdate('Y-m-d') . ':' . get_current_blog_id() . ':' . $this->get_id()) % 2147483646) + 1;
        $settings = Mundom_Bestsellers_Query::sanitize_settings($display_settings);
        $query = new \WP_Query(Mundom_Bestsellers_Query::build_args($settings, 1));

        if ($query->have_posts()) {
            $infinite_scroll = !isset($display_settings['infinite_scroll'])
                || 'yes' === $display_settings['infinite_scroll'];
            $max_pages = min(Mundom_Bestsellers_Query::MAX_PAGE, (int) $query->max_num_pages);
            $query_json = wp_json_encode($settings);

            echo '<div class="bestsellers-loop-shell" data-page="1" data-max-pages="' . esc_attr($max_pages) . '" data-query="' . esc_attr($query_json) . '">';
            echo '<div class="bestsellers-loop-grid" style="display: grid;">';
            Mundom_Bestsellers_Query::render_items($query, $settings['loop_template']);

            echo '</div>';

            if ($infinite_scroll && $max_pages > 1) {
                echo '<div class="bestsellers-loop-sentinel" aria-hidden="true"></div>';
                echo '<div class="bestsellers-loop-status" role="status" aria-live="polite" aria-busy="false" hidden>';
                echo '<span class="bestsellers-loop-spinner" aria-hidden="true"></span>';
                echo '<span class="bestsellers-loop-status-text"></span>';
                echo '<button class="bestsellers-loop-retry" type="button" hidden>' . esc_html__('Tentar novamente', 'elementor-bestsellers-loop') . '</button>';
                echo '<a class="bestsellers-loop-fallback" href="' . esc_url(wc_get_page_permalink('shop')) . '" hidden>' . esc_html__('Ver todos os produtos', 'elementor-bestsellers-loop') . '</a>';
                echo '</div>';
            }

            echo '</div>';
            wp_reset_postdata();
        } else {
            echo '<p>' . esc_html__('Nenhum produto encontrado.', 'elementor-bestsellers-loop') . '</p>';
        }
    }

}
