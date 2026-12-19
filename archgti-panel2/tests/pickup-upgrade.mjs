// MUNDO-235: atualização de um ledger já existente (tabela antiga, ap2_pick_db=1, linha confirmada), como em produção.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
const C = (process.env.LAB_NAME || 'mm-ap2') + '-web';
const wp = (code) => execFileSync('docker', ['exec', '-u', 'www-data', C, 'php', '-r', 'require "/var/www/html/wp-load.php"; ' + code], { encoding: 'utf8' }).trim();
const P = 'ArchGTi\\Panel2\\Pickup';
wp(`global $wpdb; $t=${P}::table(); $wpdb->query("DROP TABLE IF EXISTS $t"); $wpdb->query("CREATE TABLE $t (order_id BIGINT UNSIGNED NOT NULL, day DATE NOT NULL, slot CHAR(5) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (order_id), KEY day_slot (day, slot))"); $wpdb->insert($t,["order_id"=>999001,"day"=>"2027-01-04","slot"=>"09:00","created_at"=>"2026-12-19 00:00:00"]); update_option("ap2_pick_db","1"); update_option("ap2_hours_weekly","seg 09:00-11:00"); update_option("ap2_hours_exceptions",""); update_option("ap2_pickup_capacity",2); update_option("ap2_pickup_capacity_dates","");`);
assert.equal(wp(`echo ${P}::used("2027-01-04","09:00");`), '1', 'linha antiga deixou de contar');
assert.equal(wp(`echo get_option("ap2_pick_db");`), '2');
assert.equal(wp(`global $wpdb; echo $wpdb->get_var("SHOW COLUMNS FROM ".${P}::table()." LIKE 'expires_at'");`), 'expires_at');
assert.equal(wp(`$r=${P}::reserve(999002,"2027-01-04","09:00"); echo is_wp_error($r)?$r->get_error_code():"ok";`), 'ok');
assert.equal(wp(`echo ${P}::used("2027-01-04","09:00");`), '2');
assert.equal(execFileSync('docker', ['exec', C, 'sh', '-c', 'grep -c "Unknown column" wp-content/debug.log 2>/dev/null || true'], { encoding: 'utf8' }).trim().replace('', '') || '0', '0');
wp(`global $wpdb; $wpdb->query("DELETE FROM ".${P}::table()." WHERE order_id IN (999001,999002)");`);
console.log('ok   upgrade do ledger existente');
