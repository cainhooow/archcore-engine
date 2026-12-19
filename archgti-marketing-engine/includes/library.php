<?php
/**
 * Doze modelos iniciais. Usam a identidade configurada (sem marca fixa) e o catálogo real; não prometem desconto,
 * prazo ou condição: cupons, ofertas e datas são escolhidos por quem edita.
 */

defined('ABSPATH') || exit;

function agme_starters()
{
    static $list;
    if ($list) return $list;
    $b = static function ($type, $props = []) { return ['type' => $type, 'props' => $props]; };
    $h = static function ($v) use ($b) { return $b('heading', ['value' => $v]); };
    $p = static function ($v) use ($b) { return $b('text', ['value' => $v]); };
    $btn = static function ($v, $url = '{{link_loja}}') use ($b) { return $b('button', ['value' => $v, 'url' => $url]); };
    $grid = static function ($source, $limit = 4, $cols = '2') use ($b) { return $b('products', ['source' => $source, 'limit' => $limit, 'columns' => $cols]); };
    $line = $b('divider');
    $doc = static function ($name, $subject, $preheader, $campaign, $blocks) {
        return ['name' => $name, 'doc' => ['subject' => $subject, 'preheader' => $preheader, 'campaign' => $campaign, 'blocks' => $blocks]];
    };
    return $list = [
        'confirmacao' => $doc('Confirmação de inscrição', 'Confirme sua inscrição — {{loja}}', 'Falta um passo para receber as novidades.', 'confirmacao', [
            $h('Confirme sua inscrição'), $p('Olá, {{nome|tudo bem}}! Para receber ofertas e novidades da {{loja}}, confirme abaixo.'), $btn('Confirmar inscrição', '{{link_confirmacao}}'), $p('Se não foi você, ignore esta mensagem.')]),
        'boas-vindas' => $doc('Boas-vindas', 'Bem-vindo à {{loja}}, {{nome|cliente}}', 'Obrigado por se inscrever.', 'boas-vindas', [
            $h('Bem-vindo, {{nome|cliente}}!'), $p('Sua inscrição está confirmada. Daqui em diante você recebe as novidades da {{loja}} nos assuntos que escolheu.'), $line, $h('Para começar'), $grid('new'), $btn('Conhecer a loja')]),
        'lancamentos' => $doc('Lançamentos', 'Chegou coisa nova na {{loja}}', 'Veja o que acaba de entrar no catálogo.', 'lancamentos', [
            $h('Acabou de chegar'), $p('{{nome|Olá}}, estes são os produtos mais recentes da loja.'), $grid('new', 4), $btn('Ver todos os produtos')]),
        'oferta-relampago' => $doc('Oferta relâmpago', 'Promoções em andamento na {{loja}}', 'Produtos em promoção agora, enquanto houver estoque.', 'oferta-relampago', [
            $b('banner', ['title' => 'Em promoção agora', 'value' => 'Preços válidos enquanto a promoção estiver ativa na loja e houver estoque.', 'button' => 'Aproveitar']), $grid('sale', 4), $btn('Ver a loja')]),
        'vitrine' => $doc('Vitrine de produtos', 'Selecionamos para você, {{nome|cliente}}', 'Uma seleção do catálogo.', 'vitrine', [
            $h('Nossa seleção'), $p('Escolha os produtos deste bloco no painel ao lado.'), $grid('new', 6, '3'), $btn('Ver mais')]),
        'marca' => $doc('Promoção de marca', 'Destaque da marca na {{loja}}', 'Conheça os produtos em destaque.', 'marca', [
            $b('banner', ['title' => 'Marca em destaque', 'value' => 'Troque este texto pela marca, escolha a imagem e os produtos.', 'button' => 'Ver a coleção']), $grid('new', 4), $btn('Ver todos')]),
        'cupom' => $doc('Cupom exclusivo', 'Um cupom para você, {{nome|cliente}}', 'Use o código no carrinho.', 'cupom', [
            $h('Seu cupom'), $p('Aplique o código no carrinho. Valem as regras do cupom informadas na loja.'), $b('coupon'), $btn('Usar na loja', '{{link_carrinho}}')]),
        'carrinho' => $doc('Carrinho abandonado', '{{nome|Olá}}, seu carrinho ficou por aqui', 'Os itens que você escolheu.', 'carrinho', [
            $h('Você deixou itens no carrinho'), $p('Se ainda fizer sentido, é só continuar de onde parou. A disponibilidade pode mudar.'), $grid('context', 4), $btn('Voltar ao carrinho', '{{link_carrinho}}')]),
        'checkout' => $doc('Checkout abandonado', '{{nome|Olá}}, você parou na finalização da compra', 'Seu carrinho continua te esperando.', 'checkout', [
            $h('Falta pouco para finalizar'), $p('Se ainda fizer sentido, você pode continuar de onde parou. Preços, estoque e prazos podem mudar.'), $btn('Voltar ao carrinho', '{{link_carrinho}}'), $p('Se precisar de ajuda com entrega ou pagamento, é só responder este e-mail.')]),
        'reposicao' => $doc('Aviso de reposição', '{{produto}} voltou ao estoque', 'O produto que você pediu para acompanhar.', 'reposicao', [
            $h('Voltou ao estoque'), $p('{{nome|Olá}}, você pediu para ser avisado sobre {{produto}}.'), $b('product', ['source' => 'context']), $btn('Ver produto', '{{link_produto}}')]),
        'reducao-preco' => $doc('Redução de preço', 'O preço de {{produto}} baixou', 'Aviso do produto que você acompanha.', 'reducao-preco', [
            $h('O preço baixou'), $p('{{nome|Olá}}, o preço de um produto que você acompanha mudou. O valor abaixo é o atual da loja.'), $b('product', ['source' => 'context']), $btn('Ver produto', '{{link_produto}}')]),
        'fidelidade' => $doc('Fidelidade', 'Obrigado por comprar na {{loja}}', 'Uma mensagem para quem já é cliente.', 'fidelidade', [
            $h('Obrigado, {{nome|cliente}}!'), $p('Você já comprou com a gente e isso conta. Veja o que há de novo desde a sua visita.'), $grid('new', 2), $line, $p('Se quiser oferecer um benefício, adicione aqui um bloco de cupom com a condição aprovada.'), $btn('Voltar à loja')]),
        'avaliacao' => $doc('Avaliação dos produtos', 'O que você achou da sua compra?', 'Conte como foram os produtos.', 'avaliacao', [
            $h('Como foram os produtos?'), $p('{{nome|Olá}}, seu pedido foi entregue. Sua avaliação ajuda outros clientes.'), $grid('context', 4), $btn('Avaliar produtos', '{{link_avaliacao}}')]),
        'avaliacao-lembrete' => $doc('Lembrete de avaliação', 'Ainda dá tempo de avaliar sua compra', 'Leva pouco tempo.', 'avaliacao', [
            $h('Sua opinião ainda conta'), $p('{{nome|Olá}}, se puder, conte o que achou dos produtos que recebeu.'), $btn('Avaliar produtos', '{{link_avaliacao}}')]),
        'satisfacao' => $doc('Satisfação com o pedido', 'Como foi seu pedido?', 'Atendimento, prazo e embalagem.', 'satisfacao', [
            $h('Como foi a experiência?'), $p('{{nome|Olá}}, queremos saber como foi o pedido como um todo: atendimento, prazo e embalagem.'), $btn('Avaliar o pedido', '{{link_satisfacao}}')]),
        'sazonal' => $doc('Campanha sazonal', 'Especial da temporada na {{loja}}', 'Ideias para a ocasião.', 'sazonal', [
            $b('banner', ['title' => 'Especial da temporada', 'value' => 'Informe a ocasião e as datas reais da campanha.', 'button' => 'Ver sugestões']), $grid('new', 4), $btn('Ver a loja')]),
    ];
}

/** Cria uma vez as cópias editáveis. Modelo apagado não volta. */
function agme_seed_templates()
{
    if (get_option('agme_seeded') || !function_exists('wc_get_product')) return 0;
    if (!add_option('agme_seeded', AGME_VERSION, '', false)) return 0;
    $n = 0;
    foreach (agme_starters() as $slug => $s) if (agme_create_template($s['name'], $s['doc'], 'email', $slug)) $n++;
    return $n;
}
