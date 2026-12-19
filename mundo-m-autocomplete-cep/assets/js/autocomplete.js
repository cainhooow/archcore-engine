jQuery(function ($) {
    'use strict';

    const fields = {
        billing: {
            postcode: '#billing_postcode', country: '#billing_country',
            address: '#billing_address_1', number: '#billing_address_2',
            city: '#billing_city', state: '#billing_state', neighborhood: '#billing_neighborhood'
        },
        shipping: {
            postcode: '#shipping_postcode', country: '#shipping_country',
            address: '#shipping_address_1', number: '#shipping_address_2',
            city: '#shipping_city', state: '#shipping_state', neighborhood: '#shipping_neighborhood'
        }
    };
    const timers = {};
    const requests = {};
    const cache = new Map();
    const revisions = { billing: 0, shipping: 0 };
    let filling = false;
    const states = new Set('AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO'.split(' '));
    const applied = new WeakMap();
    const currentInputs = {
        billing: $(fields.billing.postcode)[0],
        shipping: $(fields.shipping.postcode)[0]
    };

    function cleanCEP(value) {
        const raw = typeof value === 'string' ? value.trim() : '';
        return /^(?:[0-9]{8}|[0-9]{5}-[0-9]{3}|[0-9]{2}\.[0-9]{3}-[0-9]{3})$/.test(raw) ? raw.replace(/\D/g, '') : '';
    }

    function validatedAddress(data, cep) {
        if (!data || typeof data !== 'object' || Array.isArray(data) || data.erro || cleanCEP(data.cep) !== cep) throw new Error('Resposta de CEP inválida');
        for (const key of ['logradouro', 'bairro', 'localidade', 'uf']) {
            if (typeof data[key] !== 'string' || data[key].length > 200 || /[\x00-\x1f<>]/.test(data[key])) throw new Error('Resposta de CEP inválida');
        }
        if (!data.localidade.trim() || !states.has(data.uf)) throw new Error('Resposta de CEP inválida');
        // Preserva campos adicionais do contrato ViaCEP para consumidores existentes do evento.
        return data;
    }

    function cancel(type) {
        const request = requests[type];
        if (request) {
            delete requests[type];
            clearTimeout(request.timeout);
            request.controller.abort();
            $(request.input).removeClass('loading-cep');
        }
    }

    function isBrazil(type) {
        const $country = $(fields[type].country);
        return !$country.length || $country.val() === 'BR';
    }

    function setField(selector, value) {
        if (value && $(selector).length) {
            $(selector).val(value).trigger('change');
        }
    }

    function fillAddress(data, type, input, cep) {
        applied.set(input, cep);
        const target = fields[type];
        filling = true;
        try {
            setField(target.address, data.logradouro);
            setField(target.city, data.localidade);
            setField(target.state, data.uf);
            setField(target.neighborhood, data.bairro);
        } finally { filling = false; }
        $(document).trigger('cep_autocomplete_success', [data, type]);
    }

    function showError(input, message) {
        const $input = $(input);
        $input.next('.cep-error').remove();
        $('<span>', { class: 'cep-error', text: message }).insertAfter($input);
        setTimeout(function () {
            $input.next('.cep-error').fadeOut(300, function () { $(this).remove(); });
        }, 5000);
    }

    async function lookup(type, input) {
        const cep = cleanCEP($(input).val());
        if (cep.length !== 8 || !isBrazil(type)) return;
        if (applied.get(input) === cep) return;

        if (requests[type] && requests[type].cep === cep && requests[type].input === input) return;
        cancel(type);

        $(input).next('.cep-error').remove();
        const cached = cache.get(cep);
        if (cached && Date.now() - cached.at < 5 * 60 * 1000) {
            fillAddress(cached.data, type, input, cep);
            return;
        }
        if (cached) cache.delete(cep);

        const controller = new AbortController();
        const revision = revisions[type];
        const request = { cep, controller, input, timedOut: false };
        request.timeout = setTimeout(function () { request.timedOut = true; controller.abort(); }, 6000);
        requests[type] = request;
        $(input).addClass('loading-cep');

        try {
            const response = await fetch(`https://viacep.com.br/ws/${cep}/json/`, {
                signal: controller.signal, credentials: 'omit', referrerPolicy: 'no-referrer', cache: 'no-store'
            });
            if (!response.ok) throw new Error('CEP indisponível');
            const body = await response.text();
            if (body.length > 8192) throw new Error('Resposta de CEP inválida');
            const data = validatedAddress(JSON.parse(body), cep);
            if (requests[type] !== request || controller.signal.aborted) return;
            if (cache.size >= 20) cache.delete(cache.keys().next().value);
            cache.set(cep, { at: Date.now(), data });

            // O checkout pode trocar seus campos ou o cliente pode editar o CEP enquanto a rede responde.
            if (requests[type] === request && revisions[type] === revision && document.contains(input) && cleanCEP($(input).val()) === cep && isBrazil(type)) {
                fillAddress(data, type, input, cep);
            }
        } catch (error) {
            if (requests[type] === request && document.contains(input) && cleanCEP($(input).val()) === cep && isBrazil(type) && (error.name !== 'AbortError' || request.timedOut)) {
                showError(input, autocomplete_vars.messages.cep_not_found);
                $(document).trigger('cep_autocomplete_error', [error, type]);
            }
        } finally {
            clearTimeout(request.timeout);
            if (requests[type] === request) {
                delete requests[type];
                $(input).removeClass('loading-cep');
            }
        }
    }

    // Delegação única: WooCommerce pode recriar os campos durante updated_checkout.
    $.each(fields, function (type, target) {
        $(document).on('input.autocompleteCep', target.postcode, function () {
            const input = this;
            applied.delete(input);
            clearTimeout(timers[type]);
            $(input).next('.cep-error').remove();
            if (requests[type] && requests[type].cep !== cleanCEP($(input).val())) {
                cancel(type);
            }
            if (cleanCEP($(input).val()).length === 8) {
                timers[type] = setTimeout(function () { lookup(type, input); }, 350);
            }
        });

        $(document).on('input.autocompleteCep', [target.address, target.city, target.neighborhood].join(','), function () {
            if (!filling) revisions[type]++;
        });
        $(document).on('change.autocompleteCep', target.state, function () {
            if (!filling) revisions[type]++;
        });
        $(document).on('change.autocompleteCep', target.country, function () {
            clearTimeout(timers[type]);
            cancel(type);
            const input = $(target.postcode)[0];
            if (input) applied.delete(input);
        });

        $(document).on('blur.autocompleteCep', target.postcode, function () {
            clearTimeout(timers[type]);
            lookup(type, this);
        });
    });

    $(document.body).on('updated_checkout', function () {
        $.each(fields, function (type, target) {
            const input = $(target.postcode)[0];
            if (input && input !== currentInputs[type]) {
                currentInputs[type] = input;
                if (!$(target.address).val() && cleanCEP($(input).val()).length === 8) lookup(type, input);
            }
        });
    });
});
