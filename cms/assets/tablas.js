/* Orden y buscador para las tablas de los informes (Estadísticas y Robots).
   Se carga una vez y se ocupa de todas las tablas con títulos, también de las que aparecen después:
   - tocar un título ordena (otra vez, al revés); lo elegido se recuerda si el informe vuelve a dibujar la tabla;
   - con más de 8 filas aparece un buscador, que mira TODAS las filas, también las que están detrás de "Ver las …".
   En la tabla: data-fija = no tocarla; data-ver="25" = cuántas filas se ven al principio. En una celda: data-valor = con qué se ordena.
   Las filas "Total" quedan siempre en su lugar, y una fila de detalle (celda que ocupa todo el ancho) sigue a la suya. */
(function () {
  'use strict';
  var EN = (document.documentElement.lang || '').slice(0, 2) === 'en', MIN = 9, memoria = {}, hechas = new WeakMap();
  var MES = { ene: 1, jan: 1, feb: 2, mar: 3, abr: 4, apr: 4, may: 5, jun: 6, jul: 7, ago: 8, aug: 8, sep: 9, set: 9, oct: 10, nov: 11, dic: 12, dec: 12 };
  var t = function (es, en) { return EN ? en : es; };
  var plano = function (s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };

  function numero(s) {
    var es = /^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(s), en = /^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(s);
    if (es && en) es = !EN;
    if (es || (!en && s.indexOf(',') >= 0)) s = s.replace(/\./g, '').replace(',', '.'); else s = s.replace(/,/g, '');
    return isNaN(s) ? null : +s;
  }
  /* Lo que vale una celda para ordenar: null = vacía, número (también fechas y tiempos) o undefined = es texto */
  function valor(x, corta) {
    x = x.replace(/\s+/g, ' ').trim();
    if (!x || /^[-–—·]$/.test(x)) return null;
    var m = plano(x).match(/^(?:[a-z]{3,9}\.?,? )?(\d{1,2}) (?:de )?([a-z]{3})[a-z]*\.?(?: (?:de )?(\d{4}))?(?:,? (\d{1,2}):(\d\d))?(?= |$)/);
    if (m && MES[m[2]]) { var h = new Date(), a = +m[3] || h.getFullYear() - (MES[m[2]] > h.getMonth() + 1 ? 1 : 0); return Date.UTC(a, MES[m[2]] - 1, +m[1], +m[4] || 0, +m[5] || 0); }
    if ((m = x.match(/^(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?(?:,? (\d{1,2}):(\d\d))?/))) return Date.UTC(m[3] ? (m[3] < 100 ? 2000 + +m[3] : +m[3]) : new Date().getFullYear(), m[2] - 1, +m[1], +m[4] || 0, +m[5] || 0);
    if ((m = x.match(/^(\d{4})-(\d\d)-(\d\d)(?:[ T](\d\d):(\d\d))?/))) return Date.UTC(+m[1], m[2] - 1, +m[3], +m[4] || 0, +m[5] || 0);
    if ((m = x.match(/^(?:(\d+) ?d(?:ías?)? ?)?(?:(\d+) ?h(?:s|oras?)? ?)?(?:(\d+) ?m(?:in)?\b ?)?(?:(\d+) ?s(?:eg)?\b)?/)) && m[0]) return (+m[1] || 0) * 86400 + (+m[2] || 0) * 3600 + (+m[3] || 0) * 60 + (+m[4] || 0);
    if ((m = x.match(/^([▲▼+~≈]?) ?(?:US\$|USD|ARS|[$€])? ?(-?[\d.,]*\d) ?(%|ms|x|veces|mil|M|K|USD|ARS|€)?(?= |$|[(▲▼·=])(.*)$/))) {
      if (!corta && m[4] && !/^ ?[(▲▼·=]/.test(m[4])) return undefined;
      var n = numero(m[2]); if (n === null) return undefined;
      return n * (m[1] === '▼' ? -1 : 1) * (m[3] === 'mil' || m[3] === 'K' ? 1e3 : m[3] === 'M' ? 1e6 : 1);
    }
    return undefined;
  }
  var texto = function (c) { return c ? c.textContent.replace(/\s+/g, ' ').trim() : ''; };

  /* Filas de verdad, cada una con sus filas de detalle; las de total van aparte */
  function grupos(tb) {
    var g = [], arriba = [], abajo = [];
    Array.prototype.forEach.call(tb.rows, function (r) {
      var c = r.cells[0]; if (!c) return;
      if (c.colSpan > 1 && r.cells.length === 1 && g.length) g[g.length - 1].push(r);
      else if (r.className === 'tot' || /^total(es)?$/i.test(texto(c))) (g.length ? abajo : arriba).push(r);
      else g.push([r]);
    });
    return { g: g, arriba: arriba, abajo: abajo };
  }

  function preparar(tabla) {
    if (hechas.has(tabla) || tabla.hasAttribute('data-fija') || tabla.closest('[contenteditable]')) return;
    var tb = tabla.tBodies[0], fila = tabla.tHead && tabla.tHead.rows[tabla.tHead.rows.length - 1];
    if (!tb || !fila || tabla.tBodies.length > 1) return;
    var ths = Array.prototype.slice.call(fila.cells), p = grupos(tb), filas = p.g;
    if (filas.length < 2) return;
    hechas.set(tabla, 1);
    var caja = tabla.closest('section, .tarjeta, details') || tabla.parentNode, tit = caja.querySelector('h2, h3');
    var clave = (tit ? texto(tit) : '') + '|' + ths.map(texto).join('|') + '|' + Array.prototype.indexOf.call(caja.querySelectorAll('table'), tabla);
    var E = memoria[clave] = memoria[clave] || { col: -1, baja: false, q: '', todas: false };
    var ver = +tabla.getAttribute('data-ver') || 0;
    /* se ordena acá si la tabla no trae su propio orden ni títulos que ocupan varias columnas */
    var ordena = !ths.some(function (th) { return th.colSpan > 1 || th.querySelector('button') || th.hasAttribute('data-orden') || th.onclick; }) && !Array.prototype.some.call(tb.querySelectorAll('td, th'), function (c) { return c.rowSpan > 1; });
    var tipo = {}, busca = [], cuenta, mas, vacio;

    function leer(i) {
      if (tipo[i]) return tipo[i];
      var num = /(^|\s)(n|num)(\s|$)/.test(ths[i].className), hay = 0, bien = 0;
      var v = filas.map(function (g) {
        var c = g[0].cells[i], x = texto(c), d = c && c.getAttribute('data-valor'), s = d !== null && d !== undefined && d !== '' ? +d : c && c.querySelector('[role=switch]') ? (c.querySelector('[aria-checked=true]') ? 1 : 0) : valor(x, num);
        if (s !== null) { hay++; if (s !== undefined) bien++; }
        return { n: s, t: x };
      });
      return tipo[i] = { v: v, num: hay > 0 && (num ? bien > hay / 2 : bien === hay) };
    }
    function pintar() {
      var orden = filas.map(function (_, i) { return i; });
      if (ordena && E.col >= 0) {
        var l = leer(E.col), s = E.baja ? -1 : 1;
        orden.sort(function (a, b) {
          var x = l.v[a], y = l.v[b], vx = l.num ? x.n == null : !x.t, vy = l.num ? y.n == null : !y.t;
          if (vx || vy) return vx - vy || a - b;
          return s * (l.num ? x.n - y.n : x.t.localeCompare(y.t, EN ? 'en' : 'es', { numeric: true, sensitivity: 'base' })) || a - b;
        });
      }
      var pal = plano(E.q).split(/\s+/).filter(Boolean), van = 0, estan = 0;
      if (pal.length && !busca.length) busca = filas.map(function (g) { return plano(g.map(function (r) { return Array.prototype.map.call(r.cells, texto).join(' '); }).join(' ')); });
      var f = document.createDocumentFragment();
      p.arriba.forEach(function (r) { f.appendChild(r); });
      orden.forEach(function (i) {
        var va = pal.every(function (w) { return busca[i].indexOf(w) >= 0; });
        if (va) van++;
        var se = va && (!ver || E.todas || van <= ver); if (se) estan++;
        filas[i].forEach(function (r) { r.hidden = !se; f.appendChild(r); });
      });
      p.abajo.forEach(function (r) { f.appendChild(r); });
      tb.appendChild(f);
      if (ordena) ths.forEach(function (th, i) { if (th.tabIndex === 0) th.setAttribute('aria-sort', i === E.col ? (E.baja ? 'descending' : 'ascending') : 'none'); });
      if (cuenta) cuenta.textContent = pal.length ? van + t(' de ', ' of ') + filas.length : '';
      if (vacio) vacio.hidden = van > 0;
      if (mas) { mas.hidden = van <= ver; mas.textContent = E.todas ? t('Ver menos', 'Show less') : t('Ver las ', 'Show all ') + van; }
    }

    if (ordena) ths.forEach(function (th, i) {
      if (!texto(th)) return;
      th.tabIndex = 0; if (!th.title) th.title = t('Tocá para ordenar', 'Click to sort');
      var ir = function () { if (E.col === i) E.baja = !E.baja; else { E.col = i; E.baja = leer(i).num; } pintar(); };
      th.addEventListener('click', ir);
      th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); ir(); } });
    });
    var env = tabla.parentNode; if (!/(^|\s)(st-scroll|ex-tw|tabla-env)(\s|$)/.test(env.className)) env = tabla;
    if (filas.length >= MIN && !tabla.hasAttribute('data-sin-buscador')) {
      var b = document.createElement('div'), q = document.createElement('input'); b.className = 'tb-busca';
      q.type = 'search'; q.placeholder = t('Buscar en la tabla', 'Search this table'); q.setAttribute('aria-label', q.placeholder + (tit ? ': ' + texto(tit) : '')); q.value = E.q;
      q.addEventListener('input', function () { E.q = q.value; pintar(); });
      cuenta = document.createElement('span'); cuenta.setAttribute('aria-live', 'polite');
      vacio = document.createElement('p'); vacio.className = 'tb-vacio'; vacio.hidden = true; vacio.textContent = t('Ninguna fila coincide.', 'No rows match.');
      b.append(q, cuenta); env.before(b); env.after(vacio);
    }
    if (ver && filas.length > ver) {
      mas = document.createElement('button'); mas.type = 'button'; mas.className = 'tb-mas';
      mas.addEventListener('click', function () { E.todas = !E.todas; pintar(); });
      (vacio || env).after(mas);
    }
    if (mas || E.col >= 0 || E.q) pintar(); else if (ordena) ths.forEach(function (th) { if (th.tabIndex === 0) th.setAttribute('aria-sort', 'none'); });
  }

  var css = document.createElement('style');
  css.textContent = 'th[tabindex="0"][aria-sort]{cursor:pointer;user-select:none}th[tabindex="0"][aria-sort]:hover{color:#0B3C5D}th[tabindex="0"][aria-sort]:focus-visible{outline:2px solid #257de0;outline-offset:-2px}'
    + 'th[tabindex="0"][aria-sort=ascending],th[tabindex="0"][aria-sort=descending]{color:#0B3C5D}th[tabindex="0"][aria-sort]::after{content:" ↕";opacity:.35}th[tabindex="0"][aria-sort=ascending]::after{content:" ↑";opacity:1}th[tabindex="0"][aria-sort=descending]::after{content:" ↓";opacity:1}'
    + 'tr[hidden]{display:none!important}.tb-busca{display:flex;align-items:center;gap:10px;margin:8px 0}.tb-busca input{font:inherit;font-size:14px;width:260px;max-width:100%;min-height:36px;box-sizing:border-box;padding:6px 10px;border:1px solid #cfd9e0;border-radius:8px;background:#fff;color:inherit}'
    + '.tb-busca span,.tb-vacio{font-size:13px;color:#51616c}.tb-mas{background:none;border:0;padding:10px 0;font:inherit;font-size:13px;font-weight:600;color:#0B3C5D;text-decoration:underline;cursor:pointer}'
    + '@media (max-width:860px){.tb-busca input{font-size:16px;min-height:44px;flex:1;width:auto;min-width:0}.tb-mas{min-height:44px}}';
  document.head.appendChild(css);
  var pedido = 0, todas = function () { pedido = 0; Array.prototype.forEach.call(document.querySelectorAll('table'), preparar); };
  var pronto = function () { if (!pedido) pedido = setTimeout(todas, 30); };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', todas); else todas();
  new MutationObserver(pronto).observe(document.documentElement, { childList: true, subtree: true });
})();
