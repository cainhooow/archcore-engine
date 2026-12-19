<?php
// Concurrency regression for the checkout attempt store on a real MariaDB.
// php run.php <ce-path> [expect=pass|fail]   (expect=fail is the negative control: the suite must detect the defects)
// Needs CE_DB_PORT (a MariaDB root/t@127.0.0.1, database w); run.sh provides a disposable one.
$ce = $argv[1] ?? ''; $expect = ($argv[2] ?? 'pass') === 'fail';
putenv("CE_PATH=$ce");
$db = new mysqli('127.0.0.1', 'root', 't', 'w', (int) getenv('CE_DB_PORT'));
const COLS = "id bigint unsigned NOT NULL AUTO_INCREMENT, attempt char(64) NOT NULL, started_at datetime NOT NULL, last_seen_at datetime NOT NULL, last_active_at datetime NOT NULL, last_step varchar(16) NOT NULL DEFAULT '', steps text NULL, active_ms int unsigned NOT NULL DEFAULT 0, device varchar(8) NOT NULL DEFAULT '', channel varchar(32) NOT NULL DEFAULT '', cart_cents bigint unsigned NOT NULL DEFAULT 0, items smallint unsigned NOT NULL DEFAULT 0, ship_method varchar(32) NOT NULL DEFAULT '', pay_method varchar(32) NOT NULL DEFAULT '', ship_cents bigint unsigned NULL, friction text NULL, reason varchar(24) NOT NULL DEFAULT '', beats text NULL, order_id bigint unsigned NOT NULL DEFAULT 0, outcome varchar(16) NOT NULL DEFAULT '', outcome_at datetime NULL, resumed_at datetime NULL, resume_count smallint unsigned NOT NULL DEFAULT 0, user_id bigint unsigned NOT NULL DEFAULT 0, recovered_at datetime NULL, recovery_flow varchar(16) NOT NULL DEFAULT '', PRIMARY KEY (id), UNIQUE KEY attempt (attempt)";
$hash = null;
function reset_row(mysqli $db, array $over = []): void {
    global $hash; $hash ??= trim(shell_exec('CE_PATH=' . escapeshellarg(getenv('CE_PATH')) . ' php -r \'require "' . __DIR__ . '/shim.php"; echo agce_ck_hash(str_repeat("a",32));\''));
    $db->query('DROP TABLE IF EXISTS wp_agce_checkout'); $db->query('CREATE TABLE wp_agce_checkout (' . COLS . ') ENGINE=InnoDB');
    $old = gmdate('Y-m-d H:i:s', time() - 7200);
    $r = $over + ['attempt' => $hash, 'started_at' => $old, 'last_seen_at' => $old, 'last_active_at' => $old, 'user_id' => 7];
    $db->query('INSERT INTO wp_agce_checkout (' . implode(',', array_keys($r)) . ") VALUES ('" . implode("','", array_map([$db, 'real_escape_string'], $r)) . "')");
}
function swarm(array $jobs, float $lead = 1.2): array {
    $go = microtime(true) + $lead; $p = [];
    foreach ($jobs as $i => [$mode, $arg]) { $p[$i] = proc_open(['php', __DIR__ . '/worker.php', $mode, (string) $arg, (string) $go], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null); $pp[$i] = $pipes; }
    $out = []; foreach ($p as $i => $h) { $out[$i] = stream_get_contents($pp[$i][1]) . stream_get_contents($pp[$i][2]); proc_close($h); }
    return $out;
}
function row(mysqli $db): array { return $db->query('SELECT * FROM wp_agce_checkout WHERE id=1')->fetch_assoc(); }
$fail = 0; $results = [];
function check(string $name, bool $ok): void { global $results; $results[$name] = $ok; }

// 1. concurrent duplicate events count once
reset_row($db); swarm(array_fill(0, 8, ['beat', 'dupbeat001']));
$r = row($db); check('duplicate beats persisted once', $r['beats'] === 'dupbeat001' && (int) $r['active_ms'] === 10);
// 2. concurrent distinct events are all kept and accumulated
reset_row($db); swarm(array_map(fn($i) => ['beat', "distinct$i"], range(1, 8)));
$r = row($db); check('distinct beats all kept', count(array_filter(explode(',', $r['beats']))) === 8 && (int) $r['active_ms'] === 80 && (int) json_decode($r['steps'], true)['shipping']['ms'] === 80);
// 3. resume counted once per idle interval
reset_row($db); swarm(array_fill(0, 8, ['touch', '']));
check('resume counted once', (int) row($db)['resume_count'] === 1);
// 4. friction accumulation
reset_row($db); swarm(array_fill(0, 8, ['fric', '']));
check('friction accumulates', (int) json_decode(row($db)['friction'], true)['coupon_rejected'] === 8);
// 5. failed/cancelled never beat paid, whatever the order; paid is terminal
$okOut = true; $okFric = true;
foreach (range(1, 6) as $_) {
    reset_row($db); $jobs = [['out', 'failed'], ['out', 'cancelled'], ['out', 'paid'], ['out', 'failed'], ['out', 'paid']]; shuffle($jobs); swarm($jobs);
    $r = row($db); $okOut &= $r['outcome'] === 'paid'; $okFric &= (int) (json_decode((string) $r['friction'], true)['payment_error'] ?? 0) <= 1;
}
check('paid terminal under race', (bool) $okOut); check('failure friction at most once', (bool) $okFric);
reset_row($db, ['outcome' => 'paid']); swarm([['out', 'failed'], ['out', 'cancelled']]); check('paid not regressed', row($db)['outcome'] === 'paid');
// 6. recovery eligibility follows renewed activity
require __DIR__ . '/shim.php';
reset_row($db, ['last_seen_at' => gmdate('Y-m-d H:i:s', time() - 3600)]); $GLOBALS['wpdb']->m = $db; $_COOKIE['agce_ck'] = str_repeat('a', 32);
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla';
$idle = count(agce_ck_recoverable()); agce_ck_touch(false); $renewed = count(agce_ck_recoverable());
check('idle attempt eligible for recovery', $idle === 1); check('renewed activity removes eligibility', $renewed === 0);
// 7. lock contention keeps both writers; timeout loses nothing and reports retry; exceptions roll back
reset_row($db); $go = microtime(true) + 1.2;
$h = proc_open(['php', __DIR__ . '/worker.php', 'hold', '1500', (string) $go], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $hp);
$w = swarm([['beat', 'waiter0001']], 1.3); proc_close($h);
check('waiter proceeds after lock release', str_contains(row($db)['beats'] ?? '', 'waiter0001'));
reset_row($db); putenv('LOCK_WAIT=1'); $go = microtime(true) + 1.2;
$h = proc_open(['php', __DIR__ . '/worker.php', 'hold', '3500', (string) $go], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $hp);
$o = swarm([['beat', 'timeout001']], 1.3); proc_close($h); putenv('LOCK_WAIT');
$r = row($db); check('lock timeout reports retry, no partial write', str_contains($o[0], 'retry') && !str_contains((string) $r['beats'], 'timeout001'));
reset_row($db); swarm([['throw', '']]); $left = $db->query("SELECT COUNT(*) c FROM information_schema.innodb_trx")->fetch_assoc()['c'];
check('exception rolls back, no open transaction', (int) $left === 0);

$bad = array_keys(array_filter($results, fn($v) => !$v));
foreach ($results as $n => $v) echo ($v ? 'PASS ' : 'FAIL ') . $n . "\n";
if ($expect) { echo count($bad) ? "negative control detected " . count($bad) . " defect(s)\n" : "NEGATIVE CONTROL FAILED: suite did not detect defects\n"; exit(count($bad) ? 0 : 1); }
exit(count($bad) ? 1 : 0);
