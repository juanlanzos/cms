/**
 * Modo diseño: computadora, tablet y celular a la vez, y mover y agrandar con el mouse.
 * Todo queda en el flujo de la página (nada con posición fija), así no se rompe en el celular.
 * Lo que se arrastra adentro de la página lo maneja frame.js; acá se reparten las órdenes entre las tres pantallas y se guarda.
 */
window.CMSDiseno = (function () {
  'use strict';

  var DEVS = [
    { id: 'd', nombre: 'Computadora', w: 1280, alto: 1500, peso: 1 },
    { id: 't', nombre: 'Tablet', w: 820, alto: 1500, peso: 1.05 },
    { id: 'm', nombre: 'Celular', w: 390, alto: 1150, peso: 1.4 }
  ];
  var X, stage, zoom = 0, listos = {}, medir = null;
  var D = { on: false, marcos: function () { return DEVS.map(function (d) { return d.f; }); } };
  function de(id) { return DEVS.filter(function (d) { return d.id === id; })[0]; }
  D.marco = function (id) { return de(id).f; };

  D.preparar = function (x) {
    X = x;
    stage = document.querySelector('.stage');
    DEVS[0].f = X.frame;
    window.addEventListener('resize', acomodar);
    if (window.ResizeObserver) new ResizeObserver(function () { if (D.on) { cancelAnimationFrame(medir); medir = requestAnimationFrame(acomodar); } }).observe(stage);
  };

  /* ---------- órdenes a las pantallas ---------- */

  D.recargando = function () { listos = {}; };
  function a(d, msg) { if (d.f && d.f.contentWindow) d.f.contentWindow.postMessage(Object.assign({ cms: 1 }, msg), location.origin); }
  D.decir = function (msg) {
    DEVS.forEach(function (d) {
      var activa = d.id === X.S.device;
      if (msg.cmd === 'step' && !activa) return;
      if (msg.cmd === 'restyle') a(d, Object.assign({}, msg, { device: d.id }));
      else if (msg.cmd === 'select' && !activa) a(d, { cmd: 'select', k: msg.k, scroll: !!msg.k });
      else a(d, msg);
    });
  };

  /** z: cuánto está achicada (para que las asas se vean siempre igual); act: la pantalla que se está usando. */
  function avisar(d) { a(d, { cmd: 'diseno', on: true, z: 1 / d.esc, act: d.id === X.S.device }); }

  /* Devuelve true si el mensaje ya quedó atendido acá. */
  D.mensaje = function (e) {
    var m = e.data, S = X.S;
    var d = DEVS.filter(function (x) { return x.f && x.f.contentWindow === e.source; })[0];
    if (!d) return true;
    if (m.type === 'ready') {
      avisar(d);
      if (S.clean) a(d, { cmd: 'clean', on: true });
      a(d, { cmd: 'markall', keys: Object.keys(S.schema) });
      a(d, { cmd: 'restyle', content: S.content, schema: S.schema, device: d.id });
      if (S.scrollItem) a(d, Object.assign({ cmd: 'reveal' }, S.scrollItem));
      if (S.scrollTo) a(d, { cmd: 'scrollto', g: S.scrollTo });
      var k = S.reselect || (S.sel && S.sel.k);
      if (k) a(d, { cmd: 'select', k: k, tell: d.id === S.device && !!S.reselect, scroll: true });
      /* lo que hay que mostrar al cargar se olvida cuando cargaron las tres */
      listos[d.id] = 1;
      if (Object.keys(listos).length === DEVS.length) { S.scrollItem = S.scrollTo = S.reselect = null; if (S.view === 'sections' || S.view === 'nav') X.render(); }
      if (d.id === 'd') D.alCargar();
      return true;
    }
    if (m.type === 'ver') { DEVS.forEach(function (x) { if (x !== d) a(x, { cmd: 'ver', k: m.k, f: m.f }); }); return true; }
    if (d.id !== S.device && /^(pick|ctx|dis|ordenar|key)$/.test(m.type)) X.elegirDev(d.id);
    if (m.type === 'dis') { cambio(m); return true; }
    if (m.type === 'ordenar') { ordenar(m); return true; }
    if (m.type === 'aviso') { X.toast(m.texto, true); return true; }
    if (m.type === 'pick' && !m.silencio) DEVS.forEach(function (x) { if (x !== d) a(x, { cmd: 'select', k: m.info ? m.info.k : null, scroll: !!m.info }); });
    return false;
  };

  /** Un cambio hecho con el mouse. vals: propiedad => valor (en margen y relleno, solo los lados que cambiaron, en px). */
  function cambio(m) {
    var S = X.S, k = m.k, s = S.schema[X.base(k)];
    if (!s) { X.sumarParte(m.info); s = S.schema[X.base(k)]; }
    if (!s) return;
    var props = X.editProps(s), c = S.content[k] = S.content[k] || {};
    var bolsa = c;
    if (S.device !== 'd') { var bk = S.device === 'm' ? '@m' : '@t'; bolsa = c[bk] = c[bk] || {}; }
    Object.keys(m.vals).forEach(function (p) {
      if (props.indexOf(p) < 0) return;
      var v = m.vals[p];
      if (v === null) { delete bolsa[p]; return; }
      if (typeof v === 'object') {
        var o = { t: '', r: '', b: '', l: '' }, ya = bolsa[p];
        /* si estaba en otra unidad, los demás lados pasan a px con lo que miden ahora */
        if (ya) ['t', 'r', 'b', 'l'].forEach(function (x) { if (ya[x] !== '' && ya[x] !== undefined) o[x] = ya.u && ya.u !== 'px' ? m.info.now[p][x] : ya[x]; });
        bolsa[p] = Object.assign(o, v);
      } else bolsa[p] = v;
    });
    D.decir({ cmd: 'apply', k: k, vals: c, content: S.content, schema: S.schema });
    if (m.fase !== 'fin') return;
    X.setDirty(true);
    S.sel = m.info;
    S.view = 'main';
    X.render();
  }

  /** Una parte cambió de lugar entre sus hermanas. */
  function ordenar(m) {
    var S = X.S, L = m.list, s = S.schema[L];
    if (!s || s.props.indexOf('lista') < 0) {
      if (!S.literal || !X.esDueno()) { X.toast('Esta parte no se puede mover de lugar desde acá', true); return; }
      if (!s) { X.sumarParte(m.padre); s = S.schema[L]; }
      if (!s) return;
      s.props = s.props.concat(['lista']);
      S.lists[L] = m.hijos.map(function (n) { return { src: n, id: '' }; });
    }
    X.itemOp(L, m.de, 'move', null, m.a);
    S.scrollItem = null;
    S.reselect = m.k;
  }

  /* ---------- las tres pantallas ---------- */

  D.cambiar = function (on) {
    var S = X.S, dev = S.device;
    if (on === D.on) return;
    D.on = on;
    var btn = document.getElementById('btnDiseno');
    btn.classList.toggle('on', on); btn.setAttribute('aria-pressed', String(on));
    try { localStorage.setItem('cmsDiseno', on ? '1' : ''); } catch (e) { /* sin almacenamiento */ }
    btn.querySelector('span').textContent = on ? 'Salir de Diseño' : 'Diseño';
    stage.classList.toggle('diseno', on);
    document.getElementById('app').classList.toggle('con-diseno', on);
    if (on) {
      DEVS.forEach(function (d) {
        if (!d.f) { d.f = X.h('iframe', { name: 'frame-' + d.id, title: 'Vista en ' + d.nombre.toLowerCase() }); stage.appendChild(d.f); }
        d.cartel = X.h('button', { type: 'button', class: 'dis-cartel', title: 'Ver esta pantalla grande', on: { click: function () { X.elegirDev(d.id); D.mostrar(d.id, true); } } }, [X.h('b', { text: d.nombre }), X.h('small', { text: d.w + ' px' })]);
        stage.appendChild(d.cartel);
      });
      D.barra = X.h('div', { class: 'dis-zoom', role: 'group', 'aria-label': 'Zoom' }, [
        X.h('button', { type: 'button', title: 'Alejar', on: { click: function () { poner((zoom || base()) / 1.25); } } }, ['−']),
        D.pct = X.h('span', { text: '' }),
        X.h('button', { type: 'button', title: 'Acercar', on: { click: function () { poner((zoom || base()) * 1.25); } } }, ['+']),
        X.h('button', { type: 'button', title: 'Ver las tres pantallas juntas', on: { click: function () { poner(0); } } }, ['Ver las tres'])
      ]);
      document.querySelector('.work').appendChild(D.barra);
      zoom = 0;
      acomodar();
    } else {
      DEVS.forEach(function (d, i) { if (d.cartel) d.cartel.remove(); if (i) { d.f.remove(); d.f = null; } else d.f.removeAttribute('style'); });
      D.barra.remove();
      X.usar(DEVS[0].f);
      a(DEVS[0], { cmd: 'diseno', on: false });
    }
    X.elegirDev(dev);
    if (!on) a(DEVS[0], { cmd: 'restyle', content: S.content, schema: S.schema, device: dev });
    X.refresh(S.sel ? S.sel.k : null);
    X.render();
  };
  D.recordado = function () { try { return localStorage.getItem('cmsDiseno') === '1' && window.innerWidth > 900; } catch (e) { return false; } };
  D.alCargar = function () {};

  var AIRE = 24, ARRIBA = 40;
  function base() { return Math.max(.12, (stage.clientWidth - AIRE * 4) / DEVS.reduce(function (t, d) { return t + d.w * d.peso; }, 0)); }
  function poner(z) { zoom = z ? Math.max(.15, Math.min(1.5, z)) : 0; acomodar(); }

  function acomodar() {
    if (!D.on || !stage.clientWidth) return;
    var z = zoom || base(), x = AIRE;
    var alto = stage.clientHeight - ARRIBA - AIRE;
    DEVS.forEach(function (d) {
      d.esc = Math.min(1, z * d.peso);
      var hh = Math.min(d.alto, alto / d.esc);
      d.x = x;
      Object.assign(d.f.style, { left: x + 'px', top: ARRIBA + 'px', width: d.w + 'px', height: hh + 'px', transform: 'scale(' + d.esc + ')' });
      Object.assign(d.cartel.style, { left: x + 'px', width: d.w * d.esc + 'px' });
      x += d.w * d.esc + AIRE;
    });
    D.pct.textContent = Math.round(DEVS[0].esc * 100) + '%';
    D.pintar();
  }
  D.pintar = function () {
    DEVS.forEach(function (d) {
      if (d.cartel) d.cartel.classList.toggle('on', d.id === X.S.device);
      if (d.f) d.f.classList.toggle('on', D.on && d.id === X.S.device);
      if (D.on && d.esc) avisar(d);
    });
  };
  /** Lleva una pantalla a la vista; con grande, además la agranda a todo el lugar (o vuelve a las tres). */
  D.mostrar = function (id, grande) {
    var d = de(id);
    if (grande) {
      var z = Math.min(1, (stage.clientWidth - AIRE * 2) / d.w) / d.peso;
      poner(zoom && Math.abs(zoom - z) < .01 ? 0 : z);
    }
    stage.scrollTo({ left: Math.max(0, d.x - (stage.clientWidth - d.w * d.esc) / 2), behavior: 'smooth' });
  };

  /* ---------- el panel de diseño ---------- */

  var GRUPOS = [
    { t: 'Texto y foto', p: ['texto', 'enlace', 'imagen', 'alt'], cerrado: true },
    { t: 'Tamaño y lugar', p: ['ancho', 'alto', 'alto_min', 'ubicacion', 'ajuste'] },
    { t: 'Espacios', p: ['relleno', 'margen'] },
    { t: 'Letra', p: ['tamano_letra', 'peso', 'alineacion'] },
    { t: 'Colores', p: ['color', 'fondo'] },
    { t: 'Forma', p: ['redondeo', 'sombra', 'opacidad'], cerrado: true }
  ];
  D.panel = function (props, campo, completo) {
    var S = X.S, h = X.h, box = h('div', { class: 'dis-panel' });
    function modo(todo, t) {
      return h('button', { type: 'button', class: !!S.disTodo === todo ? 'on' : '', on: { click: function () { S.disTodo = todo; X.render(); } } }, [t]);
    }
    box.appendChild(h('div', { class: 'tabs' }, [modo(false, 'Diseño'), modo(true, 'Todas las opciones')]));
    if (S.disTodo) { box.appendChild(completo(props, campo)); return box; }
    var esFoto = props.indexOf('imagen') >= 0;
    GRUPOS.forEach(function (g) {
      var ps = g.p.filter(function (p) { return props.indexOf(p) >= 0 && !(p === 'alto' && !esFoto); });
      if (!ps.length) return;
      var id = 'dis/' + g.t, ab = S.openSects[id];
      box.appendChild(h('details', { class: 'sect', open: ab !== undefined ? ab : !g.cerrado, on: { toggle: function (e) { S.openSects[id] = e.target.open; } } }, [
        h('summary', { text: g.t }), h('div', { class: 'in' }, ps.map(campo))
      ]));
    });
    return box;
  };

  return D;
})();
