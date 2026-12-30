/* Integraciones y conversiones. Todo lo que viene del servidor se escribe como texto (nunca como HTML). */
(function () {
  var raiz = document.getElementById('integra'), E = null;
  var h = function (t, a) {
    var x = document.createElement(t), hijos = [].slice.call(arguments, 2);
    for (var k in a || {}) { if (k === 'on') for (var ev in a.on) x.addEventListener(ev, a.on[ev]); else if (a[k] === true) x.setAttribute(k, ''); else if (a[k] !== false && a[k] != null) x.setAttribute(k, a[k]); }
    hijos.flat(5).forEach(function (c) { if (c != null && c !== false) x.append(c); });
    return x;
  };
  var pedir = function (o) {
    return fetch('guardar.php', o ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': raiz.dataset.csrf }, body: JSON.stringify(o) } : {})
      .then(function (r) { return r.json(); }).then(function (r) { if (!r.ok) throw new Error(r.error); E = r.estado; dibujar(); });
  };
  var logo = function (c, chico) { return h('span', { class: 'logo' + (chico ? ' chico' : ''), style: 'background:' + c.color, 'aria-hidden': 'true' }, c.letra); };
  var frase = function (c) { var d = E.disparadores[c.cuando]; return d.nombre + (c.valor ? ': ' + c.valor : ''); };
  var codigo = function (p, v) { return (E.codigos[p].opciones || {})[v] || v; };

  var ventana = function (titulo, sub, cuerpo) {
    var v = h('dialog', { 'aria-label': titulo, on: { close: function () { v.remove(); }, click: function (e) { if (e.target === v) v.close(); } } },
      h('div', { class: 'dentro' }, h('div', { class: 'cabeza' }, h('div', {}, h('h2', {}, titulo), sub && h('p', {}, sub)),
        h('button', { class: 'cerrar', 'aria-label': 'Cerrar', on: { click: function () { v.close(); } } }, '×')), cuerpo));
    raiz.append(v); v.showModal(); return v;
  };
  var guardar = function (v, o, donde, b) {
    b.disabled = true;
    pedir(o).then(function () { v.close(); }).catch(function (e) { b.disabled = false; donde.replaceChildren(h('div', { class: 'error', role: 'alert' }, e.message)); });
  };

  /* ── Agregar integración: lo que falta se puede tocar, lo conectado sale en verde ── */
  var elegir = function () {
    var g = {};
    Object.keys(E.catalogo).forEach(function (id) { (g[E.catalogo[id].grupo] = g[E.catalogo[id].grupo] || []).push(id); });
    var v = ventana('Agregar integración', 'Tocá la que quieras conectar. En verde, las que ya están.', Object.keys(g).map(function (n) {
      return h('div', {}, h('h3', {}, n), g[n].map(function (id) {
        var c = E.catalogo[id];
        return h('button', { class: 'opcion' + (c.por ? ' si' : ''), on: { click: function () { v.close(); editar(id); } } }, logo(c),
          h('span', { class: 'que' }, h('b', {}, c.nombre), h('small', {}, c.para)), c.por ? h('span', { class: 'ok' }, 'Conectado') : h('span', { class: 'mas' }, 'Conectar'));
      }));
    }));
  };

  var editar = function (id) {
    var c = E.catalogo[id], tm = c.por === 'tag_manager', err = h('div'), ent = {};
    var campos = Object.keys(c.campos).map(function (k) {
      var f = c.campos[k];
      ent[k] = h('input', { type: f.secreto ? 'password' : 'text', autocomplete: f.secreto ? 'new-password' : 'off', spellcheck: 'false',
        placeholder: f.secreto && c.clave ? 'Guardada: ' + c.clave + '. Pegá otra para cambiarla' : 'Ej. ' + f.ejemplo });
      if (!f.secreto) ent[k].value = c.valor;
      if (!f.secreto && tm && c.valor) ent[k].readOnly = true;
      return h('label', { class: 'campo' }, h('b', {}, f.etiqueta), ent[k], h('small', {}, f.ayuda));
    });
    var solo = tm && Object.keys(c.campos).length === 1;
    var b = h('button', { class: 'b azul', on: { click: function () {
      var d = {}; for (var k in ent) d[k] = ent[k].value;
      guardar(v, { a: 'conectar', cual: id, datos: d }, err, b);
    } } }, c.por ? 'Guardar' : 'Conectar');
    var v = ventana(c.nombre, tm ? 'Ya lo carga Tag Manager. Acá no se vuelve a cargar, así no cuenta dos veces.' : c.para, [campos, err, h('div', { class: 'pie' },
      c.propia && h('button', { class: 'b texto', on: { click: function () { if (this.dataset.si) return guardar(v, { a: 'quitar', cual: id }, err, b); this.dataset.si = 1; this.textContent = 'Tocá otra vez para desconectar'; } } }, 'Desconectar'),
      solo ? h('button', { class: 'b', on: { click: function () { v.close(); } } }, 'Listo') : b)]);
  };

  /* ── Conversión: cuando pase esto, avisale a estos ── */
  var conversion = function (id, cuando, dato) {
    var c = id ? E.conversiones[id] : { cuando: cuando || 'whatsapp', valor: dato || '', avisar: {} }, err = h('div'), dest = h('div'), caja = h('div'), ent = {}, valor = null, b = null;
    var sel = h('select', { on: { change: function () { pintar(true); } } }, Object.keys(E.disparadores).map(function (k) { return h('option', { value: k, selected: k === c.cuando }, E.disparadores[k].nombre); }));
    var pintar = function (cambio) {
      var d = E.disparadores[sel.value];
      valor = null; ent = {};
      caja.replaceChildren(); dest.replaceChildren();
      if (d.valor) { valor = h('input', { type: 'text', placeholder: 'Ej. ' + d.ejemplo }); valor.value = cambio ? '' : c.valor; caja.append(h('label', { class: 'campo' }, h('b', {}, d.valor), valor)); }
      var hay = 0;
      Object.keys(E.catalogo).forEach(function (p) {
        var x = E.catalogo[p], k = E.codigos[p];
        if (!x.destino || !x.por) return;
        hay++;
        if (d.doble.indexOf(p) >= 0) {
          dest.append(h('div', { class: 'destino ya' }, h('label', {}, logo(x, true), x.nombre), h('p', {}, 'Ya lo avisa Tag Manager. No hace falta sumarlo.')));
          return;
        }
        var puesto = !cambio && c.avisar[p] != null, val = puesto ? c.avisar[p] : k[d.evento];
        var campo = k.opciones ? h('select', { 'aria-label': k.etiqueta + ' de ' + x.nombre }, Object.keys(k.opciones).map(function (o) { return h('option', { value: o, selected: o === val }, k.opciones[o]); }))
          : h('input', { type: 'text', 'aria-label': k.etiqueta + ' de ' + x.nombre, placeholder: k.ejemplo ? 'Ej. ' + k.ejemplo : '', spellcheck: 'false' });
        if (!k.opciones) campo.value = val;
        var fila = h('div', { class: 'codigo' }, h('span', {}, k.etiqueta), campo);
        var ch = h('input', { type: 'checkbox', on: { change: function () { fila.hidden = !ch.checked; fila.style.display = ch.checked ? '' : 'none'; cj.classList.toggle('puesto', ch.checked); } } });
        var cj = h('div', { class: 'destino' }, h('label', {}, ch, logo(x, true), x.nombre), fila);
        ch.checked = puesto; ch.dispatchEvent(new Event('change'));
        ent[p] = [ch, campo]; dest.append(cj);
      });
      if (b) b.style.display = Object.keys(ent).length || E.estadisticas ? '' : 'none';
      if (E.estadisticas) dest.prepend(h('div', { class: 'destino ya' }, h('label', {}, 'Estadísticas de este panel'), h('p', {}, 'Siempre la cuenta. Si no marcás nada más, queda solo acá.')));
      if (!hay) dest.append(h('p', { class: 'nota' }, 'Para avisar a otra plataforma, conectala con "Agregar integración".'));
    };
    b = h('button', { class: 'b azul', on: { click: function () {
      var a = {}; for (var p in ent) if (ent[p][0].checked) a[p] = ent[p][1].value;
      guardar(v, { a: 'conversion', id: id || '', cuando: sel.value, valor: valor ? valor.value : '', avisar: a }, err, b);
    } } }, 'Guardar conversión');
    pintar(false);
    var v = ventana(id ? 'Editar conversión' : 'Nueva conversión', '', [h('label', { class: 'campo' }, h('b', {}, 'Cuando pase esto'), sel), caja,
      h('div', { class: 'campo' }, h('b', {}, 'Avisale a'), dest), err, h('div', { class: 'pie' },
        id && h('button', { class: 'b texto', on: { click: function () { if (this.dataset.si) return guardar(v, { a: 'borrar', id: id }, err, b); this.dataset.si = 1; this.textContent = 'Tocá otra vez para borrar'; } } }, 'Borrar'), b)]);
  };

  var dibujar = function () {
    var con = Object.keys(E.catalogo).filter(function (id) { return E.catalogo[id].por; });
    var conv = Object.keys(E.conversiones);
    raiz.replaceChildren(
      h('section', { class: 'caja' },
        h('div', { class: 'cabeza' }, h('div', {}, h('h2', {}, 'Integraciones'), h('p', {}, 'Lo que este sitio tiene conectado.')), h('button', { class: 'b azul', on: { click: elegir } }, 'Agregar integración')),
        con.length ? h('ul', { class: 'lista conex' }, con.map(function (id) {
          var c = E.catalogo[id];
          return h('li', {}, logo(c), h('span', { class: 'que' }, h('b', {}, c.nombre), h('small', {}, (c.valor || 'Código dentro de Tag Manager') + (c.clave ? ' · clave guardada ' + c.clave : ''))),
            h('span', { class: 'ok' }, c.por === 'tag_manager' && id !== 'gtm' ? 'Conectado por Tag Manager' : 'Conectado'), h('button', { class: 'b', 'aria-label': 'Ver ' + c.nombre, on: { click: function () { editar(id); } } }, 'Ver'));
        })) : h('div', { class: 'vacio' }, 'Todavía no hay nada conectado. Tocá "Agregar integración".')),
      h('section', { class: 'caja' },
        h('div', { class: 'cabeza' }, h('div', {}, h('h2', {}, 'Conversiones'), h('p', {}, 'Cuando pase esto, avisale a estos.')), h('button', { class: 'b azul', on: { click: function () { conversion(); } } }, 'Agregar conversión')),
        conv.length ? h('ul', { class: 'lista' }, conv.map(function (id) {
          var c = E.conversiones[id];
          return h('li', {}, h('button', { class: 'llave', role: 'switch', 'aria-checked': String(!!c.activa), 'aria-label': 'Medir: ' + frase(c), on: { click: function () { pedir({ a: 'prender', id: id, si: !c.activa }); } } }),
            h('span', { class: 'que' }, h('b', {}, frase(c)), h('span', { class: 'a' }, !Object.keys(c.avisar).length && 'Solo en Estadísticas', Object.keys(c.avisar).map(function (p) { return h('span', {}, logo(E.catalogo[p], true), E.catalogo[p].nombre, h('em', {}, codigo(p, c.avisar[p]))); }))),
            h('button', { class: 'b', 'aria-label': 'Editar ' + frase(c), on: { click: function () { conversion(id); } } }, 'Editar'));
        })) : h('div', { class: 'vacio' }, 'Todavía no hay conversiones acá. Por ejemplo: cuando tocan WhatsApp, avisale a Meta.')),
      h('p', { class: 'nota' }, E.tag_manager.id ? 'Este sitio usa Tag Manager (' + E.tag_manager.id + '). Lo que ya mide ahí se reconoce y no se cuenta de nuevo. ' : '',
        h('button', { class: 'b', on: { click: function () { var b = this; b.disabled = true; b.textContent = 'Revisando…'; pedir({ a: 'revisar' }).catch(function (e) { alerta(e.message); b.disabled = false; b.textContent = 'Revisar el sitio de nuevo'; }); } } }, 'Revisar el sitio de nuevo')));
  };
  var alerta = function (t) { raiz.prepend(h('div', { class: 'error', role: 'alert' }, t)); };
  /* desde Estadísticas: ?nueva=whatsapp abre la conversión con eso ya elegido (o la que ya existe) */
  var pedida = function () {
    var q = new URLSearchParams(location.search), k = q.get('nueva'), dato = q.get('dato') || '';
    k = { phone: 'telefono', email: 'mail', form: 'formulario', pv: 'pagina', link: 'boton', outbound: 'salida', booking: 'reserva', calendar: 'calendario' }[k] || k;
    if (!k || !E.disparadores[k]) return;
    history.replaceState(null, '', location.pathname);
    var igual = function (t) { return t.trim().toLowerCase(); };
    if (!E.disparadores[k].valor) dato = '';
    conversion(Object.keys(E.conversiones).filter(function (i) { return E.conversiones[i].cuando === k && igual(E.conversiones[i].valor) === igual(dato); })[0], k, dato);
  };
  pedir().then(function () { if (!E.tag_manager.cuando) return pedir({ a: 'revisar' }).catch(function (e) { alerta(e.message); }); }).then(pedida).catch(function (e) { alerta(e.message); });
})();
