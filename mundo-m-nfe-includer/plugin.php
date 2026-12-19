<?php

/**
 * Plugin Name: Incluir NF no pedido
 * Description: Plugin que permite adicionar uma NF ao pedido de um cliente e enviar por email
 * Version: 1.2.2
 * Author: Cainhooow
 * Requires Plugins: woocommerce
 * Text Domain: mundo-m-nfe-includer
 */

if (!defined('ABSPATH')) {
    exit;
}

define('M_NFE_INCLUDES_VERSION', '1.2.2');

class NFNoPedido
{
    public function __construct()
    {
        add_action('woocommerce_admin_order_data_after_order_details', array($this, 'add_order_nfe_field'));
        add_action('woocommerce_process_shop_order_meta', array($this, 'save_order_nfe_fields'));
        add_action('wp_ajax_send_nfe', array($this, 'send_email_ajax'));
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));

        add_action('init', array($this, 'handle_secure_download'));
        add_filter('woocommerce_my_account_my_orders_actions', array($this, 'customer_order_actions'), 10, 2);
        add_filter('wp_get_attachment_url', array($this, 'attachment_url'), 10, 2);
    }

    public function admin_enqueue_scripts()
    {
        $screen = get_current_screen();
        if (!$screen || ($screen->id !== 'woocommerce_page_wc-orders' && $screen->post_type !== 'shop_order')) {
            return;
        }

        wp_enqueue_style('mundo-m-nfe-includer-css', plugin_dir_url(__FILE__) . 'assets/css/style.css', array(), M_NFE_INCLUDES_VERSION);
        wp_enqueue_script('mundo-m-nfe-includer-js', plugin_dir_url(__FILE__) . 'assets/js/admin.js', array('jquery'), M_NFE_INCLUDES_VERSION, true);
        wp_localize_script('mundo-m-nfe-includer-js', 'NFEajax', [
            'url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('nfe_send_nonce')
        ]);
    }

    /**
     * @param WC_Order $order
     */
    public function add_order_nfe_field($order)
    {
        if (!$this->can_manage_order($order->get_id())) {
            return;
        }
        $order_id = $order->get_id();
        $nfe_id = $order->get_meta('_nfe_attachment_id', true);
        $danfe_id = $order->get_meta('_danfe_attachment_id', true);

        echo '<div class="order_data_column include_nfe_class">';
        echo '<h1>Documentos fiscais</h1>';
        wp_nonce_field('m_nfe_save_order_' . $order_id, 'm_nfe_save_nonce');

        echo '<p class="form-field"><label for="_nfe_file">Adicionar NFe ao pedido</label><input type="file" name="_nfe_file" id="_nfe_file" /></p>';
        if ($nfe_id) {
            $nfe_url = $this->download_url($order_id, $nfe_id);
            echo '<p><a href="' . esc_url($nfe_url) . '" target="_blank">Ver NFe</a></p>';
        }

        echo '<p class="form-field"><label for="_danfe_file">Adicionar DANFE ao pedido</label><input type="file" name="_danfe_file" id="_danfe_file" /></p>';
        if ($danfe_id) {
            $danfe_url = $this->download_url($order_id, $danfe_id);
            echo '<p><a href="' . esc_url($danfe_url) . '" target="_blank">Ver DANFE</a></p>';
        }

        echo '<button type="button" class="button button-primary send-nfe-email" data-order-id="' . esc_attr($order_id) . '">Enviar NF-e por e-mail</button>';
        echo '<p>Após adicionar NF-e ou DANFE, clique em "Atualizar" no canto superior direito</p>';

        echo '</div>';
    }

    /**
     * @param int $order_id
     */
    public function save_order_nfe_fields($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order || (!$this->can_manage_order($order_id))
            || !isset($_POST['m_nfe_save_nonce']) || !is_string($_POST['m_nfe_save_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['m_nfe_save_nonce'])), 'm_nfe_save_order_' . $order_id)) {
            return;
        }

        if (empty($_FILES['_nfe_file']['name']) && empty($_FILES['_danfe_file']['name'])) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        foreach (array('_nfe_file' => '_nfe_attachment_id', '_danfe_file' => '_danfe_attachment_id') as $field => $meta) {
            if (empty($_FILES[$field]['name'])) {
                continue;
            }
            $root = $this->storage_directory();
            if (is_wp_error($root)) {
                $this->upload_error();
                continue;
            }
            add_filter('upload_dir', array($this, 'change_upload_dir'));
            add_filter('upload_mimes', array($this, 'upload_mimes'));
            try {
                // Native upload validation; no public intermediate file or preview generation.
                $upload = wp_handle_upload($_FILES[$field], array(
                    'test_form' => false,
                    'mimes' => array('pdf' => 'application/pdf', 'xml' => 'text/xml', 'png' => 'image/png', 'jpg|jpeg' => 'image/jpeg'),
                ));
            } finally {
                remove_filter('upload_dir', array($this, 'change_upload_dir'));
                remove_filter('upload_mimes', array($this, 'upload_mimes'));
            }
            if (isset($upload['error'])) {
                $this->upload_error();
                continue;
            }
            chmod($upload['file'], 0600);
            $attachment_id = wp_insert_attachment(array(
                'post_mime_type' => $upload['type'],
                'post_title' => sanitize_text_field(pathinfo(wp_basename($upload['file']), PATHINFO_FILENAME)),
                'post_status' => 'private',
                'guid' => '',
            ), $upload['file'], 0, true);
            if (is_wp_error($attachment_id)) {
                wp_delete_file($upload['file']);
                $this->upload_error();
                continue;
            }
            update_post_meta($attachment_id, '_m_nfe_order_id', $order_id);
            $order->update_meta_data($meta, $attachment_id);
        }
        $order->save();
    }

    public function upload_mimes($mimes)
    {
        $mimes['xml'] = 'text/xml';
        return $mimes;
    }

    private function upload_error()
    {
        if (class_exists('WC_Admin_Meta_Boxes')) {
            WC_Admin_Meta_Boxes::add_error('Não foi possível salvar o documento fiscal. Verifique o arquivo e o armazenamento privado.');
        }
    }

    public function can_manage_order($order_id)
    {
        return is_user_logged_in() && (current_user_can('manage_woocommerce') || current_user_can('edit_shop_order', $order_id));
    }

    public function can_download($order)
    {
        return is_user_logged_in() && ($this->can_manage_order($order->get_id())
            || ((int) $order->get_customer_id() > 0 && (int) $order->get_customer_id() === get_current_user_id()));
    }

    /** The filesystem boundary, rather than an HTTP rule, protects fiscal files. */
    public function storage_directory()
    {
        $public = realpath(ABSPATH);
        $parent = $public ? realpath(dirname($public)) : false;
        if (!$parent) {
            return new WP_Error('nfe_storage', 'Armazenamento privado indisponível.');
        }
        $path = $parent . '/.mundo-m-nfe-private-' . get_current_blog_id();
        // Refuse symlinks, including a configured server document root enclosing the directory.
        if (is_link($path) || (!is_dir($path) && !wp_mkdir_p($path))) {
            return new WP_Error('nfe_storage', 'Armazenamento privado indisponível.');
        }
        $real = realpath($path);
        if (!$real) {
            return new WP_Error('nfe_storage', 'Armazenamento privado indisponível.');
        }
        $document_root = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        foreach (array($public, $document_root ?: $public) as $boundary) {
            if ($real === $boundary || strpos($real . '/', trailingslashit($boundary)) === 0) {
                return new WP_Error('nfe_storage', 'Armazenamento privado inválido.');
            }
        }
        if (!chmod($real, 0700) || !is_writable($real)) {
            return new WP_Error('nfe_storage', 'Armazenamento privado indisponível.');
        }
        return $real;
    }

    public function change_upload_dir($dirs)
    {
        $root = $this->storage_directory();
        if (is_wp_error($root)) {
            $dirs['error'] = $root->get_error_message();
            return $dirs;
        }
        $dirs['subdir'] = '';
        $dirs['path'] = $dirs['basedir'] = $root;
        $dirs['url'] = $dirs['baseurl'] = ''; // Never create a static URL for private files.
        return $dirs;
    }

    public function document_path($doc_id)
    {
        if (get_post_type($doc_id) !== 'attachment') {
            return false;
        }
        $root = $this->storage_directory();
        $stored = get_attached_file($doc_id, true);
        $file = $stored ? realpath($stored) : false;
        if (is_wp_error($root) || !$file || !is_file($file) || !is_readable($file)
            || strpos($file, trailingslashit($root)) !== 0) {
            return false;
        }
        return $file;
    }

    public function download_url($order_id, $doc_id)
    {
        return add_query_arg(array('secure_download' => 1, 'order_id' => $order_id, 'doc_id' => $doc_id,
            'nonce' => wp_create_nonce('secure_nfe_download_nonce_' . $doc_id)), home_url('/'));
    }

    public function attachment_url($url, $doc_id)
    {
        $order_id = (int) get_post_meta($doc_id, '_m_nfe_order_id', true);
        $file = get_attached_file($doc_id, true);
        if (!$order_id && strpos((string) $file, '/nfe_protected/') === false
            && strpos((string) $file, '/.mundo-m-nfe-private-') === false) {
            return $url;
        }
        $order = $order_id ? wc_get_order($order_id) : false;
        return $order && $this->can_download($order) ? $this->download_url($order_id, $doc_id) : '';
    }

    public function customer_order_actions($actions, $order)
    {
        if ($this->can_download($order)) {
            foreach (array('_nfe_attachment_id' => 'NF-e', '_danfe_attachment_id' => 'DANFE') as $key => $label) {
                $id = (int) $order->get_meta($key, true);
                if ($id && $this->document_path($id)) {
                    $actions['m_nfe_' . $id] = array('url' => $this->download_url($order->get_id(), $id), 'name' => $label);
                }
            }
        }
        return $actions;
    }

    private function deny_download($status = 403)
    {
        nocache_headers();
        wp_die('Documento fiscal indisponível ou acesso não autorizado.', 'Documentos fiscais', array('response' => $status));
    }

    public function handle_secure_download()
    {
        if (!isset($_GET['secure_download'])) {
            return;
        }
        // No guest order-key or billing-email fallback: identity comes from the WP session.
        if (!is_user_logged_in()) {
            $this->deny_download(401);
        }
        foreach (array('order_id', 'doc_id', 'nonce') as $key) {
            if (!isset($_GET[$key]) || !is_string($_GET[$key]) || $_GET[$key] === '') {
                $this->deny_download();
            }
        }
        if (!ctype_digit($_GET['order_id']) || !ctype_digit($_GET['doc_id'])) {
            $this->deny_download();
        }
        $order_id = absint($_GET['order_id']);
        $doc_id = absint($_GET['doc_id']);
        if (!$order_id || !$doc_id || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), 'secure_nfe_download_nonce_' . $doc_id)) {
            $this->deny_download();
        }
        $order = wc_get_order($order_id);
        if (!$order || !$this->can_download($order)
            || !in_array($doc_id, array((int) $order->get_meta('_nfe_attachment_id', true), (int) $order->get_meta('_danfe_attachment_id', true)), true)) {
            $this->deny_download();
        }
        $file = $this->document_path($doc_id);
        if (!$file) {
            $this->deny_download(404);
        }
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET', 'HEAD'), true)) {
            $this->deny_download(405);
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        nocache_headers();
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name(wp_basename($file)) . '"');
        header('Content-Length: ' . filesize($file));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            readfile($file);
        }
        exit;
    }

    public function send_email_ajax()
    {
        check_ajax_referer('nfe_send_nonce');

        $order_id = isset($_POST['order_id']) && is_string($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
        if (!$order_id || (!$this->can_manage_order($order_id))) {
            wp_send_json_error('Você não tem permissão para esta ação', 403);
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error('Pedido não encontrado');
            return;
        }

        $to = $order->get_billing_email();
        $subject = 'Sua NF-e - Pedido #' . $order->get_order_number();
        $message = 'Fala time, foi adicionada uma NF-e ao seu pedido.';
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $attachments = [];
        $nfe_id = (int) $order->get_meta('_nfe_attachment_id', true);
        $danfe_id = (int) $order->get_meta('_danfe_attachment_id', true);

        if ($nfe_id) {
            $nfe_path = $this->document_path($nfe_id);
            if ($nfe_path && file_exists($nfe_path)) {
                $attachments[] = $nfe_path;
            }
        }

        if ($danfe_id) {
            $danfe_path = $this->document_path($danfe_id);
            if ($danfe_path && file_exists($danfe_path)) {
                $attachments[] = $danfe_path;
            }
        }

        if (empty($attachments)) {
            wp_send_json_error('Nenhum arquivo de NF-e ou DANFE encontrado para anexar.');
            return;
        }

        add_filter('wp_mail_from', array($this, 'mail_from'));
        add_filter('wp_mail_from_name', array($this, 'mail_from_name'));
        try {
            $sent = wp_mail($to, $subject, $message, $headers, $attachments);
        } finally {
            remove_filter('wp_mail_from', array($this, 'mail_from'));
            remove_filter('wp_mail_from_name', array($this, 'mail_from_name'));
        }

        if ($sent) {
            wp_send_json_success('E-mail enviado com sucesso');
        } else {
            wp_send_json_error('Falha ao enviar e-mail. Verifique a configuração de SMTP.');
        }
    }

    public function mail_from($email)
    {
        return 'no-reply@mundomasculino12.com.br';
    }

    public function mail_from_name($name)
    {
        return 'Mundo Masculino';
    }
}

new NFNoPedido();
