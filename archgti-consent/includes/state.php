<?php
/** Configuração e estado do consentimento. Desligado (padrão), nada muda no site. */

defined('ABSPATH') || exit;

const AGCO_COOKIE = 'agco_consent';

function agco_categories()
{
    return [
        // [nome, o que é e pra que serve, o que melhora para quem compra]
        'analytics' => ['Visitas na loja', 'Conta quais páginas e produtos o pessoal mais vê (Google Analytics) e os cliques nas ofertas.', 'ajuda a gente a saber o que repor e o que está difícil de achar.'],
        'marketing' => ['Anúncios', 'Guarda de onde você chegou e permite mostrar nossas peças em outros sites (Google Ads).', 'você reencontra as ofertas da loja e a gente investe no anúncio que funciona.'],
        'personalization' => ['Do seu jeito', 'Lembra o que você curte neste aparelho, mostra o mapa das lojas e ajusta os anúncios ao seu estilo (anúncios só com a opção Anúncios ligada).', 'você acha mais rápido o que combina com você e como chegar até a gente.'],
        'diagnostics' => ['Erros e velocidade', 'Avisa quando uma tela trava, dá erro ou demora para abrir.', 'a loja fica mais rápida e a sua compra não para no meio.'],
    ];
}

function agco_settings()
{
    return wp_parse_args((array) get_option('agco_settings', []), [
        'enabled' => '',
        'policy' => 1,
        'days' => 180,
        'title' => 'Cookies: você escolhe',
        'text' => 'Alguns cookies fazem o carrinho, o login e o pagamento funcionarem. Os outros só ligam se você deixar.',
        // Contêiner GTM-TP3FKMZ3 conferido em 05/12/2026 (versão 1): somente a tag GA4. Se ganhar tags de publicidade
        // fora do Google (que não leem o Consent Mode), trocar para 'both'.
        'gtm' => 'analytics',
        'rules' => [],
        'since' => 0,
    ]);
}

function agco_enabled()
{
    return '1' === (string) agco_settings()['enabled'];
}

/** Cookie "v<política>.<medição><publicidade><personalização><diagnóstico>.<timestamp>". Outra versão da política vale como não respondido. */
function agco_parse($raw, $policy)
{
    if (!is_string($raw) || !preg_match('/^v(\d{1,6})\.([01])([01])([01])([01])\.\d{10}$/D', $raw, $m) || (int) $m[1] !== (int) $policy) return null;
    return ['analytics' => '1' === $m[2], 'marketing' => '1' === $m[3], 'personalization' => '1' === $m[4], 'diagnostics' => '1' === $m[5]];
}

function agco_visitor()
{
    return agco_parse(wp_unslash($_COOKIE[AGCO_COOKIE] ?? ''), agco_settings()['policy']);
}

/**
 * Pode coletar nesta categoria? Sem pedido, vale o cookie de quem está na requisição. Com pedido, vale o que o cliente
 * havia permitido ao comprar: consentimento dado depois não autoriza envio retroativo.
 */
function agco_allows($category, $order = null)
{
    if (!agco_enabled()) return true;
    if (!isset(agco_categories()[$category])) return false;
    if (!$order) {
        $state = agco_visitor();
        return $state && $state[$category];
    }
    $saved = (string) $order->get_meta('_agco_consent');
    if (preg_match('/^[01]{4}$/D', $saved)) return '1' === $saved[array_search($category, array_keys(agco_categories()), true)];
    // Pedido anterior à ativação mantém o comportamento antigo; posterior sem registro é tratado como recusa.
    $created = $order->get_date_created();
    return $created && $created->getTimestamp() < (int) agco_settings()['since'];
}
