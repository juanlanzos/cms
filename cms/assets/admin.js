/**
 * Panel del CMS (la ventana de afuera).
 *
 * Siempre se esta editando: se hace clic en una parte y se cambian sus valores. Guardar = publicar.
 *  - El admin principal puede cambiar todo.
 *  - El admin de contenidos, solo lo que se le habilito en Configuración.
 */
(function () {
  'use strict';

  var app = document.getElementById('app');
  var CSRF = app.getAttribute('data-csrf');
  var frame = document.getElementById('frame');
  var side = document.getElementById('side');
  var pageSel = document.getElementById('pageSel');

  var S = {
    openSects: {},     /* secciones del panel abiertas o cerradas por el usuario */
    user: null, pages: {}, catalog: {}, types: {}, site: '/',
    page: '',
    schema: {}, content: {}, lists: {},
    sel: null,          /* info del elemento elegido (viene del marco) */
    device: 'd',        /* d = compu, m = celular */
    reselect: null,     /* que volver a elegir cuando recarga la vista previa */
    dirty: false,
    view: 'main',       /* main | users | newpage | settings */
    globals: {},        /* partes comunes del sitio: id -> {label, sig} */
    pageGlobals: [],    /* las que aparecen en esta pagina */
    git: null           /* repo donde se hace el commit automatico, si esta configurado */
  };

  var TYPE_NAMES = { texto: 'Texto', enlace: 'Botón / link', imagen: 'Imagen', bloque: 'Bloque / sección' };
  var TYPE_ICON = { texto: 'T', enlace: '🔗', imagen: '🖼', bloque: '▦' };

  /* Las propiedades se agrupan como en un constructor visual:
     Contenido / Estilo / Avanzado, y adentro en secciones. */
  var TABS = [
    { id: 'contenido', name: 'Contenido', ic: '✎', sects: [{ t: '', p: ['texto', 'enlace', 'imagen', 'alt', 'lista'] }] },
    { id: 'estilo', name: 'Estilo', ic: '◐', sects: [
      { t: 'Tamaño y ubicación', p: ['ancho', 'ancho_max', 'alto', 'alto_min', 'ajuste', 'enfoque', 'ubicacion'] },
      { t: 'Tipografía', p: ['color', 'tamano_letra', 'peso', 'alineacion'] },
      { t: 'Fondo', p: ['fondo', 'fondo_imagen'] },
      { t: 'Filtros', p: ['filtro', 'brillo', 'contraste', 'saturacion', 'gris', 'desenfoque', 'tono', 'opacidad'] },
      { t: 'Borde', p: ['borde_tipo', 'borde_ancho', 'borde_color', 'redondeo'] },
      { t: 'Sombra', p: ['sombra'] },
      { t: 'Al pasar el mouse', p: ['hover_efecto', 'hover_opacidad', 'hover_filtro', 'hover_sombra', 'transicion'] }
    ] },
    { id: 'avanzado', name: 'Avanzado', ic: '⚙', sects: [
      { t: 'Espaciado', p: ['margen', 'relleno'] },
      { t: 'Transformar', p: ['rotar', 'escala'] },
      { t: 'Animación al aparecer', p: ['animacion', 'animacion_duracion', 'animacion_retraso'] },
      { t: 'Visibilidad', p: ['visible'] }
    ] }
  ];

  /* ---------- utilidades ---------- */

  function api(action, data) {
    var body = Object.assign({ action: action, csrf: CSRF, page: S.page }, data || {});
    return fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r.ok) throw new Error(r.error || 'Error');
        S.lastGit = r.git || null;
        /* si GitHub no esta configurado no se molesta en cada guardado: se avisa en Configuracion */
        if (r.git && !r.git.ok && S.git) setTimeout(function () { toast(r.git.msg, true); }, 2700);
        return r.data;
      });
  }

  /** "Publicado ✔" + lo que paso en GitHub y en otras paginas. */
  function done(msg, others) {
    var extra = [];
    if (others) extra.push('también en ' + others + ' página' + (others === 1 ? '' : 's'));
    if (S.lastGit && S.lastGit.ok) extra.push(S.lastGit.msg);
    toast(msg + (extra.length ? ' · ' + extra.join(' · ') : ''));
  }

  /** De qué parte común es una dirección ('' si es de la página). */
  function gid(k) { var m = String(k || '').match(/^g-([a-z0-9]+)\//); return m ? m[1] : ''; }
  function gname(k) { var g = S.globals[gid(k)]; return g ? g.label : ''; }

  /** El admin principal puede editar todo. */
  function esDueno() { return !!S.user && S.user.role === 'super'; }

  /**
   * El dueño eligio una parte que no venia en la lista (ej. un parrafo con un link adentro): se suma sola para poder
   * editarla. Queda guardada recien si se le cambia algo.
   */
  function sumarParte(info) {
    if (!esDueno() || !info || !info.k || S.schema[base(info.k)]) return;
    var t = S.types[info.type] ? info.type : 'bloque';
    S.schema[base(info.k)] = { label: (info.text || '').slice(0, 40), type: t, tag: info.tag, props: S.types[t].defaults.slice(), nueva: 1 };
  }
  function partesNuevas() {
    var o = {};
    Object.keys(S.schema).forEach(function (k) { if (S.schema[k].nueva) o[k] = S.schema[k]; });
    return o;
  }

  /** Ordena direcciones "1.2.10" por número; las partes comunes van primero. */
  function keyCmp(a, b) {
    var ga = gid(a), gb = gid(b);
    if (ga !== gb) return ga === '' ? 1 : (gb === '' ? -1 : (ga < gb ? -1 : 1));
    var x = base(a).replace(/^g-[a-z0-9]+\//, '').split('.').map(Number);
    var y = base(b).replace(/^g-[a-z0-9]+\//, '').split('.').map(Number);
    for (var i = 0; i < Math.max(x.length, y.length); i++) { if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) - (y[i] || 0); }
    return 0;
  }

  /** Sube una foto (queda en la biblioteca, assets/medios.js) y devuelve su dirección. */
  function upload(file) { return window.CMSMedios.subir(file).then(function (m) { return m.url; }); }

  function toast(msg, bad) {
    var t = document.getElementById('toast');
    t.textContent = msg;
    t.className = 'toast show' + (bad ? ' bad' : '');
    clearTimeout(toast._t);
    toast._t = setTimeout(function () { t.className = 'toast'; }, 2600);
  }

  /* Los signos que encabezan un texto o un boton se dibujan como iconos de trazo, todos del mismo estilo.
     Los emojis de color que quedan en medio de una frase se sacan. */
  var GLIFOS = {
    '✎': 'M4 20h4L19 9l-4-4L4 16v4zM14 6l4 4', '◐': 'M12 3s6 6.4 6 11a6 6 0 0 1-12 0c0-4.6 6-11 6-11z', '⚙': 'M4 7h9M17 7h3M4 17h3M11 17h9M15 4.5v5M9 14.5v5',
    '🧩': 'M4 5h16v4H4zM4 13h7v6H4zM15 13h5v6h-5z', '🧱': 'M4 4h16v6H4zM4 14h16v6H4z', '☰': 'M5 5h6M9 12h6M9 19h6M6.5 5v14H9M6.5 12H9', '▦': 'M5 5h14v14H5zM5 10h14',
    'T': 'M5 7V5h14v2M12 5v14M9 19h6', '¶': 'M5 7h14M5 12h14M5 17h9', '🔗': 'M10 14a4 4 0 0 0 5.7 0l3-3A4 4 0 0 0 13 5.3l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3A4 4 0 0 0 11 18.7l1-1',
    '🖼': 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15.5 9.5h.01', '▤': 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z', '◧': 'M4 5h7v14H4zM14 7h6M14 12h6M14 17h4',
    '🎞': 'M7 5h10v14H7zM3 8v8M21 8v8', '⭐': 'M3 9h5v6H3zM10 9h4v6h-4zM16 9h5v6h-5z', '✦': 'M12 4v16M4 12h16', '▶': 'M8 5l11 7-11 7z', '⏸': 'M8 5v14M16 5v14', '✉': 'M4 6h16v12H4zM4 7l8 6 8-6',
    '🔎': 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM16 16l4.5 4.5', '🔍': 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM16 16l4.5 4.5', '🌐': 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3c5 5 5 13 0 18M12 3c-5 5-5 13 0 18',
    '📄': 'M7 3h7l5 5v13H7zM14 3v5h5', '📱': 'M8 3h8v18H8zM11 18h2', '▭': 'M5 4h14v16H5zM11 17h2', '🔒': 'M6 11h12v9H6zM9 11V8a3 3 0 0 1 6 0v3', '⚠': 'M12 4l9 16H3zM12 10v4M12 17h.01',
    '👁': 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z', '⧉': 'M9 9h11v11H9zM5 15H4V4h11v1', '🗑': 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5',
    '↑': 'M12 19V5M6 11l6-6 6 6', '↓': 'M12 5v14M6 13l6 6 6-6', '←': 'M19 12H5M11 6l-6 6 6 6', '→': 'M5 12h14M13 6l6 6-6 6', '↺': 'M4 5v5h5M4.6 10A8 8 0 1 1 4 14', '✓': 'M5 13l4 4L19 7', '✕': 'M6 6l12 12M18 6L6 18',
    '＋': 'M12 5v14M5 12h14', '▸': 'M9 6l6 6-6 6', '▾': 'M6 9l6 6 6-6', '⠿': 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01', '▔': 'M4 5h16v14H4zM4 10h16', '▁': 'M4 5h16v14H4zM4 14h16'
  };
  function conIconos(el, txt) {
    var t = String(txt), g = Object.keys(GLIFOS).filter(function (x) { return t.indexOf(x) === 0 && (x !== 'T' || t === 'T'); })[0];
    if (g) {
      el.appendChild(icono('trazo:' + GLIFOS[g]));
      t = t.slice(g.length).replace(/^\ufe0f/, '').replace(/^\s+/, '');
    }
    t = t.replace(/[\u{1F300}-\u{1FAFF}]\ufe0f? ?/gu, '');
    if (t) el.appendChild(document.createTextNode(t));
  }

  function h(tag, attrs, kids) {
    var dibuja = tag !== 'option' && tag !== 'textarea' && tag !== 'title';
    var el = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (a) {
      if (a === 'on') Object.keys(attrs.on).forEach(function (ev) { el.addEventListener(ev, attrs.on[ev]); });
      else if (a === 'text') { if (dibuja && attrs.text) conIconos(el, attrs.text); else el.textContent = attrs.text; }
      else if (a === 'html') el.innerHTML = attrs.html;
      else if (attrs[a] !== false && attrs[a] !== null && attrs[a] !== undefined) el.setAttribute(a, attrs[a] === true ? '' : attrs[a]);
    });
    (kids || []).forEach(function (k) { if (k) if (typeof k !== 'string') el.appendChild(k); else if (dibuja) conIconos(el, k); else el.appendChild(document.createTextNode(k)); });
    if (tag === 'button' || tag === 'a') nameIt(el);
    return el;
  }

  /**
   * Nombre para lectores de pantalla: el title no lo anuncian todos ni aparece con
   * el teclado. Un boton de solo icono (↑, ⧉, 🗑) toma el title como nombre; uno con
   * texto suma el title como descripcion.
   */
  function nameIt(el) {
    var t = el.getAttribute('title');
    if (!t || el.hasAttribute('aria-label')) return;
    var txt = (el.textContent || '').trim();
    if (!/[a-záéíóúñü0-9]/i.test(txt)) el.setAttribute('aria-label', t);
    else if (txt.toLowerCase() !== t.toLowerCase()) el.setAttribute('aria-description', t);
  }

  /* barra de arriba y panel: roles, nombres y estado de los botones de modo */
  (function () {
    var top = document.querySelector('header.top');
    if (top) {
      top.setAttribute('role', 'toolbar');
      top.setAttribute('aria-label', 'Barra del editor');
      Array.prototype.forEach.call(top.querySelectorAll('button[title], a[title]'), nameIt);
      Array.prototype.forEach.call(top.querySelectorAll('.seg'), function (g) {
        g.setAttribute('role', 'group');
        g.setAttribute('aria-label', g.getAttribute('title') || '');
        Array.prototype.forEach.call(g.children, function (b) { b.setAttribute('aria-pressed', String(b.classList.contains('on'))); });
        g.addEventListener('click', function () {
          setTimeout(function () { Array.prototype.forEach.call(g.children, function (b) { b.setAttribute('aria-pressed', String(b.classList.contains('on'))); }); }, 0);
        });
      });
    }
    side.setAttribute('role', 'region');
    side.setAttribute('aria-label', 'Panel de edición');
    var st = document.querySelector('.stage');
    if (st) { st.setAttribute('role', 'region'); st.setAttribute('aria-label', 'Vista previa de la página'); }
    var tt = document.getElementById('toast');
    if (tt) { tt.setAttribute('role', 'status'); tt.setAttribute('aria-live', 'polite'); }
  })();

  /* estilos que pueden ser distintos en celular */
  var STYLE = ['color', 'fondo', 'fondo_imagen', 'tamano_letra', 'peso', 'alineacion', 'ancho', 'alto',
               'filtro', 'opacidad', 'redondeo', 'margen', 'relleno', 'visible',
               'ancho_max', 'alto_min', 'ajuste', 'enfoque', 'ubicacion', 'desenfoque', 'brillo', 'contraste',
               'saturacion', 'tono', 'gris', 'borde_tipo', 'borde_ancho', 'borde_color', 'sombra',
               'rotar', 'escala'];
  /* efectos del mouse y animaciones: iguales en compu y celular */
  var FX = ['hover_efecto', 'hover_opacidad', 'hover_filtro', 'hover_sombra', 'transicion',
            'animacion', 'animacion_duracion', 'animacion_retraso'];

  /** Lo que se muestra para editar: todo lo de su tipo (la lista de bloques, solo si se marco). */
  function editProps(s) {
    var out = s.props.indexOf('lista') >= 0 ? ['lista'] : [];
    ((S.types[s.type] || {}).props || []).forEach(function (p) { if (p !== 'lista' && out.indexOf(p) < 0) out.push(p); });
    return out;
  }

  /** "2.0.1@k3f" -> "2.0.1": la configuracion es la misma para un bloque y sus copias. */
  function base(k) { return String(k || '').replace(/@.*$/, ''); }

  /**
   * Recarga la vista previa mandando los cambios todavia sin guardar,
   * asi se ven tal cual van a quedar (por ejemplo, un bloque duplicado).
   */
  function refresh(reselect) {
    S.reselect = reselect || null;
    var f = h('form', { method: 'post', action: 'preview.php', target: 'frame', style: 'display:none' }, [
      h('input', { type: 'hidden', name: 'csrf', value: CSRF }),
      h('input', { type: 'hidden', name: 'page', value: S.page }),
      esDueno() ? h('input', { type: 'hidden', name: 'schema', value: JSON.stringify(partesNuevas()) }) : null,
      h('input', { type: 'hidden', name: 'content', value: JSON.stringify(S.content) })
    ]);
    document.body.appendChild(f);
    if (D.on) { D.recargando(); D.marcos().forEach(function (m) { f.target = m.name; f.submit(); }); }
    else f.submit();
    f.remove();
  }

  var D = window.CMSDiseno;
  function tell(msg) { if (D.on) { D.decir(msg); return; } if (frame.contentWindow) frame.contentWindow.postMessage(Object.assign({ cms: 1 }, msg), location.origin); }

  function setDirty(v) {
    S.dirty = v;
    if (v) { snapshot(); writeDraft(); }
    topButtons();
  }

  /* ---------- deshacer / rehacer ----------
     Se guarda una foto de lo que hay en el panel despues de cada cambio
     (lo que se escribe seguido cuenta como un solo cambio). */

  function foto() { return JSON.stringify({ schema: S.schema, content: S.content }); }

  function resetHistory() {
    S.hist = [foto()];
    S.hi = 0;
    S.histAt = 0;
    topButtons();
  }

  function snapshot() {
    if (!S.hist) resetHistory();
    var f = foto();
    if (f === S.hist[S.hi]) return;
    S.hist = S.hist.slice(0, S.hi + 1);
    var ahora = Date.now();
    if (S.hi > 0 && ahora - S.histAt < 700) S.hist[S.hi] = f; /* escribiendo: se junta */
    else { S.hist.push(f); S.hi++; }
    if (S.hist.length > 60) { S.hist.shift(); S.hi--; }
    S.histAt = ahora;
  }

  function goHistory(paso) {
    if (!S.hist) return;
    var i = S.hi + paso;
    if (i < 0 || i >= S.hist.length) return;
    S.hi = i;
    var f = JSON.parse(S.hist[i]);
    S.schema = f.schema; S.content = f.content;
    S.dirty = i > 0;
    S.histAt = 0;
    writeDraft();
    var k = S.sel ? S.sel.k : null;
    S.sel = null;
    refresh(k);
    render();
    topButtons();
    toast(paso < 0 ? '↶ Deshecho' : '↷ Rehecho');
  }

  /** Publicar, deshacer y rehacer viven arriba a la derecha (como en Elementor). */
  /** Hay cambios que se perderían al salir: ni publicados ni guardados sin publicar. */
  function sinGuardar() { return S.dirty && JSON.stringify(S.content) !== S.enBorrador; }

  function topButtons() {
    var bor = document.getElementById('btnBorrador');
    if (bor) {
      bor.hidden = !S.literal || !S.editor;
      bor.disabled = !sinGuardar() || !!S.saving;
    }
    var pub = document.getElementById('btnPublish');
    if (pub) {
      pub.disabled = !S.dirty || !S.saveFn || !!S.saving;
      pub.textContent = S.saveLabel || 'Publicar';
    }
    var u = document.getElementById('btnUndo'), r = document.getElementById('btnRedo');
    if (u) u.disabled = !S.hist || S.hi <= 0;
    if (r) r.disabled = !S.hist || S.hi >= S.hist.length - 1;
  }

  (function () {
    var pub = document.getElementById('btnPublish');
    var bor = document.getElementById('btnBorrador');
    if (bor) bor.addEventListener('click', guardarBorrador);
    if (pub) pub.addEventListener('click', function () { if (S.saveFn && S.dirty) S.saveFn(); });
    var u = document.getElementById('btnUndo'), r = document.getElementById('btnRedo');
    if (u) u.addEventListener('click', function () { goHistory(-1); });
    if (r) r.addEventListener('click', function () { goHistory(1); });
    document.addEventListener('keydown', function (e) {
      if (!(e.ctrlKey || e.metaKey)) return;
      var t = e.target.tagName;
      var escribiendo = t === 'INPUT' || t === 'TEXTAREA' || t === 'SELECT';
      var key = e.key.toLowerCase();
      if (key === 's') { e.preventDefault(); if (S.saveFn && S.dirty) S.saveFn(); }
      else if (key === 'z' && !escribiendo) { e.preventDefault(); goHistory(e.shiftKey ? 1 : -1); }
      else if (key === 'y' && !escribiendo) { e.preventDefault(); goHistory(1); }
    });
  })();

  window.addEventListener('beforeunload', function (e) { if (sinGuardar()) { e.preventDefault(); e.returnValue = ''; } });

  /* ---------- arranque ---------- */

  function boot() {
    api('state').then(function (d) {
      S.user = d.user; S.name = d.name; S.catalog = d.catalog; S.types = d.types; S.site = d.site; S.version = d.version;
      S.globals = Array.isArray(d.globals) ? {} : (d.globals || {}); S.git = d.git; S.modulos = d.modulos || []; S.propios = d.propios || []; S.secciones = d.secciones || null;
      S.editor = d.editor !== false;
      S.literal = d.literal || '';   /* editor nuevo: cada cambio se escribe en el archivo de la página */
      if (!S.editor) document.getElementById('app').classList.add('sin-editor');
      fillPages(d.pages);
      /* el panel arranca en el Inicio, o en la sección del link (#robots, #editor…) */
      if (!vistaDelHash()) { S.view = 'inicio'; render(); }
      if (d.faltan) buscarFaltantes(d.faltan);
    }).catch(function (e) { toast(e.message, true); });
  }

  /** Páginas anotadas en config.php que el panel todavía no conoce: se buscan solas, y ahí aparece el Editor visual. */
  function buscarFaltantes(n) {
    toast('Preparando el editor: buscando ' + (n === 1 ? 'una página' : n + ' páginas') + '…');
    api('scan').then(function (d) {
      if (!d.report.nuevas.length) return;
      S.globals = Array.isArray(d.globals) ? {} : (d.globals || {});
      S.secciones = d.secciones || S.secciones;
      if (Object.keys(S.pages).length) { S.pages = d.pages; pintarMenu(); } /* ya estaba editando: no se le cambia la página */
      else {
        var v = S.view;
        fillPages(d.pages);
        S.view = v;
        render();
      }
      toast('Listo: ya podés editar ' + Object.keys(d.pages).length + ' páginas en Editor visual ✔');
    }).catch(function (e) { toast(e.message, true); });
  }

  /** Nombre corto y claro de una pagina: "Inicio", "/about-us/ · Discover the…". */
  function pageName(k) {
    var p = S.pages[k] || {};
    var u = (p.url || k).replace(S.site, '/');
    var t = String(p.title || '').split(/\s[|\-–]\s/)[0];
    if (t.length > 45) t = t.slice(0, 45) + '…';
    var n = /^index\.(html?|php)$/i.test(k) ? '🏠 Inicio' : (/^404/.test(k) ? '⚠ Página de error (404)' : u + (t ? '  ·  ' + t : ''));
    return (p.locked ? '🔒 ' : '') + n + (p.draft ? '  — BORRADOR' : '');
  }

  function fillPages(pages) {
    S.pages = pages || {};
    pageSel.innerHTML = '';
    var keys = Object.keys(S.pages);
    if (!keys.length) {
      pageSel.appendChild(h('option', { text: 'No hay páginas todavía' }));
      side.innerHTML = '';
      side.appendChild(h('div', { class: 'empty' }, [h('p', { html: 'Todavía no hay páginas. Andá a <b>⚙ Configuración → Buscar páginas nuevas</b>.' })]));
      return;
    }
    /* la home primero, despues por direccion, y la de error al final */
    function orden(k) { return /^index\.(html?|php)$/i.test(k) ? '0' : (/^404/.test(k) ? '9' : '1' + (S.pages[k].url || k)); }
    keys.sort(function (a, b) { return orden(a) < orden(b) ? -1 : 1; });
    keys.forEach(function (k) {
      pageSel.appendChild(h('option', { value: k, text: pageName(k) }));
    });
    if (!S.pages[S.page]) S.page = keys[0];
    pageSel.value = S.page;
    loadPage();
  }

  pageSel.addEventListener('change', function () {
    if (sinGuardar() && !confirm('Hay cambios sin guardar. ¿Salir igual?')) { pageSel.value = S.page; return; }
    S.page = pageSel.value;
    S.focus = null;
    loadPage();
  });

  function loadPage(reselect) {
    if (D.pedido) { D.pedido = false; setTimeout(function () { if (S.editor) D.cambiar(true); }, 0); }
    setDirty(false);
    S.sel = null;
    S.view = 'main';
    S.draft = null;
    document.getElementById('btnView').href = (S.pages[S.page] && S.pages[S.page].url) || (S.site + S.page);
    api('page').then(function (d) {
      S.schema = d.schema || {};
      S.content = d.content || {};
      S.lists = d.lists || {};
      S.pageGlobals = d.globals || [];
      S.hidden = d.hidden || [];
      S.sectionsKey = d.sections || '';
      S.marca = d.marca || '';
      S.borrador = d.borrador || null;
      S.enBorrador = null;
      S.usaBorrador = false;
      if (Array.isArray(S.schema)) S.schema = {};
      if (Array.isArray(S.content)) S.content = {};
      if (Array.isArray(S.lists)) S.lists = {};
      markSaved();
      resetHistory();
      S.draft = readDraft();
      refresh(typeof reselect === 'string' ? reselect : null);
      render();
    }).catch(function (e) { toast(e.message, true); });
  }

  /* ---------- borrador local ----------
     Cada cambio se guarda tambien en este navegador. Si se cierra la pestaña o se
     corta la luz sin publicar, al volver a abrir la pagina se ofrece recuperarlo. */

  function draftKey() { return 'cmsDraft:editor:' + S.page; }
  function hash(s) { var x = 5381; for (var i = 0; i < s.length; i++) x = ((x << 5) + x + s.charCodeAt(i)) | 0; return String(x); }
  function writeDraft() {
    if (!S.page) return;
    try {
      if (!S.dirty) { localStorage.removeItem(draftKey()); return; }
      localStorage.setItem(draftKey(), JSON.stringify({ t: Date.now(), base: hash(S.savedContent), marca: S.marca, schema: S.schema, content: S.content }));
    } catch (e) { /* sin almacenamiento o lleno: no se guarda */ }
  }
  function clearDraft() { try { localStorage.removeItem(draftKey()); } catch (e) { /* sin almacenamiento */ } }
  function readDraft() {
    try {
      var d = JSON.parse(localStorage.getItem(draftKey()) || 'null');
      if (!d || !d.content) return null;
      if (JSON.stringify(d.content) === S.savedContent) { clearDraft(); return null; }
      d.otro = d.base !== hash(S.savedContent); /* alguien publico despues */
      return d;
    } catch (e) { return null; }
  }
  function hace(t) {
    var m = Math.round((Date.now() - t) / 60000);
    if (m < 1) return 'hace un momento';
    if (m < 60) return 'hace ' + m + ' min';
    var hs = Math.round(m / 60);
    if (hs < 48) return 'hace ' + hs + ' h';
    return 'hace ' + Math.round(hs / 24) + ' días';
  }
  function draftCard() {
    var d = S.draft;
    if (!d) return null;
    return h('div', { class: 'card draft', role: 'alert' }, [
      h('p', { html: '💾 Hay cambios <b>sin publicar</b> de esta página guardados en este navegador (' + hace(d.t) + ').' }),
      d.otro ? h('p', { class: 'muted small', text: '⚠ La página se publicó de nuevo después de eso: si lo recuperás, reemplaza lo publicado al volver a publicar.' }) : null,
      h('div', { class: 'row2' }, [
        h('button', { class: 'btn primary small', on: { click: function () {
          S.schema = Object.assign({}, d.schema, S.schema); S.content = d.content; S.draft = null;
          if (S.literal && d.marca) S.marca = d.marca;
          S.sel = null;
          setDirty(true);
          refresh();
          render();
          toast('Recuperado ✔ Revisalo y tocá Publicar');
        } } }, ['Recuperar lo último']),
        h('button', { class: 'btn small', on: { click: function () { S.draft = null; clearDraft(); render(); } } }, ['Descartar'])
      ])
    ]);
  }

  /* ---------- guardar sin publicar (editor nuevo) ----------
     Queda en el servidor, con un link para mostrarlo. La página publicada no cambia. */

  function copiarLink(b) {
    var u = new URL(b.link, location.href).href;
    var bien = function () { toast('Link copiado ✔ Quien lo tenga ve la página con los cambios'); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(u).then(bien, function () { prompt('Copiá el link:', u); });
    else prompt('Copiá el link:', u);
  }
  function guardarBorrador() {
    if (S.saving || !S.dirty) return;
    if (S.borrador && !S.usaBorrador && !confirm('Esta página ya tiene cambios guardados sin publicar (' + (S.borrador.quien || '') + ', ' + hace(Date.parse(S.borrador.fecha)) + '). ¿Los reemplazo por estos?')) return;
    var con = JSON.stringify(S.content);
    S.saving = true;
    topButtons();
    api('borrador_guardar', { content: JSON.parse(con), schema: partesNuevas(), marca: S.marca }).then(function (d) {
      S.borrador = d;
      S.usaBorrador = true;
      S.enBorrador = con;
      if (JSON.stringify(S.content) === con) clearDraft();
      S.draft = null;
      render();
      toast('Guardado sin publicar ✔ La página del sitio no cambió. El link para mostrarlo está en el panel.');
    }).catch(function (e) { toast(e.message, true); }).then(function () { S.saving = false; topButtons(); });
  }
  function borradorCard() {
    var b = S.borrador;
    if (!b || !S.literal) return null;
    return h('div', { class: 'card draft borr' }, [
      h('p', { html: '📝 <b>Cambios guardados sin publicar</b>' }),
      h('p', { class: 'muted small', text: (b.quien ? b.quien + ', ' : '') + hace(Date.parse(b.fecha)) + '. ' + (b.vencido ? 'El link venció: guardalo otra vez para renovarlo.' : 'El link para mostrarlos sirve hasta el ' + new Date(b.vence).toLocaleDateString('es-AR') + '.') }),
      h('div', { class: 'row2' }, [
        S.usaBorrador ? null : h('button', { class: 'btn primary small', on: { click: function () {
          if (sinGuardar() && !confirm('Lo que cambiaste recién se pierde. ¿Seguir con lo guardado?')) return;
          api('borrador_abrir').then(function (d) {
            S.content = Array.isArray(d.content) ? {} : d.content;
            Object.keys(d.schema || {}).forEach(function (k) { if (!S.schema[k]) { S.schema[k] = d.schema[k]; S.schema[k].nueva = 1; } });
            S.marca = d.marca;
            S.usaBorrador = true;
            S.enBorrador = JSON.stringify(S.content);
            S.draft = null;
            S.sel = null;
            setDirty(true);
            clearDraft();
            refresh();
            render();
            toast('Listo: seguí desde acá. Cuando esté, tocá Publicar');
          }).catch(function (e) { toast(e.message, true); });
        } } }, ['Seguir con esto']),
        b.vencido ? null : h('button', { class: 'btn small', on: { click: function () { copiarLink(b); } } }, ['Copiar link']),
        b.vencido ? null : h('a', { class: 'btn small', href: b.link, target: '_blank', rel: 'noopener' }, ['Ver']),
        h('button', { class: 'btn small', on: { click: function () {
          if (!confirm('¿Borrar lo guardado sin publicar? El link deja de andar. La página del sitio no cambia.')) return;
          api('borrador_borrar').then(function () { S.borrador = null; S.enBorrador = null; S.usaBorrador = false; writeDraft(); render(); topButtons(); toast('Borrado'); })
            .catch(function (e) { toast(e.message, true); });
        } } }, ['Borrar'])
      ])
    ]);
  }

  /* ---------- botones de arriba (solo admin principal) ---------- */

  /** Busca paginas nuevas o cambiadas en el servidor (se llama desde Configuracion). */
  function doScan(btnScan) {
    btnScan.disabled = true;
    btnScan.textContent = 'Buscando…';
    api('scan').then(function (d) {
      var r = d.report;
      toast('Listo: ' + r.nuevas.length + ' nuevas, ' + r.actualizadas.length + ' actualizadas, ' + r.sin_cambios.length + ' sin cambios');
      S.globals = Array.isArray(d.globals) ? {} : (d.globals || {});
      S.secciones = d.secciones || S.secciones;
      fillPages(d.pages);
      if ((r.errores || []).length) toast('No contestaron: ' + r.errores.join(', ') + (r.motivo ? ' (' + r.motivo + ')' : ''), true);
    }).catch(function (e) { toast(e.message, true); })
      .then(function () { btnScan.disabled = false; btnScan.textContent = '🔎 Buscar páginas nuevas o cambiadas'; });
  }

  var devSeg = document.getElementById('devSeg');
  devSeg.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b || b.getAttribute('data-dev') === S.device) return;
    elegirDev(b.getAttribute('data-dev'));
    if (D.on) { D.mostrar(S.device); if (S.sel) tell({ cmd: 'select', k: S.sel.k, tell: true }); else render(); return; }
    tell({ cmd: 'restyle', content: S.content, schema: S.schema, device: S.device });
    /* con otro ancho cambian las medidas: se vuelve a leer lo elegido */
    if (S.sel) setTimeout(function () { tell({ cmd: 'select', k: S.sel.k, tell: true }); }, 350);
    else render();
  });

  /** Marca compu, tablet o celular. En modo diseño, además, esa pantalla pasa a ser la que manda. */
  function elegirDev(dev) {
    S.device = dev;
    Array.prototype.forEach.call(devSeg.children, function (x) {
      var on = x.getAttribute('data-dev') === dev;
      x.classList.toggle('on', on); x.setAttribute('aria-pressed', String(on));
    });
    var st = document.querySelector('.stage');
    st.classList.toggle('mobile', !D.on && dev === 'm');
    st.classList.toggle('tablet', !D.on && dev === 't');
    if (D.on) { frame = D.marco(dev); D.pintar(); }
  }
  D.preparar({ S: S, h: h, toast: toast, render: function () { render(); }, refresh: refresh, setDirty: setDirty, elegirDev: elegirDev, itemOp: itemOp, base: base,
    sumarParte: sumarParte, esDueno: esDueno, editProps: editProps, STYLE: STYLE, frame: frame, usar: function (f) { frame = f; }, csrf: CSRF });
  document.getElementById('btnDiseno').addEventListener('click', function () { D.cambiar(!D.on); });

  /* ver la pagina limpia, sin recuadros de edicion */
  var btnClean = document.getElementById('btnClean');
  function setClean(on) {
    S.clean = on;
    btnClean.classList.toggle('on', on);
    btnClean.textContent = ''; conIconos(btnClean, on ? '✎' : '👁');
    btnClean.title = on ? 'Volver a editar' : 'Vista limpia: la página como la ve un visitante, sin marcas de edición';
    document.querySelector('.work').classList.toggle('clean', on);
    tell({ cmd: 'clean', on: on });
  }
  btnClean.addEventListener('click', function () { setClean(!S.clean); });

  /* actualizar el codigo del CMS desde GitHub */
  function corto(v) { return v && v.sha ? v.sha.slice(0, 7) : 'desconocida'; }
  function doUpdate(btnUpdate) {
    btnUpdate.disabled = true;
    toast('Buscando actualizaciones…');
    api('update_check').then(function (r) {
      if (!r.available) { toast('Ya tenés la última versión ✔ (' + corto(r.current) + ')'); return; }
      var msg = 'Hay una versión nueva del CMS:\n\n' + (r.latest.message || corto(r.latest)) +
        '\n\nTenés: ' + corto(r.current) + '  →  Nueva: ' + corto(r.latest) +
        '\n\nNo se tocan los contenidos, usuarios ni fotos, y queda copia del código viejo.\n¿Actualizar ahora?';
      if (!confirm(msg)) return;
      if (sinGuardar() && !confirm('Hay cambios sin guardar que se van a perder. ¿Seguir igual?')) return;
      toast('Actualizando…');
      return api('update_apply', { sha: r.latest.sha }).then(function (u) {
        toast('Actualizado ✔ (' + u.changed.length + ' archivos). Recargando…');
        S.dirty = false;
        setTimeout(function () { location.reload(); }, 1500);
      });
    }).catch(function (e) { toast(e.message, true); })
      .then(function () { btnUpdate.disabled = false; });
  }
  var btnHome = document.getElementById('btnHome');
  if (btnHome) btnHome.addEventListener('click', function () { S.view = S.view === 'inicio' && S.editor ? 'main' : 'inicio'; render(); });
  var btnPages = document.getElementById('btnPages');
  if (btnPages) btnPages.addEventListener('click', function () { S.view = (S.view === 'pages' || S.view === 'newpage') ? 'main' : 'pages'; render(); });
  var btnSettings = document.getElementById('btnSettings');
  if (btnSettings) btnSettings.addEventListener('click', function () { S.view = S.view === 'settings' ? 'main' : 'settings'; render(); });
  var btnNav = document.getElementById('btnNav');
  if (btnNav) btnNav.addEventListener('click', function () { S.view = S.view === 'nav' ? 'main' : 'nav'; render(); });
  var btnAdd = document.getElementById('btnAdd');
  if (btnAdd) btnAdd.addEventListener('click', function () { S.view = S.view === 'library' ? 'main' : 'library'; render(); });
  var btnSections = document.getElementById('btnSections');
  if (btnSections) btnSections.addEventListener('click', function () { S.view = S.view === 'sections' ? 'main' : 'sections'; render(); });
  var btnModules = document.getElementById('btnModules');
  if (btnModules) btnModules.addEventListener('click', function () { S.view = S.view === 'modules' ? 'main' : 'modules'; render(); });

  var btnMeta = document.getElementById('btnMeta');
  if (btnMeta) btnMeta.addEventListener('click', function () { abrirMeta(S.page); });

  /* los botones de arriba se marcan segun la vista abierta */
  function markTop() {
    [['btnHome', ['inicio']], ['btnPages', ['pages', 'newpage']], ['btnModules', ['modules']], ['btnNav', ['nav']], ['btnSections', ['sections']], ['btnAdd', ['library']], ['btnSettings', ['settings', 'users']]].forEach(function (x) {
      var b = document.getElementById(x[0]);
      if (b) b.classList.toggle('on', x[1].indexOf(S.view) >= 0);
    });
    topButtons();
  }

  /* ---------- mensajes del marco ---------- */

  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || !e.data.cms) return;
    if (D.on && D.mensaje(e)) return;
    if (e.data.type === 'ready' && S.clean) tell({ cmd: 'clean', on: true });
    if (e.data.type === 'ready') readPalette();
    /* las marcas de "habilitado" siguen lo que tiene el panel, aunque no este guardado */
    if (e.data.type === 'ready') tell({ cmd: 'markall', keys: Object.keys(S.schema) });
    /* los estilos de la vista previa siguen al boton compu / tablet / celular */
    if (e.data.type === 'ready') tell({ cmd: 'restyle', content: S.content, schema: S.schema, device: S.device });
    if (e.data.type === 'ready' && S.scrollItem) { tell(Object.assign({ cmd: 'reveal' }, S.scrollItem)); S.scrollItem = null; }
    /* estas vistas leen la pagina: se redibujan cuando termina de cargar */
    if (e.data.type === 'ready' && (S.view === 'sections' || S.view === 'nav')) render();
    if (e.data.type === 'ready' && S.scrollTo) { tell({ cmd: 'scrollto', g: S.scrollTo }); S.scrollTo = null; }
    if (e.data.type === 'ready' && S.reselect) {
      tell({ cmd: 'select', k: S.reselect, tell: true, scroll: true });
      S.reselect = null;
    }
    if (e.data.type === 'key') {
      /* atajos apretados con el foco dentro de la pagina */
      var kk = e.data.key;
      if (kk === 'escape') escape();
      else if (kk === 'delete') borrarElegida();
      else if (kk === 's') { if (S.saveFn && S.dirty) S.saveFn(); }
      else if (kk === 'z') goHistory(e.data.shift ? 1 : -1);
      else if (kk === 'y') goHistory(1);
    }
    if (e.data.type === 'pick') {
      closeCtx();
      sumarParte(e.data.info);
      S.sel = e.data.info;
      S.view = 'main';
      render();
    }
    if (e.data.type === 'ctx') {
      var fr = frame.getBoundingClientRect();
      var esc = fr.width / (frame.clientWidth || fr.width) || 1; /* la vista tablet/celular puede estar achicada */
      sumarParte(e.data.info);
      if (e.data.info) { S.sel = e.data.info; S.view = 'main'; render(); }
      openCtx({ info: e.data.info, lists: e.data.lists || [] }, fr.left + e.data.x * esc, fr.top + e.data.y * esc);
    }
  });

  /* ---------- menu de clic derecho (como Elementor) ---------- */

  var ctxEl = null;
  function closeCtx() { if (ctxEl) { ctxEl.remove(); ctxEl = null; } }
  document.addEventListener('mousedown', function (e) { if (ctxEl && !ctxEl.contains(e.target)) closeCtx(); }, true);
  /* Esc: cierra el menu; si no hay menu, deja de elegir la parte */
  function escape() {
    if (ctxEl) { closeCtx(); return; }
    if (S.sel) { tell({ cmd: 'select', k: null }); S.sel = null; render(); }
  }
  /* Supr: un bloque de una lista se borra (con Ctrl+Z vuelve); otra parte se esconde */
  function borrarElegida() {
    var sel = S.sel;
    if (!sel || sel.locked || S.view !== 'main') return;
    if (sel.item && sel.item.k === sel.k) {
      var L = sel.item.list;
      if (items(L).length < 2) { toast('Es el único bloque de la lista: no se puede borrar', true); return; }
      var esSec = L === S.sectionsKey;
      itemOp(L, sel.item.pos, 'del', esSec ? '¿Borrar esta sección?\n\nSe saca del sitio al publicar. Si fue un error: Ctrl+Z.' : '¿Borrar este bloque?\n\nSi fue un error: Ctrl+Z.');
      return;
    }
    var s = S.schema[base(sel.k)];
    if (!s) return;
    var k = sel.k;
    if (!S.content[k]) S.content[k] = {};
    var bk = S.device === 'm' ? '@m' : '@t';
    var bolsa = S.device !== 'd' ? (S.content[k][bk] = S.content[k][bk] || {}) : S.content[k];
    bolsa.visible = false;
    tell({ cmd: 'apply', k: k, vals: S.content[k], content: S.content, schema: S.schema });
    setDirty(true);
    render();
    toast('Escondido' + (S.device === 'm' ? ' en celular' : (S.device === 't' ? ' en tablet y celular' : '')) + ' · Ctrl+Z para deshacer (se vuelve a mostrar en Avanzado → Visibilidad)');
  }
  document.addEventListener('keydown', function (e) {
    var t = e.target;
    var escribiendo = t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable);
    if (e.key === 'Escape') {
      if (escribiendo && t.blur) { t.blur(); return; }
      escape();
      return;
    }
    if (escribiendo || e.ctrlKey || e.metaKey || e.altKey || !S.sel) return;
    /* con el foco en un boton del panel, las flechas no le roban el lugar */
    if (t && t.closest && t.closest('.ctxmenu')) return;
    if (e.key === 'Delete') { e.preventDefault(); borrarElegida(); }
    else if (S.view === 'main' && !(t && t.closest && t.closest('#side button, .top'))) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowRight') { e.preventDefault(); tell({ cmd: 'step', dir: 1 }); }
      else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') { e.preventDefault(); tell({ cmd: 'step', dir: -1 }); }
    }
  });
  window.addEventListener('blur', closeCtx);
  window.addEventListener('resize', closeCtx);

  var STYLE_KEYS = STYLE.concat(FX, ['@m', '@t']);
  function styleOf(k) {
    var c = S.content[k] || {}, out = {};
    STYLE_KEYS.forEach(function (p) { if (c[p] !== undefined) out[p] = JSON.parse(JSON.stringify(c[p])); });
    return out;
  }
  function setStyle(k, st) {
    var c = S.content[k] = S.content[k] || {};
    STYLE_KEYS.forEach(function (p) { delete c[p]; });
    Object.keys(st).forEach(function (p) { c[p] = JSON.parse(JSON.stringify(st[p])); });
    if (!Object.keys(c).length) delete S.content[k];
    tell({ cmd: 'apply', k: k, vals: S.content[k] || {}, content: S.content, schema: S.schema });
    setDirty(true);
    render();
  }

  function guardarBloque(k, texto) {
    var nombre = prompt('¿Qué nombre le ponemos al bloque?', String(texto || '').slice(0, 40));
    if (nombre === null || !nombre.trim()) return;
    api('bloque_guardar', { k: k, nombre: nombre, content: S.content, schema: partesNuevas(), marca: S.marca }).then(function (d) {
      toast('«' + d.nombre + '» guardado ✔ Está en Agregar → Guardados');
    }).catch(function (e) { toast(e.message, true); });
  }

  /** ctx: { info: la parte tocada (o null), lists: bloques de listas que la contienen, de adentro hacia afuera } */
  function openCtx(ctx, x, y) {
    closeCtx();
    var L = S.sectionsKey;
    var seccionesOk = L && S.schema[L] && S.schema[L].props.indexOf('lista') >= 0;
    var sec = null, item = null;
    ctx.lists.forEach(function (l) {
      if (l.list === L) { if (!sec) sec = l; }
      else if (!item && S.schema[l.list] && S.schema[l.list].props.indexOf('lista') >= 0) item = l;
    });
    if (!seccionesOk) sec = null;
    var info = ctx.info;
    var k = info ? info.k : null;
    var total = sec ? items(L).length : 0;
    var rows = [];
    function op(ic, txt, fn, dis, danger) { rows.push({ ic: ic, txt: txt, fn: fn, dis: dis, danger: danger }); }
    function sep() { if (rows.length && rows[rows.length - 1] !== '-') rows.push('-'); }

    var titulo = sec && (!info || info.k === sec.k) ? 'Sección' : (info ? (({ texto: 'Texto', enlace: 'Link', imagen: 'Imagen', bloque: 'Bloque' })[info.type] || 'Elemento') : 'Sección');

    if (info) op('✎', 'Editar ' + titulo, function () { tell({ cmd: 'select', k: k, tell: true }); });
    else if (sec && sec.k) op('✎', 'Editar sección', function () { tell({ cmd: 'select', k: sec.k, tell: true, scroll: true }); });
    if (sec) {
      op('⧉', 'Duplicar sección', function () { itemOp(L, sec.pos, 'dup'); });
      op('📋', 'Copiar sección', function () { var a = items(L)[sec.pos]; S.clipSec = { page: S.page, src: a.src, id: a.id || '' }; toast('Sección copiada: ahora clic derecho → Pegar donde la quieras'); });
      var clip = S.clipSec && S.clipSec.page === S.page ? S.clipSec : null;
      op('📥', 'Pegar sección abajo', function () {
        var arr = items(L), from = arr.findIndex(function (a) { return a.src === clip.src && (a.id || '') === clip.id; });
        if (from < 0) { toast('La sección copiada ya no está en la página', true); return; }
        itemOp(L, from, 'add', null, sec.pos);
      }, !clip);
    }
    if (item && !(info && sec && info.k === sec.k)) {
      sep();
      op('⧉', 'Duplicar este elemento', function () { itemOp(item.list, item.pos, 'dup'); });
      op('🗑', 'Borrar este elemento', function () { itemOp(item.list, item.pos, 'del'); }, items(item.list).length < 2, true);
    }
    if (info && S.schema[base(k)]) {
      sep();
      op('🎨', 'Copiar estilo', function () { S.clipStyle = styleOf(k); toast('Estilo copiado'); });
      op('🖌', 'Pegar estilo', function () { setStyle(k, S.clipStyle); toast('Estilo pegado ✔ (falta Publicar)'); }, !S.clipStyle);
      op('↺', 'Restablecer estilo', function () { setStyle(k, {}); }, !Object.keys(styleOf(k)).length);
    }
    if (S.literal && (k || (sec && sec.k))) {
      sep();
      var cual = k || sec.k;
      op('★', 'Guardar como bloque', function () { guardarBloque(cual, info && info.text); });
      op('☆', 'Poner un bloque guardado acá', function () { S.tras = cual; S.insertAfter = sec ? sec.pos : null; S.libTab = 'guardados'; S.view = 'library'; render(); });
    }
    if (window.CMSNotasSistema) {
      sep();
      op('💬', 'Dejar una nota acá', function () {
        var p = S.pages[S.page] || {};
        window.CMSNotasSistema.abrir({ x: x, y: y, donde: {
          pantalla: p.url || '/' + S.page, parte: String((info && info.text) || titulo).slice(0, 200), selector: k || (sec && sec.k) || '', bloque: sec && sec.k || '',
          titulo: p.title || S.page, equipo: { t: 'tablet', m: 'celular' }[S.device] || 'compu'
        } });
      });
    }
    if (sec) {
      sep();
      op('⬆', 'Agregar sección arriba', function () { S.insertAfter = sec.pos - 1; S.view = 'library'; render(); });
      op('⬇', 'Agregar sección abajo', function () { S.insertAfter = sec.pos; S.view = 'library'; render(); });
      op('↑', 'Subir sección', function () { itemOp(L, sec.pos, 'up'); }, sec.pos === 0);
      op('↓', 'Bajar sección', function () { itemOp(L, sec.pos, 'down'); }, sec.pos >= total - 1);
    }
    sep();
    op('☰', 'Navegador de secciones', function () { S.view = 'sections'; render(); });
    if (sec) {
      sep();
      op('🗑', 'Borrar sección', function () { itemOp(L, sec.pos, 'del', '¿Borrar esta sección?\n\nSe saca del sitio al publicar. Si fue un error: ↶ Deshacer.'); }, total < 2, true);
    }
    if (rows[rows.length - 1] === '-') rows.pop();

    ctxEl = h('div', { class: 'ctxmenu', on: { contextmenu: function (e) { e.preventDefault(); } } });
    rows.forEach(function (r) {
      if (r === '-') { ctxEl.appendChild(h('div', { class: 'ctxsep' })); return; }
      ctxEl.appendChild(h('button', { class: 'ctxitem' + (r.danger ? ' danger' : ''), disabled: !!r.dis, on: { click: function () { closeCtx(); r.fn(); } } }, [
        h('span', { class: 'ctxic', text: r.ic }), r.txt
      ]));
    });
    document.body.appendChild(ctxEl);
    var w = ctxEl.offsetWidth, hh = ctxEl.offsetHeight;
    ctxEl.style.left = Math.max(4, Math.min(x, window.innerWidth - w - 4)) + 'px';
    ctxEl.style.top = Math.max(4, Math.min(y, window.innerHeight - hh - 4)) + 'px';
  }

  /* ---------- panel lateral ---------- */

  function render() {
    window.CMSNotas.cerrar(); /* si había una nota abierta, lo escrito queda guardado en el navegador */
    side.innerHTML = '';
    if (S.view !== 'library') { S.insertAfter = null; S.tras = null; } /* el "agregar aca" vale solo para esa vez */
    S.saveFn = null; /* solo las vistas de edicion tienen algo para publicar */
    /* al cambiar de vista (o de modulo) el panel arranca arriba */
    var vista = S.view + '|' + (S.focus || '') + '|' + (S.sel ? 1 : 0);
    if (vista !== S.lastView) { side.scrollTop = 0; S.lastView = vista; }
    markTop();
    if (S.view === 'main' && (!S.editor || !Object.keys(S.pages || {}).length)) S.view = 'inicio';
    /* Panel como el de Exxit: menú a la izquierda y la sección a la derecha. El editor visual es una sección más:
       solo en sus vistas se ven la barra del editor y la página. */
    var enEditor = S.editor && VISTAS_EDITOR.indexOf(S.view) >= 0;
    app.classList.toggle('modo-editor', enEditor);
    app.classList.toggle('modo-seccion', !enEditor);
    pintarMenu();
    var sec = seccionDeVista(S.view);
    /* cada sección elegida es un paso del historial: "atrás" vuelve a la anterior, no sale del panel */
    if (sec && location.hash !== '#' + sec) history[S.paso && !window.cmsReemplazarPaso ? 'pushState' : 'replaceState'](null, '', '#' + sec);
    S.paso = false;
    if (!enEditor) setTimeout(sinEmojis, 0);
    if (S.view === 'inicio') return renderInicio();
    if (S.view === 'propio') return renderPropio();
    if (S.view === 'users') return renderUsers();
    if (S.view === 'form') return renderForm();
    if (S.view === 'metadatos') return renderMetadatos();
    if (S.view === 'variables') return renderVariables();
    if (S.view === 'blog') return renderBlog();
    if (S.view === 'medios') return renderMedios();
    if (S.view === 'modulos') return renderModulos();
    if (S.view === 'mcp') return window.CMSMcp.vista(side, { api: api, h: h, toast: toast });
    if (S.view === 'estadisticas' || S.view === 'robots') return renderResumen(S.view);
    if (S.view === 'newpage') return renderNewPage();
    if (S.view === 'pages') return renderPages();
    if (S.view === 'modules') return renderModules();
    if (S.view === 'nav') return renderNav();
    if (S.view === 'library') return renderLibrary();
    if (S.view === 'sections') return renderSections();
    if (S.view === 'settings') return renderSettings();
    renderEditor();
    topButtons();
    var bar = side.querySelector('.savebar');
    var mods = pageModules();
    var intro = side.querySelector('.intro');
    if (mods && intro) intro.parentNode.insertBefore(mods, intro.nextSibling);
    var dc = draftCard();
    if (dc) side.insertBefore(dc, side.firstChild);
    var bc = borradorCard();
    if (bc) side.insertBefore(bc, side.firstChild);
    var st = pageStatus();
    if (st) side.insertBefore(st, bar);
    if (S.literal) side.insertBefore(cardVersiones(), st || bar);
  }

  /** Editor nuevo: la página como era antes de cada cambio, para volver atrás. */
  function cardVersiones() {
    var box = h('div', { class: 'card' });
    var btn = h('button', { class: 'btn', on: { click: function () {
      btn.disabled = true;
      api('pagina_versiones').then(function (l) {
        box.innerHTML = '';
        box.appendChild(h('h4', { text: 'Versiones anteriores' }));
        if (!l.length) { box.appendChild(h('p', { class: 'muted', text: 'Todavía no hay cambios hechos desde el editor en esta página.' })); return; }
        box.appendChild(h('p', { class: 'muted small', text: 'Cómo era la página antes de cada cambio. La de ahora también queda guardada.' }));
        l.slice(0, 15).forEach(function (v) {
          box.appendChild(h('div', { class: 'urow' }, [
            h('span', { text: new Date(v.fecha).toLocaleString('es-AR', { dateStyle: 'short', timeStyle: 'short' }) + (v.quien ? ' · ' + v.quien : '') }),
            h('button', { class: 'btn small', on: { click: function (e) {
              if (!confirm((S.dirty ? 'Lo que cambiaste y no publicaste se pierde.\n\n' : '') + '¿Volver la página a como era antes de ese cambio?')) return;
              e.target.disabled = true;
              api('pagina_volver', { version: v.id }).then(function () { done('La página volvió a esa versión ✔'); clearDraft(); loadPage(); })
                .catch(function (er) { toast(er.message, true); e.target.disabled = false; });
            } } }, ['Volver a esta'])
          ]));
        });
      }).catch(function (e) { toast(e.message, true); btn.disabled = false; });
    } } }, ['Versiones anteriores']);
    box.appendChild(btn);
    return box;
  }

  /** Encabezado de la columna del editor. volver = que hace la flecha (si hay a donde volver). */
  function cabEditor(titulo, ayuda, volver, extra) {
    return h('div', { class: 'intro' }, [
      h('div', { class: 'cabed' }, [
        volver ? h('button', { class: 'btn icon', title: 'Volver', on: { click: volver } }, ['←']) : null,
        extra || null, h('h2', { text: titulo })
      ]),
      ayuda ? h('p', { class: 'muted', text: ayuda }) : null
    ]);
  }
  function alEditor() { S.view = S.editor ? 'main' : 'inicio'; render(); }

  /* ===== Navegador de estructura (como el Navigator de Elementor) ===== */

  var NAV_IC = { texto: 'T', enlace: '🔗', imagen: '🖼', bloque: '▦' };

  /** Los primeros elementos marcados que hay adentro de uno (sin entrar en ellos). */
  function navKids(el) {
    var out = [];
    (function walk(p) {
      Array.prototype.forEach.call(p.children, function (c) {
        if (c.id === 'cms-badge' || /^(SCRIPT|STYLE|NOSCRIPT|TEMPLATE)$/.test(c.tagName)) return;
        if (c.hasAttribute('data-cms-k')) out.push(c); else walk(c);
      });
    })(el);
    return out;
  }

  function navName(el) {
    var k = el.getAttribute('data-cms-k');
    var mod = el.getAttribute('data-cms-gl');
    if (mod) return 'Módulo: ' + mod;
    var s = S.schema[base(k)];
    if (s && s.label) return s.label;
    /* un bloque con titulo adentro se nombra por su titulo */
    var hd = /^H[1-6]$/.test(el.tagName) ? null : el.querySelector('h1,h2,h3,h4');
    var t = hd ? sectionName(el, 0) : (el.textContent || '').replace(/\s+/g, ' ').trim();
    if (!t) { var im = el.tagName === 'IMG' ? el : el.querySelector('img'); if (im) t = im.getAttribute('alt') || ''; }
    var tag = el.tagName.toLowerCase();
    var cls = (el.getAttribute('class') || '').split(/\s+/).filter(function (c) { return c && c.indexOf('cms') !== 0; })[0];
    return t ? t.slice(0, 34) + (t.length > 34 ? '…' : '') : (cls ? tag + '.' + cls : '<' + tag + '>');
  }

  function navNode(el, depth) {
    var k = el.getAttribute('data-cms-k');
    var t = el.getAttribute('data-cms-t') || 'bloque';
    var kids = navKids(el);
    var li = h('li', { class: 'nnode' + (el.hasAttribute('data-cms-on') ? ' on' : '') + (el.hasAttribute('data-cms-off') ? ' off' : '') + (el.hasAttribute('data-cms-gl') ? ' mod' : '') });
    var sub = null;
    var abierto = depth < 1;
    var caret = h('button', { class: 'ncaret', title: kids.length ? 'Abrir / cerrar' : '', on: { click: function (e) {
      e.stopPropagation();
      if (!kids.length) return;
      abierto = !abierto;
      pintar();
    } } }, [kids.length ? '▸' : '']);
    var row = h('div', { class: 'nrow', style: 'padding-left:' + (6 + depth * 14) + 'px', on: {
      click: function () { tell({ cmd: 'select', k: k, tell: true, scroll: true }); },
      mouseenter: function () { tell({ cmd: 'hover', k: k }); },
      mouseleave: function () { tell({ cmd: 'hover', k: null }); }
    } }, [caret, h('span', { class: 'nic t-' + t, text: el.getAttribute('data-cms-gl') ? '🧩' : (NAV_IC[t] || '▦') }), h('span', { class: 'nname', text: navName(el) })]);
    li.appendChild(row);
    function pintar() {
      caret.textContent = ''; if (kids.length) conIconos(caret, abierto ? '▾' : '▸');
      if (sub) { sub.remove(); sub = null; }
      if (abierto && kids.length) {
        sub = h('ul', { class: 'ntree' });
        kids.forEach(function (c) { sub.appendChild(navNode(c, depth + 1)); });
        li.appendChild(sub);
      }
    }
    pintar();
    return li;
  }

  function renderNav() {
    side.appendChild(cabEditor('Estructura', esDueno()
      ? 'Todas las partes de la página, una adentro de otra. Tocá una para editarla.'
      : 'Las partes que podés editar, una adentro de otra. Tocá una para editarla.', alEditor));
    var doc = null;
    try { doc = frame.contentDocument; } catch (e) { doc = null; }
    var box = h('div', { class: 'card navcard' });
    if (!doc || !doc.body) { box.appendChild(h('p', { class: 'muted', text: 'La página todavía está cargando…' })); }
    else {
      var raices = navKids(doc.body);
      if (!raices.length) box.appendChild(h('p', { class: 'muted', text: 'No hay partes para mostrar.' }));
      var ul = h('ul', { class: 'ntree' });
      raices.forEach(function (el) { ul.appendChild(navNode(el, 0)); });
      box.appendChild(ul);
    }
    side.appendChild(box);
  }

  /* ===== Secciones (agregar, sacar, ordenar) ===== */

  /** Nombre de una seccion: su primer titulo, o lo que dice, o su clase. */
  function sectionName(el, pos) {
    if (!el) return 'Sección ' + (pos + 1);
    var hd = el.querySelector('h1,h2,h3,h4');
    var t = '';
    if (hd) { var cl = hd.cloneNode(true); Array.prototype.forEach.call(cl.querySelectorAll('br'), function (b) { b.replaceWith(' '); }); t = cl.textContent.replace(/\s+/g, ' ').trim(); }
    if (!t) t = (el.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 40);
    if (!t) {
      var cls = (el.getAttribute('class') || '').split(/\s+/).filter(function (c) { return c && c.indexOf('cms') !== 0 && c !== 'reveal'; })[0];
      t = cls ? cls.replace(/[-_]+/g, ' ') : '';
    }
    if (!t && el.querySelector('img,video,iframe')) t = 'Imagen / video';
    return t ? (t.length > 38 ? t.slice(0, 38) + '…' : t) : 'Sección ' + (pos + 1);
  }

  function sectionIcon(el) {
    if (!el) return '▦';
    if (el.querySelector('video,iframe')) return '▶';
    if (el.querySelectorAll('img').length > 2) return '▤';
    if (el.querySelector('img')) return '🖼';
    if (el.querySelector('form')) return '✉';
    return '¶';
  }

  function renderSections() {
    var L = S.sectionsKey;
    side.appendChild(cabEditor('Secciones', 'Los bloques de esta página, de arriba hacia abajo. Arrastralos para cambiar el orden.', alEditor));
    if (!L) {
      side.appendChild(h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'No encontré secciones en esta página.' })]));
    } else if (!(S.schema[L] && S.schema[L].props.indexOf('lista') >= 0)) {
      side.appendChild(h('div', { class: 'card' }, [
        h('p', { text: 'Las secciones de esta página todavía no se pueden mover.' }),
        h('button', { class: 'btn primary', on: { click: function (e) {
          if (sinGuardar() && !confirm('Hay cambios sin guardar que se van a perder. ¿Seguir?')) return;
          e.target.disabled = true;
          api('sections_enable').then(function () {
            done('Secciones activadas ✔');
            loadPage();
            S.view = 'sections';
          }).catch(function (er) { toast(er.message, true); e.target.disabled = false; });
        } } }, ['✓ Activar secciones'])
      ]));
    } else {
      var arr = items(L);
      var els = itemEls(L);
      var box = h('div', { class: 'card' });
      var ul = h('div', { class: 'seclist' });
      /* "＋" entre secciones: agregar justo ahi (bloque nuevo o copia de otra) */
      function gap(after) {
        var abierto = S.secGap === after;
        var g = h('div', { class: 'secgap' + (abierto ? ' open' : '') });
        g.appendChild(h('button', { class: 'secgap-btn', title: 'Agregar una sección acá', on: { click: function () { S.secGap = abierto ? null : after; render(); } } }, ['＋']));
        if (abierto) {
          var pick2 = h('select', {}, arr.map(function (it, p) { return h('option', { value: String(p), text: sectionName(els[p], p) }); }));
          g.appendChild(h('div', { class: 'secgap-menu' }, [
            h('button', { class: 'btn primary small', on: { click: function () { S.secGap = null; S.insertAfter = after; S.view = 'library'; render(); } } }, ['＋ Bloque nuevo (slider, logos, texto…)']),
            h('span', { class: 'muted small', text: 'o una copia de:' }),
            pick2,
            h('button', { class: 'btn small', on: { click: function () { S.secGap = null; itemOp(L, parseInt(pick2.value, 10), 'add', null, after); } } }, ['Agregar acá'])
          ]));
        }
        return g;
      }
      /* arrastrar y soltar */
      function soltar(e, pos, row) {
        e.preventDefault();
        row.classList.remove('drop-before', 'drop-after');
        var from = S.dragSec; S.dragSec = null;
        if (from == null) return;
        var r = row.getBoundingClientRect();
        var to = (e.clientY > r.top + r.height / 2) ? pos + 1 : pos;
        if (from < to) to--;
        if (to !== from) itemOp(L, from, 'move', null, to);
      }
      ul.appendChild(gap(-1));
      arr.forEach(function (it, pos) {
        var el = els[pos];
        var row = h('div', { class: 'secrow', draggable: 'true', on: {
          dragstart: function (e) { S.dragSec = pos; e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', String(pos)); } catch (x) {} row.classList.add('dragging'); },
          dragend: function () { row.classList.remove('dragging'); },
          dragover: function (e) {
            if (S.dragSec == null) return;
            e.preventDefault();
            var r = row.getBoundingClientRect(), abajo = e.clientY > r.top + r.height / 2;
            row.classList.toggle('drop-after', abajo); row.classList.toggle('drop-before', !abajo);
          },
          dragleave: function () { row.classList.remove('drop-before', 'drop-after'); },
          drop: function (e) { soltar(e, pos, row); },
          mouseenter: function () { tell({ cmd: 'sechover', list: L, pos: pos }); },
          mouseleave: function () { tell({ cmd: 'sechover' }); },
          contextmenu: function (e) {
            e.preventDefault();
            openCtx({ info: null, lists: [{ list: L, pos: pos, k: el ? el.getAttribute('data-cms-k') : null }] }, e.clientX, e.clientY);
          }
        } }, [
          h('span', { class: 'secgrip', title: 'Arrastrá para mover', text: '⠿' }),
          h('span', { class: 'secic', text: sectionIcon(el) }),
          h('button', { class: 'link itemname', title: 'Ver en la página', on: { click: function () { tell({ cmd: 'reveal', list: L, pos: pos }); } } },
            [sectionName(el, pos) + (it.id ? ' (copia)' : '')]),
          h('div', { class: 'itembtns' }, [
            h('button', { class: 'btn small', title: 'Subir', disabled: pos === 0, on: { click: function () { itemOp(L, pos, 'up'); } } }, ['↑']),
            h('button', { class: 'btn small', title: 'Bajar', disabled: pos >= arr.length - 1, on: { click: function () { itemOp(L, pos, 'down'); } } }, ['↓']),
            h('button', { class: 'btn small', title: 'Duplicar (la copia queda abajo)', on: { click: function () { itemOp(L, pos, 'dup'); } } }, ['⧉']),
            h('button', { class: 'btn small danger', title: 'Sacar esta sección', disabled: arr.length < 2, on: { click: function () {
              itemOp(L, pos, 'del', '¿Sacar la sección «' + sectionName(el, pos) + '»?\n\nSe saca del sitio al publicar. Si fue un error: ↶ Deshacer.');
            } } }, ['🗑'])
          ])
        ]);
        ul.appendChild(row);
        ul.appendChild(gap(pos));
      });
      box.appendChild(ul);
      box.appendChild(h('button', { class: 'btn primary addbig', on: { click: function () { S.insertAfter = null; S.view = 'library'; render(); } } }, ['＋ Agregar un bloque']));
      box.appendChild(h('p', { class: 'muted small', text: 'Pasá el mouse entre dos secciones y tocá + para agregar justo ahí.' }));
      side.appendChild(box);
    }
    side.appendChild(saveBar('Publicar', publishContent));
  }

  function publishContent() { saveAll('Publicado ✔'); }

  /** Lo que hay guardado en el servidor, para saber que cambio. */
  function markSaved() { S.savedContent = JSON.stringify(S.content); }

  /**
   * Guarda el contenido (y con eso lo publica).
   * Lo que se cambia mientras se esta guardando no se pierde: queda para el proximo Publicar.
   */
  function saveAll(msg) {
    if (S.saving) return;
    var con = JSON.stringify(S.content);
    S.saving = true;
    topButtons();
    var orig = S.savedContent ? JSON.parse(S.savedContent) : null;
    api('save_content', { content: JSON.parse(con), orig: orig, schema: partesNuevas(), marca: S.marca, borrador: S.usaBorrador ? 1 : 0 }).then(function (d) {
      S.marca = d.marca || '';
      S.borrador = d.borrador || null;
      S.enBorrador = null;
      S.usaBorrador = false;
      var nuevo = Array.isArray(d.content) ? {} : d.content;
      S.lists = Array.isArray(d.lists) ? {} : (d.lists || {});
      if (S.literal && JSON.stringify(S.content) !== con && con.indexOf('"_items"') >= 0) {
        /* se movieron secciones: las partes ya tienen otro lugar, así que se vuelve a leer la página */
        toast('Publicado lo anterior ✔ Lo último que tocaste mientras se guardaba hay que hacerlo de nuevo', true);
        clearDraft(); loadPage(); return;
      }
      if (JSON.stringify(S.content) !== con) {
        /* se siguio editando mientras se guardaba: lo guardado queda como base y lo nuevo sigue pendiente */
        S.savedContent = JSON.stringify(nuevo);
        toast('Guardado lo anterior · hay cambios nuevos sin publicar', true);
      } else {
        S.schema = Array.isArray(d.schema) ? {} : d.schema;
        S.content = nuevo;
        markSaved();
        setDirty(false);
        clearDraft();
        resetHistory();
        done(msg, d.others);
        S.sel = null;
        refresh();
      }
      render();
    }).catch(function (e) { toast(e.message, true); }).then(function () { S.saving = false; topButtons(); });
  }

  /** Los colores que mas usa la pagina (texto y fondos), para elegir rapido. */
  function readPalette() {
    try {
      var doc = frame.contentDocument, win = frame.contentWindow;
      var cuenta = {};
      var els = doc.body.querySelectorAll('*');
      for (var i = 0; i < els.length && i < 3000; i++) {
        var cs = win.getComputedStyle(els[i]);
        [cs.color, cs.backgroundColor].forEach(function (c) {
          var m = (c || '').match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?/);
          if (!m || (m[4] !== undefined && parseFloat(m[4]) < 0.9)) return;
          var hx = '#' + [m[1], m[2], m[3]].map(function (x) { return ('0' + parseInt(x, 10).toString(16)).slice(-2); }).join('');
          cuenta[hx] = (cuenta[hx] || 0) + 1;
        });
      }
      S.palette = Object.keys(cuenta).sort(function (a, b) { return cuenta[b] - cuenta[a]; }).slice(0, 10);
    } catch (e) { S.palette = []; }
  }

  /* ===== ＋ Agregar (biblioteca de bloques, como los widgets de Elementor) ===== */

  function renderLibrary() {
    side.appendChild(cabEditor('Agregar un bloque', 'Se agrega con fotos y textos de muestra, y después los cambiás.', alEditor));
    /* donde va */
    var L = S.sectionsKey;
    var arr = L ? items(L) : [];
    var els = L ? itemEls(L) : [];
    var donde = h('select', {}, [h('option', { value: '', text: 'Al final de la página' }), h('option', { value: '-1', text: 'Al principio', selected: S.insertAfter === -1 })]
      .concat(arr.map(function (it, pos) { return h('option', { value: String(pos), text: 'Después de: ' + sectionName(els[pos], pos), selected: S.insertAfter === pos }); })));
    side.appendChild(h('div', { class: 'card' }, [h('label', { class: 'field' }, [h('span', { text: '¿Dónde va?' }), donde])]));

    var tabs = h('div', { class: 'tabs libtabs' });
    var cont = h('div', { class: 'card libcard' });
    side.appendChild(h('div', { class: 'card libwrap' }, [tabs, cont]));
    S.libTab = S.libTab || 'basicos';
    var lib = null;

    var tras = S.tras || (S.sel && S.sel.k) || null;
    function agregar(datos, nombre) {
      if (sinGuardar() && !confirm('Hay cambios sin publicar que se van a perder. ¿Seguir?')) return;
      var after = donde.value === '' ? null : parseInt(donde.value, 10);
      toast('Agregando ' + nombre + '…');
      api('insert_block', Object.assign({ after: after, after_item: after != null && after >= 0 ? arr[after] : null }, datos)).then(function (d) {
        done(nombre + ' agregado ✔ — ya está publicado' + (datos.bloque ? '' : '; ahora cambiá sus fotos y textos'));
        /* ir hasta el bloque nuevo */
        var Lk = d.sections || S.sectionsKey;
        var src = parseInt(String(d.k).split('.').pop(), 10);
        var its = (d.content && d.content[Lk] && d.content[Lk]._items) || [];
        if (!its.length) its = (d.lists && d.lists[Lk]) || [];
        var pos = its.findIndex(function (x) { return x.src === src && !x.id; });
        S.insertAfter = null;
        if (datos.tras) { loadPage(d.k); return; }
        S.scrollItem = { list: Lk, pos: pos };
        loadPage();
      }).catch(function (e) { toast(e.message, true); });
    }

    /** Bloques guardados con clic derecho → Guardar como bloque. */
    function guardados() {
      if (!lib.guardados.length) {
        cont.appendChild(h('p', { class: 'muted', text: 'Todavía no guardaste ninguno. En la página, tocá con el botón derecho la parte que te gusta y elegí «Guardar como bloque».' }));
        return;
      }
      var lista = h('div', { class: 'plist' });
      lib.guardados.forEach(function (b) {
        var cambiar = function (accion, datos) {
          api(accion, Object.assign({ id: b.id }, datos)).then(function (l) { lib.guardados = l; pintar(); }).catch(function (e) { toast(e.message, true); });
        };
        lista.appendChild(h('div', { class: 'libfila' }, [
          h('button', { class: 'libitem', title: 'Ponerlo en esta página', on: { click: function () {
            if (!b.seccion && !tras) { toast('Este es un bloque chico: en la página, botón derecho donde lo querés → «Poner un bloque guardado acá»', true); return; }
            if (!confirm('«' + b.nombre + '» se agrega a la página ' + (b.seccion ? '' : 'debajo de la parte que tocaste ') + 'y queda publicado enseguida. ¿Lo pongo?')) return;
            agregar(b.seccion ? { bloque: b.id } : { bloque: b.id, tras: tras }, '«' + b.nombre + '»');
          } } }, [
            b.foto ? h('img', { src: b.foto, alt: '', loading: 'lazy' }) : h('span', { class: 'libic', text: b.seccion ? '▤' : '¶' }),
            h('span', { class: 'pl' }, [b.nombre, h('small', { class: 'muted', text: b.seccion ? 'Sección' : 'Bloque chico' })])
          ]),
          h('button', { class: 'btn icon', title: 'Cambiar el nombre', on: { click: function () { var n = prompt('Nombre del bloque', b.nombre); if (n && n.trim()) cambiar('bloque_renombrar', { nombre: n }); } } }, ['✎']),
          h('button', { class: 'btn icon', title: 'Borrar de los guardados', on: { click: function () { if (confirm('¿Borrar «' + b.nombre + '» de los guardados? Donde ya lo pusiste, queda.')) cambiar('bloque_borrar', {}); } } }, ['🗑'])
        ]));
      });
      cont.appendChild(lista);
      cont.appendChild(h('p', { class: 'muted small', text: 'Se pone una copia: cambiarla no toca el bloque guardado ni las otras páginas.' }));
    }

    function pintar() {
      tabs.innerHTML = '';
      [['basicos', '✦', 'Básicos'], ['sitio', '▤', 'De este sitio']].concat(S.literal ? [['guardados', '★', 'Guardados']] : []).forEach(function (t) {
        tabs.appendChild(h('button', { class: S.libTab === t[0] ? 'on' : '', on: { click: function () { S.libTab = t[0]; pintar(); } } }, [h('span', { class: 'ic', text: t[1] }), t[2]]));
      });
      cont.innerHTML = '';
      if (!lib) { cont.appendChild(h('p', { class: 'muted', text: 'Cargando…' })); return; }
      if (S.libTab === 'guardados') { guardados(); return; }
      if (S.libTab === 'basicos') {
        var g = h('div', { class: 'wgrid' });
        lib.widgets.forEach(function (w) {
          g.appendChild(h('button', { class: 'part wtile', title: w.desc, on: { click: function () { agregar({ widget: w.id }, w.name); } } }, [
            h('span', { class: 'tag', text: w.icon }), h('span', { class: 'pl', text: w.name })
          ]));
        });
        cont.appendChild(g);
      } else {
        var filtro = h('input', { type: 'text', class: 'pfilter', placeholder: 'Buscar sección (ej: logos, video, contacto)…' });
        var lista = h('div', { class: 'plist' });
        var porPagina = {};
        lib.site.forEach(function (x) { (porPagina[x.page] = porPagina[x.page] || []).push(x); });
        function listar() {
          lista.innerHTML = '';
          var q = filtro.value.toLowerCase();
          Object.keys(porPagina).forEach(function (p) {
            var xs = porPagina[p].filter(function (x) { return !q || (x.name + ' ' + pageName(p)).toLowerCase().indexOf(q) >= 0; });
            if (!xs.length) return;
            lista.appendChild(h('div', { class: 'libpage', text: pageName(p).replace(/^🔒 /, '') }));
            xs.forEach(function (x) {
              lista.appendChild(h('button', { class: 'libitem', title: 'Agregar una copia de esta sección', on: { click: function () { agregar({ src_page: x.page, src_k: x.k }, '«' + x.name + '»'); } } }, [
                x.thumb ? h('img', { src: x.thumb, alt: '', loading: 'lazy' }) : h('span', { class: 'libic', text: x.kind === 'video' ? '▶' : '¶' }),
                h('span', { class: 'pl', text: x.name })
              ]));
            });
          });
        }
        filtro.addEventListener('input', listar);
        cont.appendChild(filtro);
        cont.appendChild(lista);
        listar();
        cont.appendChild(h('p', { class: 'muted small', text: 'Se agrega una copia con su diseño, sus textos y sus fotos. Cambiarla no toca la original.' }));
      }
    }
    pintar();
    api('library').then(function (d) { lib = d; pintar(); }).catch(function (e) { toast(e.message, true); });
  }

  /* ===== Módulos ===== */

  /** Prende o apaga un modulo en una o varias paginas. usar = {pagina: true|false} */
  function setModulePages(id, usar) {
    return api('module_pages', { id: id, pages: usar }).then(function (d) {
      S.pages = d.pages;
      return d;
    });
  }

  /** En cada pagina: interruptores para mostrar u ocultar sus modulos. */
  function pageModules() {
    var ids = (S.pageGlobals || []).filter(function (id) { return S.globals[id]; });
    if (!ids.length || S.focus || S.sel) return null;
    var ocultos = ids.filter(function (id) { return (S.hidden || []).indexOf(id) >= 0; }).length;
    var inner = h('div', { class: 'in' });
    var box = h('details', { class: 'card mods', open: ocultos > 0 || S.modsOpen }, [
      h('summary', { text: ocultos ? 'Mostrar u ocultar módulos · ' + ocultos + (ocultos > 1 ? ' ocultos' : ' oculto') : 'Mostrar u ocultar módulos' }), inner
    ]);
    box.addEventListener('toggle', function () { S.modsOpen = box.open; });
    ids.forEach(function (id) {
      var on = (S.hidden || []).indexOf(id) < 0;
      var sw = h('input', { type: 'checkbox', checked: on, on: { change: function (e) {
        if (sinGuardar() && !confirm('Hay cambios sin guardar que se van a perder. ¿Seguir?')) { e.target.checked = !e.target.checked; return; }
        var usar = {}; usar[S.page] = e.target.checked;
        setModulePages(id, usar).then(function () {
          done(S.globals[id].label + (e.target.checked ? ' se muestra en esta página ✔' : ' oculto en esta página ✔'));
          loadPage();
        }).catch(function (er) { toast(er.message, true); e.target.checked = !e.target.checked; });
      } } });
      inner.appendChild(h('div', { class: 'modrow' }, [
        h('label', { class: 'switch' }, [sw, h('span', { text: S.globals[id].label })]),
        h('button', { class: 'btn small', title: 'Editar este módulo', on: { click: function () { focusModule(id); } } }, ['✎'])
      ]));
    });
    return box;
  }

  /** Abre un modulo para editarlo: el panel muestra solo sus partes y la pagina va hasta el. */
  function focusModule(id) {
    S.focus = id;
    S.sel = null;
    S.view = 'main';
    render();
    tell({ cmd: 'scrollto', g: id });
  }

  function renderModules() {
    side.appendChild(cabEditor('Módulos', 'El encabezado, el menú y el pie se editan una vez y cambian en todas las páginas.', alEditor));
    var box = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    side.appendChild(box);
    api('modules').then(function (mods) {
      box.remove();
      var ids = Array.isArray(mods) ? [] : Object.keys(mods);
      if (!ids.length) {
        var vacio = h('div', { class: 'card' }, [
          h('p', { text: 'Todavía no hay módulos.' }),
          h('p', { class: 'muted modvacio', text: esDueno() ? 'Buscando el encabezado, el menú y el pie…' : 'Pedile al admin principal que los cree.' })
        ]);
        side.appendChild(vacio);
      }
      if (esDueno()) moduloSugeridos(ids.length);
      var orden = Array.prototype.map.call(pageSel.options, function (o) { return o.value; });
      ids.forEach(function (id) {
        var m = mods[id];
        var ps = orden.filter(function (p) { return Object.prototype.hasOwnProperty.call(m.pages, p); });
        var visibles = ps.filter(function (p) { return m.pages[p]; }).length;
        var chks = {};
        var lista = h('div', { class: 'modpages' });
        ps.forEach(function (p) {
          chks[p] = h('input', { type: 'checkbox', checked: !!m.pages[p] });
          lista.appendChild(h('label', { class: 'chk' }, [chks[p], h('span', { text: pageName(p).replace(/^🔒 /, '') })]));
        });
        var det = h('details', { class: 'sect' }, [h('summary', { text: 'Elegir en qué páginas se muestra' }), h('div', { class: 'in' }, [
          h('div', { class: 'row' }, [
            h('button', { class: 'btn small', on: { click: function () { ps.forEach(function (p) { chks[p].checked = true; }); } } }, ['Todas']),
            h('button', { class: 'btn small', on: { click: function () { ps.forEach(function (p) { chks[p].checked = false; }); } } }, ['Ninguna'])
          ]),
          lista,
          h('button', { class: 'btn primary', on: { click: function (e) {
            var usar = {};
            ps.forEach(function (p) { usar[p] = chks[p].checked; });
            e.target.disabled = true;
            setModulePages(id, usar).then(function (d) {
              done('Listo: ' + d.changed + ' página' + (d.changed === 1 ? '' : 's') + ' actualizada' + (d.changed === 1 ? '' : 's') + ' ✔');
              render();
            }).catch(function (er) { toast(er.message, true); e.target.disabled = false; });
          } } }, ['Guardar'])
        ])]);
        var acciones = [
          h('button', { class: 'btn primary', on: { click: function () {
            /* se abre en una pagina donde se ve (la actual si se ve ahi) */
            var p = m.pages[S.page] ? S.page : (ps.filter(function (x) { return m.pages[x]; })[0] || ps[0]);
            if (!p) return;
            if (sinGuardar() && p !== S.page && !confirm('Hay cambios sin guardar. ¿Salir igual?')) return;
            S.focus = id;
            if (p !== S.page) { S.page = p; pageSel.value = p; S.scrollTo = id; loadPage(); }
            else focusModule(id);
          } } }, ['✎ Editar'])
        ];
        if (esDueno()) {
          acciones.push(h('button', { class: 'btn small', on: { click: function () {
            var n = prompt('Nuevo nombre del módulo:', m.label);
            if (!n) return;
            api('rename_global', { id: id, label: n }).then(function (d) { S.globals = d.globals; done('Renombrado ✔'); render(); })
              .catch(function (er) { toast(er.message, true); });
          } } }, ['Renombrar']));
          acciones.push(h('button', { class: 'btn small danger', on: { click: function () {
            if (!confirm('¿Que «' + m.label + '» deje de ser un módulo?\n\nCada página vuelve a mostrar su versión original y se pierde lo que se cargó en el módulo.')) return;
            api('remove_global', { id: id }).then(function (d) { S.globals = Array.isArray(d.globals) ? {} : d.globals; done('Ya no es un módulo ✔'); render(); })
              .catch(function (er) { toast(er.message, true); });
          } } }, ['Quitar módulo']));
        }
        side.appendChild(h('div', { class: 'card modcard' }, [
          h('div', { class: 'modhead' }, [
            h('span', { class: 'modic', text: /pie|footer/i.test(m.label) ? '▁' : (/men[uú]|nav/i.test(m.label) ? '☰' : '▔') }),
            h('div', {}, [h('b', { text: m.label }), h('br'), h('small', { class: 'muted', text: 'Se muestra en ' + visibles + ' de ' + ps.length + ' páginas' + (esDueno() ? '' : ' · ' + m.parts + ' partes editables') })])
          ]),
          h('div', { class: 'row wrap' }, acciones),
          det
        ]));
      });
    }).catch(function (e) { toast(e.message, true); });
  }

  function esFija(k) { return /^index\.(html?|php)$/i.test(k) || /^404/.test(k); }

  /** Cambia el estado de una pagina: 'draft' (borrador) o 'active' (publicada). */
  function setStatus(k, status) {
    var p = S.pages[k] || {};
    var msg = status === 'draft'
      ? '¿Pasar "' + pageName(k) + '" a borrador?\n\nSale del sitio (quien entre a esa dirección ve "página no encontrada"), pero la podés seguir editando y activar cuando quieras.' + (p.draft ? '' : '\nSi está en el menú, conviene sacar el link.')
      : '¿Activar "' + pageName(k) + '"?\n\nSe publica en el sitio con lo último que guardaste.';
    if (!confirm(msg)) return Promise.resolve(false);
    var antes = S.page;
    S.page = k;
    return api('set_status', { status: status }).then(function (d) {
      S.page = antes;
      done(status === 'draft' ? 'Pasó a borrador ✔' : 'Página activa y publicada ✔');
      S.pages = d.pages;
      return true;
    }).catch(function (e) { S.page = antes; toast(e.message, true); return false; });
  }

  function deletePage(k) {
    if (!confirm('¿Borrar "' + pageName(k) + '"?\n\nSe saca del sitio y del panel. Queda una copia de seguridad en el servidor.\nSi está en el menú, acordate de sacar el link.')) return Promise.resolve(false);
    var antes = S.page;
    S.page = k;
    return api('delete_page').then(function (d) {
      done('Página borrada ✔');
      S.page = antes === k ? '' : antes;
      return d.pages;
    }).catch(function (e) { S.page = antes; toast(e.message, true); return false; });
  }

  /** Abajo del panel: estado de la pagina (publicada / borrador). */
  function pageStatus() {
    var p = S.pages[S.page];
    if (!p || esFija(S.page)) return null;
    return h('div', { class: 'status ' + (p.draft ? 'is-draft' : 'is-live') }, [
      h('span', { class: 'dot' }),
      h('span', { class: 'stxt', text: p.draft ? 'Borrador: no se ve en el sitio' : 'Publicada' }),
      p.php ? null : h('button', { class: 'btn small', on: { click: function () {
        setStatus(S.page, p.draft ? 'active' : 'draft').then(function (ok) { if (ok) fillPages(S.pages); });
      } } }, [p.draft ? '▶ Activar' : '⏸ Pasar a borrador'])
    ]);
  }

  /** El boton de guardar vive arriba (btnPublish); aca queda solo el ancla del pie del panel. */
  function saveBar(label, fn) {
    S.saveLabel = label;
    S.saveFn = fn;
    topButtons();
    return h('div', { class: 'savebar' });
  }

  /** Con una parte elegida, el panel muestra solo sus controles; la flecha del encabezado vuelve a la lista. */
  function soltarParte() { tell({ cmd: 'select', k: null }); S.sel = null; render(); }

  /** "Contenedor: header container" -> "Contenedor"; "Lista de links: Inicio Terapia..." -> "Lista de links". */
  function nombreCorto(t) { return String(t || '').replace(/^(Lista de [^:]+|Contenedor|Sección): .*$/, '$1').replace(/^Imagen: (?=.)/, ''); }

  function partList(keys) {
    var box;
    if (S.focus && S.globals[S.focus]) {
      /* editando un modulo: solo sus partes */
      var fid = S.focus;
      keys = keys.filter(function (k) { return gid(k) === fid; });
      var oculto = (S.hidden || []).indexOf(fid) >= 0;
      box = h('div', { class: 'parts' }, [
        h('div', { class: 'focusbar' }, [
          h('span', { text: '🧩 Editando el módulo «' + S.globals[fid].label + '»' }),
          h('button', { class: 'btn small', on: { click: function () { S.focus = null; S.sel = null; render(); } } }, ['✓ Listo'])
        ]),
        h('p', { class: 'muted small', text: (oculto ? '⚠ Está oculto en esta página, pero lo podés editar igual. ' : '') + 'Lo que cambies se publica en todas las páginas que lo usan.' + (/men[uú]/i.test(S.globals[fid].label) ? ' Si está cerrado, abrilo con un clic en su botón (☰), o elegí una parte desde ☰ Estructura y se abre solo.' : '') })
      ]);
      if (!keys.length) {
        box.appendChild(h('p', { class: 'muted', text: 'Todavía no tiene partes habilitadas.' }));
        return box;
      }
    } else {
      box = h('div', { class: 'parts' });
    }
    /* los contenedores no van en la lista: se llega desde Estructura o desde "adentro de" */
    var grupo = null, cont = box;
    keys.filter(function (k) { return !/^Contenedor: /.test(S.schema[k].label || ''); }).sort(keyCmp).forEach(function (k) {
      var s = S.schema[k], g = gid(k);
      if (g !== grupo && !S.focus) {
        grupo = g;
        cont = h('div', { class: 'in' });
        box.appendChild(h('details', { class: 'pgr', open: !g }, [h('summary', { text: g ? gname(k) : 'En esta página' }), cont]));
      }
      cont.appendChild(h('button', { class: 'part', title: (TYPE_NAMES[s.type] || s.type) + ': ' + (s.label || ''), on: { click: function () { tell({ cmd: 'select', k: k, tell: true, scroll: true }); } } }, [
        h('span', { class: 'tag t-' + s.type, text: TYPE_ICON[s.type] || '▦' }),
        h('span', { class: 'pl', text: nombreCorto(s.label) || TYPE_NAMES[s.type] })
      ]));
    });
    return box;
  }

  /** Encabezado, menu o pie que se repiten y todavia no son modulos: se ofrecen en la vista Módulos. */
  function moduloSugeridos(yaHay) {
    var card = h('div', { class: 'card' });
    api('suggest_globals').then(function (list) {
      if (S.view !== 'modules') return;
      var vacio = side.querySelector('.modvacio');
      if (vacio) vacio.textContent = list.length ? 'Encontré esto:' : 'No encontré un encabezado, menú o pie que se repita. Podés elegirlo a mano: tocá el bloque en la página y después 🧩 Convertir en módulo.';
      if (!list.length) return;
      card.appendChild(h('h4', { text: yaHay ? 'También se repiten' : 'Se repiten en las páginas' }));
      list.forEach(function (s) {
        card.appendChild(h('div', { class: 'modrow' }, [
          h('div', {}, [h('b', { text: s.label }), h('br'), h('small', { class: 'muted', text: s.text + ' · en ' + s.pages + ' de ' + s.total + ' páginas' }),
            s.distintas ? h('p', { class: 'devnote', text: '⚠ No dice lo mismo en ' + s.distintas + (s.distintas === 1 ? ' página' : ' páginas') + ' (por ejemplo, otro idioma). Si lo hacés módulo, lo que cambies se pone igual en todas.' }) : null]),
          h('button', { class: 'btn small', on: { click: function () {
            if (sinGuardar() && !confirm('Hay cambios sin publicar que se van a perder. ¿Seguir?')) return;
            hacerModulo(s.k, s.label);
          } } }, ['🧩 Hacerlo módulo'])
        ]));
      });
      side.insertBefore(card, side.lastChild);
    }).catch(function (e) { toast(e.message, true); });
  }
  function hacerModulo(k, label) {
    api('make_global', { k: k, label: label }).then(function (d) {
      S.globals = Array.isArray(d.globals) ? {} : d.globals;
      done('«' + label + '» ahora es un módulo: se edita una vez para todas las páginas ✔');
      loadPage();
    }).catch(function (e) { toast(e.message, true); });
  }

  /**
   * Partes comunes: si lo elegido es (o esta dentro de) una parte comun lo
   * avisa; si no, ofrece convertirlo en una (el menu, el pie).
   */
  function globalBox(sel, k) {
    var g = gid(k);
    if (g) {
      var raiz = /\/0$/.test(k);
      return h('div', { class: 'devnote gnote' }, [
        h('p', { text: '🌐 Está en «' + gname(k) + '»: cambia en todas las páginas.' }),
        raiz ? h('button', { class: 'btn small ghost', on: { click: function () {
          if (!confirm('¿Que «' + gname(k) + '» deje de ser un módulo?\n\nCada página vuelve a mostrar su versión original y se pierde lo que se cargó en el módulo.')) return;
          api('remove_global', { id: g }).then(function (d) {
            S.globals = Array.isArray(d.globals) ? {} : d.globals;
            done('Ya no es un módulo ✔');
            loadPage();
          }).catch(function (e) { toast(e.message, true); });
        } } }, ['Dejar de ser módulo']) : null
      ]);
    }
    if (sel.type !== 'bloque') return h('span');
    return h('div', { class: 'gmake' }, [
      h('button', { class: 'btn small', title: 'Para el menú, el pie de página o cualquier bloque que se repite igual en todas las páginas', on: { click: function () {
        if (sinGuardar() && !confirm('Hay cambios sin guardar que se van a perder. ¿Seguir?')) return;
        var label = prompt('Nombre del módulo (ej: Encabezado, Menú, Pie de página):', sel.tag === 'footer' ? 'Pie de página' : (sel.tag === 'header' || sel.tag === 'nav' ? 'Menú' : ''));
        if (label === null) return;
        hacerModulo(k, label);
      } } }, ['🧩 Convertir en módulo'])
    ]);
  }

  /* ===== Admin de contenidos: editar ===== */

  /** El admin de contenidos hizo clic en algo que no tiene habilitado: se dice que es. */
  function lockedCard(sel) {
    var k = base(sel.k);
    var type = sel.type || 'bloque';
    var nombre = sel.name || ((TYPE_NAMES[type] || type) + (sel.text ? ' · ' + sel.text : ''));
    var arriba = (sel.chain || []).filter(function (c) { return S.schema[base(c.k)]; })[0];
    var botones = [];
    if (arriba) {
      var sc = S.schema[base(arriba.k)];
      botones.push(h('button', { class: 'btn small', on: { click: function () { tell({ cmd: 'select', k: arriba.k, tell: true }); } } },
        ['↑ Editar lo que la contiene' + (sc && sc.label ? ' (' + sc.label + ')' : '')]));
    }
    return h('div', { class: 'card locked', role: 'status' }, [
      h('p', { html: '🔒 <b></b> no está habilitada para editar.' }),
      h('p', { class: 'muted small', text: 'Pedile al admin principal que la habilite.' }),
      h('div', { class: 'row2' }, botones)
    ].map(function (x, i) { if (i === 0) x.querySelector('b').textContent = nombre; return x; }));
  }

  function renderEditor() {
    var keys = Object.keys(S.schema);
    var elegida = S.sel && (S.schema[base(S.sel.k)] || S.sel.item);
    if (elegida) {
      var se = S.schema[base(S.sel.k)] || { type: S.sel.type || 'bloque', label: S.sel.text || '' };
      side.appendChild(cabEditor(nombreCorto(se.label) || TYPE_NAMES[se.type], '', soltarParte, h('span', { class: 'tag t-' + se.type, title: TYPE_NAMES[se.type], text: TYPE_ICON[se.type] || '▦' })));
      side.lastChild.appendChild(parentsBox(S.sel));
    } else side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: 'Editar la página' }),
      h('p', { class: 'muted', text: keys.length ? 'Tocá en la página lo que quieras cambiar, o elegilo de la lista.' : (esDueno() ? 'No encontré partes para editar en esta página.' : 'El admin principal todavía no habilitó partes en esta página.') }),
      h('details', { class: 'ayuda' }, [h('summary', { text: 'Ayuda y atajos' }), h('div', { html: '<p>Los cambios se ven al instante y salen al sitio con <b>Publicar</b>.</p><p>Si algo está escondido, como un menú cerrado, elegilo desde <b>Estructura</b>.</p>'
        + '<dl><dt>Doble clic</dt><dd>Elige lo que la contiene</dd><dt>Clic derecho</dt><dd>Más opciones</dd><dt><span class=kbd>Esc</span></dt><dd>Suelta la parte</dd><dt><span class=kbd>←</span> <span class=kbd>→</span></dt><dd>Pasa a la parte vecina</dd><dt><span class=kbd>Supr</span></dt><dd>Borra o esconde</dd><dt><span class=kbd>Ctrl+Z</span></dt><dd>Deshace</dd></dl>' })])
    ]));

    var sel = S.sel;
    if (sel && sel.locked && !S.schema[base(sel.k)]) {
      side.appendChild(lockedCard(sel));
      sel = null;
    }
    if (sel && S.schema[base(sel.k)]) {
      var k = sel.k;
      var s = S.schema[base(k)];
      var vals = S.content[k] || {};
      var card = h('div', { class: 'card edcard' });
      if (esDueno()) card.appendChild(globalBox(sel, k));
      else if (gid(k)) card.appendChild(h('p', { class: 'devnote gnote', text: '🌐 Es parte de «' + gname(k) + '»: lo que cambies acá se publica en todas las páginas.' }));
      if (S.device === 'm') card.appendChild(h('p', { class: 'devnote', text: '📱 Estás editando la versión celular: los colores, tamaños y espacios que cambies acá solo se aplican en celular.' }));
      if (S.device === 't') card.appendChild(h('p', { class: 'devnote', text: '▭ Estás editando la versión tablet (hasta 1024 px): lo que cambies acá vale en tablet y también en celular, salvo lo que cambies aparte en celular.' }));
      var campo = function (p) { return field(p, k, vals, sel.now); };
      card.appendChild(D.on ? D.panel(editProps(s), campo, tabbed) : tabbed(editProps(s), campo));

      card.appendChild(h('button', { class: 'btn small ghost', on: { click: function () {
        if (!confirm('¿Volver esta parte a como era originalmente?')) return;
        var items = S.content[k] && S.content[k]._items;
        delete S.content[k];
        if (items) S.content[k] = { _items: items }; /* el orden de la lista no se toca */
        tell({ cmd: 'apply', k: k, vals: {}, content: S.content, schema: S.schema });
        setDirty(true);
        render();
      } } }, ['↺ Volver al original']));
      side.appendChild(card);
    }
    var esSeccion = sel && sel.item && sel.item.list === S.sectionsKey;
    if (esSeccion && sel.item.k === sel.k) {
      side.appendChild(h('div', { class: 'card listcard' }, [
        h('p', { class: 'muted small', text: 'Es una sección de la página: para moverla, duplicarla o sacarla usá 🧱 Secciones.' }),
        h('button', { class: 'btn small', on: { click: function () { S.view = 'sections'; render(); } } }, ['🧱 Ir a Secciones'])
      ]));
    }
    if (sel && sel.item && !esSeccion && S.schema[sel.item.list] && S.schema[sel.item.list].props.indexOf('lista') >= 0) {
      side.appendChild(itemCard(sel.item));
    }
    if (!elegida) side.appendChild(partList(keys));
    side.appendChild(saveBar('Publicar', function () {
      tell({ cmd: 'select', k: null });
      saveAll('Publicado ✔');
    }));
  }

  /**
   * Arma las pestañas Contenido / Estilo / Avanzado con solo las propiedades
   * habilitadas. Recuerda la ultima pestaña usada.
   */
  function tabbed(props, mk) {
    var wrap = h('div', { class: 'tabbed' });
    var tabs = TABS.map(function (t) {
      var sects = t.sects.map(function (s) { return { t: s.t, p: s.p.filter(function (p) { return props.indexOf(p) >= 0; }) }; })
        .filter(function (s) { return s.p.length; });
      return { id: t.id, name: t.name, ic: t.ic, sects: sects };
    }).filter(function (t) { return t.sects.length; });
    if (!tabs.length) return wrap;
    if (!tabs.some(function (t) { return t.id === S.tab; })) S.tab = tabs[0].id;
    var head = h('div', { class: 'tabs' });
    var panes = {};
    tabs.forEach(function (t) {
      var b = h('button', { class: t.id === S.tab ? 'on' : '', on: { click: function () {
        S.tab = t.id;
        Array.prototype.forEach.call(head.children, function (x) { x.classList.toggle('on', x === b); });
        Object.keys(panes).forEach(function (id) { panes[id].classList.toggle('on', id === t.id); });
      } } }, [h('span', { class: 'ic', text: t.ic }), t.name]);
      head.appendChild(b);
      var pane = h('div', { class: 'pane' + (t.id === S.tab ? ' on' : '') });
      t.sects.forEach(function (s, i) {
        var kids = s.p.map(mk);
        if (!s.t) { kids.forEach(function (x) { pane.appendChild(x); }); return; }
        var cambiados = kids.filter(function (x) { return x.classList && x.classList.contains('changed'); }).length;
        var abierta = S.openSects[t.id + '/' + s.t];
        pane.appendChild(h('details', { class: 'sect', open: abierta !== undefined ? abierta : (i === 0 || t.sects.length === 1), on: { toggle: function (e) { S.openSects[t.id + '/' + s.t] = e.target.open; } } }, [
          h('summary', {}, [s.t, cambiados ? h('span', { class: 'sdot', title: cambiados + ' cambio' + (cambiados > 1 ? 's' : ''), text: String(cambiados) }) : null]),
          h('div', { class: 'in' }, kids)
        ]));
      });
      panes[t.id] = pane;
    });
    if (tabs.length > 1) wrap.appendChild(head);
    tabs.forEach(function (t) { wrap.appendChild(panes[t.id]); });
    return wrap;
  }

  /** Botones para subir a lo que contiene la parte elegida y tiene algo editable. */
  function parentsBox(sel) {
    /* al dueño siempre se le ofrece tambien lo que la contiene, este en la lista o no */
    var arriba = (sel.chain || []).filter(function (c, i) { return S.schema[base(c.k)] || (i === 0 && esDueno()); });
    if (!arriba.length) return h('span');
    /* de afuera hacia adentro, como un camino; los contenedores sin nombre no ayudan a ubicarse (salvo el que la contiene) */
    arriba = arriba.filter(function (c, i) { return i === 0 || !/^contenedor/i.test((S.schema[base(c.k)] || {}).label || ''); });
    return h('nav', { class: 'parents', 'aria-label': 'Está adentro de' }, arriba.slice().reverse().map(function (c) {
      var sc = S.schema[base(c.k)] || { label: c.text.slice(0, 30) };
      return h('button', { type: 'button', title: 'Editar ' + (sc.label || c.tag), on: { click: function () { tell({ cmd: 'select', k: c.k, tell: true }); } } }, [nombreCorto(sc.label) || 'Bloque']);
    }));
  }

  /** Un campo del editor. Muestra el valor guardado o, si no hay, cómo está ahora. */
  function field(p, k, vals, now) {
    var cat = S.catalog[p];
    if (cat.kind === 'list') return listManager(k);
    /* en tablet o celular, los estilos se guardan aparte (@t / @m) */
    var medida = now && now._med ? now._med[p] : '';
    var mobile = S.device !== 'd' && STYLE.indexOf(p) >= 0;
    var bk = S.device === 'm' ? '@m' : '@t';
    var bag = mobile ? (vals[bk] || {}) : vals;
    var has = Object.prototype.hasOwnProperty.call(bag, p);
    var cur = has ? bag[p] : (now ? now[p] : '');
    if (cur === undefined || cur === null) cur = '';
    var label = cat.label + (mobile ? (S.device === 'm' ? ' · celular' : ' · tablet') : (S.device !== 'd' ? ' (igual en todos los tamaños)' : ''));
    var wrap = h('div', { class: 'field k-' + cat.kind + (has ? ' changed' : '') }, [h('span', { text: label })]);

    function target() {
      if (!S.content[k]) S.content[k] = {};
      if (!mobile) return S.content[k];
      if (!S.content[k][bk]) S.content[k][bk] = {};
      return S.content[k][bk];
    }
    function tidy() {
      var c = S.content[k];
      if (!c) return;
      if (c['@m'] && !Object.keys(c['@m']).length) delete c['@m'];
      if (c['@t'] && !Object.keys(c['@t']).length) delete c['@t'];
      if (!Object.keys(c).length) delete S.content[k];
    }
    function set(v) {
      target()[p] = v;
      wrap.classList.add('changed');
      tell({ cmd: 'apply', k: k, vals: S.content[k], content: S.content, schema: S.schema });
      setDirty(true);
    }
    function unset() {
      delete target()[p];
      tidy();
      tell({ cmd: 'apply', k: k, vals: S.content[k] || {}, content: S.content, schema: S.schema });
      setDirty(true);
      render();
    }
    var reset = has ? h('button', { class: 'link', title: 'Volver a como estaba', on: { click: unset } }, ['quitar']) : null;

    switch (cat.kind) {
      case 'textarea':
        if (p === 'texto' && S.sel && S.sel.hijos) wrap.appendChild(h('small', { class: 'devnote', text: '⚠ Acá adentro hay otras partes (un link, un ícono, una negrita). Si cambiás el texto desde acá, se sacan. Para no perderlas, hacé clic justo en la palabra que querés cambiar.' }));
        wrap.appendChild(h('textarea', { rows: 3, on: { input: function (e) { set(e.target.value); } } }, [String(cur || '')]));
        break;
      case 'text':
        var txt = h('input', { type: 'text', value: cur || '', on: { input: function (e) { set(e.target.value); } } });
        if (p === 'enlace') {
          /* elegir a que pagina del sitio va, sin tener que escribir la direccion */
          var pick = h('select', { class: 'pagepick', on: { change: function (e) {
            if (!e.target.value) return;
            txt.value = e.target.value;
            set(e.target.value);
          } } }, [h('option', { value: '', text: 'Elegir una página del sitio…' })]);
          Object.keys(S.pages).forEach(function (pg) {
            var u = S.pages[pg].url || (S.site + pg);
            if (/^404/.test(pg)) return;
            pick.appendChild(h('option', { value: u, text: pageName(pg).replace(/^🔒 /, ''), selected: u === cur }));
          });
          wrap.appendChild(pick);
          wrap.appendChild(h('small', { class: 'muted', text: 'O escribí la dirección (otra web, #sección, mailto:…):' }));
        }
        wrap.appendChild(txt);
        break;
      case 'size':
        var sm = String(has ? cur : '').match(/^(\d+(?:\.\d+)?)(px|%|vw|vh|rem|em)$/);
        var unidad = sm ? sm[2] : (has && cur === 'auto' ? 'auto' : 'px');
        var tope = { px: 1600, '%': 100, vw: 100, vh: 100, rem: 60, em: 60 };
        var sr = h('input', { type: 'range', min: 0, max: tope[unidad] || 1600, value: sm ? sm[1] : (has ? 0 : medida || 0), disabled: unidad === 'auto', on: { input: function (e) { sn.value = e.target.value; aplicar(); } } });
        var sn = h('input', { type: 'number', class: 'rnum', min: 0, value: sm ? sm[1] : '', placeholder: medida ? String(medida) : '—', disabled: unidad === 'auto', on: { change: function (e) { sr.value = e.target.value; aplicar(); } } });
        var su = h('select', { class: 'unit', on: { change: function (e) {
          unidad = e.target.value;
          sr.max = tope[unidad] || 1600;
          sr.disabled = sn.disabled = unidad === 'auto';
          aplicar();
        } } });
        ['px', '%', 'vw', 'vh', 'rem', 'auto'].forEach(function (u) { su.appendChild(h('option', { value: u, text: u, selected: u === unidad })); });
        function aplicar() {
          if (unidad === 'auto') { set('auto'); return; }
          if (sn.value === '') { unset(); return; }
          set(Number(sn.value) + unidad);
        }
        wrap.appendChild(h('div', { class: 'row' }, [sr, h('span', { class: 'rbox' }, [sn, su])]));
        break;
      case 'color':
        var picker = h('input', { type: 'color', value: cur || '#ffffff', on: { input: function (e) { set(e.target.value); } } });
        if (S.palette && S.palette.length) {
          wrap.appendChild(h('div', { class: 'swatches', title: 'Colores del sitio' }, S.palette.map(function (c) {
            return h('button', { class: 'sw' + (String(cur).toLowerCase() === c ? ' on' : ''), style: 'background:' + c, title: c, on: { click: function () { picker.value = c; set(c); render(); } } });
          })));
        }
        wrap.appendChild(h('div', { class: 'row' }, [
          picker,
          cur ? null : h('small', { class: 'muted', text: 'sin color propio' }),
          reset
        ]));
        reset = null;
        break;
      case 'range':
        var def = cat.def !== undefined ? cat.def : cat.min;
        var rg = h('input', { type: 'range', min: cat.min, max: cat.max, value: cur === '' ? def : cur, on: { input: function (e) { nb.value = e.target.value; set(Number(e.target.value)); } } });
        var nb = h('input', { type: 'number', class: 'rnum', min: cat.min, max: cat.max, value: has ? cur : '', placeholder: String(cur === '' ? def : cur), on: { change: function (e) {
          if (e.target.value === '') { unset(); return; }
          var n = Math.max(cat.min, Math.min(cat.max, Number(e.target.value)));
          e.target.value = n; rg.value = n; set(n);
        } } });
        wrap.appendChild(h('div', { class: 'row' }, [rg, h('span', { class: 'rbox' }, [nb, h('small', { text: cat.unit })])]));
        break;
      case 'select':
        var sl = h('select', { on: { change: function (e) { set(e.target.value); } } });
        Object.keys(cat.options).forEach(function (o) { sl.appendChild(h('option', { value: o, text: cat.options[o], selected: String(cur || '') === o })); });
        wrap.appendChild(sl);
        break;
      case 'toggle':
        wrap.appendChild(h('label', { class: 'chk' }, [
          h('input', { type: 'checkbox', checked: cur !== false, on: { change: function (e) { set(e.target.checked); } } }),
          h('span', { text: 'Sí, mostrar' })
        ]));
        break;
      case 'box':
        var b = Object.assign({ t: '', r: '', b: '', l: '' }, cur || {});
        var boxv = has ? Object.assign({}, b) : { t: '', r: '', b: '', l: '' };
        /* margen y relleno: px, %, vw, vh, rem o em (el grosor del borde, solo px) */
        var conUnidad = p === 'margen' || p === 'relleno';
        var bu = conUnidad && has && b.u ? b.u : 'px';
        function guardarBox() {
          var o = { t: boxv.t, r: boxv.r, b: boxv.b, l: boxv.l };
          if (bu !== 'px') o.u = bu;
          set(o);
        }
        var g = h('div', { class: 'box4' + (conUnidad ? ' withunit' : '') });
        var iguales = has && b.t !== '' && b.t === b.r && b.t === b.b && b.t === b.l;
        var ins = [];
        [['t', 'Arriba'], ['r', 'Derecha'], ['b', 'Abajo'], ['l', 'Izquierda']].forEach(function (sd) {
          var inp = h('input', { type: 'number', step: 'any', 'aria-label': cat.label + ' ' + sd[1].toLowerCase(), value: has ? b[sd[0]] : '', placeholder: has ? '' : String(b[sd[0]]), on: { input: function (e) {
            var x = e.target.value === '' ? '' : Number(e.target.value);
            if (iguales) { ['t', 'r', 'b', 'l'].forEach(function (z, i) { boxv[z] = x; ins[i].value = e.target.value; }); }
            else boxv[sd[0]] = x;
            guardarBox();
          } } });
          ins.push(inp);
          g.appendChild(h('label', {}, [h('small', { text: sd[1] }), inp]));
        });
        var lnk = h('button', { type: 'button', class: 'boxlink' + (iguales ? ' on' : ''), title: 'Mismo valor en los 4 lados', 'aria-pressed': String(iguales), on: { click: function () {
          iguales = !iguales;
          lnk.classList.toggle('on', iguales);
          lnk.setAttribute('aria-pressed', String(iguales));
          if (iguales && ins[0].value !== '') { ins[0].dispatchEvent(new Event('input')); }
        } } }, ['🔗']);
        g.appendChild(lnk);
        if (conUnidad) {
          var bsel = h('select', { class: 'unit', 'aria-label': 'Unidad de ' + cat.label.toLowerCase(), on: { change: function (e) {
            bu = e.target.value;
            try { localStorage.setItem('cmsBoxUnit', bu); } catch (er) { /* sin almacenamiento */ }
            if (['t', 'r', 'b', 'l'].some(function (z) { return boxv[z] !== ''; })) guardarBox();
          } } });
          /* si todavia no tiene valor, arranca con la ultima unidad que se uso */
          if (!has) { try { bu = localStorage.getItem('cmsBoxUnit') || 'px'; } catch (er) { /* sin almacenamiento */ } }
          ['px', '%', 'vw', 'vh', 'rem', 'em'].forEach(function (u) { bsel.appendChild(h('option', { value: u, text: u, selected: u === bu })); });
          g.appendChild(bsel);
        }
        wrap.appendChild(g);
        wrap.appendChild(h('small', { class: 'muted', text: conUnidad
          ? (has ? 'Vacío = como está.' : 'Ahora (en px): ' + [b.t, b.r, b.b, b.l].join(' · ') + '. Vacío = como está.')
          : 'En píxeles. Vacío = como está.' }));
        break;
      case 'image':
        var thumb = h('img', { class: 'thumb', src: cur || '', alt: '' });
        var url = h('input', { type: 'text', value: has ? cur : '', placeholder: 'Pegá una URL o subí una foto', on: { change: function (e) { thumb.src = e.target.value; set(e.target.value.trim()); } } });
        var file = h('input', { type: 'file', accept: 'image/*', on: { change: function (e) {
          var f = e.target.files[0];
          if (!f) return;
          toast('Subiendo…');
          upload(f).then(function (u) { url.value = u; thumb.src = u; set(u); toast('Imagen lista ✔'); })
            .catch(function (er) { toast(er.message, true); });
        } } });
        wrap.appendChild(thumb);
        wrap.appendChild(h('div', { class: 'row wrap' }, [
          h('button', { type: 'button', class: 'btn small', on: { click: function () { window.CMSMedios.elegir().then(function (l) { if (l[0]) { url.value = l[0].url; thumb.src = l[0].url; set(l[0].url); } }); } } }, ['Elegir de la biblioteca']),
          h('label', { class: 'btn small upload', title: 'La foto se guarda en ' + window.CMSMedios.sitio() }, ['Subir foto', file])]));
        wrap.appendChild(url);
        break;
    }
    if (reset) wrap.appendChild(reset);
    Array.prototype.forEach.call(wrap.querySelectorAll('input,select,textarea'), function (x) {
      if (!x.getAttribute('aria-label')) x.setAttribute('aria-label', cat.label);
    });
    return wrap;
  }

  /* ===== Listas de bloques ===== */

  function items(L) {
    var it = (S.content[L] && S.content[L]._items) || S.lists[L] || [];
    return JSON.parse(JSON.stringify(it));
  }

  function newId() { return 'c' + Math.random().toString(36).replace(/[^a-z0-9]/g, '').slice(0, 6); }

  /**
   * Recorre las partes guardadas que pertenecen a un bloque de la lista.
   * El sufijo de la copia va al final ("4.3.1@c1"); lo de adentro puede tener
   * antes los suyos (un logo copiado: "4.3.1.0.2@c9@c1"). fn recibe la clave
   * sin el sufijo de este bloque.
   */
  function eachKeyOf(L, it, fn) {
    var pre = L + '.' + it.src;
    var ids = {};
    items(L).forEach(function (x) { if (x.id) ids[x.id] = 1; });
    Object.keys(S.content).forEach(function (k) {
      var m = k.match(/^((?:g-[a-z0-9]+\/)?[\d.]+)((?:@[a-z0-9]+)*)$/);
      if (!m || !(m[1] === pre || m[1].indexOf(pre + '.') === 0)) return;
      var suf = m[2] ? m[2].slice(1).split('@') : [];
      var ult = suf.length ? suf[suf.length - 1] : '';
      if (it.id) { if (ult === it.id) fn(k, k.slice(0, k.length - it.id.length - 1)); }
      else if (!ids[ult]) fn(k, k);
    });
  }

  function itemOp(L, pos, op, msg, to) {
    if (String(L).indexOf('@') > 0) {
      toast('Esta lista está dentro de una sección copiada: se ordena igual que en la original. Cambiala desde la sección original.', true);
      return;
    }
    var arr = items(L);
    var it = arr[pos];
    if (!it) return;
    if (op === 'move') { if (to == null || to === pos || to < 0 || to >= arr.length) return; arr.splice(to, 0, arr.splice(pos, 1)[0]); }
    else if (op === 'up') { if (pos === 0) return; arr.splice(pos - 1, 0, arr.splice(pos, 1)[0]); }
    else if (op === 'down') { if (pos >= arr.length - 1) return; arr.splice(pos + 1, 0, arr.splice(pos, 1)[0]); }
    else if (op === 'dup') {
      var id = newId();
      arr.splice(pos + 1, 0, { src: it.src, id: id });
      /* la copia arranca con los mismos textos y fotos que el original */
      eachKeyOf(L, it, function (k, b) { S.content[b + '@' + id] = JSON.parse(JSON.stringify(S.content[k])); });
    } else if (op === 'add') {
      var id2 = newId();
      eachKeyOf(L, it, function (k, b) { S.content[b + '@' + id2] = JSON.parse(JSON.stringify(S.content[k])); });
      if (to == null) { arr.push({ src: it.src, id: id2 }); toast('Sección agregada al final ✔ (falta Publicar)'); }
      else { arr.splice(to + 1, 0, { src: it.src, id: id2 }); toast('Sección agregada ✔ (falta Publicar)'); }
    } else if (op === 'del') {
      if (arr.length < 2) { toast('Tiene que quedar al menos un bloque', true); return; }
      if (!confirm(msg || '¿Borrar este bloque?')) return;
      arr.splice(pos, 1);
      if (it.id) eachKeyOf(L, it, function (k) { delete S.content[k]; });
    } else return;
    if (!S.content[L]) S.content[L] = {};
    S.content[L]._items = arr;
    setDirty(true);
    S.sel = null;
    render();
    /* se muestra el bloque que cambio de lugar o el nuevo (la lista entera no se elige:
       en la de secciones seria toda la pagina) */
    var donde = { up: pos - 1, down: pos + 1, move: to, dup: pos + 1, add: to == null ? arr.length - 1 : to + 1, del: Math.min(pos, arr.length - 1) }[op];
    S.scrollItem = { list: L, pos: donde };
    refresh(S.view === 'main' && L !== S.sectionsKey ? L : null);
  }

  function itemButtons(L, pos, total) {
    return h('div', { class: 'itembtns' }, [
      h('button', { class: 'btn small', title: 'Subir', disabled: pos === 0, on: { click: function () { itemOp(L, pos, 'up'); } } }, ['↑']),
      h('button', { class: 'btn small', title: 'Bajar', disabled: pos >= total - 1, on: { click: function () { itemOp(L, pos, 'down'); } } }, ['↓']),
      h('button', { class: 'btn small', title: 'Duplicar', on: { click: function () { itemOp(L, pos, 'dup'); } } }, ['⧉']),
      h('button', { class: 'btn small danger', title: 'Borrar', disabled: total < 2, on: { click: function () { itemOp(L, pos, 'del'); } } }, ['🗑'])
    ]);
  }

  /** Cuando se elige algo que esta dentro de un bloque de una lista. */
  function itemCard(item) {
    var total = items(item.list).length;
    return h('div', { class: 'card listcard' }, [
      h('span', { text: 'En la lista: ' + (item.pos + 1) + ' de ' + total }),
      itemButtons(item.list, item.pos, total)
    ]);
  }

  /** El contenedor de la lista: todos sus bloques con sus botones. */
  /** Lo que muestra cada bloque de la lista en la vista previa (para nombrarlo). */
  function itemEls(L) {
    var out = [];
    try {
      var doc = frame.contentDocument;
      Array.prototype.forEach.call(doc.querySelectorAll('[data-cms-list="' + L + '"]'), function (el) {
        out[parseInt(el.getAttribute('data-cms-item'), 10)] = el;
      });
    } catch (e) { /* la vista previa todavia no cargo */ }
    return out;
  }

  function listManager(L) {
    var arr = items(L);
    var els = itemEls(L);
    var esSec = L === S.sectionsKey;
    var esMenu = !esSec && els.some(function (el) { return el && (el.tagName === 'A' || el.querySelector('a')); });
    var box = h('div', { class: 'field' }, [h('span', { text: (esSec ? 'Secciones' : esMenu ? 'Links de la lista' : 'Bloques de la lista') + ' (' + arr.length + ')' })]);
    arr.forEach(function (it, pos) {
      var el = els[pos];
      /* textContent y no innerText: el menu suele estar escondido y ahi innerText viene vacio */
      var txt = esSec ? sectionName(el, pos) : el ? (el.textContent.replace(/\s+/g, ' ').trim() || (el.querySelector('img') || {}).alt || '') : '';
      box.appendChild(h('div', { class: 'itemrow', on: {
        /* al pasar el mouse se marca en la pagina todo lo que abarca */
        mouseenter: function () { tell({ cmd: 'sechover', list: L, pos: pos }); },
        mouseleave: function () { tell({ cmd: 'sechover' }); }
      } }, [
        h('button', { class: 'link itemname', title: 'Editar este', on: { click: function () {
          /* se busca de nuevo: la vista previa se pudo haber recargado */
          var now = itemEls(L)[pos];
          var ed = now ? (now.hasAttribute('data-cms-on') ? now : now.querySelector('[data-cms-on]')) : null;
          if (ed) tell({ cmd: 'select', k: ed.getAttribute('data-cms-k'), tell: true, scroll: true });
          else toast('Este bloque no tiene nada editable adentro', true);
        } } }, [(txt ? txt.slice(0, 32) : 'Bloque ' + (pos + 1)) + (it.id ? ' (copia)' : '')]),
        itemButtons(L, pos, arr.length)
      ]));
    });
    box.appendChild(h('small', { class: 'muted', text: esSec
      ? 'Pasá el mouse por una sección para ver en la página todo lo que abarca (marco celeste). Para arrastrarlas o agregar una en el medio: 🧱 Secciones.'
      : esMenu
      ? 'Para sumar una página: duplicá un link y después tocalo para cambiarle el texto y elegir a qué página va. Para sacarla: 🗑.'
      : 'Para cambiar el texto o la foto de un bloque, tocá su nombre o hacé clic adentro de él en la página.' }));
    return box;
  }

  /* ===== Nueva página ===== */

  function slugify(s) {
    return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
      .split('/').map(function (x) { return x.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); })
      .filter(Boolean).join('/');
  }

  function renderNewPage() {
    side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: '＋ Nueva página' }),
      h('p', { class: 'muted', html: 'Se crea como <b>copia de otra página</b>: mismo diseño, mismo menú y pie, y las mismas partes editables. Después le cambiás los textos y las fotos.' })
    ]));
    var from = h('select');
    Array.prototype.forEach.call(pageSel.options, function (o) {
      if (!S.pages[o.value] || /^404/.test(o.value)) return;
      from.appendChild(h('option', { value: o.value, text: o.textContent.replace(/^🔒 /, ''), selected: o.value === S.page }));
    });
    var title = h('input', { type: 'text', placeholder: 'Ej: Nuevo caso de estudio' });
    var slug = h('input', { type: 'text', placeholder: 'ej: hospitality-branding/nuevo-caso' });
    var tocado = false;
    /* la direccion arranca en la misma carpeta que la pagina de base */
    function carpeta() { var u = (S.pages[from.value] || {}).url || ''; u = u.replace(S.site, '').replace(/\/$/, ''); return u.indexOf('/') > 0 ? u.slice(0, u.lastIndexOf('/') + 1) : ''; }
    function sugerir() { if (!tocado) slug.value = carpeta() + slugify(title.value); prev.textContent = S.site + (slugify(slug.value) || '…') + '/'; }
    var prev = h('code', { text: '' });
    title.addEventListener('input', sugerir);
    from.addEventListener('change', sugerir);
    slug.addEventListener('input', function () { tocado = true; prev.textContent = S.site + (slugify(slug.value) || '…') + '/'; });
    var btn = h('button', { class: 'btn primary', on: { click: function () {
      if (!title.value.trim()) { toast('Poné un título', true); return; }
      if (sinGuardar() && !confirm('Hay cambios sin guardar en la página actual que se van a perder. ¿Seguir?')) return;
      btn.disabled = true;
      api('create_page', { from: from.value, title: title.value, slug: slugify(slug.value), draft: borr.checked }).then(function (d) {
        done(borr.checked ? 'Página creada en borrador ✔ (activala cuando esté lista)' : 'Página creada y publicada ✔');
        S.page = d.page;
        S.view = 'main';
        fillPages(d.pages);
      }).catch(function (e) { toast(e.message, true); btn.disabled = false; });
    } } }, ['Crear página']);
    var borr = h('input', { type: 'checkbox', checked: true });
    side.appendChild(h('div', { class: 'card' }, [
      h('label', { class: 'field' }, [h('span', { text: 'Copiar de' }), from]),
      h('label', { class: 'field' }, [h('span', { text: 'Título (el de la pestaña del navegador)' }), title]),
      h('label', { class: 'field' }, [h('span', { text: 'Dirección' }), slug, h('small', { class: 'muted' }, ['Va a quedar en: ', prev])]),
      h('label', { class: 'switch' }, [borr, h('span', { text: 'Crear como borrador (no se ve hasta activarla)' })]),
      btn,
      h('p', { class: 'muted', text: 'Para que aparezca en el menú: abrí el módulo Menú, duplicá un link y elegí la página nueva.' })
    ]));
    sugerir();
    side.appendChild(h('div', { class: 'card' }, [h('button', { class: 'btn', on: { click: function () { S.view = 'pages'; render(); } } }, ['← Volver a Páginas'])]));
  }

  /* ===== Administrador de páginas ===== */

  function renderPages() {
    var keys = Array.prototype.map.call(pageSel.options, function (o) { return o.value; }).filter(function (k) { return S.pages[k]; });
    var activas = keys.filter(function (k) { return !S.pages[k].draft; }).length;
    side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: 'Páginas' }),
      h('p', { class: 'muted', text: activas + ' publicadas · ' + (keys.length - activas) + ' en borrador' })
    ]));
    side.appendChild(h('div', { class: 'card' }, [
      h('button', { class: 'btn primary', on: { click: function () { S.view = 'newpage'; render(); } } }, ['＋ Nueva página'])
    ]));
    var filtro = h('input', { type: 'text', placeholder: '🔍 Buscar página…', class: 'pfilter' });
    var lista = h('div', { class: 'plist' });
    function pintar() {
      lista.innerHTML = '';
      var q = filtro.value.toLowerCase();
      keys.filter(function (k) { return !q || pageName(k).toLowerCase().indexOf(q) >= 0; }).forEach(function (k) {
        var p = S.pages[k];
        var fija = esFija(k);
        lista.appendChild(h('div', { class: 'pitem' + (p.draft ? ' is-draft' : '') + (k === S.page ? ' current' : '') }, [
          h('div', { class: 'pmain' }, [
            h('b', { text: pageName(k).replace(/  — BORRADOR$/, '').split('  ·  ')[0] }),
            h('small', { class: 'muted', text: (String(p.title || '').split(/\s[|\-–]\s/)[0]).slice(0, 60) })
          ]),
          h('span', { class: 'badge ' + (p.draft ? 'b-draft' : 'b-live'), text: p.draft ? 'Borrador' : 'Publicada' }),
          h('div', { class: 'pact' }, [
            h('button', { class: 'btn small', title: 'Abrir en el editor', on: { click: function () {
              if (sinGuardar() && k !== S.page && !confirm('Hay cambios sin guardar. ¿Salir igual?')) return;
              S.page = k; pageSel.value = k; loadPage();
            } } }, ['✎ Editar']),
            esDueno() ? h('button', { class: 'btn small', title: 'Título, descripción y foto para Google y redes', on: { click: function () { abrirMeta(k); } } }, ['🔎 Metadatos']) : null,
            p.draft ? null : h('a', { class: 'btn small', href: p.url || (S.site + k), target: '_blank', rel: 'noopener', title: 'Ver publicada' }, ['↗']),
            fija ? null : h('button', { class: 'btn small', title: p.draft ? 'Publicarla en el sitio' : 'Sacarla del sitio sin borrarla', on: { click: function () {
              setStatus(k, p.draft ? 'active' : 'draft').then(function (ok) { if (ok) { fillPages(S.pages); S.view = 'pages'; render(); } });
            } } }, [p.draft ? '▶ Activar' : '⏸ Borrador']),
            fija ? null : h('button', { class: 'btn small danger', title: 'Borrar', on: { click: function () {
              deletePage(k).then(function (pages) { if (pages) { fillPages(pages); S.view = 'pages'; render(); } });
            } } }, ['🗑'])
          ])
        ]));
      });
    }
    filtro.addEventListener('input', pintar);
    side.appendChild(h('div', { class: 'card' }, [filtro, lista]));
    pintar();
    side.appendChild(h('div', { class: 'card' }, [
      h('p', { class: 'muted small', html: '<b>Borrador</b>: la página sale del sitio pero se puede seguir editando. <b>Activar</b>: se publica con lo último guardado. La de inicio y la de error no se pueden pasar a borrador ni borrar.' }),
      h('button', { class: 'btn', on: { click: function () { S.view = S.editor ? 'main' : 'inicio'; render(); } } }, [S.editor ? '← Volver al editor' : '← Volver al inicio'])
    ]));
  }

  /* ===== Metadatos: cómo sale el sitio en Google y al compartir ===== */

  function abrirMeta(k) { S.metaPag = k; S.view = 'metadatos'; render(); }

  function renderMetadatos() {
    if (S.metaPag && S.pages[S.metaPag]) return renderMetaPagina(S.metaPag);
    side.appendChild(encabezado('Metadatos', 'Con qué título, descripción y foto sale cada página en Google y al compartir el link. Nada cambia hasta que lo edites.'));
    var gen = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    var pags = h('div', { class: 'card' });
    side.appendChild(gen); side.appendChild(pags);

    function pintar(d) {
      var g = d.general, ini = d.inicio || {};
      gen.innerHTML = ''; pags.innerHTML = '';
      gen.appendChild(h('h4', { text: 'General: vale para todo el sitio' }));
      var t = campoMeta(gen, 'Texto al final de los títulos', g.title, 'Se suma al final de cada título (ej. «Honorarios | Tu marca»). Si el título ya lo dice, no se repite.', 'Ej: ' + (ini.site_name || S.name || 'Tu marca'));
      var de = campoMeta(gen, 'Descripción general', g.description, 'Se usa solo en las páginas que no tienen descripción. En cada página podés elegir sumarla al final.', '', true);
      var n = campoMeta(gen, 'Nombre del sitio al compartir', g.site_name || ini.site_name, '', '');
      var f = fotoMeta(gen, 'Foto general al compartir', g.og_image || ini.og_image, 'Se usa en las páginas sin foto o que hoy usan la misma que el Inicio. Ideal: 1200 × 630.');
      var b = h('button', { class: 'btn primary', on: { click: function () {
        b.disabled = true;
        api('save_meta_general', { meta: { title: t.value, description: de.value,
          site_name: n.value.trim() === (ini.site_name || '') ? '' : n.value, og_image: f.value.trim() === (ini.og_image || '') ? '' : f.value } })
          .then(function (r) { done('General guardado ✔ · ' + (r.cambiaron ? 'cambió en ' + r.cambiaron + (r.cambiaron === 1 ? ' página' : ' páginas') : 'ninguna página cambió')); pintar(r); })
          .catch(function (e) { toast(e.message, true); b.disabled = false; });
      } } }, ['Guardar y publicar lo general']);
      gen.appendChild(h('div', { class: 'row' }, [b]));

      pags.appendChild(h('h4', { text: 'Cada página' }));
      var veces = { title: {}, description: {} };
      Object.keys(d.paginas).forEach(function (k) { ['title', 'description'].forEach(function (c) { var x = d.paginas[k].final[c]; if (x) veces[c][x] = (veces[c][x] || 0) + 1; }); });
      Array.prototype.map.call(pageSel.options, function (o) { return o.value; }).filter(function (k) { return d.paginas[k]; }).forEach(function (k) {
        var x = d.paginas[k].final, av = [];
        if (!x.title) av.push('sin título'); else if (veces.title[x.title] > 1) av.push('título repetido en ' + veces.title[x.title] + ' páginas');
        if (!x.description) av.push('sin descripción'); else if (veces.description[x.description] > 1) av.push('descripción repetida en ' + veces.description[x.description] + ' páginas');
        pags.appendChild(h('div', { class: 'metafila' }, [
          h('div', {}, [h('small', { class: 'muted', text: pageName(k).replace(/^🔒 /, '').split('  ·  ')[0] + (Object.keys(d.paginas[k].propio).length ? ' · editada' : '') }),
            h('b', { text: x.title || '(sin título)' }), h('span', { class: 'muted', text: x.description || '(sin descripción)' }),
            av.length ? h('small', { class: 'metaaviso', text: '⚠ ' + av.join(' · ') }) : null]),
          h('button', { class: 'btn small', on: { click: function () { abrirMeta(k); } } }, ['Editar'])
        ]));
      });
    }
    api('meta_todo').then(pintar).catch(function (e) { gen.innerHTML = ''; gen.appendChild(h('p', { class: 'error', text: e.message })); });
  }

  function campoMeta(card, etq, valor, ayuda, ejemplo, largo, ideal) {
    var i = largo ? h('textarea', { rows: 3, placeholder: ejemplo || '' }) : h('input', { type: 'text', placeholder: ejemplo || '' });
    i.value = valor || '';
    var cuenta = h('small', { class: 'muted' });
    function contar() { cuenta.textContent = ideal ? i.value.length + ' letras · Google muestra unas ' + ideal + (i.value.length > ideal ? ': lo que sobra se corta' : '') : ''; }
    i.addEventListener('input', contar); contar();
    card.appendChild(h('label', { class: 'field' }, [h('span', { text: etq }), i, ideal ? cuenta : null, ayuda ? h('small', { class: 'muted', text: ayuda }) : null]));
    return i;
  }

  function fotoMeta(card, etq, valor, ayuda) {
    var img = h('img', { class: 'thumb', alt: '' });
    var url = h('input', { type: 'text', placeholder: 'Pegá una dirección o subí una foto' });
    url.value = valor || '';
    function ver() { img.style.display = url.value ? '' : 'none'; if (url.value) img.src = url.value; }
    url.addEventListener('change', ver); ver();
    var file = h('input', { type: 'file', accept: 'image/*', on: { change: function () {
      if (!file.files[0]) return;
      toast('Subiendo…');
      upload(file.files[0]).then(function (u) { url.value = u; ver(); toast('Foto subida a ' + window.CMSMedios.sitio() + ' ✔ (falta guardar)'); }).catch(function (e) { toast(e.message, true); });
    } } });
    card.appendChild(h('div', { class: 'field' }, [h('span', { text: etq }), img, h('label', { class: 'btn small upload', title: 'La foto se guarda en ' + window.CMSMedios.sitio() }, ['Subir foto', file]), url, ayuda ? h('small', { class: 'muted', text: ayuda }) : null]));
    return url;
  }

  function renderMetaPagina(k) {
    function volver() { S.metaPag = null; render(); }
    side.appendChild(encabezado('Metadatos de «' + pageName(k).replace(/^🔒 /, '').split('  ·  ')[0].replace(/^🏠 /, '') + '»', 'Lo que ves cargado es lo que sale hoy. Cambiá solo lo que quieras.', [h('button', { class: 'btn', on: { click: volver } }, ['← General y todas las páginas'])]));
    var card = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    side.appendChild(card);
    function pintar(d) {
      var s = d.sitio, p = d.propio, g = d.general;
      card.innerHTML = '';
      function val(c) { return p[c] !== undefined ? p[c] : s[c]; }
      var ver = h('div', { class: 'metagoogle' }), vu = h('small', { text: d.url }), vt = h('b'), vd = h('span');
      ver.appendChild(vu); ver.appendChild(vt); ver.appendChild(vd);
      card.appendChild(h('h4', { text: 'Así se ve en Google' })); card.appendChild(ver);

      var t = campoMeta(card, 'Título', val('title'), '', '', false, 60);
      var solo = h('input', { type: 'checkbox', checked: !p.titulo_solo });
      if (g.title) card.appendChild(h('label', { class: 'chk' }, [solo, h('span', { text: 'Sumarle lo general al final: «' + g.title + '»' })]));
      var de = campoMeta(card, 'Descripción', val('description'), g.description && !s.description ? 'Vacía: se usa la descripción general.' : '', '', true, 155);
      var suma = h('input', { type: 'checkbox', checked: !!p.descripcion_sumar });
      if (g.description) card.appendChild(h('label', { class: 'chk' }, [suma, h('span', { text: 'Sumarle la descripción general al final' })]));

      card.appendChild(h('h4', { text: 'Al compartir el link (WhatsApp, Facebook, LinkedIn)' }));
      var ot = campoMeta(card, 'Título al compartir', val('og_title'), 'Si hoy es igual al de Google, cambia junto con ese.');
      var od = campoMeta(card, 'Texto al compartir', val('og_description'), '', '', true);
      var generalFoto = d.final.og_image !== s.og_image && p.og_image === undefined;
      var f = fotoMeta(card, 'Foto al compartir', d.final.og_image, generalFoto ? 'Hoy usa la foto general. Subí otra para reemplazarla solo en esta página.' : 'Ideal: 1200 × 630.');
      var fotoAntes = f.value;

      /* mismo texto en Google y al compartir: se escribe una sola vez */
      [[t, ot], [de, od]].forEach(function (x) {
        var juntos = x[0].value === x[1].value, antes = x[0].value;
        x[0].addEventListener('input', function () { if (juntos && x[1].value === antes) x[1].value = x[0].value; antes = x[0].value; });
      });
      function mas(a, b, sep) { return !a || !b || a.toLowerCase().indexOf(b.toLowerCase()) >= 0 ? a : a + sep + b; }
      function pinta() {
        var a = t.value.trim() || s.title, b = de.value.trim() || s.description || g.description || '';
        if (g.title && solo.checked) a = mas(a, g.title, ' | ');
        if (g.description && suma.checked) b = mas(b, g.description, ' ');
        vt.textContent = a.length > 62 ? a.slice(0, 60) + '…' : (a || '(sin título)');
        vd.textContent = b.length > 160 ? b.slice(0, 157) + '…' : (b || '(sin descripción: Google elige un pedazo del texto)');
      }
      [t, de].forEach(function (x) { x.addEventListener('input', pinta); }); [solo, suma].forEach(function (x) { x.addEventListener('change', pinta); }); pinta();

      function guardar(meta, msg) {
        b.disabled = true;
        api('save_meta', { page: k, meta: meta }).then(function (r) { done(msg); pintar(r); }).catch(function (e) { toast(e.message, true); b.disabled = false; });
      }
      var b = h('button', { class: 'btn primary', on: { click: function () {
        guardar({ title: t.value, description: de.value, og_title: ot.value, og_description: od.value,
          /* la foto general no se copia a la pagina: si despues cambia la general, cambia aca */
          og_image: generalFoto && f.value === fotoAntes ? '' : f.value,
          titulo_solo: !!g.title && !solo.checked || (!g.title && !!p.titulo_solo), descripcion_sumar: suma.checked }, 'Metadatos publicados ✔');
      } } }, ['Guardar y publicar']);
      card.appendChild(h('div', { class: 'row' }, [b, Object.keys(p).length ? h('button', { class: 'btn', on: { click: function () {
        if (confirm('¿Volver los metadatos de esta página a como venían en el sitio?')) guardar({}, 'Volvió a lo del sitio ✔');
      } } }, ['↺ Volver a lo del sitio']) : null]));
    }
    api('meta', { page: k }).then(pintar).catch(function (e) { card.innerHTML = ''; card.appendChild(h('p', { class: 'error', text: e.message })); });
  }

  /* ===== Configuración central ===== */

  /* código en todas las páginas: Analytics, Tag Manager, píxeles */
  function siteCodeCard() {
    var head = h('textarea', { class: 'code', rows: 8, spellcheck: 'false', placeholder: '<!-- Google Tag Manager -->\n<script>…</script>' });
    var body = h('textarea', { class: 'code', rows: 3, spellcheck: 'false', placeholder: '<noscript>…</noscript>' });
    var card = h('div', { class: 'card' }, [
      h('h4', { text: '📊 Código en todas las páginas' }),
      h('p', { class: 'muted small', text: 'Google Analytics, Tag Manager, Meta Pixel… Se agrega a todas las páginas al publicar. Pegalo tal cual te lo da cada herramienta.' }),
      h('label', { class: 'field' }, [h('span', { text: 'Dentro de <head>' }), head]),
      h('label', { class: 'field' }, [h('span', { text: 'Al principio de <body>' }), body])
    ]);
    var btn = h('button', { class: 'btn primary', on: { click: function () {
      if (!confirm('Se va a volver a publicar todo el sitio con este código. ¿Seguir?')) return;
      btn.disabled = true; toast('Publicando todas las páginas…');
      api('save_site_code', { head: head.value, body: body.value })
        .then(function (r) { done('Código guardado y ' + r.pages + ' páginas publicadas ✔'); })
        .catch(function (e) { toast(e.message, true); })
        .then(function () { btn.disabled = false; });
    } } }, ['Guardar y publicar']);
    card.appendChild(btn);
    api('site_code').then(function (d) { head.value = d.head || ''; body.value = d.body || ''; }).catch(function () {});
    return card;
  }

  function renderSettings() {
    S.volverA = 'settings';
    side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: '⚙ Configuración' }),
      h('p', { class: 'muted', text: 'Vos podés editar todo siempre. Acá elegís qué páginas y qué partes pueden cambiar los usuarios que son «Admin de contenidos».' })
    ]));
    var box = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    side.appendChild(box);
    side.appendChild(siteCodeCard());
    api('overview').then(function (d) {
      if (!box.isConnected) return;   /* la pantalla se volvió a armar mientras tanto */
      box.innerHTML = '';
      var pages = Array.isArray(d.pages) ? {} : d.pages;
      var chk = {};

      /* 1. paginas */
      box.appendChild(h('h4', { text: '1. Páginas' }));
      var todas = h('input', { type: 'checkbox', checked: true, title: 'Elegir todas', on: { change: function (e) { Object.keys(chk).forEach(function (p) { chk[p].sel.checked = e.target.checked; }); } } });
      var tabla = h('div', { class: 'ptable' }, [
        h('div', { class: 'prow head' }, [todas, h('span', { text: 'Página (tildá las que querés tocar abajo)' }), h('span', { text: 'Cliente la edita' })])
      ]);
      var orden = Array.prototype.map.call(pageSel.options, function (o) { return o.value; }).filter(function (p) { return pages[p]; });
      Object.keys(pages).forEach(function (p) { if (orden.indexOf(p) < 0) orden.push(p); });
      orden.forEach(function (p) {
        var x = pages[p];
        var sel = h('input', { type: 'checkbox', checked: true });
        var open = h('input', { type: 'checkbox', checked: !x.locked, on: { change: function (e) {
          var o = {}; o[p] = !e.target.checked;
          api('set_locked', { locked: o }).then(function () {
            if (S.pages[p]) S.pages[p].locked = !e.target.checked;
            done(e.target.checked ? 'El cliente ya puede editarla ✔' : 'Página bloqueada para el cliente 🔒');
          }).catch(function (er) { toast(er.message, true); e.target.checked = !e.target.checked; });
        } } });
        chk[p] = { sel: sel, open: open };
        tabla.appendChild(h('div', { class: 'prow' }, [
          h('label', { class: 'chk' }, [sel]),
          h('span', {}, [h('b', { text: pageName(p).replace(/^🔒 /, '').split('  ·  ')[0] }), h('br'),
            h('small', { class: 'muted', text: (x.parts ? x.parts + ' partes editables' : 'nada habilitado todavía') + (x.created ? ' · creada desde el panel' : '') })]),
          h('label', { class: 'chk' }, [open])
        ]));
      });
      box.appendChild(tabla);

      /* 2. que se habilita */
      box.appendChild(h('h4', { text: '2. ¿Qué pueden editar los admins de contenidos?' }));
      var tipos = { texto: h('input', { type: 'checkbox', checked: true }), imagen: h('input', { type: 'checkbox', checked: true }), enlace: h('input', { type: 'checkbox', checked: true }), bloque: h('input', { type: 'checkbox', checked: true }) };
      box.appendChild(h('div', { class: 'props' }, [
        h('label', { class: 'chk' }, [tipos.texto, h('span', { text: 'Textos (títulos y párrafos)' })]),
        h('label', { class: 'chk' }, [tipos.imagen, h('span', { text: 'Imágenes' })]),
        h('label', { class: 'chk' }, [tipos.enlace, h('span', { text: 'Botones y links' })]),
        h('label', { class: 'chk' }, [tipos.bloque, h('span', { text: 'Estructura: listas (logos, tarjetas) para agregar y sacar, secciones y espacios' })])
      ]));
      var donde = h('select', {}, [
        h('option', { value: 'pagina', text: 'Solo el contenido de cada página' }),
        h('option', { value: 'todo', text: 'El contenido y también los módulos (encabezado, menú, pie)' }),
        h('option', { value: 'comunes', text: 'Solo los módulos (encabezado, menú, pie)' })
      ]);
      box.appendChild(h('label', { class: 'field' }, [h('span', { text: 'Dónde' }), donde]));

      function elegidas() { return Object.keys(chk).filter(function (p) { return chk[p].sel.checked; }); }
      var bAll = h('button', { class: 'btn primary', on: { click: function () {
        var ps = elegidas();
        var ts = Object.keys(tipos).filter(function (t) { return tipos[t].checked; });
        if (!ps.length || !ts.length) { toast('Elegí al menos una página y un tipo', true); return; }
        if (!confirm('Se van a habilitar todos los ' + ts.length + ' tipos elegidos en ' + ps.length + ' páginas. Lo que ya estaba habilitado no se toca. ¿Seguir?')) return;
        bAll.disabled = true; toast('Habilitando…');
        api('enable_all', { pages: ps, types: ts, where: donde.value }).then(function (r) {
          done('Listo: ' + r.added + ' partes nuevas habilitadas ✔');
          loadPage(); S.view = 'settings'; render();
        }).catch(function (e) { toast(e.message, true); }).then(function () { bAll.disabled = false; });
      } } }, ['✔ Habilitar todo en las páginas elegidas']);
      var bNone = h('button', { class: 'btn small danger', on: { click: function () {
        var ps = elegidas();
        if (!ps.length) return;
        if (!confirm('¿Deshabilitar TODO lo editable de ' + ps.length + ' páginas?\n\nLas páginas vuelven a verse como el original. Lo que se cargó no se borra: si después volvés a habilitar, reaparece. El menú y el pie no se tocan.')) return;
        api('disable_all', { pages: ps }).then(function () { done('Deshabilitado ✔'); loadPage(); S.view = 'settings'; render(); })
          .catch(function (e) { toast(e.message, true); });
      } } }, ['Deshabilitar todo en las elegidas']);
      box.appendChild(h('div', { class: 'row' }, [bAll]));
      box.appendChild(h('div', { class: 'row' }, [bNone]));

      /* 3. partes comunes */
      var gs = Array.isArray(d.globals) ? {} : d.globals;
      var gbox = h('div', { class: 'card' }, [h('h4', { text: '3. Módulos (encabezado, menú, pie…)' })]);
      var ids = Object.keys(gs);
      if (!ids.length) gbox.appendChild(h('p', { class: 'muted', html: 'Todavía ninguno. Se crean desde <b>Editor visual → 🧩 Módulos</b>.' }));
      ids.forEach(function (id) {
        gbox.appendChild(h('div', { class: 'urow' }, [h('b', { text: '🌐 ' + gs[id].label }), h('span', { class: 'muted', text: gs[id].parts + ' partes · ' + gs[id].sig })]));
      });
      side.appendChild(gbox);

      /* 4. GitHub */
      var llave = h('input', { type: 'password', autocomplete: 'new-password', spellcheck: 'false', placeholder: 'github_pat_…' });
      var dondeLl = h('input', { type: 'text', spellcheck: 'false', placeholder: S.git ? S.git.repo + '#' + S.git.branch : 'usuario/repositorio#main' });
      var central = S.git && S.git.central;
      var bLlave = h('button', { class: 'btn primary', on: { click: function () {
        if (!llave.value.trim()) { toast('Pegá la llave primero', true); return; }
        bLlave.disabled = true; toast('Probando la llave con GitHub…');
        api('git_llave', { llave: llave.value, donde: dondeLl.value }).then(function (r) { llave.value = ''; S.git = r.git; done('Llave guardada: ya se puede editar ✔'); render(); })
          .catch(function (e) { toast(e.message, true); }).then(function () { bLlave.disabled = false; });
      } } }, ['Guardar llave']);
      var cambiar = function (accion, datos, ok) {
        api(accion, datos).then(function (r) { S.git = r.git; done(ok); render(); }).catch(function (e) { toast(e.message, true); render(); });
      };
      var elegir = central && S.git.destinos.length > 1 ? h('select', { on: { change: function () { cambiar('git_donde', { donde: elegir.value }, 'Desde ahora se guarda ahí ✔'); } } },
        S.git.destinos.map(function (d) { var o = h('option', { value: d, text: d.replace('#', ' · rama ') }); o.selected = d === S.git.repo + '#' + S.git.branch; return o; })) : null;
      var bSacar = h('button', { class: 'btn', on: { click: function () {
        if (confirm('¿Sacar la llave propia? El sitio pasa a guardar con la de Site Control, si está prendido ahí.')) cambiar('git_llave', { llave: '' }, 'Llave sacada ✔');
      } } }, ['Sacar la llave propia']);
      side.appendChild(h('div', { class: 'card' }, [
        h('h4', { text: '4. Copia en GitHub' }),
        S.literal === 'git'
          ? h('p', { class: 'muted', text: S.git ? 'Cada cambio del editor se guarda en ' + S.git.repo + ' (rama ' + S.git.branch + ') ' + (central ? 'con la llave de Site Control' : 'con una llave propia de este sitio') + ', y la publicación de siempre lo trae al sitio.' : 'El editor todavía no puede guardar. Prendelo en Site Control → este sitio → Guardar en GitHub, o pegá acá una llave propia.' })
          : S.git
          ? h('p', { class: 'muted', text: 'Cada vez que se guarda se hace un commit en ' + S.git.repo + ' (rama ' + S.git.branch + ').' })
          : h('p', { class: 'muted', html: 'Desactivado. Para activarlo, completá <code>git_repo</code> y <code>git_token</code> en <code>cms/config.php</code> del servidor.' }),
        elegir ? h('label', { class: 'field' }, [h('span', { text: 'Dónde se guarda' }), elegir]) : null,
        S.literal === 'git' ? h('details', { open: S.git ? null : 'open' }, [
          h('summary', { class: 'muted', text: S.git && !central ? 'Cambiar o sacar la llave propia' : 'Usar una llave propia (opcional)' }),
          h('p', { class: 'muted', text: 'Solo si este sitio tiene que guardar con otra llave o en otro repositorio. Tiene que ser el repositorio desde donde se publica el sitio: si no, los cambios no se ven.' }),
          h('label', { class: 'field' }, [h('span', { text: 'Repositorio y rama (vacío = el de siempre)' }), dondeLl]),
          h('label', { class: 'field' }, [h('span', { text: 'Llave de GitHub' }), llave]),
          h('div', { class: 'row' }, [bLlave, S.git && !central ? bSacar : null])
        ]) : null
      ]));

      /* 5. usuarios y mantenimiento */
      var bScan = h('button', { class: 'btn', title: 'Si subiste o cambiaste archivos .html por FTP', on: { click: function () { doScan(bScan); } } }, ['🔎 Buscar páginas nuevas o cambiadas']);
      var bUpd = h('button', { class: 'btn', title: 'Baja la última versión del CMS. No toca contenidos, usuarios ni fotos', on: { click: function () { doUpdate(bUpd); } } }, ['⟳ Actualizar el CMS']);
      side.appendChild(h('div', { class: 'card' }, [
        h('h4', { text: '5. Usuarios y mantenimiento' }),
        h('div', { class: 'stack' }, [
          h('button', { class: 'btn', on: { click: function () { S.view = 'users'; render(); } } }, ['👥 Usuarios']),
          h('button', { class: 'btn', title: 'Formularios, y los que vengan: se instalan y desinstalan acá', on: { click: function () { S.view = 'modulos'; render(); } } }, ['🧩 Módulos']),
          (S.modulos || []).indexOf('formularios') >= 0 ? h('button', { class: 'btn', on: { click: function () { S.view = 'form'; render(); } } }, ['✉ Formulario de contacto']) : null,
          (S.modulos || []).indexOf('variables') >= 0 ? h('button', { class: 'btn', on: { click: function () { S.view = 'variables'; render(); } } }, ['🔤 Variables']) : null,
          (S.propios || []).length ? h('div', { class: 'muted', style: 'font-size:12px;margin-top:6px', text: 'Propios de este sitio' }) : null,
          h('div', { class: 'stack' }, (S.propios || []).map(function (m) {
            return h('button', { class: 'btn', title: m.descripcion, on: { click: function () { S.view = 'propio'; S.propio = m.id; render(); } } }, [m.icono + ' ' + m.nombre]);
          })),
          (S.modulos || []).indexOf('blog') >= 0 ? h('button', { class: 'btn', on: { click: function () { S.view = 'blog'; render(); } } }, ['📝 Blog']) : null,
          (S.modulos || []).indexOf('estadisticas') >= 0 ? h('button', { class: 'btn', on: { click: function () { S.view = 'estadisticas'; render(); } } }, ['📊 Estadísticas']) : null,
          (S.modulos || []).indexOf('robots') >= 0 ? h('button', { class: 'btn', on: { click: function () { S.view = 'robots'; render(); } } }, ['🤖 Robots']) : null,
          bScan, bUpd
        ])
      ]));
    }).catch(function (e) { box.innerHTML = ''; box.appendChild(h('p', { class: 'error', text: e.message })); });
    side.appendChild(h('div', { class: 'card' }, [h('button', { class: 'btn', on: { click: function () { S.view = S.editor ? 'main' : 'inicio'; render(); } } }, [S.editor ? '← Volver al editor' : '← Volver al inicio'])]));
  }

  /* ===== Variables: {{nombre}} en los textos, se cambia al publicar ===== */

  function renderVariables() {
    side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: 'Variables' }),
      h('p', { class: 'muted', text: 'Escribí {{nombre}} en cualquier texto del sitio (ej. {{precio_clase}} o {{telefono}}). En el editor se ve así; en el sitio publicado aparece el valor. {{precio_numero}} sale solo: los números de {{precio}}. Al guardar se vuelven a publicar todas las páginas.' })
    ]));
    var box = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    side.appendChild(box);
    side.appendChild(h('div', { class: 'card' }, [volverBtn()]));

    function dibujar(datos) {
      box.innerHTML = '';
      var usos = datos.usos || {};
      var filas = [];
      var lista = h('div', { class: 'stack' });
      function fila(v) {
        var n = h('input', { type: 'text', value: v.nombre || '', placeholder: 'nombre (ej. precio_clase)' });
        var val = h('input', { type: 'text', value: v.valor || '', placeholder: 'valor (ej. $ 15.000). Podés usar un enlace <a href="/ofertas/">…</a>' });
        var nota = h('input', { type: 'text', value: v.nota || '', placeholder: 'para qué es (opcional)' });
        var donde = usos[v.nombre] ? 'Se usa en: ' + usos[v.nombre].join(', ') : (v.nombre ? 'Todavía no se usa en ninguna página' : '');
        var f = { n: n, val: val, nota: nota };
        var el = h('div', { class: 'card' }, [
          h('label', { class: 'field' }, [h('span', { text: 'Nombre' }), n]),
          h('label', { class: 'field' }, [h('span', { text: 'Valor' }), val, donde ? h('small', { class: 'muted', text: donde }) : null]),
          h('label', { class: 'field' }, [h('span', { text: 'Nota' }), nota]),
          h('button', { class: 'btn', title: 'Quitar esta variable', on: { click: function () { filas.splice(filas.indexOf(f), 1); lista.removeChild(el); } } }, ['✕ Quitar'])
        ]);
        filas.push(f); lista.appendChild(el);
      }
      (datos.variables || []).forEach(fila);
      if (!(datos.variables || []).length) fila({});
      box.appendChild(lista);
      box.appendChild(h('button', { class: 'btn', on: { click: function () { fila({}); } } }, ['+ Agregar variable']));
      var bSave = h('button', { class: 'btn primary', on: { click: function () {
        bSave.disabled = true;
        api('variables_save', { variables: filas.map(function (f) { return { nombre: f.n.value, valor: f.val.value, nota: f.nota.value }; }) })
          .then(function (r) { toast('Guardado ✔ (' + r.republicadas + ' páginas publicadas de nuevo)'); dibujar(r); })
          .catch(function (e) { toast(e.message, true); }).then(function () { bSave.disabled = false; });
      } } }, ['Guardar y publicar']);
      box.appendChild(bSave);
    }
    api('variables_get').then(dibujar).catch(function (e) { box.innerHTML = ''; box.appendChild(h('p', { class: 'error', text: e.message })); });
  }

  /* ===== Formulario de contacto: a quién se manda, remitente y SMTP ===== */

  function renderForm() {
    side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: 'Formulario de contacto' }),
      h('p', { class: 'muted', text: 'A quién llegan los mensajes del sitio y desde qué casilla salen. Cada mensaje queda guardado acá abajo aunque el mail falle.' })
    ]));
    var box = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    side.appendChild(box);
    side.appendChild(h('div', { class: 'card' }, [volverBtn()]));

    function inp(type, val, ph) { return h('input', { type: type, value: val == null ? '' : String(val), placeholder: ph || '' }); }
    function fld(label, el, help) {
      return h('label', { class: 'field' }, [h('span', { text: label }), el, help ? h('small', { class: 'muted', text: help }) : null]);
    }

    api('form_get').then(function (c) {
      box.innerHTML = '';
      var to = inp('text', (c.to || []).join(', '), 'nombre@tudominio.com');
      var cc = inp('text', (c.cc || []).join(', '), 'opcional');
      var bcc = inp('text', (c.bcc || []).join(', '), 'opcional');
      var fromE = inp('email', c.from_email, 'contacto@tudominio.com');
      var fromN = inp('text', c.from_name, 'Nombre del sitio');
      var subj = inp('text', c.subject, 'Nuevo mensaje de {name}');
      var thanks = inp('text', c.thanks, '');
      var smtpOn = h('input', { type: 'checkbox', checked: !!c.smtp_on });
      var host = inp('text', c.smtp_host, 'smtp.hostinger.com');
      var port = inp('number', c.smtp_port, '465');
      var sec = h('select', {}, [
        h('option', { value: 'ssl', text: 'SSL (puerto 465)' }),
        h('option', { value: 'tls', text: 'STARTTLS (puerto 587)' }),
        h('option', { value: 'none', text: 'Sin cifrar (no recomendado)' })
      ]);
      sec.value = c.smtp_secure || 'ssl';
      sec.addEventListener('change', function () { if (sec.value === 'ssl') port.value = 465; else if (sec.value === 'tls') port.value = 587; });
      var user = inp('text', c.smtp_user, 'contacto@tudominio.com');
      var pass = inp('password', '', c.smtp_pass_set ? '•••••••• (guardada; escribí otra para cambiarla)' : 'contraseña de la casilla');
      pass.setAttribute('autocomplete', 'new-password');
      var smtpBox = h('div', { class: 'stack' }, [
        fld('Servidor', host), fld('Seguridad', sec), fld('Puerto', port),
        fld('Usuario', user, 'Normalmente la misma casilla del remitente.'), fld('Contraseña', pass)
      ]);
      function syncSmtp() { smtpBox.style.display = smtpOn.checked ? '' : 'none'; }
      smtpOn.addEventListener('change', syncSmtp); syncSmtp();

      box.appendChild(h('h4', { text: '¿A quién le llega?' }));
      box.appendChild(fld('Para', to, 'Uno o varios, separados por coma.'));
      box.appendChild(fld('Copia (CC)', cc));
      box.appendChild(fld('Copia oculta (CCO)', bcc));
      box.appendChild(h('h4', { text: '¿Desde dónde sale?' }));
      box.appendChild(fld('Email del remitente', fromE, 'Tiene que ser una casilla de tu dominio. "Responder" le contesta directo a quien escribió.'));
      box.appendChild(fld('Nombre del remitente', fromN));
      box.appendChild(fld('Asunto', subj, 'Podés usar {name}, {brand} y {email}.'));
      box.appendChild(fld('Mensaje que ve el visitante al enviar', thanks));
      box.appendChild(h('h4', { text: 'Servidor de envío' }));
      box.appendChild(h('label', { class: 'chk' }, [smtpOn, h('span', { text: 'Enviar por SMTP (recomendado: llega mejor y no cae en spam)' })]));
      box.appendChild(h('p', { class: 'muted', text: 'Si está apagado, se envía con el correo del hosting, como lo hacía WordPress.' }));
      box.appendChild(smtpBox);

      var bSave = h('button', { class: 'btn primary', on: { click: function () {
        bSave.disabled = true;
        api('form_save', { form: {
          to: to.value, cc: cc.value, bcc: bcc.value, from_email: fromE.value, from_name: fromN.value,
          subject: subj.value, thanks: thanks.value, smtp_on: smtpOn.checked, smtp_host: host.value,
          smtp_port: port.value, smtp_secure: sec.value, smtp_user: user.value, smtp_pass: pass.value
        } }).then(function () { toast('Guardado ✔'); render(); })
          .catch(function (e) { toast(e.message, true); }).then(function () { bSave.disabled = false; });
      } } }, ['Guardar']);
      var bTest = h('button', { class: 'btn', title: 'Manda un mail de prueba con lo guardado', on: { click: function () {
        bTest.disabled = true; toast('Enviando prueba…');
        api('form_test').then(function (r) { toast('Prueba enviada a ' + r.to.join(', ') + ' ✔'); })
          .catch(function (e) { toast(e.message, true); }).then(function () { bTest.disabled = false; });
      } } }, ['✉ Enviar prueba']);
      box.appendChild(h('div', { class: 'row' }, [bSave, bTest]));
      box.appendChild(h('p', { class: 'muted', text: 'La prueba usa lo guardado: guardá primero si cambiaste algo.' }));

      var leads = h('div', { class: 'card' }, [h('h4', { text: 'Últimos mensajes recibidos' })]);
      if (!(c.leads || []).length) leads.appendChild(h('p', { class: 'muted', text: 'Todavía ninguno.' }));
      (c.leads || []).forEach(function (l) {
        leads.appendChild(h('div', { class: 'urow' }, [
          h('span', {}, [h('b', { text: l.name }), h('br'), h('small', { class: 'muted', text: l.email + ' · ' + l.date })]),
          h('span', { class: l.sent ? 'muted' : 'error', title: l.error || '', text: l.sent ? '✔ enviado' : '⚠ no salió el mail' })
        ]));
      });
      side.insertBefore(leads, box.nextSibling);
    }).catch(function (e) { box.innerHTML = ''; box.appendChild(h('p', { class: 'error', text: e.message })); });
  }
  /* ===== Módulos: instalar y desinstalar (los mismos de la base, versión para sitios simples) ===== */

  function renderModulos() {
    side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: 'Módulos' }),
      h('p', { class: 'muted', text: 'Funciones que este sitio puede tener o no. Vienen con el CMS y se actualizan con él. Desinstalar guarda una copia de sus datos y los borra.' })
    ]));
    var box = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    side.appendChild(box);
    side.appendChild(h('div', { class: 'card' }, [volverBtn()]));

    function pintar(lista) {
      box.innerHTML = '';
      if (!lista.length) { box.appendChild(h('p', { class: 'muted', text: 'Esta versión del CMS todavía no trae módulos.' })); return; }
      S.modulos = lista.filter(function (m) { return m.instalado; }).map(function (m) { return m.id; });
      lista.forEach(function (m) {
        var b = h('button', { class: 'btn' + (m.instalado ? '' : ' primary'), on: { click: function () {
          if (m.instalado && !confirm('¿Desinstalar ' + m.nombre + '? Se guarda una copia de sus datos y se borran.')) return;
          b.disabled = true;
          api('modulo_cambiar', { id: m.id, instalar: !m.instalado }).then(function (r) {
            toast(m.instalado ? m.nombre + ' desinstalado' + (r.copia ? ' (copia en data/backups/' + r.copia + ')' : '') : m.nombre + ' instalado');
            if (r.aviso) toast(r.aviso);
            pintar(r.modulos);
          }).catch(function (e) { b.disabled = false; toast(e.message, true); });
        } } }, [m.instalado ? 'Desinstalar' : 'Instalar']);
        box.appendChild(h('div', { class: 'stack' }, [
          h('h4', { text: m.nombre + (m.instalado ? ' ✓' : '') }),
          h('p', { class: 'muted', text: m.descripcion }),
          b
        ]));
      });
    }
    api('modulos_lista').then(pintar).catch(function (e) { box.innerHTML = ''; box.appendChild(h('p', { class: 'error', text: e.message })); });
  }


  /* ===== Estadísticas y Robots: resumen de los últimos días ===== */

  function renderResumen(id) {
    var esRob = id === 'robots';
    location.href = esRob ? 'modulos/robots/informe/' : 'modulos/estadisticas/panel.php'; /* sección con el mismo menú */
    return;
    side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: esRob ? 'Robots' : 'Estadísticas' }),
      h('p', { class: 'muted', text: esRob ? 'Robots de buscadores e IA que leen el sitio, y personas que llegan desde una IA o un buscador.' : 'Personas que visitaron el sitio (sin cookies; los robots no cuentan).' })
    ]));
    var sel = h('select', {}, [7, 30, 90].map(function (n) { return h('option', { value: String(n), text: 'Últimos ' + n + ' días' }); }));
    sel.value = '30';
    var box = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    side.appendChild(h('div', { class: 'card' }, [sel]));
    side.appendChild(box);
    side.appendChild(h('div', { class: 'card' }, [volverBtn()]));

    function lista(titulo, obj) {
      var ks = Object.keys(obj || {});
      if (!ks.length) return null;
      return h('div', {}, [h('h4', { text: titulo }), h('table', { style: 'width:100%;font-size:13px' }, ks.map(function (k) {
        return h('tr', {}, [h('td', { text: k, style: 'word-break:break-all;padding:2px 6px 2px 0' }), h('td', { text: String(obj[k]), style: 'text-align:right' })]);
      }))]);
    }
    function barras(porDia, campo) {
      var dias = Object.keys(porDia || {});
      var vals = dias.map(function (d) { var v = porDia[d]; return typeof v === 'number' ? v : (v[campo] || 0); });
      var max = Math.max.apply(null, vals.concat([1]));
      return h('div', { style: 'display:flex;align-items:flex-end;gap:1px;height:60px;margin:8px 0' }, vals.map(function (v, i) {
        return h('div', { title: dias[i] + ': ' + v, style: 'flex:1;background:#4f7cff;min-height:1px;height:' + Math.round(v / max * 100) + '%' });
      }));
    }
    function cargar() {
      api('modulo_resumen', { id: id, dias: +sel.value }).then(function (r) {
        box.innerHTML = '';
        if (esRob) {
          box.appendChild(h('p', { html: '<b>' + r.total + '</b> visitas anotadas' }));
          box.appendChild(h('p', {}, [h('a', { class: 'btn', href: 'modulos/robots/informe/', target: '_blank', text: '📈 Informe completo (robots uno por uno, Search Console, Bing, bitácora)' })]));
          box.appendChild(barras(r.por_dia));
          if (r.sitio_php) box.appendChild(h('p', { class: 'muted', text: 'Sitio en PHP: se anota desde el encabezado común (anotar.php).' }));
          [['De dónde', r.familias], ['Quiénes', r.quien], ['Páginas más leídas', r.paginas], ['Errores que encontraron', r.errores]].forEach(function (x) { var e = lista(x[0], x[1]); if (e) box.appendChild(e); });
          if ((r.ultimas || []).length) box.appendChild(lista('Últimas visitas', r.ultimas.reduce(function (o, u) { o[u[0] + ' · ' + u[1] + ' · ' + u[2]] = u[3]; return o; }, {})));
        } else {
          box.appendChild(h('p', { html: '<b>' + (r.usuarios != null ? r.usuarios : r.personas) + '</b> usuarios · ' + r.vistas + ' vistas · hoy ' + r.hoy.personas + (r.ahora ? ' · <b>' + r.ahora + '</b> sesiones en el sitio ahora' : '') + (r.contactos ? ' · ' + r.contactos + ' contactos' : '') }));
          box.appendChild(h('p', {}, [h('a', { class: 'btn', href: 'modulos/estadisticas/panel.php', target: '_blank', text: '📈 Informe completo (recorridos, fuentes, contactos)' })]));
          box.appendChild(barras(r.por_dia, 'personas'));
          [['Páginas más vistas', r.paginas], ['De dónde vienen', r.origenes], ['Celular o compu', r.dispositivos]].forEach(function (x) { var e = lista(x[0], x[1]); if (e) box.appendChild(e); });
        }
      }).catch(function (e) { box.innerHTML = ''; box.appendChild(h('p', { class: 'error', text: e.message })); });
    }
    sel.addEventListener('change', cargar);
    cargar();
    if (esRob && S.user && S.user.role === 'super') side.insertBefore(archivosRobots(), side.lastChild);
  }

  /* Robots → robots.txt, sitemap.xml, llms.txt e IndexNow, armados solos con las páginas del sitio */
  function archivosRobots() {
    var box = h('div', { class: 'card' }, [h('h3', { text: 'Archivos para buscadores e IA' }), h('p', { class: 'muted', text: 'Cargando…' })]);
    function area(valor, filas, ph) { var t = h('textarea', { rows: String(filas), placeholder: ph || '', style: 'width:100%' }); t.value = valor || ''; return t; }
    function pintar(r) {
      var a = r.ajustes, e = r.estado;
      box.innerHTML = '';
      box.appendChild(h('h3', { text: 'Archivos para buscadores e IA' }));
      box.appendChild(h('p', { class: 'muted', text: 'robots.txt, sitemap.xml, llms.txt y llms-full.txt se arman solos con las ' + r.paginas + ' páginas del sitio. Si el sitio ya tiene uno propio, se usa el suyo. Al publicar una página se avisa a Bing (IndexNow).' }));
      box.appendChild(h('table', { style: 'width:100%;font-size:13px;margin:6px 0' }, Object.keys(e).map(function (n) {
        var txt = e[n] === 'cms' ? 'lo arma el CMS' : e[n] === 'propio' ? 'archivo propio del sitio' : 'apagado';
        return h('tr', {}, [h('td', {}, [e[n] === 'nadie' ? h('span', { text: n }) : h('a', { href: '/' + n, target: '_blank', text: n })]), h('td', { text: txt, style: 'text-align:right' })]);
      })));
      var prender = h('button', { class: 'btn', on: { click: function () { mandar({ prender: !a.archivos }); } } }, [a.archivos ? 'Apagar' : 'Prender']);
      box.appendChild(h('p', {}, [prender]));
      var nombre = h('input', { type: 'text', placeholder: 'Nombre del sitio (si no, el título de la portada)', style: 'width:100%' }); nombre.value = a.nombre || '';
      var pres = area(a.presentacion, 2, 'Qué es el sitio, en una o dos líneas');
      var datos = area(a.datos, 5, 'Datos clave, uno por renglón. Ej: Precio: USD {{precio}}');
      var bloq = area((a.bloquear || []).join('\n'), 2, 'Carpetas que los robots no leen, una por renglón (ej. /privado/)');
      var excl = area((a.excluir || []).join('\n'), 2, 'Páginas que no van al sitemap, una por renglón (ej. /gracias.html)');
      var ia = h('input', { type: 'checkbox' }); ia.checked = !!a.entrenar_ia;
      var inx = h('input', { type: 'checkbox' }); inx.checked = !!a.indexnow;
      [h('label', { text: 'Nombre' }), nombre, h('label', { text: 'Presentación (llms.txt)' }), pres, h('label', { text: 'Datos clave (llms.txt, acepta {{variables}})' }), datos,
       h('label', { text: 'No leer' }), bloq, h('label', { text: 'Fuera del sitemap' }), excl,
       h('label', {}, [ia, ' Dejar que las IA aprendan del sitio (ai-train)']), h('label', {}, [inx, ' Avisar a Bing al publicar (IndexNow)']),
       h('p', {}, [h('button', { class: 'btn primary', on: { click: function () {
         mandar({ ajustes: { nombre: nombre.value, presentacion: pres.value, datos: datos.value, bloquear: bloq.value, excluir: excl.value, entrenar_ia: ia.checked, indexnow: inx.checked } });
       } } }, ['Guardar'])])].forEach(function (x) { box.appendChild(x); });
      if (r.aviso) box.appendChild(h('p', { class: 'muted', text: r.aviso }));
    }
    function mandar(datos) {
      api('robots_archivos', datos || {}).then(pintar).catch(function (err) { box.appendChild(h('p', { class: 'error', text: err.message })); });
    }
    mandar();
    return box;
  }

  /* ===== Módulos propios del sitio (cms-propio/<id>): su pantalla se abre dentro del panel ===== */

  function renderPropio() {
    var m = (S.propios || []).filter(function (x) { return x.id === S.propio; })[0];
    if (!m) { S.view = 'settings'; return render(); }
    location.href = m.pantalla; /* se abre con el mismo menú (cms/marco.php), no dentro de esta página */
  }

  /** Encabezado de sección, como el del Panel de Exxit: título, bajada y acciones. */
  function encabezado(titulo, bajada, acciones) {
    return h('div', { class: 'penc' }, [h('div', {}, [h('h2', { text: titulo }), bajada ? h('p', { class: 'muted', text: bajada }) : null].filter(Boolean)),
      h('div', { class: 'penc-acc' }, acciones || [])]);
  }

  /** Botón para volver a donde se vino: el Inicio o Configuración. */
  function volverBtn() {
    var aInicio = S.volverA !== 'settings' || !S.user || S.user.role !== 'super';
    return h('button', { class: 'btn', on: { click: function () { S.view = aInicio ? 'inicio' : 'settings'; render(); } } }, [aInicio ? '← Volver al inicio' : '← Volver a Configuración']);
  }

  /* ===== Inicio: todo lo que tiene este sitio, en tarjetas ===== */

  /* Íconos de trazo de un color (como el Panel de Exxit) */
  var ICONOS = {
    inicio: 'M3 11l9-7 9 7M5 10v10h14V10M10 20v-6h4v6',
    editor: 'M4 20h4L19 9l-4-4L4 16v4zM14 6l4 4',
    paginas: 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6',
    marca: 'M12 3a9 9 0 1 0 0 18c1.5 0 2-1 2-2s-.7-1.3-.7-2.3c0-1 .8-1.7 1.9-1.7H17a4 4 0 0 0 4-4c0-4.4-4-8-9-8zM7.5 12h.01M9.5 7.5h.01M14.5 7.5h.01',
    estadisticas: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
    robots: 'M12 4v3M7 7h10a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2zM9 12h.01M15 12h.01M9 16h6',
    blog: 'M5 4h14v16H5zM9 8h6M9 12h6M9 16h4',
    medios: 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15.5 9.5h.01',
    form: 'M4 6h16v12H4zM4 7l8 6 8-6',
    variables: 'M8 4c-2 0-3 1-3 3v2c0 1-1 2-2 2 1 0 2 1 2 2v2c0 2 1 3 3 3M16 4c2 0 3 1 3 3v2c0 1 1 2 2 2-1 0-2 1-2 2v2c0 2-1 3-3 3',
    metadatos: 'M20 13l-7 7a2 2 0 0 1-2.8 0L3 12.8V4h8.8l8.2 8.2zM7.5 8.5h.01',
    propio: 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
    modulos: 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM16.5 13v7M13 16.5h7',
    integraciones: 'M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.7 5.7l1-1',
    mcp: 'M9 7V3M15 7V3M6 7h12v4a6 6 0 0 1-12 0zM12 17v4',
    users: 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM22 19v-1a4 4 0 0 0-3-3.9M16 4.1a3 3 0 0 1 0 5.8',
    settings: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z'
  };
  function icono(id) {
    var ns = 'http://www.w3.org/2000/svg', svg = document.createElementNS(ns, 'svg'), p = document.createElementNS(ns, 'path');
    svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('class', 'pic');
    p.setAttribute('d', String(id).indexOf('trazo:') === 0 ? String(id).slice(6) : (ICONOS[id] || ICONOS.propio)); svg.appendChild(p);
    return svg;
  }

  /* Vistas que son del editor visual (se ven con la página y la barra del editor) */
  var VISTAS_EDITOR = ['main', 'modules', 'nav', 'library', 'sections'];
  function seccionDeVista(v) {
    if (VISTAS_EDITOR.indexOf(v) >= 0) return 'editor';
    if (v === 'pages' || v === 'newpage') return 'paginas';
    if (v === 'propio') return 'propio-' + S.propio;
    return v;
  }

  /** Todas las secciones del panel, por grupo (como el menú de Exxit). Mismo orden en el menú y en el Inicio. */
  function secciones() {
    /* La lista sale del servidor (cms_panel_secciones en marco.php): la misma en este menú, en el Inicio y en las
       pantallas de módulos y propias, que se abren como una sección más (con el mismo menú), nunca dentro de otra. */
    return (S.secciones || []).map(function (x) {
      var fn = x.vista
        ? function () { S.volverA = 'inicio'; S.metaPag = null; S.view = x.vista; S.paso = true; render(); }
        : function () { location.href = x.link; };
      return { grupo: x.grupo, id: x.id, ic: x.ic, titulo: x.titulo, desc: x.desc, ir: fn };
    });
  }

  /** En las secciones, los títulos van sin emojis (regla del Panel de Exxit: solo íconos de trazo). */
  function sinEmojis() {
    Array.prototype.forEach.call(side.querySelectorAll('.intro h2, .card h4'), function (t) {
      if (t.firstChild && t.firstChild.nodeName.toLowerCase() === 'svg') t.firstChild.remove();
      if (t.firstChild && t.firstChild.nodeType === 3) t.firstChild.nodeValue = t.firstChild.nodeValue.replace(/^[^\p{L}\p{N}]+/u, '');
    });
  }

  function pintarMenu() {
    var nav = document.getElementById('pmenu');
    if (!nav) return;
    var act = seccionDeVista(S.view), grupo = '', ul = null;
    nav.innerHTML = '';
    var actual = secciones().filter(function (x) { return x.id === act; })[0];
    /* en el celular el menú es un botón que lo despliega (en la compu el botón no se ve) */
    var boton = h('button', { type: 'button', class: 'pmenu-boton', 'aria-expanded': 'false', on: { click: function () {
      nav.classList.toggle('abierto'); boton.setAttribute('aria-expanded', String(nav.classList.contains('abierto')));
    } } }, [icono('trazo:M4 6h16M4 12h16M4 18h16'), h('span', { text: 'Menú' }), h('span', { class: 'pmb-act', text: actual ? actual.titulo : '' }), (function () { var f = icono('trazo:M6 9l6 6 6-6'); f.setAttribute('class', 'pic pmb-fle'); return f; })()]);
    nav.classList.remove('abierto');
    nav.appendChild(boton);
    /* en la compu: plegar el menu para ganar lugar (lo maneja el script de cms_marco_cabecera) */
    nav.appendChild(h('button', { type: 'button', class: 'pplegar', title: 'Plegar o desplegar el menú', 'aria-expanded': String(!document.documentElement.classList.contains('menu-plegado')) }, [icono('trazo:M11 6l-6 6 6 6M19 6l-6 6 6 6'), h('span', { text: 'Plegar menú' })]));
    /* categorias desplegables (las abre y cierra el script de cms_marco_cabecera): arranca abierta la de la pantalla actual */
    var abierto = (actual || secciones()[0] || {}).grupo;
    secciones().forEach(function (x) {
      if (x.grupo !== grupo) { grupo = x.grupo; nav.appendChild(h('button', { type: 'button', class: 'pgrupo', 'aria-expanded': String(grupo === abierto) }, [h('span', { text: grupo }), icono('trazo:M6 9l6 6 6-6')])); ul = h('ul'); nav.appendChild(ul); }
      var b = h('button', { type: 'button', 'data-id': x.id, class: 'pnav-it' + (x.id === act ? ' on' : ''), title: x.titulo + ': ' + x.desc, on: { click: x.ir } }, [icono(x.ic), h('span', { text: x.titulo })]);
      if (x.id === act) b.setAttribute('aria-current', 'page');
      ul.appendChild(h('li', {}, [b]));
    });
  }

  /** Abre la sección del link (#estadisticas, #robots, #editor…), así se puede recargar o pasar el link. */
  function vistaDelHash() {
    var id = decodeURIComponent(location.hash.replace('#', ''));
    if (id === 'editar') id = 'editor';
    var x = secciones().filter(function (s) { return s.id === id; })[0];
    if (x) { x.ir(); return true; }
    return false;
  }

  /* "atrás" y "adelante" del navegador o del teléfono */
  window.addEventListener('popstate', function () {
    var id = decodeURIComponent(location.hash.replace('#', ''));
    if (S.secciones && id && id !== seccionDeVista(S.view)) vistaDelHash();
  });

  function renderInicio() {
    S.volverA = 'inicio';
    side.appendChild(encabezado('Inicio', S.editor ? 'Elegí qué querés hacer. Todo está también en el menú.' : 'Las páginas de este sitio se arman con un programa, así que se cambian desde su repositorio. Acá está todo lo demás.'));
    if (window.CMSTablero) {
      var tablero = h('div');
      side.appendChild(tablero);
      window.CMSTablero.montar(tablero, api, h, function (id) { var x = secciones().filter(function (y) { return y.id === id; })[0]; if (x) x.ir(); });
      side.appendChild(h('h3', { class: 'tb-titulo', text: 'Qué podés hacer' }));
    }
    side.appendChild(h('div', { class: 'tarjetas' }, secciones().filter(function (x) { return x.id !== 'inicio'; }).map(function (x) {
      return h('button', { type: 'button', class: 'tarjeta', on: { click: x.ir } }, [h('span', { class: 'tic' }, [icono(x.ic)]), h('b', { text: x.titulo }), h('span', { class: 'muted', text: x.desc })]);
    })));
    if (window.CMSNotasSistema) window.CMSNotasSistema.lista(side);
  }

  /* ===== Blog (assets/notas.js) y Biblioteca de fotos (assets/medios.js) ===== */

  function renderBlog() {
    side.appendChild(encabezado('Blog', 'Escribí y publicá notas. Lo publicado se ve enseguida en el sitio.'));
    var caja = h('div', { class: 'nt-caja' });
    side.appendChild(caja);
    window.CMSNotas.vista(caja);
  }

  function renderMedios() {
    side.appendChild(encabezado('Fotos de ' + window.CMSMedios.sitio(), 'Todas las fotos de este sitio. Lo que subís acá se puede usar en sus notas y páginas.'));
    window.CMSMedios.vista(side);
  }

  /* ===== Usuarios ===== */

  function renderUsers() {
    side.appendChild(h('div', { class: 'intro' }, [
      h('h2', { text: 'Usuarios' }),
      h('p', { class: 'muted', html: '<b>Admin principal</b>: edita todo y crea usuarios.<br><b>Admin de contenidos</b>: solo cambia lo habilitado en Configuración.' })
    ]));
    var list = h('div', { class: 'card' }, [h('p', { class: 'muted', text: 'Cargando…' })]);
    side.appendChild(list);
    api('users').then(function (users) {
      list.innerHTML = '';
      users.forEach(function (u) {
        list.appendChild(h('div', { class: 'urow' }, [
          h('b', { text: u.username }),
          h('span', { class: 'muted', text: u.role === 'super' ? 'Admin principal' : 'Admin de contenidos' }),
          u.username === S.user.username ? null : h('button', { class: 'link', on: { click: function () {
            if (!confirm('¿Borrar a ' + u.username + '?')) return;
            api('delete_user', { username: u.username }).then(function () { toast('Borrado'); render(); }).catch(function (e) { toast(e.message, true); });
          } } }, ['borrar'])
        ]));
      });
    });

    var nu = h('input', { type: 'text', placeholder: 'usuario' });
    var np = h('input', { type: 'password', placeholder: 'contraseña (8 o más)' });
    var nr = h('select', {}, [h('option', { value: 'editor', text: 'Admin de contenidos' }), h('option', { value: 'super', text: 'Admin principal' })]);
    side.appendChild(h('div', { class: 'card' }, [
      h('h4', { text: 'Agregar usuario' }), nu, np, nr,
      h('button', { class: 'btn primary', on: { click: function () {
        api('add_user', { username: nu.value, password: np.value, role: nr.value })
          .then(function () { toast('Usuario creado ✔'); render(); })
          .catch(function (e) { toast(e.message, true); });
      } } }, ['Crear'])
    ]));
    var v = S.version || {};
    side.appendChild(h('div', { class: 'card' }, [
      h('h4', { text: 'Instalar en otro sitio' }),
      h('p', { class: 'muted', text: 'Bajá un solo archivo (instalar.php), subilo a la carpeta del index.html del otro sitio y abrilo en el navegador.' }),
      h('a', { class: 'btn', href: 'installer/descargar.php' }, ['⬇ Descargar instalador']),
      h('p', { class: 'muted', text: 'Versión instalada acá: ' + (v.sha ? v.sha.slice(0, 7) + (v.message ? ' · ' + v.message : '') : 'sin dato (tocá ⟳ Actualizar)') })
    ]));
    side.appendChild(h('div', { class: 'card' }, [volverBtn()]));
  }

  D.alCargar = readPalette;
  if (D.recordado()) D.pedido = true;
  window.CMSMedios.preparar({ api: api, h: h, toast: toast, csrf: CSRF });
  window.CMSNotas.preparar({ api: api, h: h, toast: toast, S: S });
  boot();
})();
