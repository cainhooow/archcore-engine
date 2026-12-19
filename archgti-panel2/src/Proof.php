<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/**
 * Comprovante de entrega própria (LOG-POD-01). Entrega só é "entregue" com evidência mínima; PIN opcional por módulo (política congelada por pedido).
 * Sem CPF, sem foto, sem geolocalização. O PIN nunca é mostrado a quem entrega: só o cliente o vê em canal autenticado; fica gravado apenas como hash.
 */
final class Proof {
    public const POD = '_ag_pod';
    public const POLICY = '_ag_pin_policy';   // 1 = PIN exigido para este pedido (congelado na atribuição)
    public const HASH = '_ag_pin_hash';
    public const EXP = '_ag_pin_exp';
    public const TRIES = '_ag_pin_tries';
    public const SEALED = '_ag_pin_plain';    // visível só ao cliente autenticado (criptografado), apagado ao confirmar
    public const MAX_TRIES = 5;
    public const TTL = 3 * DAY_IN_SECONDS;
    public const RELATIONS = ['cliente' => 'O próprio cliente', 'terceiro' => 'Terceiro autorizado pelo cliente'];

    public static function pinOn(?\WC_Order $o = null): bool { return Modules::enabled($o && Tracking::mode($o) === 'pickup' ? 'pickup-pin' : 'delivery-pin'); } // políticas independentes

    private static function mac(\WC_Order $o, string $pin): string { return hash_hmac('sha256', $o->get_id() . '|' . $pin, wp_salt('auth')); }
    private static function seal(string $pin): string { $k = hash('sha256', wp_salt('secure_auth'), true); $iv = random_bytes(12); $c = openssl_encrypt($pin, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag); return base64_encode($iv . $tag . $c); }
    private static function unseal(string $b): string { $r = base64_decode($b, true); if ($r === false || strlen($r) < 29) return ''; $k = hash('sha256', wp_salt('secure_auth'), true); return (string) openssl_decrypt(substr($r, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($r, 0, 12), substr($r, 12, 16)); }

    /** Congela a política do pedido na atribuição; gera PIN se exigido. Idempotente: não troca política nem PIN já emitidos. */
    public static function snapshot(\WC_Order $o): void {
        if ($o->get_meta(self::POLICY, true, 'edit') === '') {
            $o->update_meta_data(self::POLICY, self::pinOn($o) ? '1' : '0');
            $o->save_meta_data();
        }
        if ($o->get_meta(self::POLICY, true, 'edit') === '1' && !$o->get_meta(self::HASH, true, 'edit')) self::issue($o);
    }
    public static function issue(\WC_Order $o): void {
        $pin = (string) random_int(100000, 999999);
        $o->update_meta_data(self::HASH, self::mac($o, $pin));
        $o->update_meta_data(self::SEALED, self::seal($pin));
        $o->update_meta_data(self::EXP, time() + self::TTL);
        $o->update_meta_data(self::TRIES, 0);
        $o->save_meta_data();
    }
    public static function required(\WC_Order $o): bool { return $o->get_meta(self::POLICY, true, 'edit') === '1'; }
    public static function proof(\WC_Order $o): ?array { $p = $o->get_meta(self::POD, true, 'edit'); return is_array($p) ? $p : null; }
    /** PIN em claro só para o cliente dono do pedido, em canal autenticado, enquanto válido e ainda não usado. */
    public static function pinForCustomer(\WC_Order $o): string {
        if (!self::required($o) || self::proof($o) || (int) $o->get_meta(self::EXP, true, 'edit') < time()) return '';
        return self::unseal((string) $o->get_meta(self::SEALED, true, 'edit'));
    }

    /** @return true|\WP_Error — serializado por pedido: duas confirmações simultâneas não geram dois comprovantes. */
    public static function confirm(\WC_Order $o, array $d, bool $manager) {
        global $wpdb;
        $lock = 'ap2_pod_' . md5($wpdb->prefix . $o->get_id());
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)', $lock))) return \archpanel2_error('Outra confirmação está em andamento. Tente de novo.', 409);
        try { wp_cache_flush(); return self::confirmLocked(wc_get_order($o->get_id()), $d, $manager); } // dentro da trava: ler de novo, não do cache da requisição
         finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
    private static function confirmLocked(\WC_Order $o, array $d, bool $manager) {
        if (self::proof($o)) return \archpanel2_error('Esta entrega já tem comprovante.', 409);
        $name = trim(wp_strip_all_tags((string) ($d['receiver'] ?? '')));
        $rel = (string) ($d['relation'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) return \archpanel2_error('Informe o nome de quem recebeu.', 422, ['receiver' => 'Nome obrigatório.']);
        if (!isset(self::RELATIONS[$rel])) return \archpanel2_error('Informe quem recebeu.', 422, ['relation' => 'Escolha uma opção.']);
        if (empty($d['address_ok'])) return \archpanel2_error('Confirme que a entrega foi no endereço do pedido.', 422, ['address_ok' => 'Confirmação obrigatória.']);
        $method = 'local'; $exception = '';
        if (self::required($o)) {
            $pin = preg_replace('/\D/', '', (string) ($d['pin'] ?? ''));
            if ($pin !== '') {
                $tries = (int) $o->get_meta(self::TRIES, true, 'edit');
                if ($tries >= self::MAX_TRIES) return \archpanel2_error('PIN bloqueado por tentativas. Peça um novo PIN ao gestor.', 423);
                if ((int) $o->get_meta(self::EXP, true, 'edit') < time()) return \archpanel2_error('PIN expirado. Peça um novo PIN ao gestor.', 410);
                if (!hash_equals((string) $o->get_meta(self::HASH, true, 'edit'), self::mac($o, $pin))) {
                    $o->update_meta_data(self::TRIES, $tries + 1); $o->save_meta_data();
                    return \archpanel2_error('PIN incorreto.', 422, ['pin' => 'PIN incorreto.']);
                }
                $method = 'pin';
            } else {
                $why = trim(wp_strip_all_tags((string) ($d['exception'] ?? '')));
                if (!$manager) return \archpanel2_error('Informe o PIN do cliente. Sem PIN, só o gestor pode registrar a entrega com justificativa.', 422, ['pin' => 'PIN obrigatório.']);
                if (mb_strlen($why) < 10) return \archpanel2_error('Sem PIN, descreva o motivo da exceção (mín. 10 caracteres).', 422, ['exception' => 'Justificativa obrigatória.']);
                $method = 'excecao'; $exception = mb_substr($why, 0, 300);
            }
        }
        $proof = ['receiver' => $name, 'relation' => $rel, 'method' => $method, 'at' => time(), 'by' => get_current_user_id(), 'policy_pin' => self::required($o) ? 1 : 0] + ($exception !== '' ? ['exception' => $exception] : []);
        $o->update_meta_data(self::POD, $proof);
        $o->delete_meta_data(self::SEALED); $o->delete_meta_data(self::HASH); // PIN de uso único: nada reaproveitável depois
        $o->save_meta_data();
        $pick = Tracking::mode($o) === 'pickup';
        $r = Tracking::add($o, $pick ? 'picked_up' : 'delivered', 'proof', get_current_user_id(), '', 'pod');
        if (is_wp_error($r)) { $o->delete_meta_data(self::POD); $o->save_meta_data(); return $r; }
        $o->add_order_note(($pick ? 'Retirada confirmada (' : 'Entrega confirmada (') . ['pin' => 'PIN', 'local' => 'confirmação no local', 'excecao' => 'exceção do gestor'][$method] . ') — recebedor registrado no ArchPanel.', 0, true);
        return true;
    }
    public static function reissue(\WC_Order $o): true|\WP_Error {
        if (!self::required($o)) return \archpanel2_error('Este pedido não usa PIN.', 409);
        if (self::proof($o)) return \archpanel2_error('A entrega já foi confirmada.', 409);
        self::issue($o);
        return true;
    }
    public static function panel(\WC_Order $o): array {
        $p = self::proof($o);
        $items = [['label' => 'PIN neste pedido', 'value' => self::required($o) ? 'Exigido' : 'Não exigido']];
        if ($p) { $items[] = ['label' => 'Recebido por', 'value' => $p['receiver'] . ' (' . (self::RELATIONS[$p['relation']] ?? '') . ')']; $items[] = ['label' => 'Confirmação', 'value' => ['pin' => 'PIN do cliente', 'local' => 'No local', 'excecao' => 'Exceção do gestor'][$p['method']] ?? '—'];
            $items[] = ['label' => 'Quando', 'value' => wp_date('d/m/Y H:i', $p['at'])]; }
        return ['type' => 'stats', 'title' => 'Comprovante de entrega', 'items' => $items, 'note' => 'O PIN nunca aparece aqui; o cliente o vê em Minha Conta. Não coletamos CPF, foto nem localização.'];
    }
}
