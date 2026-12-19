<?php
/**
 * Execução das automações: estado persistente por contato, reserva atômica, uma ação no Action Scheduler para o
 * próximo vencimento, tentativas limitadas e recuperação de execuções interrompidas. Mensagens saem somente pela
 * fila (chave `wf:{fluxo}:{execução}:{bloco}`), que reconfere supressão no momento do envio.
 */

defined('ABSPATH') || exit;

const AGME_EXEC_STATUS = ['waiting' => 'Aguardando', 'running' => 'Em andamento', 'paused' => 'Pausada', 'done' => 'Concluída', 'stopped' => 'Encerrada por regra', 'cancelled' => 'Cancelada', 'failed' => 'Falhou'];
const AGME_EXEC_BATCH = 25;
const AGME_EXEC_STALE = 600;

/**
 * Inscreve um contato. A mesma chave de evento nunca cria segunda execução. Em modo de teste entram somente os
 * endereços da lista de teste: clientes e contatos históricos não são tocados.
 * @return int id da execução criada; 0 se não criada
 */
function agme_wf_enroll($wf, $contact_id, $event_key, $context = [], $when = 0)
{
    global $wpdb;
    if (agme_sim_active()) return agme_sim_violation('inscrição real');
    $contact = agme_get_contact((int) $contact_id);
    if (!$contact || 'active' !== $wf['status']) return 0;
    $live = (bool) $wf['live'];
    if (($live && !agme_production_enabled()) || (!$live && !in_array($contact['email'], agme_test_recipients(), true))) return 0;
    $revision = agme_wf_revision($wf['published_revision']);
    $trigger = $revision ? agme_wf_trigger($revision['definition']) : null;
    if (!$trigger) return 0;
    $now = current_time('mysql', true);
    $ok = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . agme_table('executions') . " (workflow_id,revision_id,contact_id,event_key,status,node,context,run_at,created_at,updated_at) VALUES (%d,%d,%d,%s,'waiting',%s,%s,%s,%s,%s)",
        $wf['id'], $wf['published_revision'], $contact['id'], substr($event_key, 0, 120), $trigger['id'], wp_json_encode($context), gmdate('Y-m-d H:i:s', max(time(), (int) $when)), $now, $now));
    if (1 !== $ok) return 0;
    $id = (int) $wpdb->insert_id;
    agme_execution_log($id, $trigger['id'], 'trigger', 'entrou no fluxo');
    agme_wf_schedule_runtime();
    return $id;
}

function agme_execution($id)
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . agme_table('executions') . ' WHERE id=%d', (int) $id), ARRAY_A);
    if ($row) $row['context'] = (array) json_decode($row['context'], true);
    return $row ?: null;
}

function agme_execution_log($id, $node, $type, $result)
{
    global $wpdb;
    $wpdb->insert(agme_table('execution_log'), ['execution_id' => (int) $id, 'node' => $node, 'type' => $type, 'result' => mb_substr($result, 0, 190), 'created_at' => current_time('mysql', true)]);
}

function agme_execution_end($id, $status, $detail)
{
    global $wpdb;
    $n = $wpdb->query($wpdb->prepare('UPDATE ' . agme_table('executions') . " SET status=%s, detail=%s, claim='', updated_at=%s WHERE id=%d AND status IN ('waiting','running','paused')", $status, mb_substr($detail, 0, 190), current_time('mysql', true), $id));
    if (1 === $n) agme_execution_log($id, '', $status, $detail);
    return 1 === $n;
}

function agme_wf_cancel_messages($like)
{
    global $wpdb;
    $wpdb->query($wpdb->prepare('UPDATE ' . agme_table('messages') . " SET status='cancelled' WHERE idempotency_key LIKE %s AND status IN ('queued','retry','held')", $like));
}

function agme_wf_hold_messages($workflow_id, $hold)
{
    global $wpdb;
    $t = agme_table('messages');
    $like = 'wf:' . (int) $workflow_id . ':%';
    $mark = 'automação pausada';
    if ($hold) $wpdb->query($wpdb->prepare("UPDATE $t SET status='held', detail=%s WHERE idempotency_key LIKE %s AND status IN ('queued','retry')", $mark, $like));
    else {
        $wpdb->query($wpdb->prepare("UPDATE $t SET status='queued', next_attempt_at=%s WHERE idempotency_key LIKE %s AND status='held' AND detail=%s", current_time('mysql', true), $like, $mark));
        agme_schedule_queue();
    }
}

/** Pausar, retomar ou cancelar uma execução específica. */
function agme_execution_action($id, $action)
{
    global $wpdb;
    $e = agme_execution($id);
    if (!$e) return false;
    $t = agme_table('executions');
    if ('cancel' === $action) {
        $ok = agme_execution_end($e['id'], 'cancelled', 'cancelada pela administração');
        if ($ok) agme_wf_cancel_messages('wf:' . $e['workflow_id'] . ':' . $e['id'] . ':%');
        return $ok;
    }
    if ('pause' === $action) return 1 === $wpdb->update($t, ['status' => 'paused'], ['id' => $e['id'], 'status' => 'waiting']);
    if ('resume' === $action) {
        $ok = 1 === $wpdb->update($t, ['status' => 'waiting'], ['id' => $e['id'], 'status' => 'paused']);
        if ($ok) agme_wf_schedule_runtime();
        return $ok;
    }
    return false;
}

function agme_wf_schedule_runtime()
{
    global $wpdb;
    if (!function_exists('as_schedule_single_action') || !did_action('action_scheduler_init')) return;
    $e = agme_table('executions');
    $w = agme_table('workflows');
    $next = $wpdb->get_var("SELECT MIN(e.run_at) FROM $e e INNER JOIN $w w ON w.id=e.workflow_id AND w.status='active' WHERE e.status='waiting'");
    // Execução presa também precisa de um despertar para ser recuperada.
    $stale = $wpdb->get_var("SELECT MIN(claimed_at) FROM $e WHERE status='running'");
    $times = array_filter([$next ? strtotime($next . ' UTC') : 0, $stale ? strtotime($stale . ' UTC') + AGME_EXEC_STALE + 1 : 0]);
    if (!$times) return;
    $at = max(time(), min($times));
    $planned = as_next_scheduled_action('agme_wf_run', [], 'agme');
    if (true === $planned) $planned = false;
    if (false !== $planned && $planned <= $at) return;
    if (false !== $planned) as_unschedule_all_actions('agme_wf_run', [], 'agme');
    as_schedule_single_action($at, 'agme_wf_run', [], 'agme');
}

function agme_wf_recover()
{
    global $wpdb;
    $t = agme_table('executions');
    $limit = gmdate('Y-m-d H:i:s', time() - AGME_EXEC_STALE);
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id,attempts FROM $t WHERE status='running' AND claimed_at<%s LIMIT 100", $limit), ARRAY_A) as $r) {
        if ((int) $r['attempts'] >= count(AGME_RETRY_DELAYS)) agme_execution_end((int) $r['id'], 'failed', 'interrompida repetidas vezes');
        // Repetir o bloco é seguro: envio e etiquetas têm chave única.
        else $wpdb->query($wpdb->prepare("UPDATE $t SET status='waiting', claim='', attempts=attempts+1 WHERE id=%d AND status='running' AND claimed_at<%s", $r['id'], $limit));
    }
}

function agme_wf_run()
{
    global $wpdb;
    $e = agme_table('executions');
    $w = agme_table('workflows');
    agme_wf_recover();
    $now = current_time('mysql', true);
    $done = [];
    foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT e.id FROM $e e INNER JOIN $w w ON w.id=e.workflow_id AND w.status='active' WHERE e.status='waiting' AND e.run_at<=%s ORDER BY e.run_at,e.id LIMIT %d", $now, AGME_EXEC_BATCH)) as $id) {
        if ($status = agme_execution_run((int) $id)) $done[(int) $id] = $status;
    }
    agme_wf_schedule_runtime();
    return $done;
}
add_action('agme_wf_run', 'agme_wf_run');

/** Houve pedido deste contato desde o início da execução? Falha, cancelamento e rascunho não contam. */
function agme_ordered_since($email, $since)
{
    if (!function_exists('wc_get_orders')) return false;
    $base = ['limit' => 1, 'return' => 'ids', 'type' => 'shop_order', 'date_created' => '>=' . (int) $since, 'status' => ['pending', 'on-hold', 'processing', 'completed']];
    if (wc_get_orders(['billing_email' => $email] + $base)) return true;
    $user = get_user_by('email', $email);
    return $user && wc_get_orders(['customer_id' => $user->ID] + $base);
}

/** Adaptador de produção do motor: dados reais, fila real, estado persistido sob reserva. */
class AGME_Live_Env implements AGME_Flow_Env
{
    private $wf;
    private $execution;
    private $contact;
    private $claim;

    public function __construct($wf, array $execution, array $contact, $claim = '')
    {
        $this->wf = $wf;
        $this->execution = $execution;
        $this->contact = $contact;
        $this->claim = $claim;
    }

    public function enter($node_id, array $node) {}
    public function now() { return time(); }
    public function ordered_since($since) { return agme_ordered_since($this->contact['email'], $since); }
    public function matches(array $rules, array $ctx) { return agme_rules_match($this->contact['id'], $rules, $ctx); }
    public function can_market() { return agme_can_market($this->contact['email']); }
    public function suppressions() { return agme_suppressions($this->contact['email']); }
    public function can_review() { return agme_can_review($this->contact['email']); }

    public function review_block(array $context) { return agme_review_block($context); }

    public function lead_active($lead)
    {
        global $wpdb;
        if (0 === strpos((string) $lead, 'wl:')) {
            [, $item, $type] = explode(':', $lead) + [1 => 0, 2 => ''];
            return true === apply_filters('agme_wishlist_active', false, (int) $item, $type);
        }
        $leads = $wpdb->prefix . 'agce_leads';
        return !agme_table_exists($leads) || (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $leads WHERE id=%d AND status IN ('confirmed','notified')", $lead));
    }

    public function product($id)
    {
        $p = function_exists('wc_get_product') ? wc_get_product($id) : null;
        return $p ? ['available' => $p->is_in_stock() && $p->is_purchasable(), 'price' => (float) $p->get_price()] : null;
    }

    public function send($node_id, array $node, $event)
    {
        $purpose = agme_trigger_components()[$event]['purpose'];
        $content = agme_flow_message($node, $this->execution['context'], $this->wf['id'], $this->wf['live']);
        if ('optin' === $purpose) $content['vars']['link_confirmacao'] = agme_confirm_url($this->contact);
        if ('order_delivered' === $event) {
            $links = agme_review_links($this->execution['context']['order_id'] ?? 0);
            $content['vars'] += ['link_avaliacao' => $links['product'] ?? '', 'link_satisfacao' => $links['order'] ?? ''];
        }
        if (!agme_enqueue($this->contact['id'], 'wf:' . $this->wf['id'] . ':' . $this->execution['id'] . ':' . $node_id, $content, $this->wf['live'] ? $purpose : 'test')) throw new RuntimeException('fila indisponível');
    }

    public function group($type, $action, $name)
    {
        global $wpdb;
        if ('add' === $action) agme_add_group($this->contact['id'], $type, $name);
        else $wpdb->delete(agme_table('groups'), ['contact_id' => $this->contact['id'], 'type' => $type, 'name' => $name]);
    }

    public function log($node_id, $type, $result) { agme_execution_log($this->execution['id'], $node_id, $type, $result); }

    /** Avança somente enquanto a reserva for desta passagem: cancelamento no meio do caminho vence. */
    private function move(array $data)
    {
        global $wpdb;
        return 1 === $wpdb->update(agme_table('executions'), $data + ['updated_at' => current_time('mysql', true)], ['id' => $this->execution['id'], 'claim' => $this->claim, 'status' => 'running']);
    }

    public function advance($node_id, $steps)
    {
        if ($this->move(['node' => $node_id, 'steps' => $steps, 'attempts' => 0])) return true;
        // Nada mudou no mesmo segundo é aceitável; reserva perdida não.
        $check = agme_execution($this->execution['id']);
        return $check && $check['claim'] === $this->claim;
    }

    public function wait($node_id, $steps, $seconds)
    {
        return $this->move(['status' => 'waiting', 'claim' => '', 'node' => $node_id, 'steps' => $steps, 'attempts' => 0, 'run_at' => gmdate('Y-m-d H:i:s', time() + $seconds)]);
    }

    public function retry($node_id, $attempts, $seconds)
    {
        return $this->move(['status' => 'waiting', 'claim' => '', 'node' => $node_id, 'attempts' => $attempts, 'run_at' => gmdate('Y-m-d H:i:s', time() + $seconds)]);
    }
}

/** @return string|null situação final desta passagem; null se outra execução reservou antes */
function agme_execution_run($id)
{
    global $wpdb;
    if (agme_sim_active()) return null;
    $t = agme_table('executions');
    $now = current_time('mysql', true);
    $claim = wp_generate_password(24, false);
    if (1 !== $wpdb->query($wpdb->prepare("UPDATE $t SET status='running', claim=%s, claimed_at=%s, updated_at=%s WHERE id=%d AND status='waiting' AND run_at<=%s", $claim, $now, $now, $id, $now))) return null;
    $e = agme_execution($id);
    $wf = agme_wf((int) $e['workflow_id']);
    $contact = agme_get_contact((int) $e['contact_id']);
    $revision = agme_wf_revision((int) $e['revision_id']);
    if (!$wf || !$contact || !$revision) return agme_execution_end($id, 'cancelled', !$contact ? 'contato removido' : 'automação removida') ? 'cancelled' : null;
    if ($wf['live'] && !agme_production_enabled()) return agme_execution_end($id, 'cancelled', 'envio real desabilitado') ? 'cancelled' : null;
    // A lista de teste vale também na hora de executar, não só na inscrição.
    if (!$wf['live'] && !in_array($contact['email'], agme_test_recipients(), true)) return agme_execution_end($id, 'cancelled', 'contato fora da lista de teste') ? 'cancelled' : null;
    $env = new AGME_Live_Env($wf, $e, $contact, $claim);
    $node = $e['node'];
    $steps = (int) $e['steps'];
    try {
        $r = agme_flow_run($env, agme_wf_index($revision['definition']), $e['context'], strtotime($e['created_at'] . ' UTC'), $node, $steps);
        if ('waiting' === $r['status']) return 'waiting';
        if ('lost' === $r['status']) return null;
        return agme_execution_end($id, $r['status'], $r['detail']) ? $r['status'] : null;
    } catch (\Throwable $error) {
        $attempts = (int) $e['attempts'] + 1;
        agme_execution_log($id, $node, 'error', 'tentativa ' . $attempts . ': ' . get_class($error));
        $delay = agme_retry_delay($attempts);
        if (null === $delay) return agme_execution_end($id, 'failed', 'tentativas esgotadas') ? 'failed' : null;
        return $env->retry($node, $attempts, $delay) ? 'waiting' : null;
    }
}

/* Última conferência, no despacho: entre enfileirar e enviar o contato pode ter comprado ou se descadastrado. */
add_filter('agme_dispatch_veto', static function ($veto, $message, $contact) {
    if ($veto || 0 !== strpos($message['idempotency_key'], 'wf:')) return $veto;
    $parts = explode(':', $message['idempotency_key']);
    $e = agme_execution((int) ($parts[2] ?? 0));
    if (!$e || 'cancelled' === $e['status']) return 'execução cancelada';
    $revision = agme_wf_revision((int) $e['revision_id']);
    if (!$revision) return 'automação removida';
    return agme_flow_block(new AGME_Live_Env(null, $e, $contact), agme_wf_trigger($revision['definition'])['props']['event'], $e['context']);
}, 10, 3);
