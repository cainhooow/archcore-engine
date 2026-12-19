<?php
// Pure backend contract test; no WordPress database, order or payment side effects.
define('ABSPATH', '/');
$actions = [];
function add_action($hook, $callback, $priority = 10) { global $actions; $actions[$hook][$priority][] = $callback; }
function add_filter($hook, $callback, $priority = 10) {}
function remove_accents($value) { return strtr($value, ['á'=>'a','ã'=>'a','ç'=>'c']); }
function delirevey_postcode($value) { $digits = preg_replace('/\D/', '', (string) $value); return strlen($digits) === 8 ? $digits : ''; }
function get_option($key, $default = false) { return $default; }
function get_posts($args) { return [(object) ['ID' => 11], (object) ['ID' => 12]]; }
function get_post_meta($id, $key, $single = true) {
    $data = [
        11 => ['_cep_inicial'=>'11900000','_cep_final'=>'11900999','_valor_frete'=>'6','_bairros_responsaveis'=>['Centro']],
        12 => ['_cep_inicial'=>'11900000','_cep_final'=>'11900999','_valor_frete'=>'35','_bairros_responsaveis'=>['Serrote']],
    ];
    return $data[$id][$key] ?? null;
}
require dirname(__DIR__) . '/includes/eligibility.php';
class FakeItem {
    public function __construct(private string $method, private int $rule) {}
    public function get_method_id(): string { return $this->method; }
    public function get_meta(string $key): int { return $this->rule; }
}
class FakeOrder {
    public function __construct(private string $postcode, private string $country, private string $neighborhood, private FakeItem $item, private string $billingPostcode = '', private string $billingNeighborhood = '') {}
    public function get_shipping_postcode(): string { return $this->postcode; }
    public function get_billing_postcode(): string { return $this->billingPostcode; }
    public function get_shipping_country(): string { return $this->country; }
    public function get_billing_country(): string { return ''; }
    public function get_shipping_methods(): array { return [$this->item]; }
    public function get_meta(string $key, bool $single = true): string { return $key === '_shipping_neighborhood' ? $this->neighborhood : $this->billingNeighborhood; }
}
$barrier = $actions['woocommerce_checkout_create_order'][20][0];
$cases = [
    ['bairro válido e regra correta', '11900-000', 'BR', 'Centro', 'motorista', 11, true],
    ['regra de outro bairro recusada', '11900-000', 'BR', 'Serrote', 'motorista', 11, false],
    ['bairro obrigatório ausente', '11900-000', 'BR', '', 'motorista', 11, false],
    ['CEP fora da zona', '11901-000', 'BR', 'Centro', 'motorista', 11, false],
    ['país estrangeiro recusado', '11900-000', 'AR', 'Centro', 'motorista', 11, false],
    ['retirada no limite inferior', '11800-000', 'BR', '', 'local_pickup', 0, true],
    ['retirada no limite superior', '11999-999', 'BR', '', 'local_pickup', 0, true],
    ['retirada fora do limite', '12000-000', 'BR', '', 'local_pickup', 0, false],
    ['bairro de cobrança não valida endereço de entrega diferente', '11900-000', 'BR', '', 'motorista', 11, false, '11800-000', 'Centro'],
    ['bairro de cobrança vale para mesmo CEP', '11900-000', 'BR', '', 'motorista', 11, true, '11900-000', 'Centro'],
];
$failed = 0;
foreach ($cases as $case) {
    [$name, $postcode, $country, $neighborhood, $method, $rule, $expected] = $case;
    $accepted = true;
    try { $barrier(new FakeOrder($postcode, $country, $neighborhood, new FakeItem($method, $rule), $case[7] ?? '', $case[8] ?? '')); }
    catch (Exception $error) { $accepted = false; }
    echo ($accepted === $expected ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    if ($accepted !== $expected) $failed++;
}
exit($failed ? 1 : 0);
