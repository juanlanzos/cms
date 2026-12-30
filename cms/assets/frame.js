/**
 * Corre DENTRO de la pagina que se esta editando (en el marco del panel).
 * Hace tres cosas:
 *   1. Marca las partes al pasar el mouse.
 *   2. Al hacer clic, le cuenta al panel que parte se eligio y como es.
 *   3. Cuando el panel cambia un valor, lo muestra al instante.
 */
(function () {
  'use strict';

  var me = document.currentScript;
  var todo = !!me && me.hasAttribute('data-todo'); /* el dueño: se puede elegir cualquier parte */
  var literal = !!me && me.hasAttribute('data-literal'); /* editor que escribe el HTML */
  var MOBILE_MAX = 767, TABLET_MAX = 1024;
  /* dispositivo elegido en el panel (d, t, m): en el editor los estilos siguen a ese boton,
     no al ancho del marco (que en una pantalla chica puede ser menor a 1024) */
  var device = null;
  var selected = null;
  var originals = {};
  var clean = false;

  document.documentElement.classList.add('cms-ed'); if (todo) document.documentElement.classList.add('cms-ed-todo');

  function send(msg) { window.parent.postMessage(Object.assign({ cms: 1 }, msg), location.origin); }
  function byK(k) { return document.querySelector('[data-cms-k="' + k + '"]'); }
  function base(k) { return String(k).replace(/@.*$/, ''); }

  /* ---------- leer como es un elemento ---------- */

  function hex(c) {
    var m = (c || '').match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?/);
    if (!m) return '';
    if (m[4] !== undefined && parseFloat(m[4]) < 0.5) return '';
    return '#' + [m[1], m[2], m[3]].map(function (x) { return ('0' + parseInt(x, 10).toString(16)).slice(-2); }).join('');
  }
  function px(v) { var n = parseFloat(v); return isNaN(n) ? '' : Math.round(n); }

  function snippet(el) {
    var t = (el.innerText || el.textContent || el.getAttribute('alt') || '').replace(/\s+/g, ' ').trim();
    if (!t) { var im = el.querySelector && el.querySelector('img[alt]'); if (im) t = im.getAttribute('alt'); }
    return t.length > 50 ? t.slice(0, 50) + '…' : t;
  }

  /** El texto como esta escrito. Si el sitio lo muestra en mayusculas por estilo, innerText las devuelve asi y se guardarian. */
  function escrito(el) {
    var may = [el].concat(Array.prototype.slice.call(el.querySelectorAll('*'))).some(function (x) { return getComputedStyle(x).textTransform !== 'none'; });
    if (!may) return '';
    var c = el.cloneNode(true);
    Array.prototype.forEach.call(c.querySelectorAll('br'), function (b) { b.replaceWith('\u0001'); });
    return c.textContent.replace(/\s+/g, ' ').replace(/ ?\u0001 ?/g, '\n').trim();
  }

  function info(el) {
    var cs = getComputedStyle(el);
    var tag = el.tagName.toLowerCase();
    var img = tag === 'img' ? el : (tag === 'picture' ? el.querySelector('img') : null);
    var bg = cs.backgroundImage && cs.backgroundImage !== 'none' ? (cs.backgroundImage.match(/url\(["']?(.*?)["']?\)/) || [])[1] || '' : '';
    var chain = [];
    var p = el.parentElement;
    while (p && chain.length < 6) {
      if (p.hasAttribute('data-cms-k')) chain.push({ k: p.getAttribute('data-cms-k'), tag: p.tagName.toLowerCase(), text: snippet(p) });
      p = p.parentElement;
    }
    /* si esta dentro de un bloque de una lista, cual */
    var it = el.closest('[data-cms-item]');
    var item = it ? { list: it.getAttribute('data-cms-list'), pos: parseInt(it.getAttribute('data-cms-item'), 10), text: snippet(it), k: it.getAttribute('data-cms-k') } : null;
    return {
      k: el.getAttribute('data-cms-k'),
      type: el.getAttribute('data-cms-t'),
      tag: tag,
      text: snippet(el),
      /* cambiar su texto se llevaria lo de adentro (un link, una negrita, un icono) */
      hijos: Array.prototype.some.call(el.children, function (c) { return c.tagName !== 'BR'; }),
      chain: chain,
      item: item,
      now: {
        /* innerText viene vacio si la parte esta escondida (menu cerrado): ahi se usa textContent */
        texto: tag === 'img' ? '' : (escrito(el) || el.innerText || el.textContent.replace(/\s+/g, ' ') || '').replace(/\n{3,}/g, '\n\n').trim(),
        enlace: el.getAttribute('href') || '',
        imagen: img ? (img.currentSrc || img.getAttribute('src') || '') : '',
        alt: img ? (img.getAttribute('alt') || '') : '',
        fondo_imagen: bg,
        color: hex(cs.color),
        fondo: hex(cs.backgroundColor),
        tamano_letra: px(cs.fontSize),
        peso: '',
        alineacion: '',
        ancho: '',
        alto: '',
        filtro: '',
        opacidad: Math.round(parseFloat(cs.opacity) * 100),
        redondeo: px(cs.borderTopLeftRadius),
        margen: { t: px(cs.marginTop), r: px(cs.marginRight), b: px(cs.marginBottom), l: px(cs.marginLeft) },
        relleno: { t: px(cs.paddingTop), r: px(cs.paddingRight), b: px(cs.paddingBottom), l: px(cs.paddingLeft) },
        visible: cs.display !== 'none'
      }
    };
  }

  /* ---------- capa del editor: recuadros y etiquetas dibujados encima de la pagina ----------
     Van en una capa aparte (no como borde del elemento) para que nunca queden
     cortados por un overflow, no muevan nada y se vean igual en cualquier sitio. */

  var NAMES = { texto: 'Texto', enlace: 'Link', imagen: 'Imagen', bloque: 'Bloque' };
  var ui = document.createElement('div');
  ui.id = 'cms-ui';
  ui.innerHTML = '<div id="cms-secbox"></div><div id="cms-hovbox"></div><div id="cms-selbox"></div>' +
    '<div id="cms-badge"></div><div id="cms-sectab"></div>' +
    '<div id="cms-seltag"><span class="nm"></span><button type="button" data-a="up" title="Elegir lo que lo contiene">↑</button><button type="button" data-a="menu" title="Más opciones">⋮</button></div>';
  document.documentElement.appendChild(ui);
  var hovBox = ui.querySelector('#cms-hovbox'), selBox = ui.querySelector('#cms-selbox'), secBox = ui.querySelector('#cms-secbox');
  var badge = ui.querySelector('#cms-badge'), secTab = ui.querySelector('#cms-sectab'), selTag = ui.querySelector('#cms-seltag');
  var hovered = null, secHov = null;

  function isUi(n) { return !!(n && n.closest && n.closest('#cms-ui')); }
  function editable(el) {
    if (!el || !el.hasAttribute || !el.hasAttribute('data-cms-k')) return false;
    if (el.hasAttribute('data-cms-on')) return true;
    /* la foto de un <picture> se cambia desde el <picture> */
    return todo && !(el.tagName === 'IMG' && el.parentElement && el.parentElement.tagName === 'PICTURE');
  }
  /* un <span> que es todo el texto de un boton o link: se elige el boton, asi tambien se le cambia el destino */
  function enBoton(el) {
    if (!el || el.hasAttribute('data-cms-on')) return el;
    var b = el.closest('a[data-cms-k],button[data-cms-k]');
    return b && b !== el && b.textContent.trim() === el.textContent.trim() && !b.querySelector('img,svg,picture,video,i') ? b : el;
  }
  function editableUp(el) { while (el && !editable(el)) el = el.parentElement ? el.parentElement.closest('[data-cms-k]') : null; return el; }

  /* La parte que se elige en ese punto: la mas de adentro, aunque haya un velo
     transparente encima (fotos con degradado, links que cubren una tarjeta). */
  function targetAt(e) { return enBoton(elegibleEn(e)); }
  function elegibleEn(e) {
    var el = editableUp(e.target && e.target.closest ? e.target.closest('[data-cms-k]') : null);
    var pila = document.elementsFromPoint(e.clientX, e.clientY);
    for (var i = 0; i < pila.length; i++) {
      if (isUi(pila[i])) continue;
      if (editable(pila[i])) { if (!el || el.contains(pila[i])) return pila[i]; break; }
    }
    return el;
  }

  /* La parte marcada mas de adentro en ese punto, este habilitada o no. */
  function rawAt(e) {
    var pila = document.elementsFromPoint(e.clientX, e.clientY);
    for (var i = 0; i < pila.length; i++) {
      if (isUi(pila[i])) continue;
      if (pila[i].hasAttribute && pila[i].hasAttribute('data-cms-k')) return pila[i];
    }
    return e.target && e.target.closest ? e.target.closest('[data-cms-k]') : null;
  }

  /* Un boton de la pagina que abre o cierra algo: tiene aria-controls / aria-expanded,
     o es un boton de solo icono (sin texto). */
  function toggleOf(n) {
    var b = n && n.closest ? n.closest('button,[role="button"],summary,[aria-controls],[aria-expanded]') : null;
    if (!b || b.closest('form')) return null;
    if (b.hasAttribute('aria-controls') || b.hasAttribute('aria-expanded') || b.tagName === 'SUMMARY') return b;
    return (b.textContent || '').replace(/\s+/g, '') === '' ? b : null;
  }

  /* Si una parte esta adentro de algo cerrado (el menu, un desplegable), lo abre con
     su propio boton, como lo haria un visitante. */
  var pasar = false;
  function oculto(el) {
    var r = el.getBoundingClientRect();
    if (r.width === 0 && r.height === 0) return true;
    if (r.right <= 0 || r.left >= window.innerWidth) return true;
    for (var p = el; p && p !== document.body; p = p.parentElement) {
      if (p.getAttribute('aria-hidden') === 'true' || p.hasAttribute('hidden')) return true;
      var cs = getComputedStyle(p);
      if (cs.visibility === 'hidden' || cs.display === 'none' || parseFloat(cs.opacity) === 0) return true;
    }
    return false;
  }
  function openFor(el) {
    if (!el || !oculto(el)) return false;
    for (var p = el.parentElement; p && p !== document.body; p = p.parentElement) {
      if (p.tagName === 'DETAILS' && !p.open) { p.open = true; return true; }
      if (!p.id) continue;
      var tog = document.querySelector('[aria-controls="' + p.id.replace(/"/g, '') + '"]');
      if (tog && tog.getAttribute('aria-expanded') !== 'true') {
        pasar = true;
        try { tog.click(); } finally { pasar = false; }
        return true;
      }
    }
    return false;
  }

  function nameOf(el) {
    var mod = el.getAttribute('data-cms-gl');
    if (mod) return 'Módulo · ' + mod;
    var t = el.getAttribute('data-cms-t') || 'bloque';
    var dentro = el.closest('[data-cms-gl]');
    var s = snippet(el);
    if (s.length > 22) s = s.slice(0, 22) + '…';
    return (NAMES[t] || t) + (s ? ' · ' + s : '') + (dentro ? '  (' + dentro.getAttribute('data-cms-gl') + ')' : '') +
      (el.hasAttribute('data-cms-off') ? ' (oculto acá)' : '');
  }

  function box(b, el, pad) {
    var r = el && document.contains(el) ? el.getBoundingClientRect() : null;
    if (!r || clean || (r.width === 0 && r.height === 0)) { b.style.display = 'none'; return null; }
    pad = pad || 0;
    b.style.display = 'block';
    b.style.left = (r.left - pad) + 'px'; b.style.top = (r.top - pad) + 'px';
    b.style.width = (r.width + pad * 2) + 'px'; b.style.height = (r.height + pad * 2) + 'px';
    return r;
  }
  /* etiqueta pegada arriba a la izquierda del recuadro (adentro si no hay lugar) */
  function tagAt(t, r, center) {
    var w = t.offsetWidth, hgt = t.offsetHeight;
    var left = center ? r.left + r.width / 2 - w / 2 : r.left;
    t.style.left = Math.max(0, Math.min(left, window.innerWidth - w)) + 'px';
    var top = r.top - hgt;
    if (top < 0) top = Math.max(0, r.top);
    if (top > window.innerHeight - hgt) top = window.innerHeight - hgt;
    t.style.top = top + 'px';
  }

  function placeAll() {
    /* parte elegida */
    var rs = box(selBox, selected, 1);
    selBox.classList.toggle('locked', locked);
    selTag.classList.toggle('locked', locked);
    if (rs) {
      selTag.querySelector('.nm').textContent = locked ? nameOf(selected) + ' · no habilitada' : nameOf(selected);
      selTag.querySelector('[data-a="up"]').style.display = !locked && editableUp(selected.parentElement && selected.parentElement.closest('[data-cms-k]')) ? '' : 'none';
      selTag.querySelector('[data-a="menu"]').style.display = locked ? 'none' : '';
      selTag.style.display = 'flex';
      tagAt(selTag, rs, false);
    } else selTag.style.display = 'none';
    /* lo que esta bajo el mouse (si no es lo ya elegido) */
    var rh = hovered !== selected ? box(hovBox, hovered, 0) : (hovBox.style.display = 'none', null);
    if (rh) {
      badge.textContent = nameOf(hovered);
      badge.className = hovered.hasAttribute('data-cms-gl') ? 'mod' : '';
      badge.style.display = 'block';
      tagAt(badge, rh, false);
      /* si la etiqueta de lo elegido esta en el mismo lugar, la del mouse va abajo */
      if (rs && Math.abs(parseFloat(badge.style.top) - parseFloat(selTag.style.top)) < 18 &&
          Math.abs(parseFloat(badge.style.left) - parseFloat(selTag.style.left)) < 120) badge.style.top = (rh.bottom) + 'px';
    } else badge.style.display = 'none';
    /* la seccion: marco fino y pestaña arriba al centro, por fuera */
    var rc = box(secBox, secHov, 0);
    if (rc) {
      secTab.textContent = 'Sección · ' + secName(secHov);
      secTab.style.display = 'block';
      tagAt(secTab, rc, true);
      /* si choca con la etiqueta de lo elegido, esa tiene prioridad */
      var a = secTab.getBoundingClientRect();
      [selTag].forEach(function (t) {
        if (t.style.display === 'none' || secTab.style.display === 'none') return;
        var b = t.getBoundingClientRect();
        if (a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom) secTab.style.display = 'none';
      });
    } else secTab.style.display = 'none';
  }

  /* ---------- seleccionar ---------- */

  var locked = false; /* lo elegido es una parte no habilitada (solo se muestra el aviso) */
  function select(el, tell) {
    if (selected) selected.removeAttribute('data-cms-sel');
    selected = el;
    locked = false;
    if (el) el.setAttribute('data-cms-sel', '1');
    /* si vive adentro de algo cerrado, se abre y se vuelve a ubicar el recuadro */
    if (el && openFor(el)) setTimeout(placeAll, 450);
    placeAll();
    if (!tell) return;
    send({ type: 'pick', info: el ? info(el) : null });
  }
  function selectLocked(el) {
    if (selected) selected.removeAttribute('data-cms-sel');
    selected = el;
    locked = true;
    placeAll();
    var i = info(el);
    i.locked = true;
    i.name = nameOf(el);
    send({ type: 'pick', info: i });
  }

  /* Las partes hermanas de la elegida (mismo contenedor), en orden: para las flechas. */
  function siblings(el) {
    var padre = editableUp(el.parentElement && el.parentElement.closest('[data-cms-k]'));
    var raiz = padre || document.body;
    return Array.prototype.filter.call(raiz.querySelectorAll('[data-cms-k]'), function (x) {
      if (!editable(x) || isUi(x)) return false;
      return editableUp(x.parentElement && x.parentElement.closest('[data-cms-k]')) === padre;
    });
  }
  function step(dir) {
    if (!selected || locked) return;
    var sib = siblings(selected);
    var i = sib.indexOf(selected);
    var nx = sib[i + dir];
    if (!nx) return;
    select(nx, true);
    var r = nx.getBoundingClientRect();
    if (r.top < 0 || r.bottom > window.innerHeight) nx.scrollIntoView({ block: 'center' });
  }

  /* la seccion = el bloque de lista mas de afuera (fuera del menu y el pie) */
  function sectionOf(node) {
    var s = null, p = node;
    while (p && p.closest && (p = p.closest('[data-cms-item]'))) {
      if (!p.closest('[data-cms-g]')) s = p;
      p = p.parentElement;
    }
    return s;
  }
  function secName(el) {
    var hd = el.querySelector('h1,h2,h3,h4');
    var t = hd ? (hd.textContent || '').replace(/\s+/g, ' ').trim() : '';
    if (!t) t = (el.textContent || '').replace(/\s+/g, ' ').trim();
    if (!t && el.querySelector('img,video')) t = 'Imagen / video';
    return t.length > 30 ? t.slice(0, 30) + '…' : (t || 'Sección ' + (parseInt(el.getAttribute('data-cms-item'), 10) + 1));
  }
  function setSec(el) { if (el !== secHov) { secHov = el; placeAll(); } }

  function listsOf(node) {
    var lists = [], p = node;
    while (p && p.closest && (p = p.closest('[data-cms-item]'))) {
      lists.push({ list: p.getAttribute('data-cms-list'), pos: parseInt(p.getAttribute('data-cms-item'), 10), k: p.getAttribute('data-cms-k'), text: snippet(p) });
      p = p.parentElement;
    }
    return lists;
  }
  function menuFor(el, x, y) {
    var lists = listsOf(el);
    if (!el && !lists.length) return;
    send({ type: 'ctx', info: el ? info(el) : null, lists: lists, x: x, y: y });
  }

  /* botones de la etiqueta de lo elegido y de la pestaña de la seccion */
  ui.addEventListener('click', function (e) {
    e.preventDefault(); e.stopPropagation();
    var b = e.target.closest('button');
    if (e.target.closest('#cms-sectab') && secHov) {
      send({ type: 'ctx', info: null, lists: [{ list: secHov.getAttribute('data-cms-list'), pos: parseInt(secHov.getAttribute('data-cms-item'), 10), k: secHov.getAttribute('data-cms-k'), text: secName(secHov) }], x: e.clientX, y: e.clientY });
    } else if (b && b.getAttribute('data-a') === 'up' && selected) {
      select(editableUp(selected.parentElement && selected.parentElement.closest('[data-cms-k]')), true);
    } else if (b && b.getAttribute('data-a') === 'menu' && selected) {
      var r = b.getBoundingClientRect();
      menuFor(selected, r.left, r.bottom);
    }
  });
  ui.addEventListener('contextmenu', function (e) { e.preventDefault(); e.stopPropagation(); });
  ui.addEventListener('mousedown', function (e) { e.stopPropagation(); });

  document.addEventListener('click', function (e) {
    if (isUi(e.target)) return;
    if (clean) {
      /* sin marcas la pagina funciona normal, pero los links no sacan al marco */
      var a = e.target.closest ? e.target.closest('a[href]') : null;
      if (a && !/^#/.test(a.getAttribute('href'))) e.preventDefault();
      return;
    }
    if (e.altKey || pasar) return; /* con Alt la pagina funciona normal (pestañas, menus) */
    var el = targetAt(e);
    var raw = rawAt(e);
    /* botones de la pagina que abren o cierran algo (el icono del menu, la X, las flechas
       de un slider): si no son una parte para editar, funcionan con un clic normal */
    var tog = toggleOf(e.target);
    if (tog && !editable(tog) && !(el && tog.contains(el))) return;
    /* si ese boton es una parte habilitada: se elige y ademas hace lo suyo (abrir/cerrar el menu, pasar el slider) */
    if (tog && el === tog && e.detail < 2) {
      setTimeout(function () { pasar = true; try { tog.click(); } finally { pasar = false; } setTimeout(placeAll, 450); }, 0);
    }
    e.preventDefault();
    e.stopPropagation();
    /* en Editar: si el clic cae sobre algo que no esta habilitado, se dice cual es
       (en vez de elegir lo que esta detras, que parece una falla) */
    if (raw && !editable(raw) && (!el || (el !== raw && el.contains(raw)))) {
      selectLocked(raw);
      return;
    }
    /* doble clic sobre lo ya elegido: elige lo que lo contiene (para llegar a bloques grandes) */
    if (el && el === selected && e.detail === 2) {
      var up = editableUp(el.parentElement && el.parentElement.closest('[data-cms-k]'));
      if (up) el = up;
    }
    select(el, true);
  }, true);

  /* clic derecho: elige la parte y le pide al panel el menu de opciones (como Elementor) */
  document.addEventListener('contextmenu', function (e) {
    if (clean || e.altKey || isUi(e.target)) return; /* con Alt sale el menu normal del navegador */
    var el = targetAt(e);
    var lists = listsOf(el || e.target);
    if (!el && !lists.length) return;
    e.preventDefault();
    if (el) select(el, false);
    send({ type: 'ctx', info: el ? info(el) : null, lists: lists, x: e.clientX, y: e.clientY });
  }, true);

  /* el recuadro sigue al mouse (una vez por cuadro, no en cada evento) */
  var pend = null;
  document.addEventListener('mousemove', function (e) {
    if (pend) { pend = e; return; }
    pend = e;
    requestAnimationFrame(function () {
      var ev = pend; pend = null;
      if (clean || isUi(ev.target)) return;
      var h = targetAt(ev), s = sectionOf(ev.target);
      if (h !== hovered || s !== secHov) { hovered = h; secHov = s; placeAll(); }
    });
  }, true);
  document.addEventListener('mouseleave', function () { hovered = null; secHov = null; placeAll(); });
  window.addEventListener('scroll', placeAll, true);
  window.addEventListener('resize', placeAll);
  /* la pagina puede moverse sola (fotos que terminan de cargar, carruseles) */
  setInterval(function () { if (selected || hovered || secHov) placeAll(); }, 300);

  /* atajos: aunque el foco quede dentro de la pagina, funcionan igual que en el panel */
  document.addEventListener('keydown', function (e) {
    var k = (e.key || '').toLowerCase();
    if ((e.ctrlKey || e.metaKey) && (k === 's' || k === 'z' || k === 'y')) {
      e.preventDefault();
      send({ type: 'key', key: k, shift: e.shiftKey });
    } else if (k === 'escape') {
      send({ type: 'key', key: 'escape' });
    } else if (!e.ctrlKey && !e.metaKey && !e.altKey && selected && !clean && !/^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName || '') && !(e.target && e.target.isContentEditable)) {
      /* flechas: parte hermana anterior / siguiente; Supr: borrar o esconder la elegida */
      if (k === 'arrowdown' || k === 'arrowright') { e.preventDefault(); step(1); }
      else if (k === 'arrowup' || k === 'arrowleft') { e.preventDefault(); step(-1); }
      else if (k === 'delete' || k === 'backspace') { e.preventDefault(); send({ type: 'key', key: 'delete' }); }
    }
  }, true);

  /* Formularios y enlaces no deben sacar al marco de la pagina */
  document.addEventListener('submit', function (e) { e.preventDefault(); }, true);

  /* ---------- estilos en vivo (igual que cms_css / cms_css_fx en PHP) ---------- */

  var STYLE = ['color', 'fondo', 'fondo_imagen', 'tamano_letra', 'peso', 'alineacion', 'ancho', 'alto',
               'filtro', 'opacidad', 'redondeo', 'margen', 'relleno', 'visible',
               'ancho_max', 'ajuste', 'enfoque', 'ubicacion', 'desenfoque', 'brillo', 'contraste',
               'saturacion', 'tono', 'gris', 'borde_tipo', 'borde_ancho', 'borde_color', 'sombra',
               'rotar', 'escala'];
  var FX = ['hover_efecto', 'hover_opacidad', 'hover_filtro', 'hover_sombra', 'transicion',
            'animacion', 'animacion_duracion', 'animacion_retraso'];
  var KEYFRAMES = '@keyframes cms-a-fade{from{opacity:0}to{opacity:1}}' +
    '@keyframes cms-a-up{from{opacity:0;transform:translateY(40px)}to{opacity:1;transform:none}}' +
    '@keyframes cms-a-down{from{opacity:0;transform:translateY(-40px)}to{opacity:1;transform:none}}' +
    '@keyframes cms-a-left{from{opacity:0;transform:translateX(-60px)}to{opacity:1;transform:none}}' +
    '@keyframes cms-a-right{from{opacity:0;transform:translateX(60px)}to{opacity:1;transform:none}}' +
    '@keyframes cms-a-zoom{from{opacity:0;transform:scale(.8)}to{opacity:1;transform:none}}';

  function pick(v, allowed) {
    var o = {};
    Object.keys(v || {}).forEach(function (p) { if (allowed.indexOf(p) >= 0) o[p] = v[p]; });
    return o;
  }
  function isSet(x) { return x !== undefined && x !== null && x !== ''; }

  function transform(v) {
    var t = [];
    if (isSet(v.rotar) && parseFloat(v.rotar) !== 0) t.push('rotate(' + parseFloat(v.rotar) + 'deg)');
    if (isSet(v.escala) && parseFloat(v.escala) !== 100) t.push('scale(' + (parseFloat(v.escala) / 100) + ')');
    return t.join(' ');
  }

  function css(v, hiddenDesktop, tipo) {
    var c = [];
    var set = isSet;
    if (v.color) c.push('color:' + v.color);
    if (v.fondo) c.push('background-color:' + v.fondo);
    if (v.fondo_imagen) { c.push("background-image:url('" + String(v.fondo_imagen).replace(/['"()\\<>]/g, '') + "')", 'background-size:cover', 'background-position:center'); }
    if (set(v.tamano_letra)) c.push('font-size:' + parseFloat(v.tamano_letra) + 'px');
    if (v.peso) c.push('font-weight:' + v.peso);
    if (v.alineacion) c.push('text-align:' + v.alineacion);
    if (v.ancho) c.push('width:' + v.ancho);
    if (v.ancho_max) c.push('max-width:' + v.ancho_max);
    else if (v.ancho && literal) c.push('max-width:100%'); /* igual que cms_css (lib.php) */
    if (v.alto) c.push('height:' + v.alto);
    else if (v.ancho && tipo === 'imagen') c.push('height:auto');
    if (v.ajuste) c.push('object-fit:' + v.ajuste);
    else if (v.alto && tipo === 'imagen') c.push('object-fit:cover');
    if (v.enfoque) c.push('object-position:' + v.enfoque);
    if (v.ubicacion) c.push('display:block', 'margin-left:' + (v.ubicacion === 'izquierda' ? '0' : 'auto'), 'margin-right:' + (v.ubicacion === 'derecha' ? '0' : 'auto'));
    var f = [];
    if (v.filtro) f.push(v.filtro);
    if (set(v.desenfoque)) f.push('blur(' + parseFloat(v.desenfoque) + 'px)');
    if (set(v.brillo)) f.push('brightness(' + parseFloat(v.brillo) + '%)');
    if (set(v.contraste)) f.push('contrast(' + parseFloat(v.contraste) + '%)');
    if (set(v.saturacion)) f.push('saturate(' + parseFloat(v.saturacion) + '%)');
    if (set(v.tono)) f.push('hue-rotate(' + parseFloat(v.tono) + 'deg)');
    if (set(v.gris)) f.push('grayscale(' + parseFloat(v.gris) + '%)');
    if (f.length) c.push('filter:' + f.join(' '));
    if (set(v.opacidad)) c.push('opacity:' + (parseFloat(v.opacidad) / 100));
    if (v.borde_tipo) c.push('border-style:' + v.borde_tipo);
    var sides = [['t', 'top'], ['r', 'right'], ['b', 'bottom'], ['l', 'left']];
    if (v.borde_ancho) sides.forEach(function (s) { if (set(v.borde_ancho[s[0]])) c.push('border-' + s[1] + '-width:' + Math.max(0, parseInt(v.borde_ancho[s[0]], 10)) + 'px'); });
    if (v.borde_color) c.push('border-color:' + v.borde_color);
    if (set(v.redondeo)) c.push('border-radius:' + parseFloat(v.redondeo) + 'px');
    if (v.sombra) c.push('box-shadow:' + v.sombra);
    var t = transform(v);
    if (t) c.push('transform:' + t);
    [['margen', 'margin'], ['relleno', 'padding']].forEach(function (p) {
      var b = v[p[0]];
      if (!b) return;
      var u = ['px', '%', 'vw', 'vh', 'rem', 'em'].indexOf(b.u) >= 0 ? b.u : 'px';
      sides.forEach(function (s) {
        var x = parseFloat(b[s[0]]);
        if (set(b[s[0]]) && !isNaN(x)) c.push(p[1] + '-' + s[1] + ':' + (Math.round(x * 100) / 100) + u);
      });
    });
    if (v.visible === false) c.push('display:none');
    else if (v.visible === true && hiddenDesktop) c.push('display:revert');
    return c.length ? c.join(' !important;') + ' !important' : '';
  }

  function cssFx(sel, v) {
    var r = [], h = [];
    if (v.hover_efecto) h.push('transform:' + (transform(v) + ' ' + v.hover_efecto).trim());
    if (isSet(v.hover_opacidad)) h.push('opacity:' + (parseFloat(v.hover_opacidad) / 100));
    if (v.hover_filtro) h.push('filter:' + v.hover_filtro);
    if (v.hover_sombra) h.push('box-shadow:' + v.hover_sombra);
    if (h.length || isSet(v.transicion)) {
      var ms = isSet(v.transicion) ? parseInt(v.transicion, 10) : 300;
      r.push(sel + '{transition:transform ' + ms + 'ms ease,opacity ' + ms + 'ms ease,filter ' + ms + 'ms ease,box-shadow ' + ms + 'ms ease !important}');
    }
    if (h.length) r.push(sel + ':hover{' + h.join(' !important;') + ' !important}');
    if (v.animacion && /^[a-z]+$/.test(v.animacion)) {
      var dur = isSet(v.animacion_duracion) ? parseInt(v.animacion_duracion, 10) : 800;
      var ret = isSet(v.animacion_retraso) ? parseInt(v.animacion_retraso, 10) : 0;
      r.push(sel + '.cms-in{animation:cms-a-' + v.animacion + ' ' + dur + 'ms ease ' + ret + 'ms backwards}');
    }
    return r;
  }

  /** Rehace toda la hoja de estilos con lo que tiene el panel ahora. */
  function restyle(content, schema) {
    var d = [], t = [], m = [];
    Object.keys(content || {}).forEach(function (k) {
      var s = schema[base(k)];
      if (!s) return;
      var dv = pick(content[k], STYLE.concat(FX));
      var mv = pick(content[k]['@m'], STYLE);
      var tv = pick(content[k]['@t'], STYLE);
      var sel = '[data-cms-k="' + k + '"]';
      var a = css(dv, false, s.type), c = css(tv, dv.visible === false, s.type), b = css(mv, dv.visible === false || tv.visible === false, s.type);
      if (a) d.push(sel + '{' + a + '}');
      if (c) t.push(sel + '{' + c + '}');
      if (b) m.push(sel + '{' + b + '}');
      d = d.concat(cssFx(sel, dv));
    });
    var st = document.getElementById('cms-css');
    if (!st) { st = document.createElement('style'); st.id = 'cms-css'; document.head.appendChild(st); }
    var txt = d.join('\n');
    if (device) {
      if (device !== 'd') txt += '\n' + t.join('\n');
      if (device === 'm') txt += '\n' + m.join('\n');
    } else {
      if (t.length) txt += '\n@media (max-width: ' + TABLET_MAX + 'px) {\n' + t.join('\n') + '\n}';
      if (m.length) txt += '\n@media (max-width: ' + MOBILE_MAX + 'px) {\n' + m.join('\n') + '\n}';
    }
    st.textContent = txt + '\n' + KEYFRAMES;
  }

  /** Muestra la animacion de entrada de nuevo (al elegirla o cambiarla en el panel). */
  var lastAnim = {};
  function replayAnim(k, v) {
    var el = byK(k);
    var firma = v && v.animacion ? [v.animacion, v.animacion_duracion, v.animacion_retraso].join('|') : '';
    if (!el || lastAnim[k] === firma) return;
    lastAnim[k] = firma;
    el.classList.remove('cms-in');
    if (!firma) return;
    void el.offsetWidth;
    el.classList.add('cms-in');
  }

  /* ---------- texto, link e imagen en vivo ---------- */

  function apply(k, v) {
    var el = byK(k);
    if (!el) return;
    v = v || {};
    var tag = el.tagName.toLowerCase();
    var img = tag === 'img' ? el : el.querySelector('img');
    var o = originals[k];
    if (!o) {
      o = originals[k] = {
        html: el.innerHTML,
        href: el.getAttribute('href'),
        src: img ? img.getAttribute('src') : null,
        srcset: img ? img.getAttribute('srcset') : null,
        alt: img ? img.getAttribute('alt') : null
      };
    }
    /* volver a como estaba al cargar y aplicar todo de nuevo. El contenido de adentro solo
       se rehace si se le cambio el texto: un cambio de estilo no toca a los hijos (ni la
       parte elegida, ni videos, ni lo que se edito adentro) */
    if (tag !== 'img' && o.texted && !v.texto) { el.innerHTML = o.html; o.texted = false; }
    if (o.href !== null) el.setAttribute('href', o.href);
    img = tag === 'img' ? el : el.querySelector('img');
    if (img && o.src !== null) { img.setAttribute('src', o.src); if (o.srcset) img.setAttribute('srcset', o.srcset); if (o.alt !== null) img.setAttribute('alt', o.alt); }

    if (v.texto && tag !== 'img') {
      o.texted = true;
      el.textContent = '';
      String(v.texto).split('\n').forEach(function (line, i) {
        if (i) el.appendChild(document.createElement('br'));
        el.appendChild(document.createTextNode(line));
      });
    }
    if (v.enlace && tag === 'a') el.setAttribute('href', v.enlace);
    if (v.imagen && img) { img.setAttribute('src', v.imagen); img.removeAttribute('srcset'); }
    if (v.alt && img) img.setAttribute('alt', v.alt);
  }

  /* ---------- ordenes del panel ---------- */

  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || !e.data.cms) return;
    var d = e.data;
    if (d.cmd === 'apply') { apply(d.k, d.vals); restyle(d.content, d.schema); replayAnim(d.k, d.vals); placeAll(); }
    if (d.cmd === 'restyle') { if (d.device) device = d.device; restyle(d.content, d.schema); placeAll(); }
    if (d.cmd === 'clean') {
      clean = !!d.on;
      document.documentElement.classList.toggle('cms-ed', !clean);
      if (selected) { if (clean) selected.removeAttribute('data-cms-sel'); else selected.setAttribute('data-cms-sel', '1'); }
      placeAll();
    }
    if (d.cmd === 'reveal') {
      /* ir hasta una seccion de una lista y resaltarla */
      var it = document.querySelector('[data-cms-list="' + d.list + '"][data-cms-item="' + d.pos + '"]');
      if (it) {
        var rr = it.getBoundingClientRect();
        window.scrollTo({ top: Math.max(0, window.scrollY + rr.top - 40), behavior: 'instant' });
        it.setAttribute('data-cms-flash', '1');
        setTimeout(function () { it.removeAttribute('data-cms-flash'); }, 1600);
      }
    }
    if (d.cmd === 'hover') {
      /* resaltado desde el navegador de estructura */
      Array.prototype.forEach.call(document.querySelectorAll('[data-cms-hov]'), function (x) { x.removeAttribute('data-cms-hov'); });
      var hv = d.k ? byK(d.k) : null;
      if (hv) hv.setAttribute('data-cms-hov', '1');
      hovered = hv;
      placeAll();
    }
    if (d.cmd === 'sechover') {
      /* resaltado desde la lista de secciones del panel */
      var sh = d.list != null ? document.querySelector('[data-cms-list="' + d.list + '"][data-cms-item="' + d.pos + '"]') : null;
      setSec(sh);
    }
    if (d.cmd === 'scrollto') {
      /* ir hasta un modulo (encabezado, menu, pie) y resaltarlo un momento */
      var g = document.querySelector('[data-cms-g="' + d.g + '"]');
      if (g) {
        var r = g.getBoundingClientRect();
        /* sin animacion: algunos sitios interceptan el scroll suave */
        if (r.height > 0) window.scrollTo({ top: Math.max(0, window.scrollY + r.top - (r.height > window.innerHeight ? 0 : (window.innerHeight - r.height) / 2)), behavior: 'instant' });
        g.setAttribute('data-cms-flash', '1');
        setTimeout(function () { g.removeAttribute('data-cms-flash'); }, 1600);
      }
    }
    if (d.cmd === 'select') {
      var el = d.k ? byK(d.k) : null;
      if (el && d.tell && !editable(el)) { openFor(el); selectLocked(el); }
      else select(el, !!d.tell);
      if (el && d.scroll) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    if (d.cmd === 'step') step(d.dir);
    if (d.cmd === 'markall') {
      /* deja las marcas de "habilitado" igual a lo que tiene el panel (deshacer, borrador recuperado) */
      var on = {};
      (d.keys || []).forEach(function (x) { on[x] = 1; });
      Array.prototype.forEach.call(document.querySelectorAll('[data-cms-k]'), function (m) {
        if (on[base(m.getAttribute('data-cms-k'))]) m.setAttribute('data-cms-on', '1'); else m.removeAttribute('data-cms-on');
      });
    }
    if (d.cmd === 'mark') {
      Array.prototype.forEach.call(document.querySelectorAll('[data-cms-k]'), function (m) {
        if (base(m.getAttribute('data-cms-k')) !== d.k) return;
        if (d.on) m.setAttribute('data-cms-on', '1'); else m.removeAttribute('data-cms-on');
      });
    }
  });

  /* Carruseles y sliders: algunos sitios clonan los bloques de una lista para
     animarla. En el editor se sacan esos clones (tienen el mismo numero de
     bloque) para que la lista se vea tal cual es. */
  function sacarClones() {
    var vistos = new Map();
    Array.prototype.forEach.call(document.querySelectorAll('[data-cms-item]'), function (el) {
      var p = el.parentNode;
      if (!vistos.has(p)) vistos.set(p, {});
      var ya = vistos.get(p);
      var n = el.getAttribute('data-cms-item');
      if (ya[n]) el.parentNode.removeChild(el); else ya[n] = 1;
    });
  }
  sacarClones();
  window.addEventListener('load', function () { sacarClones(); setTimeout(sacarClones, 400); });

  send({ type: 'ready' });
})();
