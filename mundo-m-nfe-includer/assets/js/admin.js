jQuery(function ($) {
    $('#order, #post').attr('enctype', 'multipart/form-data');

    $('.send-nfe-email').on('click', function (e) {
        e.preventDefault();

        const button = $(this);
        const orderId = button.data('order-id');

        button.text('Enviando...').prop('disabled', true);

        $.ajax({
            url: NFEajax.url,
            type: 'POST',
            timeout: 15000,
            data: {
                action: 'send_nfe',
                _ajax_nonce: NFEajax.nonce,
                order_id: orderId,
            },
            success: function (response) {
                if (response.success) {
                    alert(response.data);
                } else {
                    alert('Erro: ' + response.data);
                }
                button.text('Enviar NF-e por e-mail').prop('disabled', false);
            },
            error: function (xhr, status) {
                alert(status === 'timeout'
                    ? 'O tempo de espera terminou. O envio pode ter sido processado. Confira antes de tentar novamente.'
                    : 'Ocorreu um erro de comunicação.');
                button.text('Enviar NF-e por e-mail').prop('disabled', false);
            }
        });
    });
});
