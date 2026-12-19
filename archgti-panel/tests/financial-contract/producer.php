<?php
// Run via wp eval-file on the isolated workbench, never production.
if (!defined('ABSPATH') || DB_HOST !== 'archpanel-workbench-db' || wp_parse_url(home_url(), PHP_URL_HOST) !== '127.0.0.1') throw new RuntimeException('Isolated lab required');
if (!function_exists('agce_financial_confirmation_read')) { echo "BLOCKED: shared producer absent\n"; exit(2); }
$path = getenv('ARCHPANEL_CONTRACT_MANIFEST');
if (!$path || !is_readable($path)) throw new RuntimeException('Synthetic manifest required; see README');
$manifest = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
$httpAttempts = 0; $writeAttempts = 0;
$blockHttp = static function () use (&$httpAttempts) { $httpAttempts++; throw new RuntimeException('Reader attempted HTTP'); };
$blockWrite = static function ($sql) use (&$writeAttempts) { if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $sql)) { $writeAttempts++; throw new RuntimeException('Reader attempted database write'); } return $sql; };
$results = [];
foreach ($manifest as $case) {
    $order = wc_get_order((int)$case['order_id']);
    if (!$order || $order->get_created_via() !== 'archpanel-producer-contract') throw new RuntimeException('Only explicit synthetic fixtures accepted');
    add_filter('pre_http_request', $blockHttp, PHP_INT_MAX);
    add_filter('query', $blockWrite, PHP_INT_MAX);
    try { $first = agce_financial_confirmation_read($order); $second = agce_financial_confirmation_read($order); $projected = ArchGTi\Panel\FinancialConfirmation::read($order); }
    finally { remove_filter('pre_http_request', $blockHttp, PHP_INT_MAX); remove_filter('query', $blockWrite, PHP_INT_MAX); }
    if ($httpAttempts || $writeAttempts) throw new RuntimeException('Reader swallowed a forbidden side-effect error');
    if (!is_array($first) || $first !== $second) throw new RuntimeException('Unstable snapshot');
    foreach (['version','state','source','freshness','checked_at','expires_at'] as $field) {
        if (!array_key_exists($field, $first) || !array_key_exists($field, $case['expected']) || $first[$field] !== $case['expected'][$field]) throw new RuntimeException($case['name'].': '.$field);
    }
    foreach ($case['projection'] as $field=>$expected) if ($projected[$field] !== $expected) throw new RuntimeException($case['name'].': projection '.$field);
    $results[] = ['case'=>$case['name'], 'pass'=>true];
}
if (!$results) throw new RuntimeException('Empty manifest is not qualification');
echo wp_json_encode(['scope'=>'prepared producer snapshots only; transition evidence required separately','checks'=>count($results),'results'=>$results], JSON_PRETTY_PRINT).PHP_EOL;
