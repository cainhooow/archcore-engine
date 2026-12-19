(() => {
    const root = document.documentElement;
    const box = document.getElementById('mm-chat');
    const panel = box && box.querySelector('.mm-chat-panel');
    const toggle = box && box.querySelector('.mm-chat-toggle');
    const open = () => panel && !panel.hidden;

    const setChat = (show) => {
        panel.hidden = !show;
        toggle.setAttribute('aria-expanded', String(show));
        if (!show) return;
        panel.querySelector('.mm-chat-close').focus({ preventScroll: true });
    };
    if (toggle) {
        toggle.addEventListener('click', () => setChat(panel.hidden));
        panel.querySelector('.mm-chat-close').addEventListener('click', () => { setChat(false); toggle.focus(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && open()) { setChat(false); toggle.focus(); } });
    }

    // Some ao rolar para baixo e volta quando a pessoa para ou sobe.
    let last = window.scrollY;
    let timer = 0;
    window.addEventListener('scroll', () => {
        const down = window.scrollY > last + 4;
        const up = window.scrollY < last - 4;
        last = window.scrollY;
        if (down && last > 240 && !open()) root.classList.add('mm-dock-scrolling');
        if (up) root.classList.remove('mm-dock-scrolling');
        window.clearTimeout(timer);
        timer = window.setTimeout(() => root.classList.remove('mm-dock-scrolling'), 700);
    }, { passive: true });

    // Sobe acima do aviso de cookies; some com carrinho ou menu abertos e durante a digitação.
    const update = () => {
        const card = document.getElementById('agco-card');
        const rect = card && !card.hidden ? card.getBoundingClientRect() : null;
        root.style.setProperty('--mm-dock-lift', rect && rect.height ? `${Math.max(0, window.innerHeight - rect.top - 8)}px` : '0px');
        const field = document.activeElement;
        const typing = field && !(box && box.contains(field)) && field.matches('input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]),textarea,select');
        const covered = document.querySelector('#mundom-sidecart-menu.active, .mobile-menu.active, .mobile-menu.open');
        root.classList.toggle('mm-dock-hidden', Boolean(typing || covered));
    };
    let queued = false;
    const schedule = () => { if (!queued) { queued = true; window.requestAnimationFrame(() => { queued = false; update(); }); } };
    // Observa somente os elementos envolvidos, nunca a página inteira.
    const watch = new MutationObserver(schedule);
    const observe = () => document.querySelectorAll('#agco-card, #mundom-sidecart-menu, .mobile-menu').forEach((el) => watch.observe(el, { attributes: true, attributeFilter: ['class', 'hidden', 'style'] }));
    new MutationObserver(() => { observe(); schedule(); }).observe(document.body, { childList: true });
    observe();
    ['focusin', 'focusout', 'resize'].forEach((type) => window.addEventListener(type, schedule));
    schedule();
})();
