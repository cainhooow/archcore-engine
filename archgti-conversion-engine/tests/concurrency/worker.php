<?php
// worker.php <mode> <arg> <go-timestamp>: waits on a start barrier, then performs one operation on attempt 'aaaa…'.
require __DIR__ . '/shim.php';
[$_, $mode, $arg, $go] = $argv;
$_COOKIE['agce_ck'] = str_repeat('a', 32); $_SERVER['HTTP_USER_AGENT'] = 'Mozilla';
$GLOBALS['wpdb']->m->query('SET SESSION innodb_lock_wait_timeout=' . (int) (getenv('LOCK_WAIT') ?: 5));
while (microtime(true) < (float) $go) usleep(100);
$hash = agce_ck_hash(str_repeat('a', 32));
switch ($mode) {
    case 'beat': echo json_encode($GLOBALS['routes']['/checkout/beat'](new WP_REST_Request(['b' => $arg, 's' => 'shipping', 'v' => 10, 'i' => 1]))); break;
    case 'touch': agce_ck_touch(false); break;
    case 'fric': agce_ck_friction('coupon_rejected'); break;
    case 'out': agce_ck_outcome(new FakeOrder($hash), $arg, $arg === 'failed' ? 'payment_error' : null); break;
    case 'hold': agce_ck_locked(1, static function ($r) use ($arg) { usleep((int) $arg * 1000); return ['reason' => 'other']; }); break;
    case 'throw': agce_ck_locked(1, static function ($r) { throw new RuntimeException('x'); }); break;
}
