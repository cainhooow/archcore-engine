// MUNDO-158/160/161: destinatários além de 200, canais independentes, falha parcial, repetição e concorrência. Transporte simulado; nada sai do laboratório.
import assert from 'node:assert/strict';
import { execFile, execFileSync } from 'node:child_process';
import { promisify } from 'node:util';
import crypto from 'node:crypto';
const box = (process.env.LAB_NAME || 'mm-ap2') + '-web';
const boot = 'require "/var/www/html/wp-load.php"; use ArchGTi\\Panel2\\Notifications as N; use ArchGTi\\Panel2\\Push; global $wpdb; $admin=get_user_by("login","admin")->ID; wp_set_current_user($admin); ';
const args = (code) => ['exec', '-u', 'www-data', box, 'php', '-r', boot + code];
const wp = (code) => execFileSync('docker', args(code), { encoding: 'utf8' });
const wpAsync = async (code) => (await promisify(execFile)('docker', args(code))).stdout;
let fails = 0;
const t = async (n, f) => { try { await f(); console.log('ok  ', n); } catch (e) { fails++; console.log('FAIL', n, e.message.slice(0, 500)); } };
const prefs = (o) => `update_user_meta($admin,"archpanel2_notify",json_decode('${JSON.stringify(o)}',true));`;
const ec = crypto.createECDH('prime256v1'); ec.generateKeys();
const keys = { p256dh: ec.getPublicKey().toString('base64url'), auth: crypto.randomBytes(16).toString('base64url') };
const run = Date.now();
// Dois aparelhos sintéticos (/a e /b) registrados pelo caminho real de inscrição.
const devices = () => wp(`delete_user_meta($admin,"archpanel2_push"); foreach(["a","b"] as $x){ $r=new WP_REST_Request("POST"); $r->set_header("content-type","application/json"); $r->set_body(wp_json_encode(["endpoint"=>"https://fcm.googleapis.com/qa/${run}/".$x,"keys"=>json_decode('${JSON.stringify(keys)}',true),"label"=>$x])); Push::subscribe($r); }`);
// Transporte: cada POST vira uma linha "aparelho código"; o código vem da opção qa_codes por aparelho.
const transport = (sleep = 0) => `add_filter("pre_http_request",function($p,$x,$u){ $d=basename($u); $codes=(array)get_option("qa_codes"); $c=$codes[$d]??201; file_put_contents("/tmp/qa-push-${run}","$d $c\\n",FILE_APPEND); usleep(${sleep}); return ["response"=>["code"=>$c],"body"=>"","headers"=>[],"cookies"=>[]]; },PHP_INT_MAX,3); `;
const sent = () => execFileSync('docker', ['exec', box, 'sh', '-c', `cat /tmp/qa-push-${run} 2>/dev/null; rm -f /tmp/qa-push-${run}`], { encoding: 'utf8' }).trim().split('\n').filter(Boolean).sort();
const codes = (o) => wp(`update_option("qa_codes",json_decode('${JSON.stringify(o)}',true));`);
const notice = (key, extra = '') => +wp(`${extra} N::deliver("${key}",["category"=>"pedidos","title"=>"Aviso QA"]); echo (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM ".N::table()." WHERE user_id=%d AND event_key=%s",$admin,"${key}"));`);
const base = { in_app: true, push: true };

await t('401 destinatários elegíveis recebem; repetir o evento não duplica', async () => {
  const out = wp(`require_once ABSPATH."wp-admin/includes/user.php"; $ids=[]; for($i=0;$i<401;$i++) $ids[]=wp_insert_user(["user_login"=>"qa${run}_".$i,"user_pass"=>wp_generate_password(),"user_email"=>"qa${run}_".$i."@example.test","role"=>"shop_manager"]);
    $fired=0; add_action("archpanel2/notification_created",function() use(&$fired){$fired++;}); $ev=["category"=>"pedidos","title"=>"QA"]; N::deliver("many${run}",$ev); $first=$fired; N::deliver("many${run}",$ev);
    $in=implode(",",array_map("intval",$ids)); echo json_encode([(int)$wpdb->get_var("SELECT COUNT(DISTINCT user_id) FROM ".N::table()." WHERE event_key='many${run}' AND user_id IN ($in)"), $fired-$first, (int)$wpdb->get_var("SELECT COUNT(*) FROM ".N::table()." WHERE event_key='many${run}'")===$first]); foreach($ids as $i) wp_delete_user($i);`);
  assert.deepEqual(JSON.parse(out), [401, 0, true]);
});

devices();
for (const [in_app, push] of [[true, true], [true, false], [false, true], [false, false]]) {
  await t(`canais independentes: painel=${in_app} aparelho=${push}`, async () => {
    codes({});
    const key = `ch${run}${+in_app}${+push}`;
    const out = wp(`${transport()} ${prefs({ in_app, push })} $count=function(){ return N::list(new WP_REST_Request("GET"))["unread"]; }; $before=$count(); N::deliver("${key}",["category"=>"pedidos","title"=>"QA"]);
      $id=(int)$wpdb->get_var("SELECT id FROM ".N::table()." WHERE user_id=$admin AND event_key='${key}'"); if($id) Push::deliver($admin,$id,1); echo $count()-$before;`);
    assert.equal(+out, in_app ? 1 : 0, 'central');
    assert.equal(sent().length, push ? 2 : 0, 'aparelhos');
  });
}

await t('falha parcial: a repetição vai só para o aparelho que falhou', async () => {
  codes({ b: 503 });
  const id = notice(`partial${run}`, prefs(base));
  wp(`${transport()} Push::deliver($admin,${id},1);`);
  assert.deepEqual(sent(), ['a 201', 'b 503']);
  codes({});
  wp(`${transport()} Push::deliver($admin,${id},2); Push::deliver($admin,${id},3); Push::deliver($admin,${id},1);`);
  assert.deepEqual(sent(), ['b 201']);
});

await t('410 remove o aparelho e não repete; aviso lido não é enviado', async () => {
  codes({ b: 410 });
  const id = notice(`gone${run}`, prefs(base));
  assert.equal(+wp(`${transport()} Push::deliver($admin,${id},1); Push::deliver($admin,${id},2); echo count(get_user_meta($admin,"archpanel2_push",true));`).trim(), 1);
  assert.deepEqual(sent(), ['a 201', 'b 410']);
  devices(); codes({});
  const read = notice(`read${run}`);
  wp(`${transport()} $wpdb->query("UPDATE ".N::table()." SET read_at=UTC_TIMESTAMP() WHERE id=${read}"); Push::deliver($admin,${read},1);`);
  assert.deepEqual(sent(), []);
});

await t('marcar como lido antes da fila não cancela o aviso oculto no painel', async () => {
  for (const [mode, body] of [['all', '["all"=>true]'], ['one', '["id"=>$id]']]) {
    devices(); codes({});
    const hidden = notice(`hidden${mode}${run}`, prefs({ in_app: false, push: true }));
    const visible = notice(`visible${mode}${run}`, prefs(base));
    const out = wp(`${prefs({ in_app: false, push: true })} foreach([${hidden},${visible}] as $id){ $r=new WP_REST_Request("POST"); $r->set_header("content-type","application/json"); $r->set_body(wp_json_encode(${body})); N::read($r); }
      $read=fn($i)=>(int)$wpdb->get_var("SELECT read_at IS NOT NULL FROM ".N::table()." WHERE id=$i"); echo json_encode([$read(${hidden}),$read(${visible})]); ${transport()} Push::deliver($admin,${hidden},1); Push::deliver($admin,${hidden},2);`);
    assert.deepEqual(JSON.parse(out), [0, 1], mode);
    assert.deepEqual(sent(), ['a 201', 'b 201'], mode);
  }
});

await t('execuções simultâneas enviam uma vez por aparelho', async () => {
  codes({});
  const id = notice(`race${run}`, prefs(base));
  await Promise.all(Array.from({ length: 6 }, () => wpAsync(`${transport(400000)} Push::deliver($admin,${id},1);`)));
  assert.deepEqual(sent(), ['a 201', 'b 201']);
});

await t('revogação feita durante um envio não é desfeita', async () => {
  devices(); codes({});
  const id = notice(`revoke${run}`, prefs(base));
  const sending = wpAsync(`${transport(1500000)} Push::deliver($admin,${id},1);`);
  await new Promise((r) => setTimeout(r, 1200));
  wp(`$d=get_user_meta($admin,"archpanel2_push",true); $r=new WP_REST_Request("POST"); $r->set_param("id",array_key_first($d)); Push::revoke($r);`);
  await sending; sent();
  assert.equal(+wp('echo count(get_user_meta($admin,"archpanel2_push",true));'), 1);
});
wp(`delete_option("qa_codes"); delete_user_meta($admin,"archpanel2_push"); delete_user_meta($admin,"archpanel2_notify");`);
process.exit(fails ? 1 : 0);
