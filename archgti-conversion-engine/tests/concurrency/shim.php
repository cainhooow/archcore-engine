<?php
// Real CE includes/checkout.php over a real MariaDB with minimal WordPress stubs. CE_PATH selects the build under test.
mysqli_report(MYSQLI_REPORT_OFF); define('ARRAY_A','ARRAY_A'); define('ABSPATH','/x/'); define('HOUR_IN_SECONDS',3600); define('DAY_IN_SECONDS',86400);
$GLOBALS['hooks']=[]; $GLOBALS['routes']=[]; $GLOBALS['filters']=['agce_checkout_enabled'=>true];
function add_filter(...$a){} function add_shortcode(...$a){} function register_activation_hook(...$a){}
function add_action(...$a){ if($a[0]==='rest_api_init') $GLOBALS['hooks'][]=$a[1]; }
function apply_filters($n,$v){ return $GLOBALS['filters'][$n] ?? $v; }
function register_rest_route($ns,$r,$a){ $GLOBALS['routes'][$r]=$a['callback']; }
function agco_enabled(){return true;} function agce_consent_allows($x){return true;}
function is_admin(){return false;} function wp_doing_ajax(){return false;} function current_user_can($c){return false;}
function wp_salt($x){return 's';} function is_ssl(){return false;} function wp_is_mobile(){return false;}
function get_current_user_id(){return 0;} function wp_json_encode($v){return json_encode($v);}
function wp_parse_url($u,$c=-1){return parse_url($u,$c);} function home_url(){return 'http://x';}
function wp_unslash($v){return $v;} function update_option(...$a){} function get_option(...$a){return null;}
class WPDB { public $prefix='wp_'; public $m;
 function __construct(){ $this->m=new mysqli('127.0.0.1','root','t','w',(int) getenv('CE_DB_PORT')); }
 function prepare($q,...$a){ if(count($a)==1&&is_array($a[0]))$a=$a[0]; $i=0; return preg_replace_callback('/%[sd]/',function($m)use(&$i,$a){$v=$a[$i++]; return $m[0]=='%d'?(int)$v:"'".$this->m->real_escape_string((string)$v)."'";},$q);}
 function query($q){ $this->m->query($q); return $this->m->errno?false:$this->m->affected_rows; }
 function get_results($q,$o=null){ $r=$this->m->query($q); return $r?$r->fetch_all(MYSQLI_ASSOC):[]; }
 function get_row($q,$o=null){ $r=$this->m->query($q); return $r?($r->fetch_assoc()?:null):null; }
 function update($t,$d,$w){ $s=[];foreach($d as $k=>$v)$s[]="`$k`=".($v===null?'NULL':"'".$this->m->real_escape_string((string)$v)."'"); $c=[];foreach($w as $k=>$v)$c[]="`$k`='".$this->m->real_escape_string((string)$v)."'"; $this->m->query("UPDATE $t SET ".implode(',',$s).' WHERE '.implode(' AND ',$c)); return $this->m->errno?false:$this->m->affected_rows; }
}
class WP_REST_Request { function __construct(public array $j){} function get_json_params(){return $this->j;} }
$GLOBALS['wpdb']=new WPDB;
class FakeOrder { function __construct(private string $h){} function get_meta($k){return $this->h;} function get_id(){return 1;} }
function wc_get_order($o){ return $o; }
require rtrim(getenv('CE_PATH'),'/').'/includes/checkout.php';
foreach($GLOBALS['hooks'] as $h) $h();
