// Brother Fitness: comportamentos do sistema.
(function () {
  // Confirmação antes de ações sensíveis: <form data-confirm="...">
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // Filtros por categoria (videoaulas)
  document.querySelectorAll('[data-filter-group]').forEach(function (group) {
    var target = document.querySelector(group.getAttribute('data-filter-group'));
    group.addEventListener('click', function (e) {
      var b = e.target.closest('[data-filter]');
      if (!b) return;
      group.querySelectorAll('[data-filter]').forEach(function (x) { x.classList.toggle('on', x === b); });
      var f = b.getAttribute('data-filter');
      target.querySelectorAll('[data-cat]').forEach(function (card) {
        card.style.display = (f === '*' || card.getAttribute('data-cat') === f) ? '' : 'none';
      });
    });
  });

  // Player das videoaulas
  var modal = document.getElementById('video-modal');
  if (modal) {
    var frame = modal.querySelector('.frame');
    var close = function () { modal.classList.remove('open'); frame.innerHTML = ''; };
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-video]');
      if (t) {
        e.preventDefault();
        frame.innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/' + encodeURIComponent(t.getAttribute('data-video')) +
          '?autoplay=1&rel=0&modestbranding=1" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen title="Videoaula"></iframe>';
        modal.querySelector('h3').textContent = t.getAttribute('data-title') || '';
        modal.querySelector('p').textContent = t.getAttribute('data-desc') || '';
        modal.classList.add('open');
        return;
      }
      if (e.target === modal || e.target.closest('.close')) close();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  }

  // Ao trocar o cargo, sugere as permissões padrão
  var pos = document.querySelector('[data-positions]');
  if (pos) {
    var presets = JSON.parse(pos.getAttribute('data-positions'));
    pos.addEventListener('change', function () {
      var list = presets[pos.value] || [];
      document.querySelectorAll('input[name="perms[]"]').forEach(function (c) { c.checked = list.indexOf(c.value) !== -1; });
    });
  }

  // Copiar texto
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var el = document.querySelector(b.getAttribute('data-copy'));
    if (el && navigator.clipboard) navigator.clipboard.writeText(el.textContent.trim()).then(function () { b.textContent = 'Copiado!'; });
  });
})();
