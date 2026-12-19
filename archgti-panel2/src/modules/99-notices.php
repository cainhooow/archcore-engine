<?php
/** MUNDO-213: configuração, prévia e registro dos avisos de entrega/retirada. Obrigatórios do WooCommerce ficam fora. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Notices;

archpanel2_settings(['id' => 'config-avisos', 'label' => 'Avisos ao cliente (entrega e retirada)', 'module' => 'Entrega', 'icon' => 'bell', 'order' => 50, 'cap' => 'manage_woocommerce',
    'help' => Notices::REQUIRED . ' Aqui ficam só os avisos opcionais. Em modo Teste nada é enviado: o registro mostra o que seria enviado. Avisos antigos nunca são reenviados.',
    'fields' => static function () {
        $f = [['key' => 'live', 'label' => 'Envio real ao cliente (desligado = modo Teste, só registra)', 'type' => 'boolean']];
        foreach (Notices::EVENTS as $k => $e) { $f[] = ['key' => 'on_' . $k, 'label' => $e[0] . ': enviar', 'type' => 'boolean']; $f[] = ['key' => 'text_' . $k, 'label' => $e[0] . ': texto', 'type' => 'textarea', 'max' => 300, 'help' => 'Use {nome}, {pedido}, {codigo} e {link}.']; $f[] = ['key' => 'prev_' . $k, 'label' => $e[0] . ': prévia', 'type' => 'readonly']; }
        return $f;
    },
    'load' => static function () {
        $c = Notices::config(); $v = ['live' => Notices::live()]; $sample = wc_get_orders(['limit' => 1, 'return' => 'objects'])[0] ?? null;
        foreach (Notices::EVENTS as $k => $e) { $v['on_' . $k] = $c[$k]['on']; $v['text_' . $k] = $c[$k]['text']; $v['prev_' . $k] = $sample ? Notices::render($c[$k]['text'], $sample) . ' (pedido real mais recente, só para ver o formato)' : str_replace(['{nome}', '{pedido}', '{codigo}', '{link}'], ['Ana', '#1234', 'MM-XXXXX-XXXXX', ''], $c[$k]['text']); }
        return $v;
    },
    'save' => static function (array $d) {
        $c = []; foreach (Notices::EVENTS as $k => $e) { $t = trim(wp_strip_all_tags((string) ($d['text_' . $k] ?? ''))); if (mb_strlen($t) > 300) return archpanel2_error($e[0] . ': texto longo demais.', 422, ['text_' . $k => 'Máximo 300 caracteres.']); $c[$k] = ['on' => !empty($d['on_' . $k]), 'text' => $t]; }
        update_option(Notices::OPT, $c, false); update_option(Notices::LIVE, !empty($d['live']) ? 1 : 0, false); \ArchGTi\Panel2\Audit::log('notices.save', 'config-avisos', '', ['live' => !empty($d['live'])]);
        return true;
    }]);
archpanel2_view(['id' => 'avisos-registro', 'label' => 'Registro dos avisos', 'module' => 'Entrega', 'icon' => 'list', 'order' => 51, 'cap' => 'manage_woocommerce',
    'help' => 'Últimos 100 avisos. Sem dados pessoais: só pedido, evento e resultado (Teste = não enviado).',
    'blocks' => static function (): array {
        $rows = array_map(static fn($l) => ['cells' => [wp_date('d/m H:i', $l['ts']), '#' . (($o = wc_get_order($l['order'])) ? $o->get_order_number() : $l['order']), Notices::EVENTS[$l['event']][0] ?? $l['event'], ['sent' => 'Enviado', 'test' => 'Teste (não enviado)', 'failed' => 'Falhou'][$l['status']] ?? $l['status']], 'to' => 'pedidos/' . $l['order']], (array) get_option(Notices::LOG, []));
        return [['type' => 'stats', 'items' => [['label' => 'Módulo', 'value' => Notices::on() ? 'Ligado' : 'Desligado'], ['label' => 'Modo', 'value' => Notices::live() ? 'Envio real' : 'Teste']]], ['type' => 'table', 'title' => 'Avisos', 'columns' => ['Quando', 'Pedido', 'Evento', 'Resultado'], 'rows' => $rows, 'empty' => 'Nenhum aviso registrado.']];
    }]);
