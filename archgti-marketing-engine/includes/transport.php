<?php
/**
 * Transportes de e-mail. Cada transporte recebe a mensagem pronta e devolve um destes resultados:
 *  accepted  – o provedor aceitou (não significa entregue na caixa de entrada);
 *  temporary – certamente não saiu; pode tentar de novo;
 *  permanent – recusado de forma definitiva;
 *  ambiguous – pode ter saído; nunca é reenviado automaticamente.
 * Outros canais ou APIs entram pelo filtro `agme_transports`.
 */

defined('ABSPATH') || exit;

function agme_settings()
{
    return wp_parse_args((array) get_option('agme_settings', []), [
        'transport' => 'wp_mail', 'mode' => 'test', 'test_recipients' => '', 'from_name' => '', 'from_email' => '', 'reply_to' => '',
        'batch' => 20, 'hourly' => 100, 'test_daily' => 10, 'dkim_selector' => '', 'production_enabled' => 0,
        'review_alert_to' => '', 'review_alert_max' => 2, 'review_optin_checkout' => 0, 'public_signup' => 0, 'signup_footer' => 0, 'signup_account' => 0,
    ]);
}

/** A habilitação não muda campanhas, fluxos ou mensagens já criados. */
function agme_production_enabled()
{
    return !empty(agme_settings()['production_enabled']);
}

function agme_requested_mode($mode)
{
    if (!in_array($mode, ['test', 'live'], true)) return new WP_Error('agme_mode', 'Selecione Teste ou Real.', ['status' => 400]);
    if ('live' === $mode && !agme_production_enabled()) return new WP_Error('agme_mode', 'Envio real ainda não habilitado pela administração.', ['status' => 409]);
    return $mode;
}

/** Inscrição aberta ao público: independe de campanhas, que continuam presas ao modo de envio. */
function agme_signup_open()
{
    $s = agme_settings();
    return 'live' === $s['mode'] || !empty($s['public_signup']);
}

function agme_transports()
{
    $list = ['wp_mail' => ['label' => 'Envio configurado no WordPress (wp_mail)', 'send' => 'agme_send_wp_mail']];
    if (defined('AGME_SMTP_HOST')) $list['smtp'] = ['label' => 'SMTP próprio (constantes AGME_SMTP_*)', 'send' => 'agme_send_smtp'];
    return (array) apply_filters('agme_transports', $list);
}

/** Interpreta o erro do PHPMailer: em que ponto da conversa SMTP a falha aconteceu. */
function agme_classify_error($message)
{
    $m = strtolower((string) $message);
    if (preg_match('/connect\(\) failed|could not connect|connect to smtp|authenticat|could not instantiate/', $m)) return 'temporary';
    if (preg_match('/data not accepted|data_not_accepted/', $m)) {
        // Com código do servidor a recusa é explícita; sem código a conexão caiu depois do envio do corpo.
        if (preg_match('/(?<!\d)4\d\d(?!\d)/', $m)) return 'temporary';
        return preg_match('/(?<!\d)5\d\d(?!\d)/', $m) ? 'permanent' : 'ambiguous';
    }
    if (preg_match('/recipients? failed|following recipients|invalid address|from address failed/', $m)) return preg_match('/(?<!\d)4\d\d(?!\d)/', $m) ? 'temporary' : 'permanent';
    return 'ambiguous';
}

/** Aplica texto alternativo, identificador e remetente somente a esta mensagem. */
function agme_prepare_mailer($mail, $message)
{
    $mail->AltBody = $message['text'];
    $mail->MessageID = $message['message_id'];
}

function agme_send_wp_mail($message)
{
    $error = '';
    $sent_mailer = null;
    $prepare = static function ($mail) use ($message, &$sent_mailer) {
        agme_prepare_mailer($mail, $message);
        $sent_mailer = $mail;
    };
    $failed = static function ($e) use (&$error) { $error = $e->get_error_message(); };
    add_action('phpmailer_init', $prepare, 999);
    add_action('wp_mail_failed', $failed);
    try {
        $ok = wp_mail($message['to'], $message['subject'], $message['html'], array_merge(['Content-Type: text/html; charset=UTF-8'], $message['headers']));
    } catch (\Throwable $e) {
        $ok = false;
        $error = $e->getMessage();
    } finally {
        remove_action('phpmailer_init', $prepare, 999);
        remove_action('wp_mail_failed', $failed);
        // O PHPMailer é reutilizado: o texto alternativo não pode vazar para um e-mail transacional seguinte.
        if ($sent_mailer) {
            $sent_mailer->AltBody = '';
            $sent_mailer->MessageID = '';
        }
    }
    do_action('agme_after_send', $sent_mailer, $message, $ok);
    return $ok ? ['status' => 'accepted', 'id' => $message['message_id'], 'detail' => 'aceito pelo transporte do WordPress']
        : ['status' => agme_classify_error($error), 'id' => '', 'detail' => $error ?: 'falha sem descrição'];
}

/** Credenciais somente por constantes do wp-config.php: nunca no banco, em logs ou na tela. */
function agme_send_smtp($message)
{
    require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
    require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
    require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = AGME_SMTP_HOST;
        $mail->Port = defined('AGME_SMTP_PORT') ? (int) AGME_SMTP_PORT : 465;
        $mail->SMTPSecure = defined('AGME_SMTP_SECURE') ? AGME_SMTP_SECURE : 'ssl';
        if ('' === $mail->SMTPSecure) $mail->SMTPAutoTLS = false;
        $mail->Timeout = 20;
        if (defined('AGME_SMTP_USER') && AGME_SMTP_USER) {
            $mail->SMTPAuth = true;
            $mail->Username = AGME_SMTP_USER;
            $mail->Password = AGME_SMTP_PASS;
        }
        $mail->CharSet = 'UTF-8';
        $s = agme_settings();
        $mail->setFrom($s['from_email'], $s['from_name']);
        if ($s['reply_to']) $mail->addReplyTo($s['reply_to']);
        $mail->addAddress($message['to']);
        foreach ($message['headers'] as $header) {
            if (0 === stripos($header, 'List-Unsubscribe')) $mail->addCustomHeader($header);
        }
        $mail->Subject = $message['subject'];
        $mail->isHTML(true);
        $mail->Body = $message['html'];
        agme_prepare_mailer($mail, $message);
        $mail->send();
        return ['status' => 'accepted', 'id' => $message['message_id'], 'detail' => 'aceito pelo servidor SMTP'];
    } catch (\Throwable $e) {
        return ['status' => agme_classify_error($mail->ErrorInfo ?: $e->getMessage()), 'id' => '', 'detail' => $mail->ErrorInfo ?: $e->getMessage()];
    }
}
