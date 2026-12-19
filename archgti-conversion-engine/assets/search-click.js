(function () {
  var c = window.agceSearch;
  if (!c || !c.click || !window.fetch) return;
  function send(q, url, src) {
    if (!q || !url) return;
    try {
      fetch(c.click, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ q: q, url: url, src: src }) });
    } catch (e) {}
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    if (c.q && a.closest('ul.products, .products')) send(c.q, a.href, 'results');
  }, true);
  // Autocomplete da vitrine (Core, .ac-search): clique ou Enter numa sugestão registra o clique com a busca digitada.
  function acQuery(el) { var f = el.closest && el.closest('[data-ac-search]'); var i = f && f.querySelector('input[type=search]'); return i ? i.value.trim() : ''; }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.ac-search__out a[role=option]');
    if (a) send(acQuery(a), a.href, 'suggest');
  }, true);
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !e.target.matches || !e.target.matches('[data-ac-search] input[type=search]')) return;
    var id = e.target.getAttribute('aria-activedescendant'), a = id && document.getElementById(id);
    if (a && a.matches('.ac-search__out a[role=option]')) send(acQuery(a), a.href, 'suggest');
  }, true);
  document.addEventListener('mm:search-select', function (e) { if (e.detail) send(e.detail.query, e.detail.url, 'suggest'); });
})();
