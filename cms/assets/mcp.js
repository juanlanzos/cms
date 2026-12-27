/**
 * Sección "Conectar una IA" (módulo mcp): la dirección que se pega en la IA, los códigos y qué hizo cada una.
 *   CMSMcp.vista(caja, {api, h, toast})
 * El código se ve una sola vez, al crearlo o cambiarlo: el servidor guarda solo su huella.
 */
(function () {
  'use strict';
  var P, caja, D, nuevo = null;

  var CORTO = { mirar: 'Solo mirar', cambiar: 'Mirar y cambiar', todo: 'Todo' };
  var NIVELES = [
    ['mirar', 'Solo mirar', 'Lee páginas, notas y estadísticas. No cambia nada.'],
    ['cambiar', 'Mirar y cambiar', 'También edita páginas, escribe notas y sube fotos. No puede borrar.'],
    ['todo', 'Todo', 'También borra e instala módulos. Antes de hacerlo te pide confirmación.']
  ];
  var PASOS = [
    ['Claude', ['En claude.ai abrí Personalizar y después Conectores.', 'Tocá + y elegí Agregar conector personalizado.', 'Poné un nombre y pegá la dirección. Tocá Agregar y después Conectar.', 'Se abre una página de este sitio: pegá el código y tocá Conectar.'],
      'Anda en todos los planes (en el gratis, un solo conector propio). Queda también en la app del celular.'],
    ['ChatGPT', ['En chatgpt.com, desde la compu, abrí la configuración y entrá a Plugins (en algunas cuentas dice Apps o Conectores).', 'Agregá un servidor MCP propio. Si no aparece, primero hay que activar el modo desarrollador.', 'Pegá la dirección y elegí OAuth como forma de entrada.', 'Se abre una página de este sitio: pegá el código y tocá Conectar.'],
      'OpenAI lo ofrece completo en los planes Business, Enterprise y Edu. En los demás puede no aparecer o no dejar hacer cambios.'],
    ['Gemini', ['La app de Gemini hoy acepta conexiones propias solo en Estados Unidos y en inglés.', 'Desde una compu se puede usar Gemini CLI con la dirección y el código: ver Otros programas.'], ''],
    ['Otros programas', ['Sirve cualquier programa que acepte un servidor MCP por HTTP: Claude Code, Cursor, VS Code, Gemini CLI, n8n.', 'Pegá la dirección como servidor.', 'Si pide un encabezado (header), usá Authorization con el valor: Bearer, un espacio y el código.'], '']
  ];

  function h() { return P.h.apply(null, arguments); }
  function btn(t, fn, cls) { return h('button', { type: 'button', class: 'btn' + (cls ? ' ' + cls : ''), on: { click: fn } }, [t]); }
  function cuando(f) {
    if (!f) return 'Todavía no se usó';
    var d = new Date(f);
    return d.toLocaleDateString('es-AR', { day: 'numeric', month: 'short' }) + ', ' + d.toLocaleTimeString('es-AR', { hour: '2-digit', minute: '2-digit', hour12: false });
  }

  function copiable(titulo, valor) {
    var i = h('input', { type: 'text', readonly: true, value: valor, 'aria-label': titulo, on: { focus: function () { i.select(); } } });
    return h('div', { class: 'mcp-copia' }, [i, btn('Copiar', function () {
      var ok = function () { P.toast('Copiado'); };
      if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(valor).then(ok, function () { i.select(); });
      else { i.select(); document.execCommand('copy'); ok(); }
    }, 'primary')]);
  }

  function pedir(accion, datos, dicho) {
    return P.api(accion, datos).then(function (r) { D = r; nuevo = r.nuevo; dibujar(); if (dicho) P.toast(dicho); if (nuevo) caja.querySelector('.mcp-nuevo').scrollIntoView({ block: 'center' }); })
      .catch(function (e) { P.toast(e.message, true); });
  }

  function permisos(elegido, nombre) {
    return h('div', { class: 'mcp-niveles', role: 'radiogroup', 'aria-label': 'Qué puede hacer' }, NIVELES.map(function (n) {
      return h('label', { class: 'mcp-nivel' }, [h('input', { type: 'radio', name: nombre, value: n[0], checked: n[0] === elegido }), h('span', {}, [h('b', { text: n[1] }), h('small', { text: n[2] })])]);
    }));
  }
  function mensajes(si) {
    var c = h('input', { type: 'checkbox', checked: si });
    return D.formularios ? { c: c, el: h('label', { class: 'mcp-tilde' }, [c, h('span', {}, [h('b', { text: 'Puede leer los mensajes de contacto' }), h('small', { text: 'Son datos de clientes: nombre, teléfono y lo que escribieron. Esos datos pasan a la IA.' })])]) } : { c: c, el: null };
  }

  function tarjetaNueva() {
    var n = h('input', { type: 'text', maxlength: 40, placeholder: 'Ej. Claude de Juan', id: 'mcpNombre' });
    var p = permisos('todo', 'mcpnivel'), m = mensajes(false);
    var b = btn('Crear código', function () {
      b.disabled = true;
      pedir('mcp_crear', { nombre: n.value, nivel: p.querySelector('input:checked').value, mensajes: m.c.checked }).then(function () { b.disabled = false; });
    }, 'primary');
    return h('div', { class: 'card' }, [h('h3', { text: '2. Creá un código' }), h('p', { class: 'muted', text: 'Uno por cada IA, así podés cortar una sin tocar las otras.' }),
      h('label', { class: 'field', for: 'mcpNombre' }, [h('span', { text: 'Nombre' }), n]), p, m.el, h('div', {}, [b])]);
  }

  function tarjetaCodigo() {
    var c = D.conexiones.filter(function (x) { return x.id === nuevo.id; })[0] || {};
    return h('div', { class: 'card mcp-nuevo', role: 'status' }, [h('h3', { text: 'Código de ' + c.nombre }), copiable('Código', nuevo.codigo),
      h('p', { class: 'muted', text: 'Copialo ahora: no se vuelve a mostrar. Es como una clave, no lo pases por chat ni por mail. Si lo perdés, creá otro.' }),
      h('div', {}, [btn('Ya lo copié', function () { nuevo = null; dibujar(); })])]);
  }

  function conexion(c) {
    var estado = !c.activa ? 'En pausa' : c.anda ? 'Activa' : 'No anda: ' + c.usuario + ' ya no es admin principal';
    var p = permisos(c.nivel, 'n' + c.id), m = mensajes(c.mensajes);
    var ajustes = h('details', {}, [h('summary', { text: 'Permisos y código' }), h('div', { class: 'mcp-ajustes' }, [p, m.el, h('div', { class: 'mcp-acc' }, [
      btn('Guardar permisos', function () { pedir('mcp_editar', { id: c.id, nivel: p.querySelector('input:checked').value, mensajes: m.c.checked }, 'Guardado'); }, 'primary'),
      btn(c.activa ? 'Pausar' : 'Activar', function () { pedir('mcp_editar', { id: c.id, activa: !c.activa }, c.activa ? 'En pausa' : 'Activa'); }),
      seguro('Cambiar código', 'Sí, cambiar: hay que conectarla de nuevo', function () { pedir('mcp_codigo', { id: c.id }); }),
      seguro('Quitar', 'Sí, quitar', function () { pedir('mcp_quitar', { id: c.id }, 'Se quitó'); }, 'danger')
    ])])]);
    return h('div', { class: 'mcp-con' }, [h('div', { class: 'mcp-fila' }, [h('b', { text: c.nombre }), h('span', { class: 'mcp-estado' + (c.anda ? ' si' : '') , text: estado })]),
      h('p', { class: 'muted', text: CORTO[c.nivel] + (c.mensajes ? ' y mensajes de contacto' : '') + '. Último uso: ' + cuando(c.uso).toLowerCase() + '.' }), ajustes]);
  }
  /** Botón que pide un segundo toque. */
  function seguro(t, pregunta, fn, cls) {
    var b = btn(t, function () {
      if (b.dataset.si) return fn();
      b.dataset.si = '1'; b.textContent = pregunta;
      setTimeout(function () { delete b.dataset.si; b.textContent = t; }, 5000);
    }, cls);
    return b;
  }

  function dibujar() {
    caja.innerHTML = '';
    caja.appendChild(h('div', { class: 'intro' }, [h('h2', { text: 'Conectar una IA' }), h('p', { class: 'muted', text: 'Pedile los cambios a Claude, ChatGPT u otra IA y los hace en el sitio, sin entrar al panel.' })]));
    caja.appendChild(h('div', { class: 'card' }, [h('h3', { text: '1. Copiá la dirección' }), copiable('Dirección', D.direccion), h('p', { class: 'muted', text: 'Es la misma para todas las IA. Sola no abre nada: hace falta el código.' })]));
    caja.appendChild(nuevo ? tarjetaCodigo() : tarjetaNueva());
    caja.appendChild(h('div', { class: 'card' }, [h('h3', { text: '3. Pegalos en la IA' })].concat(PASOS.map(function (p, i) {
      return h('details', { class: 'mcp-pasos', open: i === 0 }, [h('summary', { text: p[0] }), h('ol', {}, p[1].map(function (x) { return h('li', { text: x }); })), p[2] ? h('p', { class: 'muted', text: p[2] }) : null]);
    }))));
    caja.appendChild(h('div', { class: 'card' }, [h('h3', { text: 'Conexiones' })].concat(D.conexiones.length ? D.conexiones.map(conexion) : [h('p', { class: 'muted', text: 'Todavía no hay ninguna.' })])));
    caja.appendChild(h('div', { class: 'card' }, [h('h3', { text: 'Últimos cambios hechos por una IA' }), D.registro.length ? h('ul', { class: 'mcp-reg' }, D.registro.map(function (r) {
      return h('li', {}, [h('span', { class: 'muted', text: cuando(r.fecha) }), h('span', {}, [h('b', { text: r.nombre }), ' ' + r.que.replace(/_/g, ' ') + (r.sobre ? ': ' + r.sobre : ''), r.resultado !== 'listo' ? h('small', { class: 'mcp-mal', text: 'No se hizo. ' + r.resultado }) : null])]);
    })) : h('p', { class: 'muted', text: 'Cuando una IA cambie algo, queda anotado acá.' })]));
    caja.appendChild(h('div', { class: 'card' }, [h('h3', { text: 'Qué queda solo en el panel' }), h('p', { class: 'muted', text: 'Usuarios, claves, el código que se inserta en el sitio, las actualizaciones y estas conexiones. Ninguna IA los puede tocar.' })]));
  }

  window.CMSMcp = { vista: function (donde, presta) {
    P = presta; caja = donde; nuevo = null;
    caja.appendChild(h('p', { class: 'muted', text: 'Cargando…' }));
    P.api('mcp_estado').then(function (r) { D = r; dibujar(); }).catch(function (e) { caja.innerHTML = ''; caja.appendChild(h('p', { class: 'error', text: e.message })); });
  } };
})();
