<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Local presentation only; evidence and attestation bindings belong to Conversion Engine. */
final class FinancialConfirmation {
    public static function read(\WC_Order $order): array {
        $state = $evidenceState = 'unknown';
        $freshness = 'missing';
        $checked = $expires = null;
        $manual = false;
        $r = [];
        if (function_exists('agce_financial_confirmation_read')) {
            try {
                $raw = agce_financial_confirmation_read($order);
                $now = time();
                if (is_array($raw)) {
                    $v = $raw['version'] ?? null;
                    $manual = $v === 2 && ($raw['source'] ?? null) === 'manual'
                        && ($raw['validity'] ?? null) === 'until_revoked'
                        && array_key_exists('expires_at', $raw) && $raw['expires_at'] === null;
                    $timed = in_array($v, [1,2], true) && ($v === 1 || ($raw['validity'] ?? null) === 'expires')
                        && is_int($raw['expires_at'] ?? null) && $raw['expires_at'] > ($raw['checked_at'] ?? PHP_INT_MAX)
                        && $raw['expires_at'] - $raw['checked_at'] <= 900;
                    // Version 2 manual attestations cannot claim timed renewal semantics.
                    $timed = $timed && !($v === 2 && ($raw['source'] ?? null) === 'manual');
                    if (($manual || $timed)
                        && in_array($raw['state'] ?? null, ['confirmed','unconfirmed','unknown'], true)
                        && in_array($raw['freshness'] ?? null, ['current','stale','missing'], true)
                        && in_array($raw['source'] ?? null, ['pagbank','manual','local','trusted_gateway'], true)
                        && is_int($raw['checked_at'] ?? null) && $raw['checked_at'] > 0 && $raw['checked_at'] <= $now) {
                        $r = $raw;
                        $evidenceState = $r['state']; $checked = $r['checked_at']; $expires = $r['expires_at'];
                        $freshness = $r['freshness'] === 'current' && !$manual && $expires <= $now ? 'stale' : $r['freshness'];
                        if ($freshness === 'current') $state = $evidenceState;
                    }
                }
            } catch (\Throwable $error) { /* Integration failure must not block operational controls. */ }
        }
        $refund = self::refund($order, $r, $freshness, $evidenceState);
        $labels = ['confirmed'=>'Pagamento confirmado','unconfirmed'=>'Pagamento não confirmado','unknown'=>'Confirmação de pagamento indisponível'];
        $label = $labels[$state];
        if ($refund['state'] === 'full') $label = 'Reembolso integral registrado; não contabilizar como receita retida';
        elseif ($refund['state'] === 'partial') $label = 'Reembolso parcial registrado';
        $freshnessLabels = ['current'=>$manual ? 'Atestação manual válida até revogação ou mudança financeira relevante.' : 'Evidência vigente; sujeita a atualização.',
            'stale'=>($r['source'] ?? '') === 'manual' ? 'Atestação v1 vencida. Exige nova ação explícita do responsável.' : 'Evidência desatualizada. Aguarde nova verificação financeira.',
            'missing'=>'Sem evidência financeira vigente disponível.'];
        return ['state'=>$state, 'label'=>$label, 'evidence_state'=>$evidenceState,
            'historical_label'=>$evidenceState === 'confirmed' ? 'Recebimento confirmado na evidência histórica.' : 'Sem confirmação histórica disponível.',
            'freshness'=>$freshness, 'freshness_label'=>$freshnessLabels[$freshness],
            'checked_at'=>$checked, 'expires_at'=>$expires, 'refund'=>$refund];
    }
    private static function refund(\WC_Order $order, array $r, string $freshness, string $historical): array {
        $currency = $order->get_currency();
        $woo = max(0, (int) round((float) $order->get_total_refunded() * 100));
        $total = max(0, (int) round((float) $order->get_total() * 100));
        $paid = $r['amount_minor'] ?? null;
        $paidValid = $historical === 'confirmed' && is_int($paid) && $paid > 0 && $paid === $total && ($r['currency'] ?? null) === $currency;
        $provider = $r['refund'] ?? [];
        $amount = is_array($provider) ? ($provider['amount_minor'] ?? null) : null;
        $valid = $paidValid && is_int($amount) && $amount >= 0 && $amount <= $paid
            && ($provider['currency'] ?? null) === $currency && ($provider['source'] ?? null) === ($r['source'] ?? null)
            && is_int($provider['checked_at'] ?? null) && $provider['checked_at'] === ($r['checked_at'] ?? null)
            && ($provider['state'] ?? null) === ($amount === 0 ? 'none' : ($amount === $paid ? 'full' : 'partial'));
        // The two records may describe the same refund. Never add them together.
        $recorded = max($woo, $valid ? $amount : 0);
        $state = $recorded > 0 ? ($recorded >= $total ? 'full' : 'partial') : ($valid ? 'none' : 'unknown');
        $net = $paidValid && $freshness === 'current' && $valid ? max(0, $paid - $recorded) : null;
        return ['state'=>$state, 'currency'=>$currency, 'amount_minor'=>$recorded ?: ($valid ? 0 : null),
            'woocommerce_amount_minor'=>$woo, 'provider_amount_minor'=>$valid ? $amount : null,
            'provider_freshness'=>$valid ? $freshness : 'missing', 'net_retained_minor'=>$net,
            'disagreement'=>$valid && $woo !== $amount,
            'label'=>['full'=>'Integral','partial'=>'Parcial','none'=>'Sem reembolso na evidência','unknown'=>'Não determinado'][$state]];
    }
}
