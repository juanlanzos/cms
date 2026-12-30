/**
 * Panel en el celular (hasta 900 px): cabecera limpia (nombre del sitio, buscar, tu cuenta), barra fija abajo y menú con buscador.
 * Igual que el Panel de las tiendas (habi-core, components/Panel/Celular). Sirve para el panel y para toda pantalla con
 * marco (cms/marco.php): no repite la lista de secciones, la lee del menú de la izquierda (.pmenu) y de la cabecera (.pcab).
 * Sin este archivo queda el menú de siempre (botón "Menú"). Doc: docs/MODULOS.md → "Panel en el celular".
 */
(function () {
  'use strict';
  var app = document.getElementById('app');
  var menu = app && app.querySelector('.pmenu'), cab = app && app.querySelector('.pcab');
  if (!menu || !cab) return;

  /* accesos fijos de la barra: los primeros 4 que tenga este sitio */
  var ATAJOS = ['inicio', 'estadisticas', 'form', 'blog', 'editor', 'robots', 'medios', 'metadatos'];
  /* nombre corto para que entre en la barra */
  var CORTO = { form: 'Mensajes', editor: 'Editor', robots: 'Robots', medios: 'Fotos' };
  /* otras formas de buscar cada sección */
  var PALABRAS = {
    marca: 'logo colores color identidad tono',
    estadisticas: 'visitas personas trafico analytics numeros', editor: 'texto foto pagina cambiar link imagen', paginas: 'nueva borrar borrador',
    variables: 'precio telefono direccion horario whatsapp dato', blog: 'nota articulo escribir publicar', medios: 'imagen foto subir galeria',
    form: 'mensaje consulta contacto mail correo recibidos', metadatos: 'google titulo descripcion seo compartir', robots: 'google bing ia chatgpt posicionamiento seo',
    modulos: 'instalar funcion agregar', mcp: 'claude chatgpt conectar', users: 'clave contrasena persona acceso', settings: 'copia ajustes permisos mantenimiento'
  };
  var GRUPO_IC = { Sitio: 'M3 5h18v14H3zM3 9h18M7 13h5M7 16h8' };
  var X = 'M6 6l12 12M18 6 6 18', LUPA = 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4', FLECHA = 'M6 9l6 6 6-6';

  function el(tag, attrs, hijos) {
    var n = document.createElement(tag), k;
    for (k in attrs || {}) if (k === 'click') n.addEventListener('click', attrs[k]); else if (attrs[k] != null) n.setAttribute(k, attrs[k]);
    (hijos || []).forEach(function (h) { if (h) n.appendChild(typeof h === 'string' ? document.createTextNode(h) : h); });
    return n;
  }
  function trazo(d) {
    var ns = 'http://www.w3.org/2000/svg', s = document.createElementNS(ns, 'svg'), p = document.createElementNS(ns, 'path');
    s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('class', 'pic'); s.setAttribute('aria-hidden', 'true'); p.setAttribute('d', d); s.appendChild(p);
    return s;
  }
  function plano(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }

  /** Secciones por grupo, tal como están en el menú de la izquierda. */
  function leer() {
    var grupos = [], g = null;
    Array.prototype.forEach.call(menu.children, function (n) {
      if (n.classList.contains('pgrupo')) { g = { nombre: n.textContent.trim(), items: [] }; grupos.push(g); }
      if (n.tagName === 'UL' && g) Array.prototype.forEach.call(n.querySelectorAll('.pnav-it'), function (a) {
        var nombre = a.querySelector('span').textContent.trim(), p = a.querySelector('path');
        g.items.push({ id: a.getAttribute('data-id') || nombre, nombre: nombre, desc: (a.title || '').replace(nombre + ': ', ''), d: p ? p.getAttribute('d') : '', on: a.classList.contains('on'), grupo: g.nombre, nodo: a });
      });
    });
    return grupos;
  }
  function todas(gr) { return gr.reduce(function (t, g) { return t.concat(g.items); }, []); }

  /* ===== últimas usadas (en este equipo) ===== */
  function recientes() { try { var r = JSON.parse(localStorage.getItem('cmsRecientes') || '[]'); return Array.isArray(r) ? r : []; } catch (e) { return []; } }
  function anotar(id) { try { localStorage.setItem('cmsRecientes', JSON.stringify([id].concat(recientes().filter(function (x) { return x !== id; })).slice(0, 8))); } catch (e) { /* no se recuerda */ } }

  /* ===== hojas que suben desde abajo ===== */
  var hoja = null;
  function cerrarHoja() { if (!hoja) return; hoja.remove(); hoja = null; document.documentElement.classList.remove('pm-hoja-abierta'); }
  function abrirHoja(titulo, cuerpo, alta) {
    cerrarHoja();
    var volver = function () { history.back(); };
    hoja = el('div', { class: 'pm-hoja' }, [
      el('div', { class: 'pm-fondo', click: volver }),
      el('div', { class: 'pm-caja' + (alta ? ' alta' : ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': titulo }, [
        el('div', { class: 'pm-tit' }, [el('b', {}, [titulo]), el('button', { type: 'button', class: 'pm-ic', 'aria-label': 'Cerrar', click: volver }, [trazo(X)])]),
        el('div', { class: 'pm-cuerpo' }, cuerpo)
      ])
    ]);
    app.appendChild(hoja);
    document.documentElement.classList.add('pm-hoja-abierta');
    /* un paso en el historial: el "atrás" del teléfono cierra la hoja en vez de salir del panel */
    history.pushState({ hoja: 1 }, '', location.href);
  }
  window.addEventListener('popstate', cerrarHoja);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && hoja) history.back(); });

  function ir(x) {
    var a = x.nodo, habia = !!hoja;
    cerrarHoja();
    if (x.on) { if (habia) history.back(); return; }
    if (a.tagName === 'A') { if (habia) location.replace(a.href); else location.href = a.href; return; }
    window.cmsReemplazarPaso = habia; /* la hoja ya sumó un paso: la sección ocupa ese lugar (admin.js) */
    a.click();
    window.cmsReemplazarPaso = false;
    window.scrollTo(0, 0);
  }

  function fila(x, detalle) {
    return el('button', { type: 'button', class: 'pm-fila' + (x.on ? ' on' : ''), 'aria-current': x.on ? 'page' : null, click: function () { ir(x); } },
      [trazo(x.d), el('span', {}, [el('b', {}, [x.nombre]), detalle ? el('small', {}, [detalle]) : null])]);
  }

  function abrirMenu(buscar) {
    var gr = leer(), lista = el('div'), pocas = todas(gr).length <= 9;
    var campo = el('input', { type: 'search', placeholder: 'Buscar: precio, foto, mensajes…', 'aria-label': 'Buscar en el panel', autocomplete: 'off', enterkeyhint: 'search' });
    var res = [];
    function pintar() {
      var q = plano(campo.value).trim();
      lista.textContent = '';
      if (q) {
        var pal = q.split(/\s+/);
        res = todas(gr).map(function (x) {
          var n = plano(x.nombre), t = n + ' ' + plano(x.desc) + ' ' + plano(x.grupo) + ' ' + (PALABRAS[x.id] || '');
          return { x: x, p: n.indexOf(q) >= 0 ? 9 : pal.filter(function (w) { return w.length > 2 && t.indexOf(w.length > 4 ? w.replace(/(es|s)$/, '') : w) >= 0; }).length };
        }).filter(function (r) { return r.p; }).sort(function (a, b) { return b.p - a.p; }).map(function (r) { return r.x; });
        res.forEach(function (x) { lista.appendChild(fila(x, x.desc)); });
        if (!res.length) lista.appendChild(el('p', { class: 'pm-nada' }, ['No hay una sección con ese nombre.']));
        return;
      }
      if (!pocas) {
        var fijos = atajos(gr), ult = recientes().map(function (id) { return todas(gr).filter(function (x) { return x.id === id && !x.on && fijos.indexOf(x) < 0; })[0]; }).filter(Boolean).slice(0, 4);
        if (ult.length) {
          lista.appendChild(el('p', { class: 'pm-sub' }, ['Últimas que usaste']));
          lista.appendChild(el('div', { class: 'pm-chips' }, ult.map(function (x) { return el('button', { type: 'button', click: function () { ir(x); } }, [trazo(x.d), x.nombre]); })));
        }
      }
      gr.forEach(function (g) {
        if (pocas) { lista.appendChild(el('p', { class: 'pm-sub' }, [g.nombre])); g.items.forEach(function (x) { lista.appendChild(fila(x)); }); return; }
        /* un grupo de una sola sección no hace falta abrirlo */
        if (g.items.length === 1) { lista.appendChild(grupo(g, g.items[0])); return; }
        lista.appendChild(grupo(g));
      });
    }
    function grupo(g, sola) {
      var aca = g.items.some(function (x) { return x.on; });
      var dentro = el('div', { class: 'pm-dentro', hidden: '' }, sola ? [] : g.items.map(function (x) { return fila(x); }));
      var b = el('button', { type: 'button', class: 'pm-grupo', 'aria-expanded': sola ? null : 'false', click: function () {
        if (sola) return ir(sola);
        var abre = dentro.hidden;
        Array.prototype.forEach.call(lista.querySelectorAll('.pm-dentro'), function (d) { d.hidden = true; if (d.previousSibling.hasAttribute('aria-expanded')) d.previousSibling.setAttribute('aria-expanded', 'false'); });
        dentro.hidden = !abre; b.setAttribute('aria-expanded', String(abre));
        if (abre) b.parentNode.scrollIntoView({ block: 'nearest' });
      } }, [el('i', { class: aca ? 'aca' : null }, [trazo(sola ? sola.d : GRUPO_IC[g.nombre] || g.items[0].d)]),
        el('span', {}, [el('b', {}, [sola ? sola.nombre : g.nombre]), el('small', {}, [sola ? sola.desc : g.items.map(function (x) { return x.nombre; }).join(', ')])]), sola ? null : trazo(FLECHA)]);
      return el('div', { class: 'pm-g' }, [b, dentro]);
    }
    campo.addEventListener('input', pintar);
    campo.addEventListener('keydown', function (e) { if (e.key === 'Enter' && res[0] && campo.value.trim()) ir(res[0]); });
    pintar();
    abrirHoja('Menú', [el('div', { class: 'pm-busca' }, [trazo(LUPA), campo]), lista], true);
    if (buscar) campo.focus();
  }

  /** Lo de los botones de la cabecera de la compu, en una lista y con su nombre. */
  function abrirCuenta() {
    var cosas = [el('a', { class: 'pm-fila', href: '/', target: '_blank', rel: 'noopener' }, [trazo('M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5'), el('span', {}, [el('b', {}, ['Ver sitio'])])])];
    var salir = cab.querySelector('.pbtn.salir');
    if (salir) cosas.push(el('button', { type: 'button', class: 'pm-fila salir', click: function () { salir.click(); } }, [trazo('M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 16l-4-4 4-4M6 12h10'), el('span', {}, [el('b', {}, ['Cerrar sesión'])])]));
    var otros = cab.querySelectorAll('.pselector-it');
    if (otros.length) {
      cosas.push(el('p', { class: 'pm-sub linea' }, ['Ir a otro panel']));
      cosas.push(el('div', { class: 'pm-paneles' }, Array.prototype.map.call(otros, function (a) {
        var c = a.cloneNode(true); c.className = 'pm-fila' + (a.classList.contains('actual') ? ' actual' : '') + (a.classList.contains('principal') ? ' principal' : ''); return c;
      })));
    }
    var quien = cab.querySelector('.pcab-titulo p');
    abrirHoja('Tu cuenta', (quien ? [el('p', { class: 'pm-quien' }, [quien.textContent])] : []).concat(cosas));
  }

  /* ===== cabecera y barra ===== */
  var logo = cab.querySelector('.pcab-logo img'), quien = cab.querySelector('.pcab-titulo p');
  var persona = ((quien ? quien.textContent : '').split(' · ').pop() || 'A').trim();
  var nombre = el('small', { class: 'pm-nombre' }), titulo = cab.querySelector('.pcab-titulo h1');
  var arriba = el('header', { class: 'pm-cab' }, [
    el('div', { class: 'pm-izq' }, [logo ? el('img', { src: logo.getAttribute('src'), alt: '' }) : null, el('div', {}, [el('b', { class: 'pm-sitio' }, [titulo ? titulo.textContent : document.title.split(' · ').pop()]), nombre])]),
    el('button', { type: 'button', class: 'pm-ic', 'aria-label': 'Buscar en el panel', click: function () { abrirMenu(true); } }, [trazo(LUPA)]),
    el('button', { type: 'button', class: 'pm-ic', 'aria-label': 'Tu cuenta', click: abrirCuenta }, [el('span', { class: 'pm-av', 'aria-hidden': 'true' }, [persona.charAt(0).toUpperCase()])])
  ]);
  var barra = el('nav', { class: 'pm-barra', 'aria-label': 'Menú del panel' });
  app.insertBefore(arriba, app.firstChild);
  app.appendChild(barra);
  app.classList.add('con-movil');

  function atajos(gr) {
    var t = todas(gr);
    return ATAJOS.map(function (id) { return t.filter(function (x) { return x.id === id; })[0]; }).filter(Boolean).slice(0, 4);
  }
  var antes = '';
  function pintarBarra() {
    var gr = leer(), fijos = atajos(gr), act = todas(gr).filter(function (x) { return x.on; })[0];
    nombre.textContent = act ? act.nombre : document.title.split(' · ')[0];
    if (act && act.id !== antes) { antes = act.id; anotar(act.id); }
    barra.textContent = '';
    fijos.forEach(function (x) {
      barra.appendChild(el('button', { type: 'button', class: x.on ? 'on' : null, 'aria-current': x.on ? 'page' : null, click: function () { ir(x); if (x.on) window.scrollTo(0, 0); } }, [el('i', {}, [trazo(x.d)]), el('span', {}, [CORTO[x.id] || x.nombre])]));
    });
    var afuera = act && fijos.indexOf(act) < 0;
    barra.appendChild(el('button', { type: 'button', class: 'pbarra-mas' + (afuera ? ' on' : ''), 'aria-label': 'Menú', click: function () { abrirMenu(false); } }, [el('i', {}, [trazo('M4 6h16M4 12h16M4 18h16')]), el('span', {}, [afuera ? CORTO[act.id] || act.nombre : 'Menú'])]));
  }
  /* el panel vuelve a dibujar el menú al cambiar de sección */
  new MutationObserver(pintarBarra).observe(menu, { childList: true });
  pintarBarra();
})();
