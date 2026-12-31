/**
 * Notas sobre el sistema: clic derecho sobre cualquier parte del panel (o el botón Dejar nota, para el celular), un mensaje y,
 * si se quiere, me gusta o no me gusta. Misma conducta que Site Control (components/Opinar.tsx). El menú del navegador sigue con
 * Mayúsculas, con un segundo clic derecho, y siempre en links, campos, fotos y texto elegido.
 * Adentro de la página del editor manda el menú del editor, que tiene su opción "Dejar una nota acá" (usa CMSNotasSistema.abrir).
 * Sirve en el panel y en toda pantalla con marco. Guarda cms/notas-sistema.php. Sin este archivo no cambia nada más.
 */
(function () {
  'use strict';
  var app = document.getElementById('app'), yo = document.currentScript;
  if (!app || !yo) return;
  var API = new URL('../api.php', yo.src).href;
  var PULGAR = 'M7 11v9H4v-9zM7 11l4-8a2.5 2.5 0 0 1 2.5 2.5V9H19a2 2 0 0 1 2 2.3l-1.2 7A2 2 0 0 1 17.8 20H7', GLOBO = 'M4 5h16v11H9l-5 4zM8 9h8M8 12h5';
  var ESTADO = { nueva: 'Para revisar', 'en-marcha': 'En marcha', hecha: 'Mejorado', 'no-va': 'Queda como está' };
  var caja = null, soltar = null, eligiendo = false, botones = [], volver = null;

  function el(tag, attrs, hijos) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { if (k === 'click') n.addEventListener('click', attrs[k]); else if (attrs[k] != null) n.setAttribute(k, attrs[k]); });
    (hijos || []).forEach(function (x) { if (x) n.append(x); });
    return n;
  }
  function ico(d) {
    var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('class', 'pic'); s.setAttribute('aria-hidden', 'true'); p.setAttribute('d', d); s.append(p); return s;
  }
  function limpio(t, max) { return String(t || '').replace(/\s+/g, ' ').trim().slice(0, max); }
  function pedir(action, datos) {
    var c = app.getAttribute('data-csrf') || (document.querySelector('.pcab [name=csrf]') || {}).value || '';
    return fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin', body: JSON.stringify(Object.assign({ action: action, csrf: c }, datos)) })
      .then(function (r) { return r.json(); }, function () { throw new Error('No se pudo guardar. Revisá la conexión y probá de nuevo: tu texto sigue acá.'); })
      .then(function (r) { if (!r.ok) throw new Error(r.error || 'No se pudo guardar. Tu texto sigue acá.'); return r.data; });
  }
  /* sube hasta algo con sentido: no un ícono ni un número suelto sin su nombre */
  function parteDe(x0) {
    var x = x0.closest('button,a,li,tr,p,h1,h2,h3,label,article,section,header') || x0;
    while (x && x !== document.body && limpio(x.innerText, 5).length < 3) x = x.parentElement;
    return x && x !== document.body ? x : x0;
  }
  function ruta(x) {
    var p = [];
    for (; x && x.tagName !== 'BODY' && p.length < 7; x = x.parentElement) {
      if (x.id) { p.unshift('#' + x.id); break; }
      var t = x.tagName, g = x.parentElement ? [].filter.call(x.parentElement.children, function (h) { return h.tagName === t; }) : [];
      p.unshift(t.toLowerCase() + (g.length > 1 ? ':nth-of-type(' + (g.indexOf(x) + 1) + ')' : ''));
    }
    return p.join(' > ');
  }
  /* ahí hay datos de personas: de lo marcado se guarda solo el nombre del botón, la columna o el título */
  var PRIVADAS = /form|mensaje|user|usuario|lead|client|crm|venta|tasacion/i;
  function dondeEs(x) {
    var privada = PRIVADAS.test(location.hash + location.pathname), con = privada ? x.closest('h1,h2,h3,label,th,button') : x, texto = limpio(con && con.innerText, 200);
    var c = x.closest('.card,article,details,section,aside,nav,header'), t = document.querySelector('.pmenu .pnav-it.on,.pmenu [aria-current=page]') || document.querySelector('.side h2,.psec h2,h1');
    return { pantalla: location.pathname + location.search + location.hash, titulo: limpio(t && t.textContent, 120),
      bloque: privada ? '' : limpio(c && (c.getAttribute('aria-label') || (c.querySelector('h2,h3,summary') || {}).textContent), 120), parte: privada && texto.length > 40 ? '' : texto, selector: ruta(x),
      equipo: matchMedia('(pointer: coarse)').matches ? 'celular' : 'compu' };
  }

  function cerrar(foco) {
    if (soltar) soltar();
    if (caja) caja.remove();
    caja = soltar = null;
    if (foco && volver && volver.isConnected) volver.focus();
  }
  function elegir(si) {
    eligiendo = si;
    app.classList.toggle('ns-eligiendo', si);
    botones.forEach(function (b) { b.setAttribute('aria-pressed', String(si)); });
    aviso.hidden = !si;
  }

  /** Abre la nota. o.donde: lugar ya armado (lo usa el editor); o.parte: el elemento marcado en esta pantalla. */
  function abrir(o) {
    cerrar(); elegir(false);
    var donde = o.donde || dondeEs(o.parte), gusta = '', enviando = false;
    if (o.parte) {
      var antes = [o.parte.style.outline, o.parte.style.outlineOffset];
      o.parte.style.outline = '2px solid #0077C0'; o.parte.style.outlineOffset = '3px';
      soltar = function () { o.parte.style.outline = antes[0]; o.parte.style.outlineOffset = antes[1]; };
    }
    var texto = el('textarea', { id: 'nsTexto', rows: 3, maxlength: 1500, placeholder: 'Qué cambiarías, qué falta, qué te sirve…' });
    var error = el('p', { class: 'ns-error', role: 'alert', hidden: '' }), guardar = el('button', { class: 'pbtn ns-guardar', disabled: '' }, ['Guardar nota']);
    function listo() { guardar.disabled = enviando || !(gusta || texto.value.trim()); }
    var pulgares = ['si', 'no'].map(function (g) {
      return el('button', { type: 'button', class: 'ns-pulgar ' + g, 'aria-pressed': 'false', click: function () {
        gusta = gusta === g ? '' : g;
        pulgares.forEach(function (b, i) { b.setAttribute('aria-pressed', String(['si', 'no'][i] === gusta)); });
        listo();
      } }, [ico(PULGAR), g === 'si' ? 'Me gusta' : 'No me gusta']);
    });
    var form = el('form', {}, [
      el('label', { for: 'nsTexto' }, ['Nota sobre esta parte']), donde.parte ? el('p', { class: 'ns-parte' }, [donde.parte]) : null, texto,
      el('div', { class: 'ns-pulgares', role: 'group', 'aria-label': 'Si querés, decí si te gusta' }, pulgares), error,
      el('div', { class: 'ns-pie' }, [el('button', { type: 'button', class: 'pbtn', click: function () { cerrar(true); } }, ['Cancelar']), guardar]),
      o.donde ? null : el('p', { class: 'ns-ayuda' }, ['Otro clic derecho abre el menú del navegador.'])
    ]);
    texto.addEventListener('input', listo);
    form.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); form.requestSubmit(); } });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (enviando || guardar.disabled) return;
      enviando = true; guardar.textContent = 'Guardando…'; error.hidden = true; listo();
      var esta = caja;
      pedir('nota_guardar', Object.assign({}, donde, { gusta: gusta, mensaje: texto.value })).then(function () {
        if (caja !== esta) return;
        caja.replaceChildren(el('p', { class: 'ns-ok', role: 'status' }, ['Anotado. En el Inicio vas a ver qué se hizo.']));
        document.dispatchEvent(new CustomEvent('cms-nota'));
        setTimeout(function () { if (caja === esta) cerrar(); }, 2200);
      }).catch(function (x) { enviando = false; guardar.textContent = 'Guardar nota'; error.textContent = x.message; error.hidden = false; listo(); });
    });
    caja = el('div', { class: 'ns-caja', role: 'dialog', 'aria-label': 'Nota sobre esta parte' }, [form]);
    app.append(caja);
    if (innerWidth >= 640) {
      caja.style.left = Math.max(12, Math.min(o.x || 0, innerWidth - caja.offsetWidth - 12)) + 'px';
      caja.style.top = Math.max(12, Math.min(o.y || 0, innerHeight - caja.offsetHeight - 12)) + 'px';
    }
    texto.focus({ preventScroll: true });
  }

  /* ── clic derecho ── */
  var dedo = false;
  document.addEventListener('pointerdown', function (e) {
    dedo = e.pointerType === 'touch';
    if (caja && e.button === 0 && !caja.contains(e.target)) cerrar();
  }, true);
  document.addEventListener('contextmenu', function (e) {
    var x = e.target;
    if (e.defaultPrevented || !x.closest || (caja && caja.contains(x))) return;
    if (dedo || e.shiftKey || caja) { cerrar(); return; }
    if (!app.contains(x) || x.closest('input,textarea,select,a,img,iframe,.stage,[contenteditable],.ctxmenu') || String(getSelection()).trim()) return;
    e.preventDefault();
    abrir({ x: e.clientX, y: e.clientY, parte: parteDe(x) });
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && (caja || eligiendo)) { if (eligiendo) elegir(false); cerrar(true); } });
  /* "tocá la parte": el toque marca, no aprieta el botón de abajo */
  document.addEventListener('click', function (e) {
    if (!eligiendo || e.target.closest('.ns-boton,.ns-aviso')) return;
    e.preventDefault(); e.stopPropagation();
    abrir({ x: e.clientX, y: e.clientY, parte: parteDe(e.target) });
  }, true);

  /* ── botón: arriba en la compu y en la cabecera del celular ── */
  var aviso = el('p', { class: 'ns-aviso', role: 'status', hidden: '' }, ['Tocá la parte que querés marcar ', el('button', { type: 'button', click: function () { elegir(false); } }, ['Cancelar'])]);
  app.append(aviso);
  function boton(chico) {
    var b = el('button', { type: 'button', class: 'ns-boton ' + (chico ? 'pm-ic' : 'pbtn'), 'aria-pressed': 'false', 'aria-label': 'Dejar nota', title: 'Dejar una nota sobre una parte del panel. También con clic derecho.',
      click: function () { volver = b; cerrar(); elegir(!eligiendo); } }, [ico(GLOBO), chico ? null : 'Dejar nota']);
    botones.push(b);
    return b;
  }
  var ac = document.querySelector('.pcab .pcab-acciones'), pm = document.querySelector('.pm-cab');
  if (ac) ac.insertBefore(boton(false), ac.querySelector('.pbtn'));
  if (pm) pm.insertBefore(boton(true), pm.lastElementChild);

  /* ── lista en el Inicio: qué se anotó y qué se hizo ── */
  function lista(donde) {
    var sec = el('section', { class: 'ns-lista', 'aria-label': 'Notas sobre el sistema', hidden: '' });
    donde.append(sec);
    function traer() {
      if (!sec.isConnected) { document.removeEventListener('cms-nota', traer); return; }
      pedir('notas_ver').then(function (l) {
        sec.hidden = !l.length;
        sec.replaceChildren(el('h3', { class: 'tb-titulo' }, ['Tus notas sobre el sistema']), el('ul', {}, l.slice(0, 20).map(function (n) {
          return el('li', {}, [
            el('p', { class: 'ns-que' }, [el('b', {}, [n.gusta ? (n.gusta === 'si' ? 'Me gusta' : 'No me gusta') : 'Nota']), el('span', { class: 'ns-estado ' + n.estado }, [ESTADO[n.estado] || ''])]),
            n.mensaje ? el('p', { class: 'ns-msj' }, [n.mensaje]) : null,
            el('p', { class: 'ns-parte' }, [[n.titulo, n.parte ? '"' + limpio(n.parte, 90) + '"' : '', n.quien, new Date(n.cuando).toLocaleDateString('es-AR', { day: 'numeric', month: 'short' })].filter(Boolean).join(', ')]),
            n.respuesta ? el('p', { class: 'ns-resp' }, [el('b', {}, ['SITY: ']), n.respuesta]) : null
          ]);
        })));
      }).catch(function () { sec.hidden = true; });
    }
    document.addEventListener('cms-nota', traer);
    setTimeout(traer, 0);
  }

  window.CMSNotasSistema = { abrir: abrir, lista: lista };
})();
