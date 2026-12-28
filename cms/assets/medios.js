/**
 * Biblioteca de fotos del panel (cms/medios.php). La misma ventana se usa en tres lugares:
 *   CMSMedios.vista(caja)            la sección "Biblioteca de fotos" del menú
 *   CMSMedios.elegir({varias: true}) ventana para elegir una o varias; promesa con la lista (vacía si se cierra)
 *   CMSMedios.subir(archivo)         sube una foto (la achica antes si es muy grande); promesa con su ficha
 * Lo que se sube desde cualquiera de los tres queda en la biblioteca.
 */
(function () {
  'use strict';
  var P = null;   /* lo que presta admin.js: { api, h, toast, icono, csrf } */
  var MAX = 2000, PESO = 1200000;
  var lista = null;

  function h() { return P.h.apply(null, arguments); }
  /** Nombre del sitio, como está arriba del panel: los paneles se parecen y así se ve a cuál va cada foto. */
  function sitio() { var t = document.querySelector('.pcab-titulo h1'); return t ? t.textContent.trim() : 'este sitio'; }
  function btn(txt, fn, cls, title) { return h('button', { type: 'button', class: 'btn' + (cls ? ' ' + cls : ''), title: title || null, on: { click: fn } }, [txt]); }
  function peso(b) { return b > 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function mini(m) { return /\.svg$/i.test(m.ruta) ? m.url : 'mini.php?f=' + encodeURIComponent(m.ruta) + '&v=' + m.t + '-' + m.peso; }
  function dia(f) { return (f || '').split('-').reverse().join('/'); }
  function sinAcentos(s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }

  /* ---------- subir ---------- */

  function aBlob(c, tipo, q) { return new Promise(function (ok) { c.toBlob(ok, tipo, q); }); }

  /** ¿La imagen dibujada tiene partes transparentes? (se mira en chico) */
  function transparente(c) {
    var t = document.createElement('canvas'); t.width = t.height = 64;
    var x = t.getContext('2d'); x.drawImage(c, 0, 0, 64, 64);
    var d = x.getImageData(0, 0, 64, 64).data;
    for (var i = 3; i < d.length; i += 4) if (d[i] < 250) return true;
    return false;
  }

  /** Una foto de celular pesa 5 MB o más: se achica acá antes de subir. Si el navegador no puede, va como está. */
  function preparar(file) {
    if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type) || !window.createImageBitmap) return Promise.resolve(file);
    return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (b) {
      var k = Math.min(1, MAX / Math.max(b.width, b.height));
      if (k === 1 && file.size <= PESO && !/hei[cf]$/i.test(file.type)) return file;
      var c = document.createElement('canvas'); c.width = Math.round(b.width * k); c.height = Math.round(b.height * k);
      var x = c.getContext('2d'); x.imageSmoothingQuality = 'high'; x.drawImage(b, 0, 0, c.width, c.height); b.close();
      var png = !/jpeg|hei[cf]/i.test(file.type) && transparente(c);
      return aBlob(c, png ? 'image/png' : 'image/jpeg', 0.86).then(function (o) {
        if (!o || (k === 1 && o.size >= file.size)) return file;
        return new File([o], file.name.replace(/\.[^.]+$/, '') + (png ? '.png' : '.jpg'), { type: o.type });
      });
    }).catch(function () { return file; });
  }

  function subir(file, datos) {
    return preparar(file).then(function (f) {
      var fd = new FormData();
      fd.append('action', 'upload'); fd.append('csrf', P.csrf);
      Object.keys(datos || {}).forEach(function (k) { fd.append(k, datos[k]); });
      fd.append('file', f, f.name || 'foto.png');
      return fetch('api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    }).then(function (r) {
      return r.json().catch(function () { throw new Error('El sitio no pudo recibir la foto (puede ser muy pesada)'); });
    }).then(function (r) {
      if (!r.ok) throw new Error(r.error || 'No se pudo subir la foto');
      if (lista) lista.unshift(r.data);
      return r.data;
    });
  }

  function traer(otra) {
    if (lista && !otra) return Promise.resolve(lista);
    return P.api('medios_lista').then(function (l) { lista = l; return l; });
  }

  /* ---------- la biblioteca ---------- */

  /** o: { varias, elegir: bool, alCambiar(elegidas), alUsar(elegidas) } */
  function armar(caja, o) {
    var filtro = { q: '', de: 'subida', ver: 60 }, elegidas = [], actual = null, borrada = null;
    var grilla = h('div', { class: 'md-grilla', role: 'listbox', 'aria-label': 'Fotos', 'aria-multiselectable': o.varias ? 'true' : null });
    var detalle = h('aside', { class: 'md-detalle', 'aria-label': 'Datos de la foto' });
    var aviso = h('div', { class: 'md-aviso', role: 'status', 'aria-live': 'polite' });
    var buscar = h('input', { type: 'search', placeholder: 'Buscar por nombre o descripción…', 'aria-label': 'Buscar fotos', on: { input: function () { filtro.q = sinAcentos(buscar.value); filtro.ver = 60; pintar(); } } });
    var file = h('input', { type: 'file', accept: 'image/*', multiple: o.elegir && !o.varias ? null : true, on: { change: function () { recibir(file.files); file.value = ''; } } });
    var seg = h('div', { class: 'md-seg', role: 'group', 'aria-label': 'Qué fotos ver' });
    var DE = [['subida', 'Subidas'], ['sitio', 'Del sitio'], ['', 'Todas']];

    function decir(t, mal, extra) { aviso.className = 'md-aviso' + (t ? ' ver' : '') + (mal ? ' mal' : ''); aviso.textContent = t || ''; if (extra) aviso.appendChild(extra); }
    function esta(m) { return elegidas.some(function (x) { return x.ruta === m.ruta; }); }
    function avisar() { if (o.alCambiar) o.alCambiar(elegidas); }

    function pintarSeg() {
      seg.innerHTML = '';
      DE.forEach(function (d) {
        var n = lista.filter(function (m) { return !d[0] || m.subida === (d[0] === 'subida'); }).length;
        seg.appendChild(h('button', { type: 'button', class: filtro.de === d[0] ? 'on' : '', 'aria-pressed': String(filtro.de === d[0]), on: { click: function () { filtro.de = d[0]; filtro.ver = 60; pintarSeg(); pintar(); } } }, [d[1] + ' (' + n + ')']));
      });
    }

    function pintar() {
      var ver = lista.filter(function (m) {
        return (!filtro.de || m.subida === (filtro.de === 'subida')) && (!filtro.q || sinAcentos(m.nombre + ' ' + m.alt + ' ' + m.titulo).indexOf(filtro.q) >= 0);
      });
      grilla.innerHTML = '';
      ver.slice(0, filtro.ver).forEach(function (m) {
        var b = h('button', { type: 'button', role: 'option', class: 'md-foto' + (esta(m) ? ' on' : ''), 'aria-selected': String(esta(m)), 'aria-label': m.alt || m.titulo || m.nombre, title: m.nombre, on: {
          click: function () { tocar(m); },
          dblclick: function () { if (o.elegir && !o.varias) { elegidas = [m]; o.alUsar(elegidas); } }
        } }, [h('img', { src: mini(m), alt: '', loading: 'lazy', decoding: 'async', on: { error: function (e) { /* sin miniatura (algún hosting no la deja pasar): la foto entera */ if (e.target.getAttribute('src') !== m.url) e.target.src = m.url; } } })]);
        if (o.varias && esta(m)) b.appendChild(h('span', { class: 'md-num', text: String(elegidas.map(function (x) { return x.ruta; }).indexOf(m.ruta) + 1) }));
        if (m.subida && !m.alt) b.appendChild(h('span', { class: 'md-falta', title: 'Le falta la descripción', text: 'sin descripción' }));
        m.el = b;
        grilla.appendChild(b);
      });
      if (!ver.length) grilla.appendChild(h('div', { class: 'md-vacia' }, [h('b', { text: filtro.q ? 'No hay fotos con ese nombre' : 'Todavía no hay fotos acá' }), h('p', { class: 'muted', text: filtro.q ? 'Probá con otra palabra o mirá en "Todas".' : 'Tocá "Subir fotos" o arrastralas hasta esta ventana.' })]));
      if (ver.length > filtro.ver) grilla.appendChild(h('div', { class: 'md-mas' }, [btn('Ver más fotos (' + (ver.length - filtro.ver) + ')', function () { filtro.ver += 120; pintar(); })]));
    }

    function tocar(m) {
      if (o.varias) { elegidas = esta(m) ? elegidas.filter(function (x) { return x.ruta !== m.ruta; }) : elegidas.concat([m]); }
      else elegidas = !o.elegir || !esta(m) ? [m] : [];
      actual = o.elegir && !esta(m) ? (elegidas[elegidas.length - 1] || null) : m;
      var y = grilla.scrollTop;
      pintar(); grilla.scrollTop = y;
      if (m.el) m.el.focus({ preventScroll: true });
      pintarDetalle(); avisar();
    }

    function reemplazar(m) {
      lista = lista.map(function (x) { return x.ruta === m.ruta ? m : x; });
      elegidas = elegidas.map(function (x) { return x.ruta === m.ruta ? m : x; });
      if (actual && actual.ruta === m.ruta) actual = m;
      avisar();
    }

    function pintarDetalle() {
      detalle.innerHTML = '';
      caja.classList.toggle('con-detalle', !!actual);
      if (!actual) { detalle.appendChild(h('p', { class: 'muted', text: 'Tocá una foto para ver sus datos.' })); return; }
      var m = actual;
      var alt = h('textarea', { rows: '2', id: 'mdAlt', placeholder: 'Ej.: Mujer leyendo en un sillón junto a la ventana' }); alt.value = m.alt;
      var tit = h('input', { type: 'text', id: 'mdTit', placeholder: 'Opcional, para encontrarla más fácil' }); tit.value = m.titulo;
      var estado = h('small', { class: 'muted' });
      function guardar() {
        if (alt.value === m.alt && tit.value === m.titulo) return;
        estado.textContent = 'Guardando…';
        P.api('medio_guardar', { ruta: m.ruta, alt: alt.value, titulo: tit.value }).then(function (x) {
          m = x; reemplazar(x); estado.textContent = 'Guardado ✓'; var y = grilla.scrollTop; pintar(); grilla.scrollTop = y;
        }).catch(function (e) { estado.textContent = e.message; });
      }
      alt.addEventListener('change', guardar); tit.addEventListener('change', guardar);
      var usos = h('div', { class: 'md-usos' }, [h('small', { class: 'muted', text: 'Buscando dónde se usa…' })]), donde = null;
      P.api('medio_usos', { ruta: m.ruta }).then(function (u) {
        donde = u; usos.innerHTML = '';
        if (!u.length) { usos.appendChild(h('small', { class: 'muted', text: m.subida ? 'No se usa en ninguna nota ni página del panel.' : 'Es parte del sitio: puede estar usada en sus páginas.' })); return; }
        usos.appendChild(h('small', { class: 'muted', text: 'Se usa en:' }));
        usos.appendChild(h('ul', {}, u.slice(0, 8).map(function (x) { return h('li', { text: x.titulo + (x.tipo === 'nota' ? ' (nota)' : '') }); })));
        if (u.length > 8) usos.appendChild(h('small', { class: 'muted', text: 'y ' + (u.length - 8) + ' más' }));
      }).catch(function () { usos.innerHTML = ''; });
      var editable = /\.(jpe?g|png|webp)$/i.test(m.ruta);
      [h('div', { class: 'md-previa' }, [h('img', { src: m.url + '?v=' + m.t, alt: '' })]),
        h('div', {}, [h('b', { class: 'md-nombre', text: m.nombre }), h('small', { class: 'muted', text: [m.w ? m.w + ' × ' + m.h + ' px' : '', peso(m.peso), dia(m.fecha), m.por ? 'subida por ' + m.por : ''].filter(Boolean).join(' · ') })]),
        h('div', { class: 'md-campo' }, [h('label', { for: 'mdAlt', text: 'Qué se ve en la foto' }), alt, h('small', { class: 'muted', text: 'La leen Google, las IA y las personas que no ven.' })]),
        h('div', { class: 'md-campo' }, [h('label', { for: 'mdTit', text: 'Título' }), tit, estado]),
        usos,
        h('div', { class: 'md-botones' }, [
          editable ? btn('Recortar, girar o achicar', function () { editarFoto(m).then(function (n) { if (!n) return; filtro.de = 'subida'; actual = n; elegidas = o.varias ? elegidas.map(function (x) { return x.ruta === m.ruta ? n : x; }) : [n]; pintarSeg(); pintar(); pintarDetalle(); avisar(); decir('Lista. La foto original sigue en la biblioteca.'); }); }, 'small') : null,
          btn('Copiar dirección', function () { navigator.clipboard.writeText(new URL(m.url, location.href).href).then(function () { decir('Dirección copiada.'); }, function () { decir('El navegador no dejó copiar.', true); }); }, 'small'),
          m.subida ? btn('Borrar', function () {
            var t = donde && donde.length ? 'Esta foto se usa en ' + donde.length + (donde.length === 1 ? ' lugar' : ' lugares') + ' (' + donde[0].titulo + (donde.length > 1 ? '…' : '') + ') y ahí se va a ver rota. ¿Borrarla igual?' : '¿Borrar esta foto? Se puede deshacer.';
            if (!confirm(t)) return;
            P.api('medio_borrar', { ruta: m.ruta }).then(function () {
              borrada = m; lista = lista.filter(function (x) { return x.ruta !== m.ruta; }); elegidas = elegidas.filter(function (x) { return x.ruta !== m.ruta; }); actual = null;
              pintarSeg(); pintar(); pintarDetalle(); avisar();
              decir('Foto borrada. ', false, btn('Deshacer', function () { P.api('medio_restaurar', { ruta: borrada.ruta }).then(function (x) { lista.unshift(x); actual = x; pintarSeg(); pintar(); pintarDetalle(); decir('La foto volvió a la biblioteca.'); }).catch(function (e) { decir(e.message, true); }); }, 'small'));
            }).catch(function (e) { decir(e.message, true); });
          }, 'small danger') : null
        ].filter(Boolean))
      ].forEach(function (x) { detalle.appendChild(x); });
    }

    function recibir(files) {
      var cola = Array.prototype.filter.call(files || [], function (f) { return /^image\//.test(f.type) || /\.hei[cf]$/i.test(f.name); });
      if (!cola.length) { if (files && files.length) decir('Eso no es una foto.', true); return; }
      if (o.elegir && !o.varias) cola = cola.slice(0, 1);
      var bien = [], mal = [], total = cola.length;
      (function seguir() {
        var f = cola.shift();
        if (!f) {
          if (bien.length) {
            filtro.de = 'subida'; filtro.q = ''; buscar.value = '';
            elegidas = o.varias ? elegidas.concat(bien) : [bien[bien.length - 1]]; actual = bien[bien.length - 1];
            pintarSeg(); pintar(); pintarDetalle(); avisar(); grilla.scrollTop = 0;
          }
          decir((bien.length ? (bien.length === 1 ? 'Foto subida a ' + sitio() + '. Escribí qué se ve en ella.' : bien.length + ' fotos subidas a ' + sitio() + '.') : '') + (mal.length ? ' No se pudo: ' + mal.join('; ') : ''), !!mal.length);
          return;
        }
        decir('Subiendo ' + (total - cola.length) + ' de ' + total + '…');
        subir(f).then(function (m) { bien.push(m); }, function (e) { mal.push(f.name + ' (' + e.message + ')'); }).then(seguir);
      })();
    }

    caja.classList.add('md');
    ['dragenter', 'dragover'].forEach(function (ev) { caja.addEventListener(ev, function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) { e.preventDefault(); caja.classList.add('soltar'); } }); });
    ['dragleave', 'drop'].forEach(function (ev) { caja.addEventListener(ev, function (e) { if (ev === 'drop' || !caja.contains(e.relatedTarget)) caja.classList.remove('soltar'); }); });
    caja.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files.length) { e.preventDefault(); recibir(e.dataTransfer.files); } });
    caja.appendChild(h('div', { class: 'md-barra' }, [h('label', { class: 'btn primary upload' }, [(o.elegir && !o.varias ? 'Subir foto a ' : 'Subir fotos a ') + sitio(), file]), seg, buscar]));
    caja.appendChild(aviso);
    caja.appendChild(h('div', { class: 'md-cuerpo' }, [grilla, detalle]));
    grilla.appendChild(h('p', { class: 'muted', text: 'Cargando…' }));
    pintarDetalle();
    traer(true).then(function () {
      if (!lista.some(function (m) { return m.subida; }) && lista.length) filtro.de = 'sitio';
      pintarSeg(); pintar();
    }).catch(function (e) { grilla.innerHTML = ''; decir(e.message, true); });
  }

  /* ---------- ventanas ---------- */

  /** Ventana común: devuelve { d, cuerpo, pie, cerrar }. */
  function ventana(titulo, cls, alCerrar) {
    var cuerpo = h('div', { class: 'vn-cuerpo' }), pie = h('div', { class: 'vn-pie' });
    var d = h('dialog', { class: 'vn ' + (cls || ''), 'aria-label': titulo }, [
      h('div', { class: 'vn-cab' }, [h('h2', { text: titulo }), h('button', { type: 'button', class: 'vn-x', 'aria-label': 'Cerrar', on: { click: function () { d.close(); } } }, ['✕'])]), cuerpo, pie]);
    d.addEventListener('close', function () { d.remove(); if (alCerrar) alCerrar(); });
    document.body.appendChild(d);
    d.showModal();
    return { d: d, cuerpo: cuerpo, pie: pie, cerrar: function () { d.close(); } };
  }

  function elegir(o) {
    o = o || {};
    return new Promise(function (ok) {
      var res = [];
      var v = ventana(o.titulo || (o.varias ? 'Elegí las fotos' : 'Elegí una foto'), 'vn-grande', function () { ok(res); });
      var usar = btn(o.boton || 'Usar esta foto', function () { listo(sel); }, 'primary'), sel = [];
      function listo(l) { if (!l.length) return; res = l; v.cerrar(); }
      usar.disabled = true;
      v.pie.appendChild(btn('Cancelar', v.cerrar)); v.pie.appendChild(usar);
      armar(v.cuerpo, { elegir: true, varias: !!o.varias, alUsar: listo, alCambiar: function (l) {
        sel = l.slice(); usar.disabled = !l.length;
        if (o.varias) usar.textContent = l.length ? 'Usar ' + l.length + (l.length === 1 ? ' foto' : ' fotos') : 'Usar fotos';
      } });
    });
  }

  /** Recortar, girar y achicar. Guarda una foto nueva: la original no se toca. */
  function editarFoto(m) {
    return new Promise(function (ok) {
      var res = null, v = ventana('Editar foto', 'vn-grande', function () { ok(res); });
      var lienzo = h('canvas', {}), marco = h('div', { class: 'rc-marco', tabindex: '0', role: 'group', 'aria-label': 'Recorte: se mueve con las flechas y se agranda o achica con Mayúsculas y las flechas' });
      var zona = h('div', { class: 'rc-zona' }, [lienzo, marco]);
      var ancho = h('input', { type: 'number', min: '50', max: '4000', step: '10', id: 'rcAncho' }), info = h('small', { class: 'muted', role: 'status' });
      var img = new Image(), giro = 0, espejo = false, prop = 0, r = { x: 0, y: 0, w: 1, h: 1 }, anchoTocado = false;
      ['no', 'ne', 'so', 'se'].forEach(function (z) { marco.appendChild(h('i', { class: 'rc-' + z, 'data-z': z })); });

      function dibujar(c, max) {
        var acostada = giro % 180 !== 0, w = acostada ? img.naturalHeight : img.naturalWidth, hh = acostada ? img.naturalWidth : img.naturalHeight;
        var k = max ? Math.min(1, max / Math.max(w, hh)) : 1;
        c.width = Math.round(w * k); c.height = Math.round(hh * k);
        var x = c.getContext('2d'); x.imageSmoothingQuality = 'high';
        x.translate(c.width / 2, c.height / 2); x.rotate(giro * Math.PI / 180); if (espejo) x.scale(-1, 1);
        x.drawImage(img, -img.naturalWidth * k / 2, -img.naturalHeight * k / 2, img.naturalWidth * k, img.naturalHeight * k);
        return c;
      }
      function real() { var a = giro % 180 !== 0; return { w: (a ? img.naturalHeight : img.naturalWidth) * r.w, h: (a ? img.naturalWidth : img.naturalHeight) * r.h }; }
      function pintar() {
        ['left', 'top', 'width', 'height'].forEach(function (p, i) { marco.style[p] = [r.x, r.y, r.w, r.h][i] * 100 + '%'; });
        var t = real();
        if (!anchoTocado) ancho.value = Math.round(t.w);
        var w = Math.min(+ancho.value || t.w, t.w);
        info.textContent = 'Va a quedar de ' + Math.round(w) + ' × ' + Math.round(w * t.h / t.w) + ' px. En una nota alcanza con 1600 de ancho.';
      }
      function proporcion(p) {
        prop = p;
        if (p) { var a = lienzo.width / lienzo.height, w = 1, hh = a / p; if (hh > 1) { hh = 1; w = p / a; } r = { x: (1 - w) / 2, y: (1 - hh) / 2, w: w, h: hh }; }
        pintar();
      }
      function todo() { r = { x: 0, y: 0, w: 1, h: 1 }; dibujar(lienzo, 1400); proporcion(prop); }
      function tamano(z, x, y) {   /* esquina z hasta el punto x,y (de 0 a 1) */
        var x2 = r.x + r.w, y2 = r.y + r.h, izq = z[1] === 'o', arr = z[0] === 'n', a = lienzo.width / lienzo.height;
        x = Math.max(0, Math.min(1, x)); y = Math.max(0, Math.min(1, y));
        var w = Math.max(.05, izq ? x2 - x : x - r.x), hh = Math.max(.05, arr ? y2 - y : y - r.y);
        if (prop) { hh = w * a / prop; var mh = arr ? y2 : 1 - r.y; if (hh > mh) { hh = mh; w = hh * prop / a; } }
        w = Math.min(w, izq ? x2 : 1 - r.x); hh = Math.min(hh, arr ? y2 : 1 - r.y);
        r = { x: izq ? x2 - w : r.x, y: arr ? y2 - hh : r.y, w: w, h: hh };
      }
      function mover(x, y) { r.x = Math.max(0, Math.min(1 - r.w, x)); r.y = Math.max(0, Math.min(1 - r.h, y)); }
      marco.addEventListener('pointerdown', function (e) {
        e.preventDefault(); marco.focus(); marco.setPointerCapture(e.pointerId);
        var z = e.target.getAttribute('data-z'), b = lienzo.getBoundingClientRect(), dx = (e.clientX - b.left) / b.width - r.x, dy = (e.clientY - b.top) / b.height - r.y;
        function mv(ev) { var x = (ev.clientX - b.left) / b.width, y = (ev.clientY - b.top) / b.height; if (z) tamano(z, x, y); else mover(x - dx, y - dy); pintar(); }
        function fin() { marco.removeEventListener('pointermove', mv); marco.removeEventListener('pointerup', fin); marco.removeEventListener('pointercancel', fin); }
        marco.addEventListener('pointermove', mv); marco.addEventListener('pointerup', fin); marco.addEventListener('pointercancel', fin);
      });
      marco.addEventListener('keydown', function (e) {
        var d = { ArrowLeft: [-.01, 0], ArrowRight: [.01, 0], ArrowUp: [0, -.01], ArrowDown: [0, .01] }[e.key];
        if (!d) return;
        e.preventDefault();
        if (e.shiftKey) tamano('se', r.x + r.w + d[0], r.y + r.h + d[1]); else mover(r.x + d[0], r.y + d[1]);
        pintar();
      });
      var props = h('select', { 'aria-label': 'Forma del recorte', on: { change: function () { if (props.value === '0') { prop = 0; r = { x: 0, y: 0, w: 1, h: 1 }; pintar(); } else proporcion(+props.value); } } },
        [['0', 'Libre'], [16 / 9, 'Apaisada 16:9 (portada)'], [4 / 3, 'Apaisada 4:3'], [1, 'Cuadrada'], [3 / 4, 'Parada 3:4'], [9 / 16, 'Historia 9:16']].map(function (x) { return h('option', { value: String(x[0]), text: x[1] }); }));
      ancho.addEventListener('input', function () { anchoTocado = ancho.value !== ''; pintar(); });
      function girar(g) { giro = (giro + g + 360) % 360; anchoTocado = false; todo(); }
      v.cuerpo.appendChild(h('div', { class: 'rc-barra' }, [
        h('label', {}, ['Forma ', props]), btn('↺ Girar', function () { girar(-90); }, 'small'), btn('↻ Girar', function () { girar(90); }, 'small'), btn('⇋ Espejo', function () { espejo = !espejo; todo(); }, 'small'),
        h('label', { for: 'rcAncho' }, ['Ancho ', ancho, ' px'])]));
      v.cuerpo.appendChild(h('div', { class: 'rc-fondo' }, [zona]));
      v.cuerpo.appendChild(info);
      var g = btn('Guardar como foto nueva', function () {
        g.disabled = true; info.textContent = 'Guardando…';
        var t = dibujar(document.createElement('canvas')), w = Math.max(50, Math.min(Math.round(+ancho.value || 1e9), Math.round(real().w))), c = document.createElement('canvas');
        c.width = w; c.height = Math.max(1, Math.round(w * real().h / real().w));
        var x = c.getContext('2d'); x.imageSmoothingQuality = 'high'; x.drawImage(t, r.x * t.width, r.y * t.height, r.w * t.width, r.h * t.height, 0, 0, c.width, c.height);
        var png = !/\.jpe?g$/i.test(m.ruta) && transparente(c);
        aBlob(c, png ? 'image/png' : 'image/jpeg', .88).then(function (b) {
          return subir(new File([b], m.nombre.replace(/(-[0-9a-f]{6})?\.[^.]+$/, '') + (png ? '.png' : '.jpg'), { type: b.type }), { alt: m.alt, titulo: m.titulo });
        }).then(function (n) { res = n; v.cerrar(); }).catch(function (e) { info.textContent = e.message; g.disabled = false; });
      }, 'primary');
      g.disabled = true;
      v.pie.appendChild(btn('Cancelar', v.cerrar)); v.pie.appendChild(g);
      img.onload = function () { g.disabled = false; todo(); };
      img.onerror = function () { info.textContent = 'No se pudo abrir la foto.'; };
      img.src = m.url + '?v=' + m.t;
    });
  }

  window.CMSMedios = {
    preparar: function (x) { P = x; },
    subir: subir, sitio: sitio, elegir: elegir, editar: editarFoto, ventana: ventana, mini: mini,
    lista: function () { return traer(false); },
    /** La ficha de una foto por su dirección, si está en la biblioteca. */
    porUrl: function (u) { var r = ''; try { r = decodeURIComponent(new URL(u, location.href).pathname); } catch (e) { return null; } return (lista || []).filter(function (m) { return r === '/' + m.ruta || r.slice(-m.ruta.length - 1) === '/' + m.ruta; })[0] || null; },
    vista: function (caja) { var c = h('div', { class: 'md-pagina' }); caja.appendChild(c); armar(c, {}); }
  };
})();
