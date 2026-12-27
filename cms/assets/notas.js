/**
 * Notas del blog en el panel (módulo Blog): listado y editor.
 *
 * Editor visual: HugeRTE (libre, licencia MIT; assets/notas/hugerte) con las fotos de la biblioteca (medios.js) y las
 * piezas de modulos/blog/notas.css: foto con tamaño y ubicación, galería, botón, recuadro, columnas, video, preguntas,
 * índice. Modo experto: más formatos, tablas con ajustes, id/clases/estilo de cada parte y dos vistas más, "HTML"
 * (CodeMirror 5, MIT) y "Texto". Los programas se bajan recién al abrir una nota.
 *
 * Una nota que se abre y se guarda sin tocar el texto conserva su HTML tal cual estaba.
 */
(function () {
  'use strict';
  var P = null, M = window.CMSMedios;   /* P: { api, h, toast, S, listo } de admin.js */
  var abierta = null;                   /* la nota que se está editando */

  function cuantos(d, sel, que) { var n = d.querySelectorAll(sel).length; return n + ' ' + que + (n === 1 ? '' : 's'); }
  function h() { return P.h.apply(null, arguments); }
  function btn(txt, fn, cls, title) { return h('button', { type: 'button', class: 'btn' + (cls ? ' ' + cls : ''), title: title || null, on: { click: fn } }, [txt]); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function sinAcentos(s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
  function aSlug(s) { return sinAcentos(s).replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); }
  function hoy() { var d = new Date(); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); }
  function dia(f) { return String(f || '').slice(0, 10).split('-').reverse().join('/'); }
  function src(u) { return /^(https?:)?\/\/|^\//.test(u) ? u : '/' + u; }
  function leer(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function anotar(k, v) { try { if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { /* sin almacenamiento */ } }
  function programada(n) { return n.status !== 'draft' && String(n.date || '') > new Date().toISOString().replace(/\.\d+Z$/, '+00:00'); }

  var pedidos = {};
  function traerJs(u) { return pedidos[u] = pedidos[u] || new Promise(function (ok, mal) { document.head.appendChild(h('script', { src: u, on: { load: ok, error: function () { delete pedidos[u]; mal(new Error('No se pudo cargar el editor. Recargá la página.')); } } })); }); }
  function traerCss(u) { if (!pedidos[u]) { pedidos[u] = 1; document.head.appendChild(h('link', { rel: 'stylesheet', href: u })); } }

  /* ===== listado ===== */

  function lista(caja) {
    cerrar();
    caja.innerHTML = '';
    var box = h('div', { class: 'card nt-lista' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    caja.appendChild(box);
    P.api('blog_lista').then(function (r) {
      box.innerHTML = '';
      var ver = 40, q = '', est = '';
      var ul = h('div', { class: 'nt-filas' });
      var buscar = h('input', { type: 'search', placeholder: 'Buscar nota…', 'aria-label': 'Buscar nota', on: { input: function () { q = sinAcentos(buscar.value); ver = 40; pintar(); } } });
      var filtro = h('select', { 'aria-label': 'Qué notas ver', on: { change: function () { est = filtro.value; ver = 40; pintar(); } } },
        [['', 'Todas'], ['pub', 'Publicadas'], ['draft', 'Borradores'], ['prog', 'Programadas'], ['sinfoto', 'Sin foto principal']].map(function (x) { return h('option', { value: x[0], text: x[1] }); }));
      function estado(n) { return n.status === 'draft' ? 'draft' : (programada(n) ? 'prog' : 'pub'); }
      function abrir(n, copia) {
        P.api('blog_nota', { slug: n.slug }).then(function (x) {
          if (copia) { x.title = x.title + ' (copia)'; x.slug = ''; x.status = 'draft'; x.date = ''; x.seo_title = ''; }
          editar(caja, x, r);
        }).catch(function (e) { P.toast(e.message, true); });
      }
      function pintar() {
        ul.innerHTML = '';
        var l = r.notas.filter(function (n) {
          return (!q || sinAcentos(n.title + ' ' + (n.tags || []).map(function (t) { return t.name; }).join(' ')).indexOf(q) >= 0) && (!est || (est === 'sinfoto' ? !(n.image && n.image.file) : estado(n) === est));
        });
        l.slice(0, ver).forEach(function (n) {
          var e = estado(n), f = n.image && n.image.file;
          ul.appendChild(h('div', { class: 'nt-fila' }, [
            f ? h('img', { class: 'nt-mini', src: src(f), alt: '', loading: 'lazy' }) : h('span', { class: 'nt-mini sin', 'aria-hidden': 'true' }),
            h('button', { type: 'button', class: 'nt-tit', on: { click: function () { abrir(n); } } }, [h('b', { text: n.title }), h('small', { class: 'muted', text: dia(n.date) + ((n.tags || []).length ? ' · ' + n.tags.map(function (t) { return t.name; }).join(', ') : '') })]),
            h('span', { class: 'nt-est ' + e, text: { pub: 'Publicada', draft: 'Borrador', prog: 'Programada' }[e] }),
            h('span', { class: 'nt-acc' }, [e === 'pub' ? h('a', { class: 'btn small', href: r.ruta + n.slug + '/', target: '_blank', rel: 'noopener', text: 'Ver' }) : null, btn('Duplicar', function () { abrir(n, true); }, 'small', 'Abrir una copia como borrador'), btn('Editar', function () { abrir(n); }, 'small')].filter(Boolean))
          ]));
        });
        if (!l.length) ul.appendChild(h('p', { class: 'muted', text: r.notas.length ? 'Ninguna nota coincide.' : 'Todavía no hay notas. Tocá "Nueva nota" para escribir la primera.' }));
        if (l.length > ver) ul.appendChild(btn('Ver más (' + (l.length - ver) + ')', function () { ver += 60; pintar(); }));
      }
      box.appendChild(h('div', { class: 'nt-barra' }, [btn('Nueva nota', function () { editar(caja, null, r); }, 'primary'), buscar, filtro, h('a', { href: r.ruta, target: '_blank', rel: 'noopener', text: 'Ver el blog ↗' })]));
      box.appendChild(ul); pintar();
    }).catch(function (e) { box.innerHTML = ''; box.appendChild(h('p', { class: 'error', text: e.message })); });
  }

  /* ===== piezas de la nota (HTML) ===== */

  function htmlFigura(m, dentroDeGaleria) {
    var i = '<img src="' + esc(m.url) + '" alt="' + esc(m.alt) + '"' + (m.w ? ' width="' + m.w + '" height="' + m.h + '"' : '') + ' loading="lazy">';
    return dentroDeGaleria ? '<figure>' + i + '</figure>' : '<figure class="image nota-foto">' + i + '</figure>';
  }
  function htmlGaleria(l) { return '<div class="nota-galeria nota-col-' + (l.length === 2 || l.length === 4 ? 2 : 3) + '">' + l.map(function (m) { return htmlFigura(m, true); }).join('') + '</div>'; }

  /** Dirección pegada de YouTube, Vimeo, Spotify o Google Maps -> HTML. '' si no se reconoce. */
  function htmlVideo(u) {
    var m, t = 'src="', fin = '" loading="lazy" allowfullscreen';
    u = String(u || '').trim();
    if ((m = u.match(/<iframe[^>]*\ssrc=["']([^"']+)/i))) u = m[1].replace(/&amp;/g, '&');
    if ((m = u.match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([\w-]{11})(?:.*?[?&](?:t|start)=(\d+))?/))) return '<div class="nota-video"><iframe ' + t + 'https://www.youtube-nocookie.com/embed/' + m[1] + (m[2] ? '?start=' + m[2] : '') + fin + ' title="Video de YouTube"></iframe></div>';
    if ((m = u.match(/vimeo\.com\/(?:video\/)?(\d+)/))) return '<div class="nota-video"><iframe ' + t + 'https://player.vimeo.com/video/' + m[1] + fin + ' title="Video de Vimeo"></iframe></div>';
    if ((m = u.match(/open\.spotify\.com\/(?:intl-\w+\/)?(?:embed\/)?(episode|show|track|album|playlist)\/(\w+)/))) return '<div class="nota-video nota-audio"><iframe ' + t + 'https://open.spotify.com/embed/' + m[1] + '/' + m[2] + '" loading="lazy" title="Audio de Spotify"></iframe></div>';
    if (/^https:\/\/www\.google\.com\/maps\/embed\?/.test(u)) return '<div class="nota-video"><iframe ' + t + esc(u) + fin + ' title="Mapa"></iframe></div>';
    return '';
  }

  /* ===== editor visual ===== */

  var ICONOS = {
    foto: 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15.5 9.5h.01', galeria: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z', menos: 'M5 12h14', mas: 'M5 12h14M12 5v14',
    izq: 'M4 5h8v8H4zM15 6h5M15 10h5M4 17h16M4 21h16', centro: 'M8 5h8v8H8zM4 17h16M4 21h16', der: 'M12 5h8v8h-8zM4 6h5M4 10h5M4 17h16M4 21h16', ajustes: 'M4 7h10M18 7h2M4 17h2M10 17h10M16 5v4M8 15v4',
    recortar: 'M7 3v14h14M3 7h14v14', cambiar: 'M4 9h13l-3-3M20 15H7l3 3', elemento: 'M8 6l-5 6 5 6M16 6l5 6-5 6', ordenar: 'M4 6h16M4 12h10M4 18h6'
  };

  function pluginNota(ed, experto) {
    Object.keys(ICONOS).forEach(function (k) { ed.ui.registry.addIcon('n-' + k, '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#222f3e" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="fill:none"><path style="fill:none" d="' + ICONOS[k] + '"/></svg>'); });
    var B = function (id, o) { ed.ui.registry.addButton(id, o); };

    /* las piezas se mueven enteras; adentro se escribe solo donde corresponde */
    function cls(n) { return ' ' + (n.attr('class') || '') + ' '; }
    ed.on('PreInit', function () {
      ed.parser.addNodeFilter('figure,div,nav', function (ns) {
        ns.forEach(function (n) {
          var c = cls(n);
          if (/ nota-(foto|galeria|video|indice) /.test(c)) n.attr('contenteditable', 'false');
          if (/ nota-(foto|galeria) /.test(c)) n.getAll('figcaption').forEach(function (x) { x.attr('contenteditable', 'true'); });
        });
      });
      ed.serializer.addNodeFilter('figure,div,nav,figcaption', function (ns) { ns.forEach(function (n) { if (n.name === 'figcaption' || / nota-/.test(cls(n))) n.attr('contenteditable', null); }); });
      ed.serializer.addNodeFilter('figcaption', function (ns) { ns.forEach(function (n) { if (!n.firstChild || (n.firstChild === n.lastChild && n.firstChild.name === 'br')) n.remove(); }); });
    });

    /* --- fotos --- */
    function img() {
      var n = ed.selection.getNode();
      if (n.nodeName === 'IMG') return n;
      return /^(FIGURE)$/.test(n.nodeName) ? n.querySelector('img') : (ed.dom.getParent(n, 'figure.nota-foto') || document.createElement('i')).querySelector('img');
    }
    function enGaleria(n) { return ed.dom.getParent(n, '.nota-galeria'); }
    /** La figura de una foto; si la foto estaba suelta (notas viejas o pegadas) se le arma. */
    function figura(i) {
      var f = i.closest('figure');
      if (f) {
        if (!f.classList.contains('nota-foto')) { ed.dom.addClass(f, 'image nota-foto'); f.setAttribute('contenteditable', 'false'); Array.prototype.forEach.call(f.querySelectorAll('figcaption'), function (c) { c.setAttribute('contenteditable', 'true'); }); }
        return f;
      }
      var a = i.parentNode.nodeName === 'A' && i.parentNode.childNodes.length === 1 ? i.parentNode : i, b = ed.dom.getParent(a, 'p,h1,h2,h3,h4,h5,h6');
      f = ed.dom.create('figure', { 'class': 'image nota-foto', contenteditable: 'false' });
      if (b) { b.parentNode.insertBefore(f, b); } else a.parentNode.insertBefore(f, a);
      f.appendChild(a);
      if (b && !b.textContent.trim() && !b.querySelector('img,iframe,a[id],a[name]')) b.remove();
      ['width', 'max-width', 'float', 'display', 'margin', 'margin-left', 'margin-right', 'height'].forEach(function (p) { ed.dom.setStyle(i, p, ''); });
      return f;
    }
    function cambio(f) { ed.selection.select(f); ed.nodeChanged(); ed.undoManager.add(); ed.dispatch('cambioNota'); }
    function ancho(f) { var m = String(f.style.width || '').match(/^([\d.]+)%$/); return m ? +m[1] : (f.style.width ? Math.round(f.offsetWidth / f.parentNode.clientWidth * 100) : 100); }
    function ponerAncho(f, p) { p = Math.max(10, Math.min(100, Math.round(p))); ed.dom.setStyle(f, 'width', p >= 100 ? '' : p + '%'); if (p > 75) ed.dom.removeClass(f, 'nota-izq nota-der'); return p; }
    function ubicar(f, u) { ed.dom.removeClass(f, 'nota-izq'); ed.dom.removeClass(f, 'nota-der'); if (u) { ed.dom.addClass(f, 'nota-' + u); if (ancho(f) > 75) ponerAncho(f, 50); } }
    function donde(f) { return f.classList.contains('nota-izq') ? 'izq' : (f.classList.contains('nota-der') ? 'der' : ''); }
    function conFigura(fn) { return function () { var i = img(); if (!i || enGaleria(i)) return; var f; ed.undoManager.transact(function () { f = figura(i); fn(f, i); }); cambio(f); }; }

    /** Pone una pieza sin cortar la frase: después del párrafo donde está el cursor (antes, si está al principio). */
    function poner(html) {
      ed.undoManager.transact(function () {
        var cuerpo = ed.getBody(), b = ed.selection.getNode(), r = ed.selection.getRng();
        if (b === cuerpo) b = cuerpo.childNodes[Math.max(0, r.startOffset - 1)] || null;
        /* las piezas grandes salen del recuadro, la columna o la tabla donde esté el cursor; una foto o un botón pueden quedar adentro */
        var grande = /^<(div class="nota-(aviso|columnas|galeria)|nav|table|details)/.test(html);
        var cierra = grande ? '.nota-aviso,.nota-columnas,.nota-pregunta,table,figure,nav,.nota-galeria,.nota-video' : 'figure,nav,.nota-galeria,.nota-video';
        var tope = b && b !== cuerpo ? ed.dom.getParents(b, cierra, cuerpo).pop() : null;
        if (tope) b = tope;
        while (b && b.parentNode !== cuerpo && !ed.dom.is(b.parentNode, 'div,details,blockquote,td,th,section,article')) b = b.parentNode;
        if (b && b.nodeName !== 'SUMMARY' || !b) {
          var p = ed.dom.create('p', {}, '<br data-mce-bogus="1">');
          if (!b || b.nodeType !== 1) cuerpo.appendChild(p);
          else {
            var antes = ed.dom.createRng(); antes.setStart(b, 0); antes.setEnd(r.startContainer, b.contains(r.startContainer) ? r.startOffset : 0);
            var alPrincipio = b.contains(r.startContainer) && !/\bnota-/.test(b.className) && !antes.toString().trim() && !antes.cloneContents().querySelector('img');
            if (alPrincipio && !b.textContent.trim() && !b.querySelector('img,iframe,hr') && b.nodeName === 'P') p = b;
            else b.parentNode.insertBefore(p, alPrincipio ? b : b.nextSibling);
          }
          ed.selection.setCursorLocation(p, 0);
        }
        ed.insertContent(html);
        /* que siempre quede dónde seguir escribiendo */
        var u = Array.prototype.filter.call(cuerpo.children, function (x) { return !x.hasAttribute('data-mce-bogus') && !x.hasAttribute('data-mce-caret'); }).pop();
        if (u && /\bnota-/.test(u.className)) ed.dom.add(cuerpo, 'p', {}, '<br data-mce-bogus="1">');
      });
      ed.nodeChanged();
    }
    function ponerFoto() { M.elegir({ boton: 'Poner en la nota' }).then(function (l) { ed.focus(); if (l[0]) poner(htmlFigura(l[0])); }); }
    function ponerGaleria() { M.elegir({ varias: true, titulo: 'Elegí las fotos de la galería' }).then(function (l) { ed.focus(); if (l.length) poner(htmlGaleria(l)); }); }

    /** Una foto pegada o arrastrada adentro del texto queda como las demás: se puede achicar y ubicar. */
    ed.fotoPegada = function (m) {
      ed.dom.select('img').forEach(function (i) { if (ed.dom.getAttrib(i, 'src') === m.url && !i.closest('figure')) { cambiarFuente(i, m); figura(i); } });
      ed.dispatch('cambioNota');
    };
    function cambiarFuente(i, m) {
      ed.dom.setAttribs(i, { src: m.url, 'data-mce-src': m.url, width: m.w || null, height: m.h || null, srcset: null, sizes: null });
      if (m.alt || !i.getAttribute('alt')) ed.dom.setAttrib(i, 'alt', m.alt);
    }
    function ajustesFoto() {
      var i = img(); if (!i) return;
      var gal = enGaleria(i), f0 = i.closest('figure'), a = i.closest('a'), cap = f0 && f0.querySelector('figcaption');
      var px = function (v) { return String(v || '').replace(/px$/, ''); };
      var clases = f0 ? f0.className.split(/\s+/).filter(function (c) { return c && !/^(image|nota-(foto|izq|der|sombra))$/.test(c) && c.indexOf('mce') !== 0; }).join(' ') : '';
      var items = [
        { type: 'input', name: 'alt', label: 'Qué se ve en la foto (para Google y personas que no ven)' },
        { type: 'input', name: 'cap', label: 'Epígrafe (texto debajo de la foto)' }
      ];
      if (!gal) items.push({ type: 'grid', columns: 2, items: [
        { type: 'input', name: 'ancho', label: 'Ancho en % (10 a 100)', inputMode: 'numeric' },
        { type: 'listbox', name: 'ubi', label: 'Ubicación', items: [{ text: 'Al medio, sola', value: 'centro' }, { text: 'A la izquierda, con texto al lado', value: 'izq' }, { text: 'A la derecha, con texto al lado', value: 'der' }] }] });
      items.push({ type: 'input', name: 'link', label: 'Al tocarla lleva a (opcional)' }, { type: 'checkbox', name: 'nueva', label: 'Abrir en otra pestaña' });
      if (experto) items.push({ type: 'grid', columns: 2, items: [
        { type: 'input', name: 'radio', label: 'Bordes redondeados (px)' }, { type: 'input', name: 'title', label: 'Texto al pasar el mouse (title)' }].concat(gal ? [] : [
        { type: 'input', name: 'mt', label: 'Espacio arriba (px)' }, { type: 'input', name: 'mb', label: 'Espacio abajo (px)' },
        { type: 'input', name: 'clases', label: 'Clases CSS' }, { type: 'input', name: 'id', label: 'id' }]) });
      if (experto && !gal) items.push({ type: 'checkbox', name: 'sombra', label: 'Con sombra' });
      ed.windowManager.open({
        title: 'Foto', size: 'normal', body: { type: 'panel', items: items },
        buttons: [{ type: 'cancel', text: 'Cancelar' }, { type: 'submit', text: 'Aplicar', primary: true }],
        initialData: Object.assign({ alt: i.getAttribute('alt') || '', cap: cap ? cap.textContent : '', link: a ? a.getAttribute('href') || '' : '', nueva: !!a && a.target === '_blank' },
          gal ? {} : { ancho: String(f0 ? ancho(f0) : 100), ubi: f0 && donde(f0) || 'centro' },
          experto ? { radio: px(i.style.borderRadius), title: i.getAttribute('title') || '' } : {},
          experto && !gal ? { mt: f0 ? px(f0.style.marginTop) : '', mb: f0 ? px(f0.style.marginBottom) : '', clases: clases, id: f0 ? f0.id : '', sombra: !!f0 && f0.classList.contains('nota-sombra') } : {}),
        onSubmit: function (d) {
          var v = d.getData(), f;
          ed.undoManager.transact(function () {
            f = gal ? i.closest('figure') : figura(i);
            ed.dom.setAttrib(i, 'alt', v.alt.trim());
            var c = f.querySelector('figcaption');
            if (v.cap.trim()) { if (!c) c = ed.dom.add(f, 'figcaption', { contenteditable: 'true' }); if (c.textContent !== v.cap) c.textContent = v.cap; } else if (c) c.remove();
            var l = i.closest('a');
            if (v.link.trim()) { if (!l) { l = ed.dom.create('a'); i.parentNode.insertBefore(l, i); l.appendChild(i); } ed.dom.setAttribs(l, { href: v.link.trim(), target: v.nueva ? '_blank' : null, rel: v.nueva ? 'noopener' : null }); }
            else if (l) { l.parentNode.insertBefore(i, l); l.remove(); }
            if (!gal) { ubicar(f, v.ubi === 'centro' ? '' : v.ubi); ponerAncho(f, parseFloat(v.ancho) || 100); }
            if (experto) {
              var n = function (x) { return x.trim() === '' || isNaN(parseFloat(x)) ? '' : parseFloat(x) + 'px'; };
              ed.dom.setStyle(i, 'border-radius', n(v.radio)); ed.dom.setAttrib(i, 'title', v.title.trim() || null);
              if (!gal) {
                ed.dom.setStyle(f, 'margin-top', n(v.mt)); ed.dom.setStyle(f, 'margin-bottom', n(v.mb));
                ed.dom.setAttribs(f, { 'class': ['image', 'nota-foto', donde(f) ? 'nota-' + donde(f) : '', v.sombra ? 'nota-sombra' : '', v.clases.trim()].filter(Boolean).join(' '), id: v.id.trim() || null });
              }
            }
          });
          d.close(); cambio(f);
        }
      });
    }

    ed.on('ObjectResized', function (e) {
      var i = e.target.nodeName === 'FIGURE' ? e.target.querySelector('img') : e.target; if (!i || i.nodeName !== 'IMG' || enGaleria(i)) return;
      var f = figura(i), p = e.width / f.parentNode.clientWidth * 100, m = M.porUrl(i.getAttribute('src'));
      ed.dom.setStyles(i, { width: '', height: '' });
      ed.dom.setAttribs(i, { width: i.naturalWidth || (m && m.w) || null, height: i.naturalHeight || (m && m.h) || null });
      ponerAncho(f, p); cambio(f);
    });
    ed.on('dblclick', function (e) { if (e.target.nodeName === 'IMG') { ed.selection.select(e.target); ajustesFoto(); } });

    B('nfoto', { icon: 'n-foto', text: 'Foto', tooltip: 'Poner una foto de la biblioteca o subir una', onAction: ponerFoto });
    B('fmenos', { icon: 'n-menos', tooltip: 'Achicar la foto', onAction: conFigura(function (f) { ponerAncho(f, ancho(f) - 10); }) });
    B('fmas', { icon: 'n-mas', tooltip: 'Agrandar la foto', onAction: conFigura(function (f) { ponerAncho(f, ancho(f) + 10); }) });
    [25, 50, 75, 100].forEach(function (p) {
      ed.ui.registry.addToggleButton('f' + p, { text: p === 100 ? 'Entera' : p + '%', tooltip: p === 100 ? 'Todo el ancho de la nota' : p + '% del ancho', onAction: conFigura(function (f) { ponerAncho(f, p); }), onSetup: function (b) { return mirar(function () { var i = img(), f = i && i.closest('figure'); b.setActive(!!f && ancho(f) === p); }); } });
    });
    [['izq', 'A la izquierda, con texto al lado'], ['', 'Al medio, sola'], ['der', 'A la derecha, con texto al lado']].forEach(function (u) {
      ed.ui.registry.addToggleButton('fu' + (u[0] || 'centro'), { icon: 'n-' + (u[0] || 'centro'), tooltip: u[1], onAction: conFigura(function (f) { ubicar(f, u[0]); }), onSetup: function (b) { return mirar(function () { var i = img(), f = i && i.closest('figure'); b.setActive(!!f && donde(f) === u[0]); }); } });
    });
    function mirar(fn) { fn(); ed.on('NodeChange cambioNota', fn); return function () { ed.off('NodeChange cambioNota', fn); }; }
    B('fajustes', { icon: 'n-ajustes', text: 'Ajustes', tooltip: 'Descripción, epígrafe, enlace y medidas', onAction: ajustesFoto });
    B('fcambiar', { icon: 'n-cambiar', tooltip: 'Cambiar por otra foto', onAction: function () { var i = img(); M.elegir({ boton: 'Cambiar foto' }).then(function (l) { ed.focus(); if (!l[0] || !i) return; ed.undoManager.transact(function () { cambiarFuente(i, l[0]); }); cambio(i.closest('figure') || i); }); } });
    B('frecortar', { icon: 'n-recortar', tooltip: 'Recortar, girar o achicar', onAction: function () {
      var i = img(); if (!i) return;
      M.lista().then(function () {
        var m = M.porUrl(i.getAttribute('src'));
        if (!m || !/\.(jpe?g|png|webp)$/i.test(m.ruta)) { P.toast('Esta foto no está en la biblioteca: subila primero con "Cambiar por otra foto".', true); return; }
        return M.editar(m).then(function (n) { ed.focus(); if (!n) return; ed.undoManager.transact(function () { cambiarFuente(i, n); }); cambio(i.closest('figure') || i); });
      }).catch(function (e) { P.toast(e.message, true); });
    } });
    B('pborrar', { icon: 'remove', tooltip: 'Sacar de la nota', onAction: function () {
      var n = ed.selection.getNode(), i = img(), g = enGaleria(n), x = g ? (i && i.closest('figure')) || g : (ed.dom.getParent(n, '.nota-foto,.nota-video,.nota-indice,.nota-aviso,.nota-columnas') || (i && i.closest('figure')) || i);
      if (!x) return;
      ed.undoManager.transact(function () { ed.dom.remove(x); if (g && !g.querySelector('img')) ed.dom.remove(g); }); ed.focus(); ed.nodeChanged();
    } });
    var esFoto = function (n) { return !enGaleria(n) && (n.nodeName === 'IMG' || (n.nodeName === 'FIGURE' && !!n.querySelector('img'))); };
    ed.ui.registry.addContextToolbar('tfoto', { predicate: esFoto, position: 'node', scope: 'node', items: 'fmenos fmas f25 f50 f75 f100 | fuizq fucentro fuder | fajustes frecortar fcambiar pborrar' });

    /* --- galería --- */
    function galeria() { return ed.dom.getParent(ed.selection.getNode(), '.nota-galeria'); }
    [2, 3, 4].forEach(function (c) { B('g' + c, { text: c + ' por fila', onAction: function () { var g = galeria(); if (!g) return; ed.undoManager.transact(function () { [2, 3, 4].forEach(function (x) { ed.dom.removeClass(g, 'nota-col-' + x); }); ed.dom.addClass(g, 'nota-col-' + c); }); cambio(g); } }); });
    B('gmas', { icon: 'n-mas', text: 'Agregar fotos', onAction: function () { var g = galeria(); M.elegir({ varias: true, titulo: 'Agregar fotos a la galería' }).then(function (l) { ed.focus(); if (!g || !l.length) return; ed.undoManager.transact(function () { l.forEach(function (m) { g.appendChild(ed.dom.createFragment(htmlFigura(m, true))); }); }); cambio(g); }); } });
    B('gorden', { icon: 'n-ordenar', text: 'Ordenar', onAction: function () {
      var g = galeria(); if (!g) return;
      var fs = Array.prototype.slice.call(g.querySelectorAll('figure')), v = M.ventana('Ordenar la galería', '', null), ul = h('div', { class: 'gl-lista' });
      function pintar() {
        ul.innerHTML = '';
        fs.forEach(function (f, k) {
          var i = f.querySelector('img'), mv = function (d) { return function () { fs.splice(k + d, 0, fs.splice(k, 1)[0]); pintar(); }; };
          var s = btn('↑', mv(-1), 'small', 'Subir'), b = btn('↓', mv(1), 'small', 'Bajar'); s.disabled = !k; b.disabled = k === fs.length - 1;
          ul.appendChild(h('div', { class: 'gl-fila' }, [h('img', { src: i ? i.src : '', alt: '' }), h('span', { text: i && i.alt || 'Sin descripción' }), s, b, btn('Sacar', function () { fs.splice(k, 1); pintar(); }, 'small danger')]));
        });
      }
      pintar(); v.cuerpo.appendChild(ul);
      v.pie.appendChild(btn('Cancelar', v.cerrar));
      v.pie.appendChild(btn('Aplicar', function () { v.cerrar(); ed.focus(); ed.undoManager.transact(function () { if (!fs.length) { ed.dom.remove(g); return; } Array.prototype.slice.call(g.querySelectorAll('figure')).forEach(function (f) { f.remove(); }); fs.forEach(function (f) { g.appendChild(f); }); }); if (fs.length) cambio(g); else ed.nodeChanged(); }, 'primary'));
    } });
    ed.ui.registry.addContextToolbar('tgaleria', { predicate: function (n) { return !!enGaleria(n); }, position: 'node', scope: 'node', items: 'g2 g3 g4 | gmas gorden fajustes pborrar' });
    ed.ui.registry.addContextToolbar('tpieza', { predicate: function (n) { return n.nodeType === 1 && /\bnota-(video|indice)\b/.test(n.className); }, position: 'node', scope: 'node', items: 'pborrar' });
    ed.ui.registry.addContextToolbar('tcaja', { predicate: function (n) { return n.nodeType === 1 && /\bnota-(aviso|columnas)\b/.test(n.className); }, position: 'node', scope: 'parent', items: 'pborrar' });

    /* --- botón, video, índice, elemento --- */
    function boton() {
      var a = ed.dom.getParent(ed.selection.getNode(), 'a.nota-boton');
      ed.windowManager.open({
        title: 'Botón', body: { type: 'panel', items: [{ type: 'input', name: 'txt', label: 'Texto del botón' }, { type: 'input', name: 'url', label: 'Lleva a', placeholder: 'https://… o /contacto' }, { type: 'listbox', name: 'est', label: 'Estilo', items: [{ text: 'Relleno', value: '' }, { text: 'Solo borde', value: 'borde' }] }, { type: 'checkbox', name: 'nueva', label: 'Abrir en otra pestaña' }] },
        buttons: [{ type: 'cancel', text: 'Cancelar' }, { type: 'submit', text: a ? 'Aplicar' : 'Poner', primary: true }],
        initialData: { txt: a ? a.textContent : ed.selection.getContent({ format: 'text' }), url: a ? a.getAttribute('href') || '' : '', est: a && a.classList.contains('nota-boton-borde') ? 'borde' : '', nueva: !!a && a.target === '_blank' },
        onSubmit: function (d) {
          var v = d.getData(); if (!v.txt.trim() || !v.url.trim()) { ed.windowManager.alert('Faltan el texto o la dirección.'); return; }
          d.close();
          var at = { href: v.url.trim(), 'class': 'nota-boton' + (v.est ? ' nota-boton-borde' : ''), target: v.nueva ? '_blank' : null, rel: v.nueva ? 'noopener' : null };
          if (a) ed.undoManager.transact(function () { ed.dom.setAttribs(a, Object.assign({ 'data-mce-href': at.href }, at)); a.textContent = v.txt.trim(); });
          else { ed.selection.collapse(false); poner('<p class="nota-boton-linea">' + ed.dom.createHTML('a', at, esc(v.txt.trim())) + '</p>'); }
          ed.nodeChanged();
        }
      });
    }
    function video() {
      ed.windowManager.open({
        title: 'Video, audio o mapa', body: { type: 'panel', items: [{ type: 'input', name: 'u', label: 'Pegá la dirección', placeholder: 'https://www.youtube.com/watch?v=…' }, { type: 'htmlpanel', html: '<p style="font-size:13px;color:#5A6475">Sirve YouTube, Vimeo, Spotify o el código para insertar de Google Maps.</p>' }] },
        buttons: [{ type: 'cancel', text: 'Cancelar' }, { type: 'submit', text: 'Poner', primary: true }],
        onSubmit: function (d) { var x = htmlVideo(d.getData().u); if (!x) { ed.windowManager.alert('No reconozco esa dirección. Copiala de la barra del navegador, con el video abierto.'); return; } d.close(); poner(x); }
      });
    }
    function indice() {
      var hs = ed.dom.select('h2,h3').filter(function (x) { return x.textContent.trim(); });
      if (!hs.length) { ed.windowManager.alert('El índice se arma con los subtítulos y esta nota todavía no tiene. Poné alguno y volvé a tocar acá.'); return; }
      var usados = {}, li = hs.map(function (x) {
        var id = x.id || aSlug(x.textContent).slice(0, 60) || 'parte', b = id, k = 2;
        while (usados[id]) id = b + '-' + k++;
        usados[id] = 1; if (x.id !== id) ed.dom.setAttrib(x, 'id', id);
        return '<li' + (x.nodeName === 'H3' ? ' class="nota-sub"' : '') + '><a href="#' + id + '">' + esc(x.textContent.trim()) + '</a></li>';
      });
      var html = '<nav class="nota-indice"><p>En esta nota</p><ul>' + li.join('') + '</ul></nav>', viejo = ed.dom.select('.nota-indice')[0];
      if (viejo) { ed.undoManager.transact(function () { ed.dom.setHTML(viejo, '<p>En esta nota</p><ul>' + li.join('') + '</ul>'); }); ed.nodeChanged(); P.toast('Índice actualizado'); } else poner(html);
    }
    function elemento() {
      var n = ed.selection.getNode(), padres = [n].concat(ed.dom.getParents(n.parentNode)).filter(function (x) { return x.nodeType === 1 && x !== ed.getBody() && ed.getBody().contains(x); });
      if (!padres.length) return;
      function limpia(x) { return x.className.split(/\s+/).filter(function (c) { return c && c.indexOf('mce-') !== 0; }).join(' '); }
      function datos(x) { return { id: x.id || '', clases: limpia(x), estilo: ed.dom.getAttrib(x, 'style'), lang: x.getAttribute('lang') || '' }; }
      ed.windowManager.open({
        title: 'Ajustes de esta parte', size: 'normal',
        body: { type: 'panel', items: [
          { type: 'listbox', name: 'cual', label: 'Qué parte', items: padres.map(function (x, k) { return { text: '<' + x.nodeName.toLowerCase() + '> ' + x.textContent.trim().slice(0, 40), value: String(k) }; }) },
          { type: 'grid', columns: 2, items: [{ type: 'input', name: 'id', label: 'id (para enlazar con #)' }, { type: 'input', name: 'lang', label: 'Idioma (ej. en)' }] },
          { type: 'input', name: 'clases', label: 'Clases CSS' }, { type: 'textarea', name: 'estilo', label: 'Estilo (CSS)' }] },
        initialData: Object.assign({ cual: '0' }, datos(padres[0])),
        buttons: [{ type: 'cancel', text: 'Cancelar' }, { type: 'submit', text: 'Aplicar', primary: true }],
        onChange: function (d, x) { if (x.name === 'cual') d.setData(datos(padres[+d.getData().cual])); },
        onSubmit: function (d) { var v = d.getData(), x = padres[+v.cual]; ed.undoManager.transact(function () { ed.dom.setAttribs(x, { id: v.id.trim() || null, 'class': v.clases.trim() || null, style: v.estilo.trim() || null, lang: v.lang.trim() || null }); }); d.close(); ed.nodeChanged(); }
      });
    }
    B('nelemento', { icon: 'n-elemento', tooltip: 'Ajustes de esta parte: id, clases y estilo', onAction: elemento });
    B('beditar', { icon: 'n-ajustes', text: 'Cambiar botón', onAction: boton });
    ed.ui.registry.addContextToolbar('tboton', { predicate: function (n) { return n.nodeName === 'A' && n.classList.contains('nota-boton'); }, position: 'node', scope: 'node', items: 'beditar unlink' });
    ed.ui.registry.addContextToolbar('tenlace', { predicate: function (n) { return n.nodeName === 'A' && !!n.getAttribute('href') && !n.classList.contains('nota-boton') && !n.querySelector('img'); }, position: 'node', scope: 'node', items: 'link unlink openlink' });
    ed.ui.registry.addMenuButton('nagregar', { icon: 'plus', text: 'Agregar', tooltip: 'Agregar algo a la nota', fetch: function (ok) {
      var it = function (t, fn, ic) { return { type: 'menuitem', text: t, icon: ic, onAction: fn }; };
      ok([it('Foto', ponerFoto, 'n-foto'), it('Galería de fotos', ponerGaleria, 'n-galeria'), it('Video, audio o mapa', video, 'embed'), { type: 'separator' },
        it('Botón', boton, 'new-tab'), it('Recuadro destacado', function () { poner('<div class="nota-aviso"><p>Escribí acá lo importante.</p></div>'); }, 'highlight-bg-color'),
        it('Dos columnas', function () { poner('<div class="nota-columnas"><div><p>Columna izquierda</p></div><div><p>Columna derecha</p></div></div>'); }, 'table-row-properties'),
        it('Pregunta que se abre', function () { poner('<details class="nota-pregunta" open="open"><summary>Escribí la pregunta</summary><p>Escribí la respuesta.</p></details>'); }, 'chevron-down'),
        { type: 'separator' }, it('Índice de la nota', indice, 'toc'), it('Tabla', function () { poner('<table class="nota-tabla"><thead><tr><th>Título</th><th>Título</th></tr></thead><tbody><tr><td><br></td><td><br></td></tr><tr><td><br></td><td><br></td></tr></tbody></table>'); }, 'table'), it('Línea divisoria', function () { ed.execCommand('InsertHorizontalRule'); }, 'horizontal-rule')]);
    } });
  }

  /* ===== una nota ===== */

  function cerrar() {
    if (!abierta) return;
    var a = abierta; abierta = null;
    a.salir();
  }

  function editar(caja, n, r) {
    cerrar();
    n = n || { status: 'draft' };
    var nueva = !n.slug, ruta = r.ruta, contenido = n.content || '', original = contenido, visto = n.modified || '';
    var experto = leer('cmsNotaExperto') === '1', vista = 'visual', ed = null, cm = null, cmBase = '', tocado = false, sucia = false, guardando = false, celular = false, reloj = null, visualTocado = false;
    var clave = 'cmsNota:' + P.S.site + ':' + (n.slug || 'nueva');
    var img = n.image && n.image.file ? n.image.file : '';
    caja.innerHTML = '';
    var pag = h('div', { class: 'nt' }); caja.appendChild(pag);

    function campo(etq, el, ayuda) { var id = 'nt' + Math.random().toString(36).slice(2, 8); el.id = id; return h('div', { class: 'nt-campo' }, [h('label', { for: id, text: etq }), el, ayuda ? (typeof ayuda === 'string' ? h('small', { class: 'muted', text: ayuda }) : ayuda) : null].filter(Boolean)); }
    function inp(v, ph) { var i = h('input', { type: 'text', placeholder: ph || '' }); i.value = v || ''; i.addEventListener('input', ensuciar); return i; }

    var titulo = h('textarea', { class: 'nt-titulo', rows: '1', placeholder: 'Título de la nota', 'aria-label': 'Título' }); titulo.value = n.title || '';
    function altoTitulo() { titulo.style.height = 'auto'; titulo.style.height = titulo.scrollHeight + 'px'; }
    titulo.addEventListener('input', function () { titulo.value = titulo.value.replace(/\n/g, ' '); altoTitulo(); ensuciar(); });
    var slug = inp(n.slug, 'se arma sola con el título');
    var fecha = h('input', { type: 'date' }); fecha.value = String(n.date || '').slice(0, 10) || hoy(); fecha.addEventListener('change', function () { ensuciar(); botones(); });
    var resumen = h('textarea', { rows: '4', placeholder: 'Dos líneas que aparecen en el listado y en Google' }); resumen.value = n.excerpt || ''; resumen.addEventListener('input', ensuciar);
    var etiquetas = inp((n.tags || []).map(function (t) { return t.name; }).join(', '), 'separadas por coma');
    var seo = inp(n.seo_title, 'Si lo dejás vacío se usa el título');
    var alt = inp(n.image ? n.image.alt : '', 'Qué se ve en la foto');

    /* --- guardar --- */
    var estado = h('span', { class: 'nt-estado muted', role: 'status', 'aria-live': 'polite' }), acciones = h('div', { class: 'nt-acciones' });
    function publicada() { return !nueva && n.status !== 'draft'; }
    function botones() {
      acciones.innerHTML = '';
      var futura = fecha.value > hoy();
      if (publicada()) {
        if (!futura) acciones.appendChild(h('a', { class: 'btn', href: ruta + n.slug + '/', target: '_blank', rel: 'noopener', text: 'Ver ↗' }));
        acciones.appendChild(btn('Pasar a borrador', function () { if (confirm('La nota deja de verse en el sitio. ¿Pasarla a borrador?')) guardar('draft'); }));
        acciones.appendChild(btn(futura ? 'Guardar (programada)' : 'Guardar cambios', function () { guardar('publish'); }, 'primary'));
      } else {
        acciones.appendChild(btn('Guardar borrador', function () { guardar('draft'); }));
        acciones.appendChild(btn(futura ? 'Programar para el ' + dia(fecha.value) : 'Publicar', function () { guardar('publish'); }, 'primary'));
      }
      if (guardando) Array.prototype.forEach.call(acciones.querySelectorAll('button'), function (b) { b.disabled = true; });
    }
    function ensuciar() {
      if (!tocado) return;
      sucia = true; P.S.dirty = true; estado.textContent = 'Cambios sin guardar';
      clearTimeout(reloj); reloj = setTimeout(function () { respaldar(); revisar(); }, 1200);
    }
    function datos() { return { title: titulo.value, slug: slug.value, date: fecha.value, excerpt: resumen.value, tags: etiquetas.value, seo_title: seo.value, image_file: img, image_alt: alt.value, content: texto() }; }
    function respaldar() { if (sucia) anotar(clave, JSON.stringify({ t: Date.now(), visto: visto, d: datos() })); }

    /** El HTML de la nota, venga de la vista que venga. Lo que no se tocó queda idéntico. */
    function texto() {
      if (vista === 'visual' && ed && ed.initialized && visualTocado) { contenido = ed.getContent(); visualTocado = false; }
      if (vista === 'html' && cm && cm.getValue() !== cmBase) { contenido = cmBase = cm.getValue(); }
      return contenido;
    }

    function guardar(status, pisar) {
      if (guardando) return;
      if (!titulo.value.trim()) { P.toast('Falta el título', true); titulo.focus(); return; }
      if (publicada() && aSlug(slug.value) !== n.slug && slug.value.trim() && !confirm('Cambiaste la dirección de una nota publicada. La dirección vieja deja de andar y se pierde lo que ganó en Google.\n\n¿Cambiarla igual?')) { slug.value = n.slug; return; }
      guardando = true; botones(); estado.textContent = 'Guardando…';
      (ed && vista === 'visual' ? ed.uploadImages() : Promise.resolve([])).then(function (l) {
        if ((l || []).some(function (x) { return x.status === false; }) || /<img[^>]+src="(blob|data):/i.test(texto())) throw new Error('Una foto pegada no se pudo subir. Sacala y ponela con el botón Foto.');
        var d = datos(), tal = JSON.stringify(d);
        return P.api('blog_guardar', Object.assign({ orig_slug: nueva ? '' : n.slug, status: status, pisar: !!pisar }, nueva ? {} : { visto: visto }, d)).then(function (x) {
          var eraPublica = publicada();
          anotar(clave, null);
          n = x.nota; nueva = false; visto = n.modified; slug.value = n.slug; clave = 'cmsNota:' + P.S.site + ':' + n.slug;
          guardando = false;
          sucia = JSON.stringify(datos()) !== JSON.stringify(Object.assign(JSON.parse(tal), { slug: n.slug })); P.S.dirty = sucia;
          estado.textContent = sucia ? 'Cambios sin guardar' : 'Guardado a las ' + new Date().toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit', hour12: false });
          P.toast(status === 'draft' ? 'Borrador guardado' : (programada(n) ? 'Nota programada' : (eraPublica ? 'Cambios publicados ✔' : 'Nota publicada ✔')));
          botones(); versiones(); borrarBtn();
        });
      }).catch(function (e) {
        guardando = false; botones(); estado.textContent = 'No se guardó';
        if (/^CAMBIADA/.test(e.message)) { if (confirm('Otra persona (u otra pestaña) guardó esta nota después de que la abriste.\n\nAceptar: guardar lo tuyo encima (la otra versión queda en "Versiones anteriores").\nCancelar: no guardar.')) guardar(status, true); return; }
        P.toast(e.message, true);
      });
    }

    /* --- vistas: visual, HTML y texto --- */
    var tabs = h('div', { class: 'nt-tabs', role: 'tablist', 'aria-label': 'Cómo ver la nota' });
    var zona = h('div', { class: 'nt-zona' });
    var alto = Math.max(460, window.innerHeight - 330);
    function pintarTabs() {
      tabs.innerHTML = '';
      if (experto) [['visual', 'Visual'], ['html', 'HTML'], ['texto', 'Texto']].forEach(function (t) {
        tabs.appendChild(h('button', { type: 'button', role: 'tab', class: vista === t[0] ? 'on' : '', 'aria-selected': String(vista === t[0]), on: { click: function () { ir(t[0]); } } }, [t[1]]));
      });
      if (vista === 'visual') tabs.appendChild(h('button', { type: 'button', class: 'nt-cel' + (celular ? ' on' : ''), 'aria-pressed': String(celular), on: { click: function () { celular = !celular; zona.classList.toggle('celular', celular); pintarTabs(); } } }, ['Ver como celular']));
      var sw = h('input', { type: 'checkbox', role: 'switch', on: { change: function () { texto(); experto = sw.checked; anotar('cmsNotaExperto', experto ? '1' : '0'); pag.classList.toggle('experto', experto); desarmar(); vista = 'visual'; mostrar(); } } });
      sw.checked = experto;
      tabs.appendChild(h('label', { class: 'switch nt-experto', title: 'Más opciones: HTML, texto, tablas con ajustes, colores, clases y estilos' }, [sw, 'Modo experto']));
    }
    function ir(v) { if (v === vista) return; texto(); desarmar(); vista = v; mostrar(); }
    function desarmar() {
      if (ed) { try { ed.remove(); } catch (e) { /* ya no está */ } ed = null; }
      cm = null; visualTocado = false; zona.innerHTML = '';
    }
    function mostrar() {
      pintarTabs();
      zona.classList.toggle('celular', celular && vista === 'visual');
      if (vista === 'visual') return visual(contenido, zona, true);
      if (vista === 'html') return verHtml();
      verTexto();
    }

    /** Arma el editor visual en una caja. principal=false: se usa escondido, solo para ordenar HTML. */
    function visual(html, donde) {
      var ta = h('textarea', { 'aria-label': 'Texto de la nota' }), cargando = h('p', { class: 'muted nt-carga', text: 'Abriendo el editor…' });
      ta.value = html; donde.appendChild(cargando); donde.appendChild(ta); ta.style.visibility = 'hidden';
      var base = new URL('assets/notas/hugerte', location.href.replace(/[?#].*$/, '')).href, mio = pag;
      return traerJs('assets/notas/hugerte/hugerte.min.js').then(function () {
        if (vista !== 'visual' || !donde.isConnected || ta.parentNode !== donde || !abierta || abierta.pag !== mio) return;
        return window.hugerte.init({
          target: ta, base_url: base, suffix: '.min', language: 'es', skin: 'oxide', height: alto, min_height: 320, resize: true,
          menubar: experto ? 'edit view insert format table tools' : false, branding: false, promotion: false, statusbar: true, elementpath: experto, contextmenu: experto ? 'link table' : false,
          menu: { insert: { title: 'Insert', items: 'link anchor charmap nonbreaking hr' }, view: { title: 'View', items: 'visualblocks fullscreen' }, tools: { title: 'Tools', items: 'searchreplace wordcount' }, edit: { title: 'Edit', items: 'undo redo | cut copy paste pastetext | selectall | searchreplace' }, format: { title: 'Format', items: 'bold italic underline strikethrough superscript subscript | styles blocks fontsize align lineheight | forecolor backcolor | removeformat' } },
          plugins: 'accordion advlist anchor autolink charmap directionality fullscreen link lists nonbreaking searchreplace table visualblocks wordcount',
          toolbar_mode: 'wrap',
          toolbar: experto
            ? ['undo redo | blocks fontsize | bold italic underline strikethrough | forecolor backcolor removeformat', 'nfoto nagregar | link unlink anchor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent blockquote | table charmap hr | superscript subscript | nelemento visualblocks searchreplace fullscreen']
            : 'undo redo | blocks | bold italic underline | link | bullist numlist blockquote | alignleft aligncenter alignright | nfoto nagregar | removeformat fullscreen',
          block_formats: 'Párrafo=p; Subtítulo=h2; Subtítulo chico=h3' + (experto ? '; Subtítulo mínimo=h4; Tal cual (código)=pre; Bloque=div' : ''),
          font_size_formats: '0.85em 1em 1.15em 1.3em 1.5em 2em', line_height_formats: '1.2 1.4 1.6 1.8 2',
          style_formats: [{ title: 'Texto de entrada (más grande)', block: 'p', styles: { fontSize: '1.2em' } }, { title: 'Texto chico', inline: 'small' }, { title: 'Resaltado', inline: 'mark' }, { title: 'Recuadro destacado', block: 'div', wrapper: true, classes: 'nota-aviso' }, { title: 'Tabla con líneas', selector: 'table', classes: 'nota-tabla' }, { title: 'Código', inline: 'code' }],
          /* el HTML que ya tiene la nota se respeta entero */
          valid_elements: '*[*]', valid_children: '+body[style],+a[div|figure|p|h2|h3|h4]', convert_urls: false, entity_encoding: 'raw', verify_html: false, custom_undo_redo_levels: 60, details_initial_state: 'expanded', details_serialized_state: 'collapsed',
          sandbox_iframes: false, paste_data_images: true, automatic_uploads: true, images_reuse_filename: false, paste_remove_styles_if_webkit: true, paste_webkit_styles: 'none',
          images_upload_handler: function (b) { return M.subir(new File([b.blob()], /^(mceclip|blobid|image)/.test(b.filename()) ? 'foto-pegada.png' : b.filename(), { type: b.blob().type })).then(function (m) { setTimeout(function () { if (ed) ed.fotoPegada(m); }, 60); return m.url; }, function (e) { throw { message: e.message, remove: true }; }); },
          object_resizing: 'img,figure.image', resize_img_proportional: true,
          table_default_attributes: { 'class': 'nota-tabla' }, table_default_styles: {}, table_sizing_mode: 'relative', table_toolbar: 'tableprops tabledelete | tableinsertrowbefore tableinsertrowafter tabledeleterow | tableinsertcolbefore tableinsertcolafter tabledeletecol' + (experto ? ' | tablecellprops tablemergecells tablesplitcells tablerowheader' : ''),
          link_default_protocol: 'https', link_assume_external_targets: true, link_title: experto, link_context_toolbar: false,
          link_list: r.notas.filter(function (x) { return x.slug !== n.slug && x.status !== 'draft'; }).map(function (x) { return { title: x.title, value: ruta + x.slug + '/' }; }),
          link_rel_list: experto ? [{ title: 'Común', value: '' }, { title: 'Otra pestaña segura (noopener)', value: 'noopener' }, { title: 'No recomendar (nofollow)', value: 'nofollow noopener' }, { title: 'Publicidad (sponsored)', value: 'sponsored noopener' }] : undefined,
          content_css: ['default', new URL('../../../modulos/blog/notas.css', base + '/').href],
          content_style: 'body{max-width:780px;margin:20px auto;padding:0 18px;font:17px/1.75 "Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",sans-serif;color:#1f2937}img{max-width:100%;height:auto}h2{font-size:1.5em;line-height:1.3;margin:1.5em 0 .5em}h3{font-size:1.2em;margin:1.4em 0 .4em}blockquote{border-left:4px solid #cbd5e1;margin:0 0 1em;padding-left:18px}iframe{pointer-events:none;max-width:100%}td,th{border:1px dashed #cbd5e1;padding:8px 12px}a.kg-btn{display:inline-block;padding:10px 24px;border-radius:99px;background:#64748b;color:#fff;text-decoration:none}.kg-button-card{text-align:center}details:not([open])>summary~*{display:none}.nota-foto,.nota-galeria,.nota-video{cursor:pointer}figcaption:empty::before{content:"Epígrafe"}',
          setup: function (e) {
            pag.editor = e;
            pluginNota(e, experto);
            e.addShortcut('meta+s', 'Guardar', function () { P.S.saveFn(); });
            e.on('input change undo redo ExecCommand cambioNota SetAttrib ObjectResized', function (ev) { if (!e.initialized || ed !== e) return; if (ev.type === 'execcommand' && /^(mceFocus|mceCleanup|SelectAll|mceFullScreen|mceVisualBlocks|SearchReplace|mceLink|mceVisualAid)$/i.test(ev.command)) return; visualTocado = true; ensuciar(); });
          }
        }).then(function (l) {
          cargando.remove();
          if (!l[0]) return;
          if (vista !== 'visual' || !zona.contains(donde) || !abierta || abierta.pag !== mio) { l[0].remove(); return; }
          ed = l[0]; tocado = true; revisar();
        });
      }).catch(function (e) { cargando.textContent = e.message; cargando.className = 'error'; });
    }

    /** HTML prolijo: un bloque por línea, con sangría en lo que va adentro de otra cosa. Solo toca espacios entre bloques. */
    function ordenar(html) {
      var BL = 'address|article|aside|blockquote|div|dl|dt|dd|details|summary|figure|figcaption|h[1-6]|hr|iframe|li|nav|ol|p|pre|section|table|tbody|thead|tfoot|tr|td|th|ul', CON = /^(article|aside|blockquote|div|dl|details|figure|nav|ol|section|table|tbody|thead|tfoot|tr|ul)$/;
      var guardados = [];
      html = html.replace(/<pre\b[\s\S]*?<\/pre>|<!--[\s\S]*?-->|<style\b[\s\S]*?<\/style>/gi, function (m) { guardados.push(m); return '\u0001' + (guardados.length - 1) + '\u0002'; });
      html = html.replace(new RegExp('\\s*(<(?:' + BL + ')\\b[^>]*>)', 'gi'), '\n$1').replace(new RegExp('(</(?:' + BL + ')>)\\s*', 'gi'), '$1\n').replace(/\u0001/g, '\n\u0001').replace(/\u0002/g, '\u0002\n');
      /* cierre de un contenedor: en su propia línea; el de un párrafo o título queda pegado a su texto */
      html = html.replace(/\s*(<\/(?:article|aside|blockquote|div|dl|details|figure|nav|ol|section|table|tbody|thead|tfoot|tr|ul)>)/gi, '\n$1').replace(/(<(?:article|aside|blockquote|div|dl|details|figure|nav|ol|section|table|tbody|thead|tfoot|tr|ul)\b[^>]*>)\s*/gi, '$1\n');
      var n = 0;
      return html.split('\n').map(function (l) { return l.trim(); }).filter(Boolean).map(function (l) {
        var a = l.match(/^<([a-z0-9]+)\b[^>]*>$/i), c = l.match(/^<\/([a-z0-9]+)>$/i);
        if (c && CON.test(c[1].toLowerCase())) n = Math.max(0, n - 1);
        var o = new Array(n + 1).join('  ') + l;
        if (a && CON.test(a[1].toLowerCase())) n++;
        return o;
      }).join('\n').replace(/\u0001(\d+)\u0002/g, function (_, k) { return guardados[+k]; });
    }

    function verHtml() {
      var barra = h('div', { class: 'nt-hbar' }), ta = h('div', { class: 'nt-html' }), pie = h('div', { class: 'nt-hpie muted' });
      zona.appendChild(barra); zona.appendChild(ta); zona.appendChild(pie);
      traerCss('assets/notas/codemirror/codemirror.min.css');
      traerJs('assets/notas/codemirror/codemirror.min.js').then(function () {
        if (vista !== 'html' || !ta.isConnected) return;
        cmBase = ordenar(contenido);
        cm = window.CodeMirror(ta, { value: cmBase, mode: 'htmlmixed', lineNumbers: true, lineWrapping: true, autoCloseTags: true, matchTags: { bothTags: true }, styleActiveLine: true, tabSize: 2, indentUnit: 2,
          phrases: { 'Search:': 'Buscar:', '(Use /re/ syntax for regexp search)': '(Enter: siguiente, Esc: cerrar)', 'Replace:': 'Reemplazar:', 'Replace all:': 'Reemplazar todo:', 'With:': 'Por:', 'Replace?': '¿Reemplazar?', 'Yes': 'Sí', 'No': 'No', 'All': 'Todos', 'Stop': 'Parar' },
          extraKeys: { 'Ctrl-S': function () { P.S.saveFn(); }, 'Cmd-S': function () { P.S.saveFn(); }, 'Ctrl-H': 'replace', 'Ctrl-B': function () { env('strong'); }, 'Ctrl-I': function () { env('em'); }, 'Esc': function (c) { c.getInputField().blur(); } } });
        cm.setSize(null, alto - 50); tocado = true;
        cm.on('change', function () { ensuciar(); controlar(); });
        cm.getInputField().setAttribute('aria-label', 'HTML de la nota');
        controlar();
        function env(t, at) { var s = cm.getSelection(); cm.replaceSelection('<' + t + (at || '') + '>' + s + '</' + t + '>', 'around'); cm.focus(); }
        function meter(x) { cm.replaceSelection(x); cm.focus(); }
        [['Negrita', function () { env('strong'); }], ['Cursiva', function () { env('em'); }], ['h2', function () { env('h2'); }], ['h3', function () { env('h3'); }], ['p', function () { env('p'); }], ['ul', function () { var s = cm.getSelection() || 'Punto'; meter('<ul>\n' + s.split('\n').filter(function (x) { return x.trim(); }).map(function (x) { return '  <li>' + x.trim() + '</li>'; }).join('\n') + '\n</ul>'); }],
          ['Enlace', function () { var u = prompt('Dirección del enlace', 'https://'); if (u) env('a', ' href="' + esc(u) + '"'); }],
          ['Foto', function () { M.elegir({ boton: 'Poner en la nota' }).then(function (l) { if (l[0]) meter(htmlFigura(l[0])); }); }],
          ['Galería', function () { M.elegir({ varias: true }).then(function (l) { if (l.length) meter(ordenar(htmlGaleria(l))); }); }],
          ['Video', function () { var u = prompt('Dirección de YouTube, Vimeo o Spotify'); if (!u) return; var x = htmlVideo(u); if (x) meter(x); else P.toast('No reconozco esa dirección.', true); }]
        ].forEach(function (x) { barra.appendChild(btn(x[0], x[1], 'small')); });
        barra.appendChild(h('span', { class: 'nt-sep' }));
        barra.appendChild(btn('Buscar', function () { cm.focus(); cm.execCommand('find'); }, 'small', 'Ctrl+F'));
        barra.appendChild(btn('Reemplazar', function () { cm.focus(); cm.execCommand('replace'); }, 'small', 'Ctrl+H'));
        barra.appendChild(btn('Ordenar código', function () { var c = cm.getCursor(); cm.setValue(ordenar(cm.getValue())); cm.setCursor(c); }, 'small'));
        barra.appendChild(btn('↶', function () { cm.undo(); }, 'small', 'Deshacer')); barra.appendChild(btn('↷', function () { cm.redo(); }, 'small', 'Rehacer'));
      }).catch(function (e) { ta.textContent = e.message; });

      /** Etiquetas sin cerrar o cerradas de más, y lo que el sitio saca al guardar. */
      function controlar() {
        var t = cm.getValue(), pila = [], malo = '', re = /<!--[\s\S]*?-->|<(\/?)([a-z][a-z0-9]*)\b(?:"[^"]*"|'[^']*'|[^'">])*?(\/?)>/gi, m, sueltas = /^(area|base|br|col|embed|hr|img|input|link|meta|source|track|wbr|p|li|td|th|tr|dt|dd|tbody|thead|option)$/i;
        while (!malo && (m = re.exec(t))) {
          if (!m[2] || m[3] || (sueltas.test(m[2]) && !/^p$/i.test(m[2]))) continue;
          var tag = m[2].toLowerCase(), linea = t.slice(0, m.index).split('\n').length;
          if (!m[1]) pila.push([tag, linea]);
          else if (pila.length && pila[pila.length - 1][0] === tag) pila.pop();
          else malo = 'Línea ' + linea + ': se cierra </' + tag + '>' + (pila.length ? ' pero antes falta cerrar <' + pila[pila.length - 1][0] + '> (línea ' + pila[pila.length - 1][1] + ')' : ' que no estaba abierta');
        }
        if (!malo && pila.length) malo = 'Falta cerrar <' + pila[pila.length - 1][0] + '> (línea ' + pila[pila.length - 1][1] + ')';
        if (!malo && /<script\b|\son[a-z]+\s*=\s*["']/i.test(t)) malo = 'Por seguridad, al guardar se sacan los <script> y los eventos (onclick…).';
        pie.className = 'nt-hpie ' + (malo ? 'mal' : 'muted');
        pie.textContent = malo || 'El HTML está bien. ' + cm.lineCount() + ' líneas.';
      }
    }

    function doc() { return new DOMParser().parseFromString(texto(), 'text/html'); }
    /** La nota como texto, sin formato: para leer de corrido, revisar o copiar a otro lado. */
    function plano(d) {
      var BL = /^(P|DIV|H[1-6]|UL|OL|BLOCKQUOTE|FIGURE|TABLE|TR|DETAILS|SUMMARY|PRE|SECTION|NAV|HR)$/;
      function ir(n) {
        if (n.nodeType === 3) return n.nodeValue.replace(/\s+/g, ' ');
        if (n.nodeType !== 1 || /^(SCRIPT|STYLE)$/.test(n.nodeName)) return '';
        if (n.nodeName === 'BR') return '\n';
        if (n.nodeName === 'IMG') return '[Foto' + (n.getAttribute('alt') ? ': ' + n.getAttribute('alt') : '') + ']';
        if (n.nodeName === 'IFRAME') return '[' + (n.title || 'Video') + ']';
        var t = Array.prototype.map.call(n.childNodes, ir).join('');
        if (n.nodeName === 'LI') return '\n• ' + t.trim();
        if (/^T[DH]$/.test(n.nodeName)) return t.trim() + '\t';
        return BL.test(n.nodeName) ? '\n\n' + t.trim() + '\n\n' : t;
      }
      return ir(d.body).replace(/[ \t]*\n[ \t]*/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
    }
    function verTexto() {
      tocado = true;
      var d = doc(), t = plano(d), pal = (t.match(/[\p{L}\p{N}]+/gu) || []).length, hs = d.querySelectorAll('h1,h2,h3,h4');
      var hoja = h('pre', { class: 'nt-texto', tabindex: '0', 'aria-label': 'Texto de la nota', text: t || 'La nota está vacía.' });
      zona.appendChild(h('div', { class: 'nt-hbar' }, [btn('Copiar el texto', function () { navigator.clipboard.writeText(t).then(function () { P.toast('Texto copiado'); }, function () { P.toast('El navegador no dejó copiar', true); }); }, 'small'), h('span', { class: 'muted', text: pal + ' palabras · ' + Math.max(1, Math.round(pal / 220)) + ' min de lectura · ' + cuantos(d, 'img', 'foto') + ' · ' + cuantos(d, 'a[href]', 'enlace') + '. Para corregir, volvé a Visual o HTML.' })]));
      zona.appendChild(h('div', { class: 'nt-dos' }, [hoja, h('div', { class: 'nt-esq' }, [h('b', { text: 'Subtítulos' }), hs.length ? h('ul', {}, Array.prototype.map.call(hs, function (x) { return h('li', { class: 'n' + x.nodeName[1], text: x.textContent.trim() }); })) : h('p', { class: 'muted', text: 'Esta nota no tiene subtítulos.' })])]));
      hoja.style.height = alto - 50 + 'px';
    }

    /* --- columna de la derecha --- */
    var foto = h('div', { class: 'nt-foto' });
    function pintarFoto() {
      foto.innerHTML = '';
      if (img) foto.appendChild(h('img', { src: src(img), alt: '' }));
      foto.appendChild(h('div', { class: 'nt-fbtn' }, [
        btn(img ? 'Cambiar foto' : 'Elegir o subir foto', function () { M.elegir({ titulo: 'Foto principal de la nota' }).then(function (l) { if (!l[0]) return; img = l[0].url; alt.value = l[0].alt || ''; pintarFoto(); ensuciar(); }); }, 'small'),
        img ? btn('Sacar', function () { img = ''; alt.value = ''; pintarFoto(); ensuciar(); }, 'small') : null].filter(Boolean)));
      altC.style.display = img ? '' : 'none';
    }
    var altC = campo('Qué se ve en la foto', alt, 'La leen Google, las IA y las personas que no ven.');

    var chips = h('div', { class: 'nt-chips' });
    (function () {
      var cuenta = {};
      r.notas.forEach(function (x) { (x.tags || []).forEach(function (t) { cuenta[t.name] = (cuenta[t.name] || 0) + 1; }); });
      var l = Object.keys(cuenta).sort(function (a, b) { return cuenta[b] - cuenta[a]; }), todas = false;
      function puestas() { return etiquetas.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean); }
      function pintar() {
        chips.innerHTML = '';
        (todas ? l : l.slice(0, 14)).forEach(function (t) {
          var on = puestas().some(function (x) { return sinAcentos(x) === sinAcentos(t); });
          chips.appendChild(h('button', { type: 'button', class: on ? 'on' : '', 'aria-pressed': String(on), on: { click: function () { var p = puestas(); etiquetas.value = (on ? p.filter(function (x) { return sinAcentos(x) !== sinAcentos(t); }) : p.concat([t])).join(', '); pintar(); ensuciar(); } } }, [t]));
        });
        if (!todas && l.length > 14) chips.appendChild(h('button', { type: 'button', class: 'mas', on: { click: function () { todas = true; pintar(); } } }, ['ver las ' + l.length]));
      }
      etiquetas.addEventListener('input', pintar); pintar();
    })();

    var google = h('div', { class: 'nt-google', 'aria-hidden': 'true' }), cSeo = h('small', { class: 'muted' }), cRes = h('small', { class: 'muted' }), pend = h('ul', { class: 'nt-pend' });
    function revisar() {
      if (!pag.isConnected) return;
      var t = seo.value.trim() || titulo.value.trim(), s = resumen.value.trim(), d = doc(), fs = d.querySelectorAll('img');
      google.innerHTML = '';
      google.appendChild(h('small', { text: location.host + ruta + (slug.value.trim() || aSlug(titulo.value) || '…') + '/' }));
      google.appendChild(h('b', { text: t || 'Título de la nota' }));
      google.appendChild(h('span', { text: s ? (s.length > 160 ? s.slice(0, 157) + '…' : s) : 'Escribí un resumen para que aparezca acá.' }));
      cSeo.textContent = t.length + ' letras (ideal: hasta 60)'; cRes.textContent = s.length + ' letras (ideal: entre 120 y 160)';
      var pal = (d.body.textContent.match(/[\p{L}\p{N}]+/gu) || []).length, sin = Array.prototype.filter.call(fs, function (x) { return !(x.getAttribute('alt') || '').trim(); }).length;
      var l = [
        [!!img, 'Tiene foto principal', 'Falta la foto principal'], [!img || !!alt.value.trim(), '', 'La foto principal no dice qué se ve'],
        [s.length >= 70 && s.length <= 170, 'El resumen tiene buen largo', s ? 'El resumen es muy ' + (s.length < 70 ? 'corto' : 'largo') : 'Falta el resumen'],
        [t.length <= 65, '', 'El título para Google se va a ver cortado'],
        [pal < 300 || d.querySelectorAll('h2,h3').length > 0, pal >= 300 ? 'Tiene subtítulos' : '', 'Una nota larga necesita subtítulos'],
        [!sin, fs.length ? 'Las fotos tienen descripción' : '', sin === 1 ? 'Una foto del texto no dice qué se ve' : sin + ' fotos del texto no dicen qué se ve'],
        [!d.querySelector('h1'), '', 'Hay un título principal (h1) adentro del texto: pasalo a Subtítulo'],
        [pal < 200 || !!d.querySelector('a[href^="/"],a[href*="' + location.host.replace(/[^a-z0-9.\-:]/gi, '') + '"]'), pal >= 200 ? 'Enlaza a otra página del sitio' : '', 'Sumá un enlace a otra nota o página del sitio']
      ];
      pend.innerHTML = '';
      l.forEach(function (x) { var tx = x[0] ? x[1] : x[2]; if (tx) pend.appendChild(h('li', { class: x[0] ? 'ok' : 'falta', text: tx })); });
    }

    var vers = h('div', {});
    function versiones() {
      vers.innerHTML = '';
      if (nueva) { vers.appendChild(h('p', { class: 'muted', text: 'Aparecen después de guardar cambios.' })); return; }
      P.api('blog_versiones', { slug: n.slug }).then(function (l) {
        vers.innerHTML = '';
        if (!l.length) { vers.appendChild(h('p', { class: 'muted', text: 'Todavía no hay versiones anteriores.' })); return; }
        l.forEach(function (v) {
          var f = new Date(v.fecha);
          vers.appendChild(h('div', { class: 'nt-ver' }, [h('span', { text: f.toLocaleDateString('es-AR') + ' ' + f.toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit', hour12: false }) }), btn('Traer', function () {
            P.api('blog_version', { slug: n.slug, version: v.version }).then(function (x) { cargar({ title: x.title, slug: n.slug, date: String(x.date || '').slice(0, 10), excerpt: x.excerpt, tags: (x.tags || []).map(function (t) { return t.name; }).join(', '), seo_title: x.seo_title, image_file: x.image ? x.image.file : '', image_alt: x.image ? x.image.alt : '', content: x.content }); P.toast('Trajimos esa versión. Revisala y guardá para que quede.'); }).catch(function (e) { P.toast(e.message, true); });
          }, 'small')]));
        });
      }).catch(function () { vers.appendChild(h('p', { class: 'muted', text: 'No se pudieron ver las versiones.' })); });
    }
    function cargar(d) {
      titulo.value = d.title || ''; slug.value = d.slug || ''; fecha.value = d.date || hoy(); resumen.value = d.excerpt || ''; etiquetas.value = d.tags || ''; seo.value = d.seo_title || ''; img = d.image_file || ''; alt.value = d.image_alt || ''; contenido = d.content || '';
      desarmar(); etiquetas.dispatchEvent(new Event('input')); tocado = true; pintarFoto(); altoTitulo(); botones(); mostrar(); ensuciar(); revisar();
    }
    var borrar = h('div', {});
    function borrarBtn() {
      borrar.innerHTML = '';
      if (!nueva) borrar.appendChild(btn('Borrar esta nota', function () {
        if (!confirm('¿Borrar esta nota? Queda una copia guardada.')) return;
        P.api('blog_borrar', { slug: n.slug }).then(function () { sucia = false; anotar(clave, null); P.toast('Nota borrada'); lista(caja); }).catch(function (e) { P.toast(e.message, true); });
      }, 'small danger'));
    }
    function bloque(t, kids, cerrado) { return h('details', { class: 'nt-bloque', open: !cerrado }, [h('summary', { text: t }), h('div', { class: 'in' }, kids)]); }

    /* --- armado --- */
    pag.classList.toggle('experto', experto);
    var recuperar = h('div', {});
    pag.appendChild(h('div', { class: 'nt-top' }, [btn('← Notas', function () { if (sucia && !confirm('Hay cambios sin guardar. Quedan guardados en este navegador por si volvés. ¿Salir?')) return; lista(caja); }), estado, acciones]));
    pag.appendChild(recuperar);
    pag.appendChild(h('div', { class: 'nt-cols' }, [
      h('div', { class: 'nt-main' }, [titulo, tabs, zona]),
      h('div', { class: 'nt-lado' }, [
        bloque('Publicación', [campo('Fecha', fecha, 'Con una fecha que todavía no llegó, la nota sale sola ese día.'), campo('Dirección: ' + ruta + '…/', slug), borrar]),
        bloque('Foto principal', [foto, altC]),
        bloque('Etiquetas', [campo('Etiquetas', etiquetas), chips]),
        bloque('Cómo se ve en Google', [google, campo('Resumen', resumen, cRes), campo('Título para Google', seo, cSeo)]),
        bloque('Para revisar', [pend]),
        bloque('Versiones anteriores', [vers], true)
      ])]));
    abierta = { pag: pag, salir: function () { clearTimeout(reloj); respaldar(); desarmar(); P.S.dirty = false; P.S.saveFn = null; } };
    P.S.saveFn = function () { guardar(publicada() ? 'publish' : 'draft'); };
    pintarFoto(); botones(); versiones(); borrarBtn(); altoTitulo(); mostrar(); revisar();
    if (nueva) { titulo.focus(); tocado = true; if (n.title) ensuciar(); }
    [titulo, slug, resumen, etiquetas, seo, alt].forEach(function (x) { x.addEventListener('focus', function () { tocado = true; }, { once: true }); });
    fecha.addEventListener('focus', function () { tocado = true; }, { once: true });

    var g = null; try { g = JSON.parse(leer(clave) || 'null'); } catch (e) { g = null; }
    if (g && g.d && (g.d.content || g.d.title)) {
      recuperar.appendChild(h('div', { class: 'nt-recuperar', role: 'status' }, [h('span', { text: 'Hay cambios sin guardar del ' + new Date(g.t).toLocaleString('es-AR', { dateStyle: 'short', timeStyle: 'short', hour12: false }) + '.' + (g.visto !== visto ? ' Ojo: la nota se guardó después desde otro lado.' : '') }),
        btn('Recuperarlos', function () { recuperar.innerHTML = ''; cargar(g.d); }, 'small primary'), btn('Descartar', function () { recuperar.innerHTML = ''; anotar(clave, null); }, 'small')]));
    }
  }

  window.CMSNotas = { preparar: function (x) { P = x; }, vista: lista, cerrar: cerrar };
})();
