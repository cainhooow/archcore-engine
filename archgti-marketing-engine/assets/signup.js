(() => {
    // Envio sem sair da página; falhando a rede, o envio normal do formulário continua disponível.
    const bind = (form) => form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const status = form.querySelector('.agme-signup-status');
        button.disabled = true;
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'omit' });
            const data = await response.json();
            status.textContent = data.message;
            if (data.ok) form.reset();
        } catch (error) {
            status.textContent = 'Não foi possível enviar agora. Tente novamente.';
        }
        button.disabled = false;
        if (window.agTurnstileReset) window.agTurnstileReset();
    });
    document.querySelectorAll('form.agme-signup').forEach(bind);
    // A Modal API pode ser carregada depois deste script: só é procurada com a página pronta.
    const modals = () => document.querySelectorAll('.agme-signup-modal').forEach((box, index) => {
        const api = window.ModalAPI;
        const trigger = box.querySelector('.agme-signup-open');
        const holder = box.querySelector('.agme-signup-holder');
        const form = holder.querySelector('form');
        if (!api || !form) return;
        const id = 'agme-signup-' + index;
        let created = false;
        holder.hidden = true;
        trigger.hidden = false;
        trigger.addEventListener('click', () => {
            if (created) api.open(id);
            else {
                api.create({ id, title: box.dataset.title, body: '', width: '480px' });
                // O formulário original é movido (não copiado): mantém os eventos e não passa pelo sanitizador.
                api.getModal(id).find('.modal-api-body')[0].appendChild(form);
                created = true;
            }
            window.setTimeout(() => api.focusModal(id), 300);
        });
    });
    if (document.readyState === 'complete') modals();
    else document.addEventListener('DOMContentLoaded', modals);
})();
