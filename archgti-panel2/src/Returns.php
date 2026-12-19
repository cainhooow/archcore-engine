<?php
/**
 * MUNDO-210: troca, devolução e ajuda pós-compra. Solicitação autenticada em Minha Conta por item/quantidade/motivo, protocolo único,
 * triagem e resolução no painel. NUNCA estorna, cobra, gera etiqueta, mexe em estoque nem abre compra: decisões financeiras são registradas
 * como instrução à equipe. Prazo fora da política não nega: marca para análise manual. Módulo `returns` (padrão DESLIGADO).
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Returns {
    public const META = '_ag_returns', SEQ = 'ap2_return_seq', OPT_DAYS = 'ap2_return_days', OPT_CONTACT = 'ap2_return_contact', OPT_NOTIFY = 'ap2_return_notify', OPT_MAXFILES = 3;
    public const TYPES = ['troca' => 'Troca', 'devolucao' => 'Devolução', 'ajuda' => 'Ajuda com o pedido'];
    public const REASONS = ['tamanho' => 'Tamanho não serviu', 'defeito' => 'Produto com defeito', 'errado' => 'Recebi produto diferente', 'arrependimento' => 'Arrependimento da compra', 'avaria' => 'Chegou danificado', 'outro' => 'Outro motivo'];
    public const STATUS = ['received' => 'Recebida', 'review' => 'Em análise', 'instructed' => 'Instruções enviadas', 'awaiting' => 'Aguardando devolução', 'back' => 'Item recebido', 'inspected' => 'Conferido', 'resolved' => 'Resolvida', 'denied' => 'Negada (com motivo)', 'cancelled' => 'Cancelada'];
    public const CLOSED = ['resolved', 'denied', 'cancelled'];
    public const RESOLUTIONS = ['troca_enviada' => 'Troca enviada', 'credito_loja' => 'Crédito/cupom a emitir pela equipe', 'reembolso_solicitado' => 'Reembolso a fazer manualmente pela equipe', 'orientado' => 'Atendimento orientado', 'sem_acao' => 'Sem ação necessária'];
    private const MAX_BYTES = 3145728;

    public static function on(): bool { return Modules::enabled('returns'); }
    public static function all(\WC_Order $o): array { $d = $o->get_meta(self::META, true, 'edit'); return is_array($d) ? $d : []; }
    private static function save(\WC_Order $o, array $l): void { $o->update_meta_data(self::META, array_values($l)); $o->save_meta_data(); $o->read_meta_data(true); }
    private static function lock(\WC_Order $o, callable $f) {
        global $wpdb; $k = 'ap2_ret_' . md5($wpdb->prefix . $o->get_id());
        if (!(int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $k))) return \archpanel2_error('Outra alteração em andamento. Tente de novo.', 409);
        try { $o->read_meta_data(true); return $f(); } finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $k)); }
    }
    /** Linhas do pedido (item de produto) com quantidade comprada e já solicitada em pedidos de troca/devolução ainda válidos. */
    public static function lines(\WC_Order $o): array {
        $asked = []; foreach (self::all($o) as $r) if (!in_array($r['status'], ['denied', 'cancelled'], true)) foreach ($r['items'] as $i) $asked[$i['line']] = ($asked[$i['line']] ?? 0) + $i['qty'];
        $out = []; foreach ($o->get_items() as $id => $it) { $q = (int) $it->get_quantity() - (int) $o->get_qty_refunded_for_item($id); $out[(int) $id] = ['name' => $it->get_name(), 'bought' => max(0, $q), 'free' => max(0, $q - ($asked[(int) $id] ?? 0))]; }
        return $out;
    }
    /** Início do prazo: entrega registrada; sem ela, a data de conclusão/criação. Fora do prazo não nega, só sinaliza. */
    public static function window(\WC_Order $o): array {
        $days = max(1, (int) get_option(self::OPT_DAYS, 7)); $from = 0;
        foreach (Tracking::events($o) as $e) if (in_array($e['type'], ['delivered', 'picked_up'], true)) $from = $e['ts'];
        if (!$from) $from = ($o->get_date_completed() ?: $o->get_date_created())->getTimestamp();
        return ['days' => $days, 'until' => $from + $days * DAY_IN_SECONDS, 'inside' => time() <= $from + $days * DAY_IN_SECONDS];
    }
    private static function protocol(): string {
        global $wpdb; add_option(self::SEQ, 0, '', 'no');
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(option_value + 1) WHERE option_name = %s", self::SEQ)); // atômico: dois pedidos nunca recebem o mesmo número
        $n = (int) $wpdb->get_var('SELECT LAST_INSERT_ID()'); wp_cache_delete(self::SEQ, 'options'); wp_cache_delete('alloptions', 'options');
        return 'TR-' . wp_date('y') . '-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }
    public static function eligible(\WC_Order $o): bool { return in_array($o->get_status(), ['processing', 'completed'], true); }

    /** @param array<int,int> $qty linha => quantidade; $files lista de caminhos já validados */
    public static function open(\WC_Order $o, string $type, array $qty, string $reason, string $note, array $files, int $actor, string $idem = ''): array|\WP_Error {
        if (!isset(self::TYPES[$type])) return \archpanel2_error('Escolha o tipo.', 422, ['type' => 'Tipo inválido.']);
        if ($type !== 'ajuda' && !isset(self::REASONS[$reason])) return \archpanel2_error('Informe o motivo.', 422, ['reason' => 'Motivo obrigatório.']);
        $note = trim(wp_strip_all_tags($note)); if (mb_strlen($note) > 600 || ($type === 'ajuda' && $note === '')) return \archpanel2_error('Descreva o que precisa (até 600 caracteres).', 422, ['note' => 'Texto inválido.']);
        if (!self::eligible($o)) return \archpanel2_error('Este pedido ainda não permite solicitação. Fale com a loja.', 409);
        return self::lock($o, static function () use ($o, $type, $qty, $reason, $note, $files, $actor, $idem) {
            $list = self::all($o); if ($idem !== '') foreach ($list as $r) if (($r['idem'] ?? '') === $idem) return $r; // reenvio do mesmo formulário
            $lines = self::lines($o); $items = [];
            if ($type !== 'ajuda') {
                foreach ($qty as $line => $q) { $q = (int) $q; if ($q < 1) continue; if (!isset($lines[(int) $line]) || $q > $lines[(int) $line]['free']) return \archpanel2_error('Quantidade acima do que ainda pode ser solicitado em "' . ($lines[(int) $line]['name'] ?? 'item') . '".', 422, ['items' => 'Quantidade inválida.']); $items[] = ['line' => (int) $line, 'qty' => $q, 'name' => $lines[(int) $line]['name']]; }
                if (!$items) return \archpanel2_error('Escolha ao menos um item.', 422, ['items' => 'Nenhum item.']);
            }
            $w = self::window($o);
            $r = ['id' => count($list) + 1, 'protocol' => self::protocol(), 'type' => $type, 'items' => $items, 'reason' => $reason, 'note' => $note, 'status' => 'received', 'assignee' => 0, 'created' => time(), 'by' => $actor, 'idem' => $idem,
                'out_of_window' => !$w['inside'], 'files' => $files, 'resolution' => '', 'decision' => '', 'history' => [['ts' => time(), 'by' => $actor, 'what' => 'Solicitação recebida' . ($w['inside'] ? '' : ' (fora do prazo da política: análise manual)')]], 'messages' => []];
            $list[] = $r; self::save($o, $list); Audit::log('returns.open', 'pos-venda', $o->get_id() . '-' . $r['id'], ['type' => $type]);
            do_action('archpanel2/return_opened', $o, $r); return $r;
        });
    }
    public static function mutate(\WC_Order $o, int $id, callable $f): array|\WP_Error {
        return self::lock($o, static function () use ($o, $id, $f) {
            $list = self::all($o);
            foreach ($list as $k => $r) if ((int) $r['id'] === $id) { $x = $f($r); if (is_wp_error($x)) return $x; $list[$k] = $x; self::save($o, $list); return $x; }
            return \archpanel2_error('Solicitação não encontrada.', 404);
        });
    }
    private static function step(array $r, string $to, string $what, int $actor): array { $r['status'] = $to; $r['history'][] = ['ts' => time(), 'by' => $actor, 'what' => $what]; return $r; }
    /** Transições permitidas: nada pula a conferência de um item devolvido; encerrada não reabre. */
    private const FLOW = ['received' => ['review', 'cancelled', 'denied', 'resolved'], 'review' => ['instructed', 'denied', 'resolved', 'cancelled'], 'instructed' => ['awaiting', 'resolved', 'denied', 'cancelled'], 'awaiting' => ['back', 'cancelled', 'denied'], 'back' => ['inspected'], 'inspected' => ['resolved', 'denied']];
    public static function move(\WC_Order $o, int $id, string $to, string $note, int $actor, array $extra = []): array|\WP_Error {
        return self::mutate($o, $id, static function (array $r) use ($to, $note, $actor, $extra) {
            if (!in_array($to, self::FLOW[$r['status']] ?? [], true)) return \archpanel2_error('Não é possível passar de "' . self::STATUS[$r['status']] . '" para "' . self::STATUS[$to] . '".', 409);
            if ($to === 'denied' && trim($note) === '') return \archpanel2_error('Negar exige o motivo, que o cliente poderá ver.', 422, ['note' => 'Motivo obrigatório.']);
            if ($to === 'resolved' && !isset(self::RESOLUTIONS[$extra['resolution'] ?? ''])) return \archpanel2_error('Escolha como foi resolvida.', 422, ['resolution' => 'Resolução obrigatória.']);
            if ($to === 'resolved') $r['resolution'] = $extra['resolution'];
            if ($to === 'denied') $r['decision'] = trim(wp_strip_all_tags($note));
            return self::step($r, $to, self::STATUS[$to] . (trim($note) !== '' ? ': ' . trim(wp_strip_all_tags($note)) : ''), $actor);
        });
    }
    /** Mensagem: interna fica só na equipe; ao cliente vira nota do pedido (e-mail do WooCommerce) uma vez, só com o aviso ligado. */
    public static function message(\WC_Order $o, int $id, string $text, bool $customer, int $actor): array|\WP_Error {
        $text = trim(wp_strip_all_tags($text)); if ($text === '' || mb_strlen($text) > 600) return \archpanel2_error('Escreva a mensagem (até 600 caracteres).', 422, ['text' => 'Texto inválido.']);
        $mid = 0; $notify = $customer && (bool) get_option(self::OPT_NOTIFY, false);
        $r = self::mutate($o, $id, static function (array $r) use ($text, $customer, $actor, &$mid) { $mid = count($r['messages']) + 1; $r['messages'][] = ['id' => $mid, 'ts' => time(), 'by' => $actor, 'vis' => $customer ? 'customer' : 'internal', 'text' => $text, 'sent' => false]; return $r; });
        if (is_wp_error($r) || !$notify) return $r;
        return self::mutate($o, $id, static function (array $r) use ($o, $mid) { foreach ($r['messages'] as &$m) if ((int) $m['id'] === $mid && empty($m['sent'])) { $m['sent'] = true; $o->add_order_note('Sobre a sua solicitação ' . $r['protocol'] . ': ' . $m['text'], true, false); } return $r; });
    }
    public static function cancelByCustomer(\WC_Order $o, int $id, int $actor): array|\WP_Error {
        return self::mutate($o, $id, static function (array $r) use ($actor) { if (!in_array($r['status'], ['received', 'review'], true)) return \archpanel2_error('Esta solicitação já está em andamento: fale com a loja para cancelar.', 409); return self::step($r, 'cancelled', 'Cancelada pelo cliente', $actor); });
    }

    /* ---- Anexos privados: fora da mídia pública, sem execução, servidos só por ação autorizada ---- */
    public static function dir(): string { $u = wp_upload_dir(); $d = trailingslashit($u['basedir']) . 'ap2-private/returns'; if (!is_dir($d)) { wp_mkdir_p($d); file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n"); file_put_contents($d . '/index.html', ''); } return $d; }
    /** @return array<int,array{name:string,file:string,mime:string,size:int}>|\WP_Error */
    public static function storeUploads(array $f, int $orderId): array|\WP_Error {
        $out = []; if (empty($f['name'])) return $out; $names = (array) $f['name'];
        $allowed = ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
        foreach ($names as $i => $n) {
            if ($n === '' || ($f['error'][$i] ?? 4) === UPLOAD_ERR_NO_FILE) continue;
            if (count($out) >= self::OPT_MAXFILES) return \archpanel2_error('Envie no máximo ' . self::OPT_MAXFILES . ' arquivos.', 422, ['files' => 'Arquivos demais.']);
            if (($f['error'][$i] ?? 1) !== UPLOAD_ERR_OK || (int) $f['size'][$i] > self::MAX_BYTES || !is_uploaded_file($f['tmp_name'][$i]) && !defined('AP2_TEST_UPLOAD')) return \archpanel2_error('Arquivo inválido ou maior que 3 MB.', 422, ['files' => 'Arquivo inválido.']);
            $chk = wp_check_filetype_and_ext($f['tmp_name'][$i], sanitize_file_name($n), $allowed);
            if (empty($chk['ext']) || !in_array($chk['type'], $allowed, true)) return \archpanel2_error('Use imagem (JPG, PNG, WEBP) ou PDF.', 422, ['files' => 'Tipo não permitido.']);
            $name = wp_generate_password(24, false) . '.' . $chk['ext']; $dir = self::dir() . '/' . $orderId; wp_mkdir_p($dir);
            if (!copy($f['tmp_name'][$i], $dir . '/' . $name)) return \archpanel2_error('Não foi possível guardar o arquivo.', 500);
            chmod($dir . '/' . $name, 0640); $out[] = ['name' => mb_substr(sanitize_file_name($n), 0, 60), 'file' => $name, 'mime' => $chk['type'], 'size' => (int) $f['size'][$i]];
        }
        return $out;
    }

    /* ---- Minha Conta (design da loja): formulário por item e lista das solicitações do próprio pedido ---- */
    public static function accountForm($o): void {
        if (!$o instanceof \WC_Order || !is_user_logged_in() || (int) $o->get_user_id() !== get_current_user_id()) return;
        $mine = self::all($o);
        if (!self::on()) { if ($mine) self::accountList($o, $mine); $c = trim((string) get_option(self::OPT_CONTACT, '')); if ($c !== '' && !$mine) echo '<section class="ag-return-account"><h2>Troca, devolução ou ajuda</h2><p>Para trocas e devoluções, fale com a loja: ' . esc_html($c) . '</p></section>'; return; }
        echo '<section class="ag-return-account"><h2>Troca, devolução ou ajuda</h2>'; if ($mine) self::accountList($o, $mine, false);
        if (!self::eligible($o)) { echo '<p>Assim que o pedido for confirmado, você poderá pedir troca, devolução ou ajuda por aqui.</p></section>'; return; }
        $w = self::window($o); $lines = array_filter(self::lines($o), static fn($l) => $l['free'] > 0);
        echo '<p>Prazo da nossa política: ' . (int) $w['days'] . ' dias após a entrega' . ($w['inside'] ? '' : ' — esse prazo já passou, mas você pode enviar o pedido e a equipe analisa') . '.</p>';
        echo '<form method="post" enctype="multipart/form-data">'; wp_nonce_field('ag_ret_new_' . $o->get_id(), 'ag_ret_nonce'); echo '<input type="hidden" name="ag_ret_order" value="' . (int) $o->get_id() . '"><input type="hidden" name="ag_ret_idem" value="' . esc_attr(wp_generate_password(16, false)) . '">';
        echo '<p><label>O que você precisa <select name="ag_ret_type">'; foreach (self::TYPES as $k => $l) echo '<option value="' . esc_attr($k) . '">' . esc_html($l) . '</option>'; echo '</select></label></p>';
        if ($lines) { echo '<fieldset><legend>Itens (quantidade)</legend>'; foreach ($lines as $id => $l) echo '<p><label>' . esc_html($l['name']) . ' <input type="number" min="0" max="' . (int) $l['free'] . '" value="0" name="ag_ret_qty[' . (int) $id . ']"></label></p>'; echo '</fieldset>'; }
        echo '<p><label>Motivo <select name="ag_ret_reason"><option value="">Escolha</option>'; foreach (self::REASONS as $k => $l) echo '<option value="' . esc_attr($k) . '">' . esc_html($l) . '</option>'; echo '</select></label></p>';
        echo '<p><label>Conte o que aconteceu <textarea name="ag_ret_note" maxlength="600" rows="3"></textarea></label></p><p><label>Fotos ou PDF (opcional, até 3 arquivos de 3 MB) <input type="file" name="ag_ret_files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label></p>';
        echo '<button type="submit" class="button">Enviar solicitação</button></form></section>';
    }
    private static function accountList(\WC_Order $o, array $mine, bool $wrap = true): void {
        if ($wrap) echo '<section class="ag-return-account"><h2>Suas solicitações</h2>';
        foreach ($mine as $r) {
            echo '<div class="ag-return-item"><p><strong>' . esc_html($r['protocol']) . '</strong> · ' . esc_html(self::TYPES[$r['type']]) . ' · ' . esc_html(self::STATUS[$r['status']]) . '</p>';
            if ($r['status'] === 'denied' && $r['decision'] !== '') echo '<p>Motivo: ' . esc_html($r['decision']) . '</p>';
            foreach ($r['messages'] as $m) if ($m['vis'] === 'customer') echo '<p><em>' . esc_html(wp_date('d/m H:i', $m['ts'])) . '</em> ' . esc_html($m['text']) . '</p>'; // mensagens internas nunca saem daqui
            if (in_array($r['status'], ['received', 'review'], true) && self::on()) { echo '<form method="post">'; wp_nonce_field('ag_ret_cancel_' . $o->get_id(), 'ag_ret_cnonce'); echo '<input type="hidden" name="ag_ret_cancel_order" value="' . (int) $o->get_id() . '"><input type="hidden" name="ag_ret_cancel" value="' . (int) $r['id'] . '"><button type="submit" class="button">Cancelar solicitação</button></form>'; }
            echo '</div>';
        }
        if ($wrap) echo '</section>';
    }
    public static function accountPost(): void {
        if (!is_user_logged_in()) return;
        if (!empty($_POST['ag_ret_cancel_order'])) {
            $id = (int) $_POST['ag_ret_cancel_order']; if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ag_ret_cnonce'] ?? '')), 'ag_ret_cancel_' . $id)) return;
            $o = wc_get_order($id); if ($o && (int) $o->get_user_id() === get_current_user_id()) { $r = self::cancelByCustomer($o, (int) $_POST['ag_ret_cancel'], 0); wc_add_notice(is_wp_error($r) ? $r->get_error_message() : 'Solicitação cancelada.', is_wp_error($r) ? 'error' : 'success'); wp_safe_redirect($o->get_view_order_url()); exit; }
            return;
        }
        if (empty($_POST['ag_ret_order']) || !isset($_POST['ag_ret_nonce'])) return;
        $id = (int) $_POST['ag_ret_order']; if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ag_ret_nonce'])), 'ag_ret_new_' . $id)) return;
        $o = wc_get_order($id);
        if (!$o || (int) $o->get_user_id() !== get_current_user_id() || !self::on()) { wc_add_notice('Não foi possível enviar a solicitação.', 'error'); wp_safe_redirect(wc_get_account_endpoint_url('orders')); exit; }
        $files = self::storeUploads($_FILES['ag_ret_files'] ?? [], $id);
        $r = is_wp_error($files) ? $files : self::open($o, sanitize_key(wp_unslash($_POST['ag_ret_type'] ?? '')), array_map('intval', (array) ($_POST['ag_ret_qty'] ?? [])), sanitize_key(wp_unslash($_POST['ag_ret_reason'] ?? '')), sanitize_textarea_field(wp_unslash($_POST['ag_ret_note'] ?? '')), $files, 0, sanitize_text_field(wp_unslash($_POST['ag_ret_idem'] ?? '')));
        wc_add_notice(is_wp_error($r) ? $r->get_error_message() : 'Solicitação enviada. Protocolo ' . $r['protocol'] . '.', is_wp_error($r) ? 'error' : 'success');
        wp_safe_redirect($o->get_view_order_url()); exit;
    }
    public static function boot(): void {
        add_action('woocommerce_order_details_after_order_table', [self::class, 'accountForm'], 30);
        add_action('template_redirect', [self::class, 'accountPost']);
    }
}
