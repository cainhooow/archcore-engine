/* Calcula aberto/fechado no navegador a partir dos períodos do servidor: cache não envelhece o estado. */
(function () {
    'use strict';
    var data = window.agceBusiness || {};
    function status(id, kind, now) {
        var s = data[id] && data[id][kind || 'store'];
        now = now || Math.floor(Date.now() / 1000);
        if (!s || now >= s.until) return null;
        var fmt = function (options, t) { return new Intl.DateTimeFormat('pt-BR', Object.assign({ timeZone: s.tz }, options)).format(new Date(t * 1000)); };
        var day = function (t) { return fmt({ year: 'numeric', month: '2-digit', day: '2-digit' }, t); };
        var hour = function (t) { return fmt({ hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }, t); };
        var iso = day(now).split('/').reverse().join('-');
        var result = { open: false, special: s.special[iso] || '', when: '' };
        for (var i = 0; i < s.open.length; i++) {
            var from = s.open[i][0], to = s.open[i][1];
            if (now >= to) continue;
            if (now >= from) { result.open = true; result.when = hour(to) === '00:00' ? '24:00' : hour(to); break; }
            var label = day(from) === day(now) ? 'hoje' : day(from) === day(now + 86400) ? 'amanhã' : from - now < 6 * 86400 ? fmt({ weekday: 'long' }, from).replace('-feira', '') : 'dia ' + fmt({ day: '2-digit', month: '2-digit' }, from);
            result.when = label + ' às ' + hour(from);
            break;
        }
        return result;
    }
    function text(r, chat) {
        var base = r.open ? (chat ? 'Atendimento no horário · até ' : 'Aberta agora · fecha às ') + r.when
            : (chat ? 'Fora do horário' : 'Fechada agora') + (r.when ? (chat ? ' · voltamos ' : ' · abre ') + r.when : '');
        return r.special ? base + ' · ' + r.special : base;
    }
    function render() {
        document.querySelectorAll('[data-agce-status],[data-agce-service]').forEach(function (node) {
            var chat = node.hasAttribute('data-agce-service');
            var r = status(node.getAttribute(chat ? 'data-agce-service' : 'data-agce-status'), chat ? 'service' : 'store');
            node.textContent = r ? text(r, chat) : '';
            node.setAttribute('data-open', r ? (r.open ? '1' : '0') : '');
        });
        document.querySelectorAll('[data-agce-closed-text]').forEach(function (node) {
            if (!node.hasAttribute('data-agce-open-text')) node.setAttribute('data-agce-open-text', node.textContent);
            var r = status(node.getAttribute('data-agce-when'), 'service');
            var next = node.getAttribute(r && !r.open ? 'data-agce-closed-text' : 'data-agce-open-text');
            if (node.textContent !== next) node.textContent = next;
        });
    }
    window.agceStatus = status;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render); else render();
    setInterval(render, 30000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) render(); });
})();
