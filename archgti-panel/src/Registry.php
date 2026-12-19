<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Trusted PHP extension API. Never accepts handlers or capabilities from HTTP input. */
final class Registry {
    private array $routes = [];
    private array $actions = [];
    private array $cards = [];
    private array $tools = [];
    private array $settings = [];
    private array $notifications = [];
    private array $adapters = [];
    public function route(string $id, array $definition): void {
        $this->validate($id, $definition);
        if (!is_callable($definition['render'] ?? null) || isset($this->routes[$id])) throw new \InvalidArgumentException('Rota inválida ou repetida.');
        $this->routes[$id] = $definition + ['icon'=>'pages','owner'=>'extension'];
    }
    public function action(string $id, array $definition): void {
        $this->validate($id, $definition);
        if (!$this->safeUrl($definition['url'] ?? '') || isset($this->actions[$id])) throw new \InvalidArgumentException('Ação inválida ou repetida.');
        $this->actions[$id] = $definition + ['icon'=>'plus'];
    }
    public function tool(string $id, array $definition): void {
        $this->validate($id, $definition);
        if (!$this->safeUrl($definition['url'] ?? '') || isset($this->tools[$id])) throw new \InvalidArgumentException('Ferramenta inválida ou repetida.');
        $this->tools[$id] = $definition + ['group'=>'Integrações','description'=>''];
    }
    public function setting(string $id,array $definition):void {
        $this->validate($id,$definition);
        if (!$this->safeUrl($definition['url']??'')||isset($this->settings[$id])) throw new \InvalidArgumentException('Configuração inválida ou repetida.');
        $this->settings[$id]=$definition+['group'=>'Integrações','description'=>''];
    }
    public function notification(string $id,array $definition):void {
        $this->validate($id,$definition);
        if (isset($this->notifications[$id])||(isset($definition['url'])&&!$this->safeUrl($definition['url']))) {
            throw new \InvalidArgumentException('Notificação inválida ou repetida.');
        }
        $this->notifications[$id]=$definition+['description'=>''];
    }
    public function adapter(string $id,array $definition):void {
        $this->validate($id,$definition);
        if (isset($this->adapters[$id])||!is_callable($definition['screen']??null)) throw new \InvalidArgumentException('Adaptador inválido ou repetido.');
        foreach (['styles','scripts'] as $type) {
            if (!isset($definition[$type])) continue;
            if (!is_array($definition[$type])) throw new \InvalidArgumentException('Forneça uma lista de handles registrados.');
            foreach ($definition[$type] as $handle) {
                if (!is_string($handle)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$handle)) throw new \InvalidArgumentException('Handle de adaptador inválido.');
            }
        }
        $this->adapters[$id]=$definition+['styles'=>[],'scripts'=>[]];
    }
    public function card(string $id, array $definition): void {
        $this->validate($id, $definition);
        if (!is_callable($definition['render'] ?? null) || isset($this->cards[$id])) throw new \InvalidArgumentException('Card inválido ou repetido.');
        $this->cards[$id] = $definition;
    }
    private function validate(string $id, array $definition): void {
        if (!preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $id) || empty($definition['label']) || !is_string($definition['label']) || empty($definition['capability']) || !is_string($definition['capability'])) throw new \InvalidArgumentException('Registro exige identificador, rótulo e capacidade.');
    }
    private function safeUrl(string $url): bool {
        $base = wp_parse_url(admin_url()); $target = wp_parse_url($url);
        return in_array($target['scheme'] ?? '', ['http','https'], true) && ($base['host'] ?? null) === ($target['host'] ?? null) && ($base['port'] ?? null) === ($target['port'] ?? null) && !isset($target['user']) && str_starts_with($target['path'] ?? '', $base['path'] ?? '/wp-admin/');
    }
    public function routes(): array { return $this->authorized($this->routes); }
    public function actions(): array { return $this->authorized($this->actions); }
    public function cards(): array { return $this->authorized($this->cards); }
    public function tools(): array { return $this->authorized($this->tools); }
    public function settings():array { return $this->authorized($this->settings); }
    public function notifications():array { return $this->authorized($this->notifications); }
    public function adapters():array { return $this->authorized($this->adapters); }
    private function authorized(array $items): array { return array_filter($items, static fn($item) => current_user_can($item['capability'])); }
    /** Trusted integrations may replace presentation only, preserving route authorization. */
    public function presentation(string $id,callable $render,string $label,bool $navigation=true):void {
        if(!isset($this->routes[$id]))throw new \InvalidArgumentException('Rota inexistente.');
        $this->routes[$id]['render']=$render;$this->routes[$id]['label']=$label;$this->routes[$id]['navigation']=$navigation;
    }
    public function get(string $id): ?array { return $this->routes()[$id] ?? null; }
    private static function quickViews(string $id): string {
        $sets = [
            'orders' => ['Todos'=>[],'A preparar'=>['status'=>'processing'],'Aguardando confirmação'=>['status'=>'on-hold'],'Pagamento pendente'=>['status'=>'pending'],'Concluídos'=>['status'=>'completed'],'Cancelados'=>['status'=>'cancelled']],
            'products' => ['Todos'=>[],'Publicados'=>['status'=>'publish'],'Rascunhos'=>['status'=>'draft'],'Sem estoque'=>['stock_status'=>'outofstock'],'Parcialmente disponíveis'=>['availability'=>'partial']],
            'inventory' => ['Todos'=>[],'Em estoque'=>['stock_status'=>'instock'],'Sem estoque'=>['stock_status'=>'outofstock'],'Sob encomenda'=>['stock_status'=>'onbackorder']],
        ];
        if (!isset($sets[$id])) return '';
        $current = [];
        foreach (['status','stock_status','availability'] as $key) if (isset($_GET[$key]) && is_string($_GET[$key])) $current[$key] = sanitize_key(wp_unslash($_GET[$key]));
        $out = '<nav class="ap-views" aria-label="Visões rápidas">';
        foreach ($sets[$id] as $label => $args) $out .= '<a href="'.esc_url(self::url($id,$args)).'"'.($current === $args ? ' aria-current="page"' : '').'>'.esc_html($label).'</a>';
        return $out.'</nav>';
    }
    public static function url(string $id, array $args = []): string { return add_query_arg(['page'=>'archgti-panel','route'=>$id] + $args, admin_url('admin.php')); }
    public function authorizeRequest(): void {
        $id = isset($_GET['route']) && is_string($_GET['route']) ? sanitize_key(wp_unslash($_GET['route'])) : 'dashboard';
        if (!$this->get($id)) wp_die('Você não tem permissão para acessar esta rota.', 'Acesso negado', ['response'=>403]);
    }
    public function render(): void {
        $id = isset($_GET['route']) && is_string($_GET['route']) ? sanitize_key(wp_unslash($_GET['route'])) : 'dashboard';
        $route = $this->get($id);
        if (!$route) wp_die('Você não tem permissão para acessar esta rota.', 'Acesso negado', ['response'=>403]);
        echo '<div class="wrap ap-app" id="ap-app" data-ap-route="'.esc_attr($id).'">';
        // Ponto onde o WordPress reposiciona avisos: acima do cabeçalho, e não no meio dele.
        echo '<hr class="wp-header-end">';
        [$area, $label] = Navigation::crumb($id);
        if ($id !== 'dashboard' && $area !== '') {
            $parent = Navigation::parentRoute($id); $parentRoute = $this->get($parent);
            $label = $label !== '' ? $label : (string)($parentRoute['label'] ?? $route['label']);
            echo '<nav class="ap-crumbs" aria-label="Você está em"><span>'.esc_html($area).'</span>';
            echo $parent !== $id && $parentRoute ? '<a href="'.esc_url(self::url($parent)).'">'.esc_html($label).'</a><span aria-current="page">'.esc_html($route['label']).'</span>' : '<span aria-current="page">'.esc_html($label).'</span>';
            echo '</nav>';
        }
        // Telas de extensões que não trazem título próprio recebem cabeçalho com orientação.
        $headings = [
            'native-reviews' => ['Avaliações','Responda clientes, acompanhe a satisfação e gere links de avaliação.'],
            'native-wishlist' => ['Favoritos','Veja os produtos que os clientes mais salvam para comprar depois.'],
            'whatsapp-chat' => ['Chat do WhatsApp','Defina o número, o nome e a saudação do botão de conversa da loja.'],
        ];
        if (isset($headings[$id])) echo '<div class="ap-page-heading"><div><h1>'.esc_html($headings[$id][0]).'</h1><p>'.esc_html($headings[$id][1]).'</p></div></div>';
        ob_start();
        ($route['render'])();
        $body = (string)ob_get_clean(); $views = self::quickViews($id);
        // As visões rápidas ficam logo abaixo do cabeçalho, antes dos filtros.
        $at = $views !== '' ? strpos($body, '<form class="ap-filter-bar"') : false;
        echo $at === false ? $body : substr_replace($body, $views, $at, 0); // phpcs:ignore -- saída já escapada pela própria rota
        echo '</div>';
    }
}
