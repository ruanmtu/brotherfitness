// Brother Fitness: efeitos leves do site público.
(function () {
  var top = document.querySelector('.site-top');
  var onScroll = function () { if (top) top.classList.toggle('scrolled', window.scrollY > 12); };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  // Fecha o menu mobile ao escolher um link.
  var toggle = document.getElementById('menu-toggle');
  document.querySelectorAll('.site-nav a').forEach(function (a) {
    a.addEventListener('click', function () { if (toggle) toggle.checked = false; });
  });

  // Revela as seções ao rolar (sem JS, tudo aparece normalmente).
  var items = document.querySelectorAll('.reveal');
  if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  document.documentElement.classList.add('js-reveal');
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) {
      if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
  items.forEach(function (el, i) {
    el.style.transitionDelay = (i % 4) * 70 + 'ms';
    io.observe(el);
  });
})();

// Estatísticas: registra cliques em contato, planos e "Entrar" (sem cookies, sem dados pessoais).
(function () {
  if (!navigator.sendBeacon) return;
  var kind = function (a) {
    var t = a.getAttribute('data-track');
    if (t) return t;
    var href = a.getAttribute('href') || '';
    if (/wa\.me|whatsapp/i.test(href)) return 'whatsapp';
    if (/^tel:/i.test(href)) return 'telefone';
    if (/^mailto:/i.test(href)) return 'email';
    if (/google\.[^/]+\/maps|maps\.app/i.test(href)) return 'mapa';
    if (/instagram\.com/i.test(href) && !/ruanmtu_/i.test(href)) return 'instagram';
    if (/\/login\.php/.test(href)) return 'entrar';
    return null;
  };
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a');
    if (!a) return;
    var k = kind(a);
    if (!k) return;
    var d = new FormData();
    d.append('e', k);
    d.append('l', a.getAttribute('data-label') || (a.textContent || '').trim().slice(0, 120));
    navigator.sendBeacon('/api/evento.php', d);
  });
})();
