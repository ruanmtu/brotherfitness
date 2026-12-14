// Brother Fitness: comportamentos do sistema.
(function () {
  // Tema claro/escuro: troca na hora e guarda a escolha (cookie de 1 ano, lido pelo servidor ao montar a página)
  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-theme-toggle]')) return;
    var root = document.documentElement;
    var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
    root.classList.add('theme-anim');
    root.setAttribute('data-theme', next);
    document.cookie = 'bf_theme=' + next + '; path=/; max-age=31536000; SameSite=Lax';
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.setAttribute('content', next === 'light' ? '#f3f5f8' : '#0a0c0f');
    setTimeout(function () { root.classList.remove('theme-anim'); }, 400);
  });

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

// Busca de funções no menu lateral (Ctrl+K ou "/")
(function () {
  var input = document.getElementById('side-q');
  var box = document.getElementById('side-results');
  var data = document.getElementById('side-cmds');
  if (!input || !box || !data) return;
  var cmds = JSON.parse(data.textContent);
  var nav = document.querySelector('.side-nav');
  var find = input.closest('.side-search').getAttribute('data-find');
  var norm = function (t) { return (t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
  cmds.forEach(function (c) { c.n = norm(c.l); c.s = c.n + ' ' + norm(c.k); });
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
  var sel = 0, items = [];
  var searchIco = document.querySelector('.ss-box .ico').outerHTML;

  var render = function () {
    var q = norm(input.value.trim());
    if (!q) { box.hidden = true; nav.hidden = false; box.innerHTML = ''; return; }
    var words = q.split(/\s+/);
    items = cmds.filter(function (c) { return words.every(function (w) { return c.s.indexOf(w) !== -1; }); })
      .sort(function (a, b) { return (a.n.indexOf(q) === 0 ? 0 : 1) - (b.n.indexOf(q) === 0 ? 0 : 1); })
      .slice(0, 8);
    if (find) items.push({ h: find + encodeURIComponent(input.value.trim()), i: searchIco, l: 'Buscar aluno “' + input.value.trim() + '”' });
    sel = 0;
    box.innerHTML = items.length ? items.map(function (c, i) {
      return '<a href="' + esc(c.h) + '" role="option" data-i="' + i + '"' + (i === 0 ? ' class="on" aria-selected="true"' : '') + '>' + c.i + '<span>' + esc(c.l) + '</span></a>';
    }).join('') : '<p class="sr-empty">Nenhuma função encontrada.</p>';
    box.hidden = false; nav.hidden = true;
  };
  var move = function (d) {
    var links = box.querySelectorAll('a');
    if (!links.length) return;
    links[sel].classList.remove('on'); links[sel].removeAttribute('aria-selected');
    sel = (sel + d + links.length) % links.length;
    links[sel].classList.add('on'); links[sel].setAttribute('aria-selected', 'true');
    links[sel].scrollIntoView({ block: 'nearest' });
  };
  input.addEventListener('input', render);
  input.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
    else if (e.key === 'Enter') { var a = box.querySelectorAll('a')[sel]; if (a) { e.preventDefault(); window.location.href = a.href; } }
    else if (e.key === 'Escape') { input.value = ''; render(); input.blur(); }
  });
  box.addEventListener('mousemove', function (e) {
    var a = e.target.closest('a[data-i]');
    if (a && +a.getAttribute('data-i') !== sel) move(+a.getAttribute('data-i') - sel);
  });
  document.addEventListener('keydown', function (e) {
    var typing = /input|textarea|select/i.test((document.activeElement || {}).tagName || '');
    if (((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') || (e.key === '/' && !typing)) {
      e.preventDefault();
      var t = document.getElementById('side-toggle');
      if (t && window.matchMedia('(max-width: 960px)').matches) t.checked = true;
      input.focus(); input.select();
    }
  });
})();

// Envia o formulário ao escolher o arquivo (foto de perfil) e pede confirmação em botões específicos
(function () {
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-autosubmit]') && e.target.files.length) {
      var f = e.target.form;
      var a = f.querySelector('input[name=action]');
      if (a) a.value = 'avatar';
      f.submit();
    }
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-confirm-click]');
    if (b && !window.confirm(b.getAttribute('data-confirm-click'))) e.preventDefault();
  });
})();
