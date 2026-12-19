<?php
// Pure contract fixtures, no WordPress, gateway, network or persistent writes.
define('ABSPATH', __DIR__);
class WC_Order { public function get_currency(){return 'BRL';} public function get_total_refunded(){return $GLOBALS['woo_refund'] ?? 0;} public function get_total(){return '100.00';} }
function agce_financial_confirmation_read($order) { return $GLOBALS['contract_response']; }
require dirname(__DIR__, 2) . '/src/FinancialConfirmation.php';
$fixtures = json_decode(file_get_contents(__DIR__.'/fixtures.json'), true, 512, JSON_THROW_ON_ERROR);
$results = [];
foreach ($fixtures['cases'] as $case) {
    $response = $case['response']; $now = time();
    foreach (['checked_at', 'expires_at'] as $field) if (is_int($response[$field])) $response[$field] += $now;
    if (isset($response['refund']['checked_at'])) $response['refund']['checked_at'] += $now;
    $GLOBALS['woo_refund'] = $case['woo_refund'] ?? 0;
    $GLOBALS['contract_response'] = $response;
    $actual = ArchGTi\Panel\FinancialConfirmation::read(new WC_Order());
    foreach ($case['expected'] as $key=>$value) if ($actual[$key] !== $value) throw new RuntimeException($case['name'].': '.$key);
    $results[] = ['case'=>$case['name'], 'pass'=>true];
}
echo json_encode(['scope'=>'synthetic consumer contract; producer not qualified','checks'=>count($results),'results'=>$results], JSON_PRETTY_PRINT).PHP_EOL;
