/* Tablero del Inicio: tarjetas que se eligen, cambian, mueven y sacan desde la misma pantalla. Cada cambio se guarda solo.
   Los números y notas propios se cambian tocándolos. Lo arranca renderInicio() de admin.js. Servidor: cms/tablero.php. */
window.CMSTablero = (function () {
  'use strict';
  var DIAS = [7, 30, 90], TAMANO = { 1: 'Chica', 2: 'Mediana', 4: 'Grande' }, SIGUIENTE = { 1: 2, 2: 4, 4: 1 };

  function mil(n) { return Number(n || 0).toLocaleString('es-AR'); }
  function fecha(iso, largo) {
    var o = largo ? { weekday: 'long', day: 'numeric', month: 'long' } : { day: 'numeric', month: 'numeric' };
    o.timeZone = 'UTC';
    return new Date(iso + 'T12:00:00Z').toLocaleDateString('es-AR', o);
  }
  /* PHP manda [] cuando un mapa está vacío */
  function filas(m, nombre) {
    if (!m || Array.isArray(m)) return [];
    return Object.keys(m).map(function (k) { return { texto: nombre ? nombre(k) : k, valor: Number(m[k]) || 0 }; })
      .sort(function (a, b) { return b.valor - a.valor; }).slice(0, 6);
  }
  function mayus(k) { return k.charAt(0).toUpperCase() + k.slice(1); }

  /** Contra el período anterior. El color aparece solo si la diferencia es más grande que el vaivén de siempre. */
  function cambio(ahora, antes) {
    if (!antes) return null;
    var p = Math.round((ahora - antes) / antes * 100);
    return { pct: p, antes: mil(antes), nota: Math.abs(ahora - antes) > 2 * Math.sqrt(antes) };
  }

  /** Qué muestra una tarjeta. Pura. */
  function calcular(t, datos, fuentes) {
    var d = datos.filter(function (x) { return x.id === t.dato; })[0];
    if (!d) return { forma: 'vacio', texto: 'Este dato ya no está: se desinstaló su módulo.' };
    if (!d.fuente) return { forma: 'mano' };
    var r = ((fuentes || {})[d.fuente] || {})[d.dias ? t.dias : 7];
    if (!r) return { forma: 'vacio', texto: 'No llegaron los datos. Recargá la página.' };
    function numero(v, clave) { return { forma: 'numero', valor: mil(v), cambio: clave && r.antes ? cambio(Number(v) || 0, Number(r.antes[clave]) || 0) : null }; }
    switch (t.dato) {
      case 'personas-hoy': return numero((r.hoy || {}).personas);
      case 'personas': return numero(r.usuarios != null ? r.usuarios : r.personas, 'usuarios');
      case 'ahora': return numero(r.ahora);
      case 'contactos': return numero(r.contactos, 'contactos');
      case 'vistas': return numero(r.vistas, 'vistas');
      case 'robots': case 'mensajes': return numero(r.total);
      case 'por-dia': return { forma: 'dias', puntos: Object.keys(r.por_dia || {}).sort().map(function (k) { return { dia: k, valor: Number(r.por_dia[k].personas) || 0 }; }) };
      case 'paginas': return { forma: 'barras', filas: filas(r.paginas, function (k) { return k === '/' ? 'Inicio' : k; }) };
      case 'origenes': return { forma: 'barras', filas: filas(r.origenes, mayus) };
      case 'dispositivos': return { forma: 'barras', filas: filas(r.dispositivos, mayus) };
      case 'robots-quien': return { forma: 'barras', filas: filas(r.quien) };
    }
    return { forma: 'vacio', texto: 'Este dato no se puede mostrar.' };
  }

  /* Avisos que la persona ya vio: se guardan en este navegador por 7 días. */
  function vistos() { try { var v = JSON.parse(localStorage.getItem('cms-avisos-vistos') || '{}'), hoy = Date.now(); Object.keys(v).forEach(function (k) { if (v[k] < hoy) delete v[k]; }); return v; } catch (e) { return {}; } }
  function guardarVistos(v) { try { localStorage.setItem('cms-avisos-vistos', JSON.stringify(v)); } catch (e) { /* sin permiso: vuelve a aparecer */ } }

  /** "Qué mirar primero": lo que anda mal arriba, con qué hacer. ir(id) abre una sección del panel. */
  function avisos(lista, h, ir) {
    var caja = h('section', { class: 'av', 'aria-labelledby': 'av-t' });
    var TONO = { mal: 'Para resolver', atento: 'Para mejorar', bien: 'Buena noticia' };
    function pintar() {
      var v = vistos(), ver = lista.filter(function (a) { return !v[a.id]; }), guardados = lista.length - ver.length;
      caja.innerHTML = '';
      caja.appendChild(h('div', { class: 'av-cab' }, [h('h3', { id: 'av-t', text: 'Qué mirar primero' }),
        guardados ? h('button', { type: 'button', class: 'link', on: { click: function () { guardarVistos({}); pintar(); } } }, ['Mostrar ' + (guardados === 1 ? 'el que ya viste' : 'los ' + guardados + ' que ya viste')]) : null]));
      if (!ver.length) caja.appendChild(h('p', { class: 'av-ok', text: 'Todo dentro de lo normal. Los últimos 7 días vienen como siempre.' }));
      else caja.appendChild(h('ul', {}, ver.map(function (a) {
        return h('li', { class: 'av-' + a.tono }, [h('small', { text: TONO[a.tono] || '' }), h('h4', { text: a.titulo }), h('p', { text: a.porque }),
          h('p', { class: 'av-hacer' }, [h('b', { text: 'Qué hacer: ' }), a.hacer]),
          h('div', { class: 'av-acc' }, [ir && a.ir ? h('button', { type: 'button', class: 'btn', on: { click: function () { ir(a.ir); } } }, ['Ver el dato']) : null,
            h('button', { type: 'button', class: 'btn', 'aria-label': 'Ya lo vi: ' + a.titulo, on: { click: function () { var x = vistos(); x[a.id] = Date.now() + 7 * 864e5; guardarVistos(x); pintar(); } } }, ['Ya lo vi'])])]);
      })));
    }
    pintar();
    return caja;
  }

  function montar(caja, api, h, ir) {
    var S = null, editando = false, agregando = false, antes = [], estado = '', error = '', pendiente = null, guardando = false, arrastra = null, repintar = false, elEstado, elDeshacer, elError;
    var cab = h('div'), cuerpo = h('div');
    caja.appendChild(cab); caja.appendChild(cuerpo);

    function dato(id) { return S.datos.filter(function (x) { return x.id === id; })[0]; }
    function boton(texto, fn, attrs) { return h('button', Object.assign({ type: 'button', class: 'btn', on: { click: fn } }, attrs || {}), [texto]); }

    /** Guarda de a uno: si hay cambios mientras guarda, manda el último al terminar. */
    function guardar() {
      pendiente = S.tarjetas;
      if (guardando) return;
      guardando = true; error = ''; estado = 'Guardando…'; marcar();
      (function sigue() {
        var va = pendiente; pendiente = null;
        return api('tablero_guardar', { tarjetas: va, version: S.version }).then(function (r) {
          S.version = r.version; S.fuentes = r.fuentes; S.datos = r.datos;
          if (r.choque) { pendiente = null; S.tarjetas = r.tarjetas; antes = []; repintar = true; throw new Error('El tablero cambió desde otra pantalla. Te muestro cómo quedó: repetí tu último cambio.'); }
          if (pendiente) return sigue();
        });
      })().then(function () { estado = 'Guardado'; }, function (e) { estado = ''; error = e.message || 'No se pudo guardar.'; })
        .then(function () { guardando = false; marcar(); if (repintar || error) { repintar = false; refrescar(); } });
    }
    /** quieto = guardar sin repintar: al salir de un campo tocando un botón, el botón tiene que seguir ahí para recibir el toque. */
    function poner(lista, quieto) { antes = antes.slice(-19).concat([S.tarjetas]); S.tarjetas = lista; if (!quieto) { repintar = true; pintar(); } guardar(); }
    function cambiar(id, c, quieto) { poner(S.tarjetas.map(function (t) { return t.id === id ? Object.assign({}, t, c) : t; }), quieto); }
    function mover(id, a) {
      var l = S.tarjetas.slice(), de = l.map(function (t) { return t.id; }).indexOf(id);
      if (de < 0 || a < 0 || a >= l.length || a === de) return;
      l.splice(a, 0, l.splice(de, 1)[0]);
      poner(l);
    }

    /* ---- contenido de una tarjeta ---- */
    function dias(puntos) {
      var max = Math.max.apply(null, [1].concat(puntos.map(function (p) { return p.valor; }))), ult = puntos.length - 1;
      var b = h('b'), cuando = document.createTextNode(''), barras = [];
      function ver(i) {
        if (!puntos[i]) return;
        b.textContent = mil(puntos[i].valor); cuando.nodeValue = ' ' + fecha(puntos[i].dia, true);
        barras.forEach(function (x, j) { x.classList.toggle('on', i === j); });
      }
      var gr = h('div', { class: 'tb-dias' + (puntos.length > 31 ? ' muchos' : ''), on: { mouseleave: function () { ver(ult); } } }, puntos.map(function (p, i) {
        var ba = h('button', { type: 'button', 'aria-label': fecha(p.dia, true) + ': ' + mil(p.valor), on: { mouseenter: function () { ver(i); }, focus: function () { ver(i); }, click: function () { ver(i); } } },
          [h('span', { style: 'height:' + (p.valor ? Math.max(2, p.valor / max * 100) : 0) + '%' })]);
        barras.push(ba);
        return ba;
      }));
      ver(ult);
      return h('div', {}, [h('p', { class: 'tb-visto' }, [b, cuando]), gr,
        puntos.length ? h('div', { class: 'tb-eje', 'aria-hidden': 'true' }, [h('span', { text: fecha(puntos[0].dia) }), h('span', { text: fecha(puntos[ult].dia) })]) : null]);
    }
    function barras(fs) {
      if (!fs.length) return h('p', { class: 'muted', text: 'Todavía no hay nada para mostrar en este período.' });
      return h('ul', { class: 'tb-barras' }, fs.map(function (f) {
        return h('li', { title: f.texto + ': ' + mil(f.valor) }, [h('div', {}, [h('span', { text: f.texto }), h('b', { text: mil(f.valor) })]),
          h('i', {}, [h('i', { style: 'width:' + (fs[0].valor ? f.valor / fs[0].valor * 100 : 0) + '%' })])]);
      }));
    }
    function aMano(t) {
      var nota = t.dato === 'nota', caja = h('div');
      function ver() {
        caja.innerHTML = '';
        caja.appendChild(h('button', { type: 'button', class: 'tb-mano' + (nota ? ' nota' : '') + (t.valor ? '' : ' vacia') + ((t.valor || '').length > 7 ? ' largo' : ''), title: 'Tocá para cambiarlo', on: { click: editar } },
          [t.valor || (nota ? 'Escribir la nota' : 'Escribir el número')]));
      }
      function editar() {
        var no = false, i = h(nota ? 'textarea' : 'input', { maxlength: nota ? 1000 : 40, rows: nota ? 5 : null, 'aria-label': nota ? 'Tu nota' : 'Tu número' });
        i.value = t.valor || '';
        i.addEventListener('blur', function () {
          if (no || i.value.trim() === (t.valor || '')) return ver();
          t = Object.assign({}, t, { valor: i.value.trim(), cambiado: new Date().toISOString() });
          cambiar(t.id, { valor: t.valor, cambiado: t.cambiado }, true);
          ver();
        });
        i.addEventListener('keydown', function (e) {
          e.stopPropagation();
          if (e.key === 'Escape') no = true;
          if (e.key === 'Escape' || (e.key === 'Enter' && !nota)) i.blur();
        });
        caja.innerHTML = ''; caja.appendChild(i); i.focus();
      }
      ver();
      return caja;
    }
    function contenido(t) {
      var r = calcular(t, S.datos, S.fuentes);
      if (r.forma === 'numero') {
        var c = r.cambio, dice = c && (c.pct > 0 ? 'Subió ' + c.pct + '%' : c.pct < 0 ? 'Bajó ' + -c.pct + '%' : 'Igual') + ' contra los ' + t.dias + ' días anteriores (' + c.antes + ')';
        return h('p', { class: 'tb-num' }, [r.valor, c ? h('span', { class: 'tb-cambio' + (c.nota ? c.pct > 0 ? ' sube' : ' baja' : ''), title: dice }, [
          h('span', { 'aria-hidden': 'true', text: (c.pct > 0 ? '↑' : c.pct < 0 ? '↓' : '=') + Math.abs(c.pct) + '%' }), h('span', { class: 'tb-oculto', text: dice })]) : null]);
      }
      if (r.forma === 'dias') return dias(r.puntos);
      if (r.forma === 'barras') return barras(r.filas);
      if (r.forma === 'mano') return aMano(t);
      return h('p', { class: 'muted', text: r.texto });
    }

    /* ---- tarjeta ---- */
    function controles(t, i, titulo) {
      var d = dato(t.dato), grupos = [];
      var asa = h('span', { class: 'tb-asa', draggable: 'true', title: 'Arrastrá para mover', 'aria-hidden': 'true', text: '⠿' });
      asa.addEventListener('dragstart', function (e) { arrastra = t.id; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', t.id); });
      asa.addEventListener('dragend', function () { arrastra = null; pintar(); });
      var sel = h('select', { 'aria-label': 'Dato', on: { change: function () { var n = dato(sel.value); cambiar(t.id, { dato: n.id, titulo: undefined, ancho: Math.max(t.ancho, n.ancho) }); } } });
      if (!d) sel.appendChild(h('option', { value: '', text: 'Elegí un dato' }));
      S.datos.forEach(function (x) {
        var g = grupos.filter(function (y) { return y.label === x.grupo; })[0];
        if (!g) { g = h('optgroup', { label: x.grupo }); grupos.push(g); sel.appendChild(g); }
        g.appendChild(h('option', { value: x.id, text: x.nombre }));
      });
      sel.value = d ? t.dato : '';
      var per = d && d.dias ? h('select', { 'aria-label': 'Período', on: { change: function () { cambiar(t.id, { dias: Number(per.value) }); } } }, DIAS.map(function (n) { return h('option', { value: n, text: 'Últimos ' + n + ' días' }); })) : null;
      if (per) per.value = t.dias;
      var tit = h('input', { type: 'text', placeholder: 'Título (opcional)', maxlength: 60, 'aria-label': 'Título de la tarjeta' });
      tit.value = t.titulo || '';
      tit.addEventListener('change', function () { cambiar(t.id, { titulo: tit.value.trim() || undefined }, true); });
      return h('div', { class: 'tb-controles' }, [
        h('div', { class: 'tb-fila' }, [asa,
          boton('←', function () { mover(t.id, i - 1); }, { 'aria-label': 'Mover ' + titulo + ' antes', disabled: i === 0 }),
          boton('→', function () { mover(t.id, i + 1); }, { 'aria-label': 'Mover ' + titulo + ' después', disabled: i === S.tarjetas.length - 1 }),
          boton(TAMANO[t.ancho], function () { cambiar(t.id, { ancho: SIGUIENTE[t.ancho] }); }, { 'aria-label': 'Tamaño de ' + titulo + ': ' + TAMANO[t.ancho] + '. Tocá para cambiarlo' }),
          boton('✕', function () { poner(S.tarjetas.filter(function (x) { return x.id !== t.id; })); }, { class: 'btn tb-sacar', 'aria-label': 'Sacar ' + titulo })]),
        tit, sel, per]);
    }
    function tarjeta(t, i) {
      var d = dato(t.dato), titulo = t.titulo || (d ? d.nombre : 'Dato'), r = calcular(t, S.datos, S.fuentes);
      var largo = editando && r.forma !== 'mano' && r.forma !== 'numero';
      var cont = h('div', { class: 'tb-cont' + (largo ? ' corto' : '') }, [contenido(t)]);
      if (editando && r.forma !== 'mano') cont.inert = true;
      var pie = r.forma === 'mano' && t.cambiado ? 'Lo cambiaste el ' + new Date(t.cambiado).toLocaleDateString('es-AR', { day: 'numeric', month: 'short' }) : '';
      var a = h('article', { class: 'tb-t a' + t.ancho, 'data-id': t.id, 'aria-label': titulo }, [
        editando ? controles(t, i, titulo) : h('header', {}, [h('h3', { text: titulo }), d && d.dias ? h('small', { text: 'Últimos ' + t.dias + ' días' }) : null]),
        cont, pie ? h('small', { class: 'tb-pie', text: pie }) : null]);
      a.addEventListener('dragover', function (e) { if (arrastra) { e.preventDefault(); a.classList.toggle('encima', arrastra !== t.id); } });
      a.addEventListener('dragleave', function () { a.classList.remove('encima'); });
      a.addEventListener('drop', function (e) { e.preventDefault(); var x = arrastra; arrastra = null; if (x) mover(x, i); });
      return a;
    }

    function listaAgregar() {
      var c = h('section', { class: 'tb-agregar', 'aria-label': 'Agregar un dato' }, [
        h('div', { class: 'penc' }, [h('div', {}, [h('h3', { text: 'Agregar un dato' }), h('p', { class: 'muted', text: 'Tocá el que quieras. Después elegís el período en la misma tarjeta.' })]),
          boton('Cerrar', function () { agregando = false; pintar(); })])]), g = '', gr = null;
      S.datos.forEach(function (d) {
        if (d.grupo !== g) { g = d.grupo; c.appendChild(h('h4', { text: g })); gr = h('div', { class: 'tb-opciones' }); c.appendChild(gr); }
        var r = calcular({ dato: d.id, dias: 7 }, S.datos, S.fuentes);
        gr.appendChild(h('button', { type: 'button', on: { click: function () {
          var id = 't' + Date.now().toString(36);
          agregando = false;
          poner(S.tarjetas.concat([{ id: id, dato: d.id, dias: 7, ancho: d.ancho }]));
          var n = cuerpo.querySelector('[data-id="' + id + '"]');
          if (n) n.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } } }, [h('span', {}, [h('b', { text: d.nombre }), h('small', { text: d.ayuda })]), r.forma === 'numero' ? h('em', { text: r.valor }) : null]));
      });
      return c;
    }

    /** Pone al día el texto, Deshacer y el error, sin rehacer los botones. */
    function marcar() {
      elEstado.textContent = estado || (editando ? 'Cada cambio se guarda solo.' : 'Actualizado a las ' + S.hora);
      if (elDeshacer) elDeshacer.disabled = !antes.length;
      elError.hidden = !error;
      elError.firstChild.textContent = error;
    }
    function pintarCab() {
      cab.innerHTML = '';
      elEstado = h('p', { class: 'muted', role: 'status' });
      elDeshacer = editando ? boton('Deshacer', function () { if (!antes.length) return; S.tarjetas = antes.pop(); repintar = true; pintar(); guardar(); }) : null;
      elError = h('div', { class: 'tb-error', role: 'alert' }, [h('span'), boton('Reintentar', function () { guardar(); })]);
      cab.appendChild(h('div', { class: 'tb-cab' }, [elEstado, h('div', { class: 'penc-acc' }, [
        elDeshacer,
        editando ? boton('Agregar dato', function () { agregando = !agregando; pintar(); }) : null,
        boton(editando ? 'Listo' : 'Editar tablero', function () { editando = !editando; agregando = false; estado = ''; pintarCab(); pintar(); }, { class: 'btn' + (editando ? ' primary' : '') })])]));
      cab.appendChild(elError);
      marcar();
    }
    /** Repinta sin cortar lo que se está escribiendo. */
    function refrescar() { if (!cuerpo.contains(document.activeElement) || !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)) pintar(); }
    function pintar() {
      /* al repintar, el foco vuelve al mismo control (para seguir con el teclado) */
      var f = document.activeElement, foco = f && cuerpo.contains(f) ? f.getAttribute('aria-label') : null, de = foco && f.closest('[data-id]');
      de = de && de.getAttribute('data-id');
      cuerpo.innerHTML = '';
      if (agregando) cuerpo.appendChild(listaAgregar());
      if (S.tarjetas.length) cuerpo.appendChild(h('div', { class: 'tb' + (editando ? ' editando' : '') }, S.tarjetas.map(tarjeta)));
      else if (!agregando) cuerpo.appendChild(h('p', { class: 'muted', text: 'El tablero está vacío. Tocá "Editar tablero" y después "Agregar dato".' }));
      if (de) Array.prototype.some.call(cuerpo.querySelectorAll('[data-id="' + de + '"] [aria-label]'), function (x) {
        if (x.getAttribute('aria-label') === foco && !x.disabled) { x.focus({ preventScroll: true }); return true; }
      });
    }

    cab.appendChild(h('p', { class: 'muted', role: 'status', text: 'Juntando los datos…' }));
    api('tablero_ver').then(function (r) {
      S = r;
      if (r.avisos) caja.insertBefore(avisos(r.avisos, h, ir), cab);
      pintarCab(); pintar();
    })
      .catch(function (e) { cab.innerHTML = ''; cab.appendChild(h('p', { class: 'error', role: 'alert', text: 'No se pudo cargar el tablero: ' + e.message })); });
  }

  return { montar: montar, calcular: calcular };
})();
