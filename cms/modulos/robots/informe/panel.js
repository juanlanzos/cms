/* Informe de Robots del CMS (nació como el panel de robots y posicionamiento del sitio)
 * Todo se dibuja acá, sin librerías externas. */
(() => {
'use strict';

/* ------------------------------------------------------------ utilidades */
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
function h(tag, attrs = {}, ...hijos) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === null || v === undefined || v === false) continue;
    if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else if (k === 'html') el.innerHTML = v;
    else if (k === 'class') el.className = v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const c of hijos.flat(Infinity)) if (c !== null && c !== undefined && c !== false) el.append(c instanceof Node ? c : document.createTextNode(String(c)));
  return el;
}
const svgNS = 'http://www.w3.org/2000/svg';
function s(tag, attrs = {}, ...hijos) {
  const el = document.createElementNS(svgNS, tag);
  for (const [k, v] of Object.entries(attrs)) if (v !== null && v !== undefined) {
    if (k.startsWith('on')) el.addEventListener(k.slice(2), v); else el.setAttribute(k, v);
  }
  for (const c of hijos.flat()) if (c != null) el.append(c instanceof Node ? c : document.createTextNode(String(c)));
  return el;
}
const nf = new Intl.NumberFormat('es-AR');
const num = (v, d = 0) => v === null || v === undefined || isNaN(v) ? '–' : new Intl.NumberFormat('es-AR', { maximumFractionDigits: d, minimumFractionDigits: 0 }).format(v);
const hoy = () => fechaISO(new Date());
function fechaISO(d) { return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; }
function sumarDias(iso, n) { const d = new Date(iso + 'T12:00:00'); d.setDate(d.getDate() + n); return fechaISO(d); }
function difDias(a, b) { return Math.round((new Date(b + 'T12:00:00') - new Date(a + 'T12:00:00')) / 864e5); }
const fechaCorta = iso => { const [y, m, d] = iso.split('-'); return `${d}/${m}`; };
const fechaLarga = iso => { const [y, m, d] = iso.split('-'); return `${d}/${m}/${y}`; };
const fechaHora = ts => ts ? new Date(ts * 1000).toLocaleString(window.IDIOMA || 'es', { timeZone: window.ZONA || undefined, day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }) : '–';
function duracion(seg) {
  if (seg === null || seg === undefined) return '–';
  if (seg < 60) return `${seg} seg`;
  if (seg < 3600) return `${Math.round(seg / 60)} min`;
  if (seg < 86400 * 2) return `${num(seg / 3600, 1)} h`;
  return `${num(seg / 86400, 1)} días`;
}
const PALETA = ['#378A41', '#2563eb', '#d97706', '#9333ea', '#dc2626', '#0891b2', '#65a30d', '#db2777', '#4b5563', '#7c3aed', '#0d9488', '#ca8a04', '#1d4ed8', '#be123c', '#57534e', '#16a34a'];
const CATEGORIAS = { 'SEO': '#378A41', 'Textos': '#2563eb', 'Diseño': '#9333ea', 'Campañas': '#d97706', 'Técnico': '#4b5563', 'IA / AEO': '#0891b2', 'Otro': '#be123c' };
const colorCat = c => CATEGORIAS[c] || '#be123c';
const VERIF = { real: 'Real', falso: 'Falso', pendiente: 'Comprobando', sin_metodo: 'No se puede comprobar', persona: 'Persona' };

/* ------------------------------------------------------------ estado */
const guardado = JSON.parse(localStorage.getItem('cmsRobots') || '{}');
const E = {
  tab: 'resumen',
  f: Object.assign({ preset: '30', desde: sumarDias(hoy(), -29), hasta: hoy(), tipo: 'robot', quien: [], familia: [], seccion: [], tipo_pagina: [], verif: '', estado: '', ruta: '' }, guardado.f || {}),
  cmp: Object.assign({ sel: ['robots:ia', 'robots:buscador', 'google:clics', 'google:impresiones'], escala: 'propia', agrupar: 'dia', suavizar: false, ceros: {}, ventana: 14 }, guardado.cmp || {}),
  op: null, aj: null, pagina: 1, zoom: null, marca: null,
  vf: Object.assign({}, guardado.vf || {}), vsub: 'resumen', pag: guardado.pag || '/', psel: guardado.psel || null, pmarca: null, bitPagina: null,
};
if (E.f.preset && E.f.preset !== 'x') aplicarPreset(E.f.preset, false);
function guardar() { localStorage.setItem('cmsRobots', JSON.stringify({ f: E.f, cmp: E.cmp, vf: E.vf, pag: E.pag, psel: E.psel })); }
// Las visitas del dueño no se cuentan en las estadísticas: este navegador queda marcado al entrar al panel
try { if (localStorage.getItem('hb_yo_no') !== '1') localStorage.setItem('hb_yo', '1'); } catch (e) {}
function aplicarPreset(p, refrescar = true) {
  E.f.preset = p;
  const n = { '1': 0, '7': 6, '30': 29, '90': 89, '365': 364 }[p];
  if (n !== undefined) { E.f.hasta = hoy(); E.f.desde = sumarDias(hoy(), -n); }
  E.zoom = null;
  if (refrescar) { guardar(); dibujarFiltros(); mostrar(); }
}

async function api(accion, params = {}, cuerpo = null) {
  const q = new URLSearchParams({ accion, ...params });
  const r = await fetch('api.php?' + q, cuerpo ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': window.CSRF }, body: JSON.stringify(cuerpo) } : {});
  if (r.status === 401) { location.reload(); throw new Error('sesión'); }
  const j = await r.json().catch(() => ({ error: 'Respuesta inesperada del servidor' }));
  if (j.error) throw new Error(j.error);
  return j;
}
function paramsFiltro(extra = {}) {
  const f = E.f;
  return { desde: f.desde, hasta: f.hasta, tipo: f.tipo, quien: f.quien.join('|'), familia: f.familia.join('|'), seccion: f.seccion.join('|'), tipo_pagina: f.tipo_pagina.join('|'), verif: f.verif, estado: f.estado, ruta: f.ruta, ...extra };
}
function aviso(texto, clase = '') {
  const a = h('p', { class: 'aviso ' + clase }, texto, ' ', h('button', { class: 'enlace', onclick: () => a.remove() }, 'cerrar'));
  $('#avisos').append(a);
  if (!clase) setTimeout(() => a.remove(), 8000);
}

/* ------------------------------------------------------------ globo (tooltip) */
const globo = $('#globo');
function mostrarGlobo(ev, contenido) {
  globo.innerHTML = '';
  globo.append(contenido);
  globo.hidden = false;
  const w = globo.offsetWidth, hh = globo.offsetHeight;
  let x = ev.clientX + 14, y = ev.clientY + 14;
  if (x + w > innerWidth - 8) x = ev.clientX - w - 14;
  if (y + hh > innerHeight - 8) y = ev.clientY - hh - 14;
  globo.style.left = x + 'px'; globo.style.top = y + 'px';
}
const ocultarGlobo = () => { globo.hidden = true; };

/* ------------------------------------------------------------ gráfico de líneas */
/* series: [{nombre, color, datos, menor_mejor, desdeCero}] — escala 'propia' (cada una ocupa todo el alto) o 'comun' */
function graficoLineas(cont, { ejes, series, escala = 'propia', marcas = [], alto = 320, onZoom, onMarca, etiquetaEje = fechaCorta, tituloEje = x => x }) {
  cont.innerHTML = '';
  const caja = h('div', { class: 'grafico' });
  cont.append(caja);
  const W = Math.max(320, cont.clientWidth || 800), H = alto;
  const pl = escala === 'comun' ? 54 : 14, pr = 14, pt = 26, pb = 28;
  const iw = W - pl - pr, ih = H - pt - pb, n = ejes.length;
  const X = i => pl + (n <= 1 ? iw / 2 : (i * iw) / (n - 1));
  const svg = s('svg', { viewBox: `0 0 ${W} ${H}`, height: H });
  caja.append(svg);
  if (!series.length || !n) { caja.append(h('p', { class: 'vacio' }, 'Elegí al menos una métrica para ver el gráfico.')); return; }

  // escalas
  let gmin = 0, gmax = 0;
  const esc = series.map(se => {
    const vals = se.datos.filter(v => v !== null && v !== undefined && !isNaN(v));
    let min = vals.length ? Math.min(...vals) : 0, max = vals.length ? Math.max(...vals) : 1;
    if (escala === 'propia' && se.desdeCero) min = Math.min(0, min);
    if (max === min) { max = max + 1; min = Math.max(0, min - 1); if (max === min) max = min + 1; }
    gmax = Math.max(gmax, max); gmin = Math.min(gmin, min);
    return { min, max };
  });
  if (escala === 'comun' && gmax === gmin) gmax = gmin + 1;
  const Y = (k, v) => {
    if (escala === 'comun') return pt + ih - ((v - gmin) / (gmax - gmin)) * ih;
    const { min, max } = esc[k];
    let r = (v - min) / (max - min);
    if (series[k].menor_mejor) r = 1 - r; // posición: más arriba = mejor
    return pt + ih - (r * 0.92 + 0.04) * ih;
  };

  // grilla y ejes
  const g = s('g', { class: 'eje' });
  svg.append(g);
  for (let t = 0; t <= 4; t++) {
    const y = pt + (ih * t) / 4;
    g.append(s('line', { x1: pl, x2: W - pr, y1: y, y2: y, class: 'grilla-l' }));
    if (escala === 'comun') g.append(s('text', { x: pl - 6, y: y + 4, 'text-anchor': 'end' }, num(gmax - ((gmax - gmin) * t) / 4, gmax < 10 ? 1 : 0)));
  }
  const paso = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(iw / 70))));
  for (let i = 0; i < n; i += paso) g.append(s('text', { x: X(i), y: H - 8, 'text-anchor': 'middle' }, etiquetaEje(ejes[i])));
  if (escala === 'propia') g.append(s('text', { x: pl, y: 12 }, innerWidth < 700 ? 'Cada línea con su propia escala' : 'Cada línea con su propia escala: arriba = su valor más alto (en posición, arriba = mejor puesto)'));

  // marcas de la bitácora
  const capaMarcas = s('g');
  for (const m of marcas) {
    const i = m.indice;
    if (i === undefined || i < 0 || i >= n) continue;
    const x = X(i);
    const col = colorCat(m.categoria);
    const grupo = s('g', {
      class: 'bandera',
      onmousemove: ev => mostrarGlobo(ev, h('div', {}, h('b', {}, fechaLarga(m.fecha) + ' · ' + (m.categoria || 'Cambio')), m.titulo, m.detalle ? h('div', { style: 'opacity:.8;margin-top:4px' }, m.detalle.slice(0, 200)) : '', onMarca ? h('div', { style: 'opacity:.7;margin-top:6px' }, 'Clic para ver el antes y después') : '')),
      onmouseleave: ocultarGlobo,
      onclick: () => onMarca && onMarca(m),
    });
    grupo.append(s('line', { x1: x, x2: x, y1: pt - 6, y2: pt + ih, stroke: col, class: 'marca-bit', 'stroke-opacity': E.marca && E.marca.id === m.id ? 1 : .7 }));
    grupo.append(s('path', { d: `M${x} ${pt - 18} l10 4 l-10 4 z`, fill: col }));
    grupo.append(s('line', { x1: x, x2: x, y1: pt - 18, y2: pt - 6, stroke: col, 'stroke-width': 1.5 }));
    grupo.append(s('rect', { x: x - 5, y: pt - 20, width: 16, height: ih + 20, fill: 'transparent' }));
    capaMarcas.append(grupo);
  }

  // líneas
  series.forEach((se, k) => {
    let d = '', abierto = false;
    se.datos.forEach((v, i) => {
      if (v === null || v === undefined || isNaN(v)) { abierto = false; return; }
      d += (abierto ? 'L' : 'M') + X(i).toFixed(1) + ' ' + Y(k, v).toFixed(1);
      abierto = true;
    });
    svg.append(s('path', { d, fill: 'none', stroke: se.color, 'stroke-width': 2.2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
    if (n <= 45) se.datos.forEach((v, i) => { if (v !== null && v !== undefined) svg.append(s('circle', { cx: X(i), cy: Y(k, v), r: 2.6, fill: se.color })); });
  });

  // guía al pasar el mouse + zoom arrastrando
  const guia = s('line', { y1: pt, y2: pt + ih, stroke: '#999', 'stroke-dasharray': '2 3', visibility: 'hidden' });
  const sel = s('rect', { class: 'seleccion', y: pt, height: ih, visibility: 'hidden' });
  svg.append(guia, sel);
  const fondo = s('rect', { x: pl, y: pt, width: iw, height: ih, fill: 'transparent', style: 'cursor:crosshair' });
  svg.append(fondo, capaMarcas);
  const indice = ev => {
    const r = svg.getBoundingClientRect();
    const x = ((ev.clientX - r.left) / r.width) * W;
    return Math.max(0, Math.min(n - 1, Math.round(((x - pl) / iw) * (n - 1))));
  };
  let inicio = null;
  fondo.addEventListener('mousedown', ev => { inicio = indice(ev); });
  window.addEventListener('mouseup', ev => {
    if (inicio === null) return;
    const fin = indice(ev);
    sel.setAttribute('visibility', 'hidden');
    if (Math.abs(fin - inicio) >= 2 && onZoom) onZoom(Math.min(inicio, fin), Math.max(inicio, fin));
    inicio = null;
  }, { once: false });
  fondo.addEventListener('mousemove', ev => {
    const i = indice(ev);
    guia.setAttribute('x1', X(i)); guia.setAttribute('x2', X(i)); guia.setAttribute('visibility', 'visible');
    if (inicio !== null) {
      sel.setAttribute('x', Math.min(X(inicio), X(i))); sel.setAttribute('width', Math.abs(X(i) - X(inicio))); sel.setAttribute('visibility', 'visible');
    }
    const filas = series.map(se => h('div', { class: 'fila' }, h('span', {}, h('span', { class: 'punto', style: `background:${se.color}` }), se.nombre), h('b', { style: 'margin:0' }, num(se.datos[i], se.decimales ?? 1))));
    const mk = marcas.filter(m => m.indice === i).map(m => h('div', { style: 'margin-top:6px;color:#cfe9c9' }, '⚑ ' + m.titulo));
    mostrarGlobo(ev, h('div', {}, h('b', {}, tituloEje(ejes[i])), filas, mk));
  });
  fondo.addEventListener('mouseleave', () => { guia.setAttribute('visibility', 'hidden'); ocultarGlobo(); });
}

/* ------------------------------------------------------------ barras apiladas */
function graficoBarras(cont, { ejes, series, alto = 280, marcas = [], etiquetaEje = fechaCorta, tituloEje = x => x, unidad = 'pedidos' }) {
  cont.innerHTML = '';
  const caja = h('div', { class: 'grafico' });
  cont.append(caja);
  const W = Math.max(320, cont.clientWidth || 800), H = alto, pl = 44, pr = 10, pt = 22, pb = 28;
  const iw = W - pl - pr, ih = H - pt - pb, n = ejes.length;
  const totales = ejes.map((_, i) => series.reduce((a, se) => a + (se.datos[i] || 0), 0));
  const max = Math.max(1, ...totales);
  const bw = iw / Math.max(1, n);
  const svg = s('svg', { viewBox: `0 0 ${W} ${H}`, height: H });
  caja.append(svg);
  const g = s('g', { class: 'eje' });
  svg.append(g);
  for (let t = 0; t <= 4; t++) {
    const y = pt + (ih * t) / 4;
    g.append(s('line', { x1: pl, x2: W - pr, y1: y, y2: y, class: 'grilla-l' }));
    g.append(s('text', { x: pl - 6, y: y + 4, 'text-anchor': 'end' }, num(max - (max * t) / 4)));
  }
  const paso = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(iw / 70))));
  for (let i = 0; i < n; i += paso) g.append(s('text', { x: pl + bw * i + bw / 2, y: H - 8, 'text-anchor': 'middle' }, etiquetaEje(ejes[i])));
  for (let i = 0; i < n; i++) {
    let y = pt + ih;
    const col = s('g', {
      onmousemove: ev => mostrarGlobo(ev, h('div', {}, h('b', {}, tituloEje(ejes[i]) + ' · ' + num(totales[i]) + ' ' + unidad),
        series.filter(se => se.datos[i]).map(se => h('div', { class: 'fila' }, h('span', {}, h('span', { class: 'punto', style: `background:${se.color}` }), se.nombre), h('b', { style: 'margin:0' }, num(se.datos[i])))),
        marcas.filter(m => m.indice === i).map(m => h('div', { style: 'margin-top:6px;color:#cfe9c9' }, '⚑ ' + m.titulo)))),
      onmouseleave: ocultarGlobo,
    });
    col.append(s('rect', { x: pl + bw * i, y: pt, width: bw, height: ih, fill: 'transparent' }));
    for (const se of series) {
      const v = se.datos[i] || 0;
      if (!v) continue;
      const alto = (v / max) * ih;
      y -= alto;
      col.append(s('rect', { x: pl + bw * i + Math.min(2, bw * .15), y, width: Math.max(1, bw - Math.min(4, bw * .3)), height: alto, fill: se.color, rx: 2 }));
    }
    svg.append(col);
  }
  for (const m of marcas) {
    if (m.indice === undefined || m.indice < 0 || m.indice >= n) continue;
    const x = pl + bw * m.indice + bw / 2, c = colorCat(m.categoria);
    svg.append(s('line', { x1: x, x2: x, y1: pt - 6, y2: pt + ih, stroke: c, class: 'marca-bit', style: 'pointer-events:none' }));
    svg.append(s('path', { d: `M${x} ${pt - 18} l10 4 l-10 4 z`, fill: c }));
  }
  const ley = h('div', { class: 'leyenda' }, series.slice(0, 20).map(se => h('span', {}, h('i', { style: `background:${se.color};height:10px;width:10px` }), se.nombre)));
  caja.append(ley);
}

/* ------------------------------------------------------------ marcas de la bitácora sobre un eje */
function marcasEn(ejes, bitacora, agrupar = 'dia') {
  return bitacora.map(b => {
    let i;
    if (ejes[0] && ejes[0].length > 10) i = ejes.findIndex(e => e.startsWith(b.fecha)); // por hora
    else if (agrupar === 'dia') i = ejes.indexOf(b.fecha);
    else { i = -1; for (let k = 0; k < ejes.length; k++) if (ejes[k] <= b.fecha) i = k; if (ejes.length && b.fecha > finGrupo(ejes[ejes.length - 1], agrupar)) i = -1; }
    return { ...b, indice: i };
  }).filter(m => m.indice >= 0);
}
function claveGrupo(iso, agrupar) {
  if (agrupar === 'mes') return iso.slice(0, 7) + '-01';
  if (agrupar === 'semana') { const d = new Date(iso + 'T12:00:00'); const dw = (d.getDay() + 6) % 7; return sumarDias(iso, -dw); }
  return iso;
}
function finGrupo(iso, agrupar) {
  if (agrupar === 'semana') return sumarDias(iso, 6);
  if (agrupar === 'mes') { const d = new Date(iso + 'T12:00:00'); d.setMonth(d.getMonth() + 1); d.setDate(0); return fechaISO(d); }
  return iso;
}
function agruparSerie(dias, datos, agrupar, suma) {
  if (agrupar === 'dia') return { ejes: dias, datos };
  const orden = [], acc = {};
  dias.forEach((d, i) => {
    const k = claveGrupo(d, agrupar);
    if (!acc[k]) { acc[k] = []; orden.push(k); }
    if (datos[i] !== null && datos[i] !== undefined) acc[k].push(datos[i]);
  });
  return { ejes: orden, datos: orden.map(k => acc[k].length ? (suma ? acc[k].reduce((a, b) => a + b, 0) : acc[k].reduce((a, b) => a + b, 0) / acc[k].length) : null) };
}
function suavizar(datos, v = 7) {
  return datos.map((_, i) => {
    const t = datos.slice(Math.max(0, i - v + 1), i + 1).filter(x => x !== null && x !== undefined);
    return t.length ? t.reduce((a, b) => a + b, 0) / t.length : null;
  });
}

/* ------------------------------------------------------------ selector múltiple */
function multi(etiqueta, valores, opciones, alCambiar) {
  // opciones: [{valor, texto, grupo}]
  const caja = h('div', { class: 'multi' });
  const boton = h('button', { type: 'button' });
  const pintar = () => { boton.textContent = valores.length ? (valores.length === 1 ? (opciones.find(o => o.valor === valores[0])?.texto || valores[0]) : `${valores.length} elegidos`) : 'Todos'; };
  pintar();
  let lista = null;
  const cerrar = () => { if (lista) { lista.remove(); lista = null; alCambiar(valores); } };
  boton.addEventListener('click', ev => {
    ev.stopPropagation();
    if (lista) return cerrar();
    lista = h('div', { class: 'lista', onclick: e => e.stopPropagation() });
    lista.append(h('div', { class: 'acciones' }, h('button', { class: 'enlace', type: 'button', onclick: () => { valores.length = 0; $$('input', lista).forEach(c => c.checked = false); pintar(); } }, 'Ver todos'), h('button', { class: 'enlace', type: 'button', onclick: cerrar }, 'Listo')));
    let grupo = null;
    for (const o of opciones) {
      if (o.grupo && o.grupo !== grupo) { grupo = o.grupo; lista.append(h('div', { class: 'titulo-grupo' }, grupo)); }
      const c = h('input', { type: 'checkbox', checked: valores.includes(o.valor), onchange: () => { const i = valores.indexOf(o.valor); if (c.checked && i < 0) valores.push(o.valor); if (!c.checked && i >= 0) valores.splice(i, 1); pintar(); } });
      lista.append(h('label', {}, c, o.texto));
    }
    caja.append(lista);
    setTimeout(() => document.addEventListener('click', cerrar, { once: true }));
  });
  caja.append(boton);
  return h('label', {}, etiqueta, caja);
}

/* ------------------------------------------------------------ barra de filtros */
const USA = {
  resumen: ['periodo', 'seccion', 'tipo_pagina', 'verif'],
  comparar: ['periodo', 'seccion', 'tipo_pagina', 'verif', 'estado'],
  registro: ['periodo', 'tipo', 'quien', 'familia', 'seccion', 'tipo_pagina', 'verif', 'estado', 'ruta'],
  tiempo: ['periodo', 'tipo', 'quien', 'familia', 'seccion', 'tipo_pagina', 'verif', 'estado', 'ruta'],
  recorrido: ['periodo', 'tipo', 'quien', 'familia', 'seccion', 'tipo_pagina', 'verif', 'estado', 'ruta'],
};
function dibujarFiltros() {
  const caja = $('#filtros');
  caja.innerHTML = '';
  if (E.tab === 'visitas') return filtrosVisitas(caja);
  if (E.tab === 'pagina') return filtrosVisitas(caja, true);
  const usa = USA[E.tab];
  caja.hidden = !usa;
  if (!usa || !E.op) return;
  const op = E.op, f = E.f;
  const marcar = (clave, el) => { if (!usa.includes(clave)) { el.classList.add('no-aplica'); el.title = 'Este filtro no cambia esta pantalla'; } return el; };
  const refrescar = () => { E.pagina = 1; E.zoom = null; guardar(); mostrar(); };

  const periodo = h('div', { class: 'periodo' }, [['1', 'Hoy'], ['7', '7 días'], ['30', '30 días'], ['90', '3 meses'], ['365', '12 meses']].map(([p, t]) =>
    h('button', { type: 'button', class: f.preset === p ? 'activo' : '', onclick: () => aplicarPreset(p) }, t)));
  const desde = h('input', { type: 'date', value: f.desde, max: hoy(), onchange: () => { f.desde = desde.value; f.preset = 'x'; refrescar(); dibujarFiltros(); } });
  const hasta = h('input', { type: 'date', value: f.hasta, max: hoy(), onchange: () => { f.hasta = hasta.value; f.preset = 'x'; refrescar(); dibujarFiltros(); } });
  caja.append(h('label', {}, 'Período', periodo), h('label', {}, 'Desde / hasta', h('div', { class: 'fechas' }, desde, '→', hasta)));

  const tipo = h('select', { onchange: () => { f.tipo = tipo.value; f.quien = []; f.familia = []; refrescar(); dibujarFiltros(); } },
    [['robot', 'Robots'], ['ia', 'Personas que llegan desde una IA'], ['buscador', 'Personas que llegan desde un buscador'], ['todos', 'Todo junto']].map(([v, t]) => h('option', { value: v, selected: f.tipo === v }, t)));
  caja.append(marcar('tipo', h('label', {}, 'Qué ver', tipo)));

  const opsQuien = [];
  const vistos = op.vistos || {};
  if (f.tipo === 'robot' || f.tipo === 'todos') {
    const conocidos = op.robots.map(r => r.nombre);
    const orden = [...new Set([...Object.keys(vistos).filter(k => vistos[k].tipo === 'robot'), ...conocidos])];
    orden.forEach(nombre => {
      const r = op.robots.find(x => x.nombre === nombre);
      opsQuien.push({ valor: nombre, texto: `${nombre}${r ? ' · ' + r.empresa : ''}${vistos[nombre] ? ' (' + nf.format(vistos[nombre].n) + ')' : ''}`, grupo: vistos[nombre] ? 'Robots que ya vinieron' : 'Robots que todavía no vinieron' });
    });
  }
  if (f.tipo === 'ia' || f.tipo === 'todos') op.ia.forEach(n => opsQuien.push({ valor: n, texto: n, grupo: 'Personas desde una IA' }));
  if (f.tipo === 'buscador' || f.tipo === 'todos') op.buscadores.forEach(n => opsQuien.push({ valor: n, texto: n, grupo: 'Personas desde un buscador' }));
  caja.append(marcar('quien', multi('Robot / origen', f.quien, opsQuien, refrescar)));
  caja.append(marcar('familia', multi('Tipo de robot', f.familia, Object.entries(op.familias).filter(([k]) => !['ia', 'busq'].includes(k)).map(([v, t]) => ({ valor: v, texto: t })), refrescar)));
  caja.append(marcar('seccion', multi('Sección del sitio', f.seccion, op.secciones.map(x => ({ valor: x, texto: x === 'Portada' ? 'Portada' : '/' + x + '/' })), refrescar)));
  caja.append(marcar('tipo_pagina', multi('Tipo de página', f.tipo_pagina, op.tipos_pagina.map(x => ({ valor: x, texto: x })), refrescar)));
  const verif = h('select', { onchange: () => { f.verif = verif.value; refrescar(); } }, [['', 'Todos'], ['real', 'Solo los reales'], ['no_falso', 'Sin los falsos'], ['falso', 'Solo los falsos']].map(([v, t]) => h('option', { value: v, selected: f.verif === v }, t)));
  caja.append(marcar('verif', h('label', {}, '¿Robot real?', verif)));
  const estado = h('select', { onchange: () => { f.estado = estado.value; refrescar(); } }, [['', 'Todas'], ['2', 'Bien (200)'], ['3', 'Redirigidas (3xx)'], ['4', 'No existen (404)'], ['5', 'Con error (5xx)']].map(([v, t]) => h('option', { value: v, selected: f.estado === v }, t)));
  caja.append(marcar('estado', h('label', {}, 'Respuesta', estado)));
  const ruta = h('input', { type: 'search', placeholder: 'ej: blog', value: f.ruta, onchange: () => { f.ruta = ruta.value.trim(); refrescar(); } });
  caja.append(marcar('ruta', h('label', {}, 'Página contiene', ruta)));
  caja.append(h('button', { class: 'boton chico claro limpiar', type: 'button', onclick: () => { Object.assign(f, { quien: [], familia: [], seccion: [], tipo_pagina: [], verif: '', estado: '', ruta: '' }); refrescar(); dibujarFiltros(); } }, 'Limpiar filtros'));
}

/* ------------------------------------------------------------ pestañas */
const PANTALLAS = {};
async function mostrar() {
  const [tab, sub] = (location.hash || '#resumen').slice(1).split('/');
  E.tab = PANTALLAS[tab] ? tab : 'resumen';
  E.vsub = sub || 'resumen';
  $$('#pestanas a').forEach(a => a.classList.toggle('activa', a.getAttribute('href') === '#' + E.tab));
  dibujarFiltros();
  const p = $('#pantalla');
  p.innerHTML = '<p class="cargando">Cargando…</p>';
  try { await PANTALLAS[E.tab](p); }
  catch (e) { p.innerHTML = ''; p.append(h('p', { class: 'aviso error' }, e.message)); }
}
window.addEventListener('hashchange', () => { E.zoom = null; E.marca = null; E.pmarca = null; mostrar(); });
let resizeT;
window.addEventListener('resize', () => { clearTimeout(resizeT); resizeT = setTimeout(() => { if (['resumen', 'comparar', 'tiempo', 'visitas', 'pagina'].includes(E.tab)) mostrar(); }, 300); });

const tarjeta = (titulo, sub, ...cont) => h('section', { class: 'tarjeta' }, h('h3', {}, titulo), sub ? h('p', { class: 'sub' }, sub) : null, ...cont);
const chipVerif = (v, detalle) => h('span', { class: 'chip ' + v, title: detalle || '' }, VERIF[v] || v);
const chipEstado = e => h('span', { class: 'chip e' + String(e)[0] }, e);
const nombreFamilia = f => (E.op && E.op.familias[f]) || f;
function cambio(act, ant, menorMejor = false) {
  if (!ant || act === null || ant === null) return h('span', { class: 'c igual' }, 'sin datos antes');
  const pct = ((act - ant) / Math.abs(ant)) * 100;
  const bueno = menorMejor ? pct < 0 : pct > 0;
  return h('span', { class: 'c ' + (Math.abs(pct) < 1 ? 'igual' : bueno ? 'sube' : 'baja') }, (pct > 0 ? '▲ ' : pct < 0 ? '▼ ' : '') + num(Math.abs(pct), 0) + '% vs. período anterior');
}

/* ---------- Resumen */
PANTALLAS.resumen = async p => {
  const largo = difDias(E.f.desde, E.f.hasta) + 1;
  const desdeAnt = sumarDias(E.f.desde, -largo);
  const [cmp, reg] = await Promise.all([api('comparar', paramsFiltro({ desde: desdeAnt })), api('registro', paramsFiltro({ tipo: 'robot' }))]);
  const met = id => cmp.metricas.find(m => m.id === id);
  const partes = (id, modo = 'suma') => {
    const m = met(id); if (!m) return [null, null];
    const a = m.datos.slice(largo), b = m.datos.slice(0, largo);
    const f = arr => { const v = arr.filter(x => x !== null); if (!v.length) return null; return modo === 'suma' ? v.reduce((x, y) => x + y, 0) : v.reduce((x, y) => x + y, 0) / v.length; };
    return [f(a), f(b)];
  };
  p.innerHTML = '';
  if (!E.aj.gsc_conectado) p.append(h('p', { class: 'aviso amarillo' }, 'Search Console todavía no está conectado. ', h('a', { href: '#ajustes' }, 'Conectalo en Ajustes'), ' o importá un archivo de Search Console.'));
  if (!E.total) p.append(h('p', { class: 'aviso amarillo' }, 'Todavía no se anotó ninguna visita de robots. Aparecen solas apenas entre el primero (Google y Bing pasan todos los días).'));
  const kpis = [
    ['robots:todos', 'Pedidos de robots', 'suma'], ['robots:ia', 'Pedidos de robots de IA', 'suma'], ['robots:buscador', 'Pedidos de Google, Bing y otros buscadores', 'suma'],
    ['ia:total', 'Personas que llegaron desde una IA', 'suma'], ['google:clics', 'Clics en Google', 'suma'], ['google:impresiones', 'Veces que apareciste en Google', 'suma'],
    ['google:posicion', 'Posición promedio en Google', 'prom', true], ['bing:clics', 'Clics en Bing', 'suma'],
  ];
  p.append(h('div', { class: 'kpis cuatro' }, kpis.map(([id, t, modo, menor]) => { const [a, b] = partes(id, modo); return h('div', { class: 'kpi' }, h('div', { class: 't' }, t), h('div', { class: 'n' }, num(a, modo === 'prom' ? 1 : 0)), cambio(a, b, menor)); })));
  const r = reg.resumen;
  p.append(h('div', { class: 'kpis' },
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Robots distintos'), h('div', { class: 'n' }, num(r.robots))),
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Comprobados como reales'), h('div', { class: 'n' }, num(r.reales)), h('span', { class: 'c igual' }, r.visitas ? num((100 * r.reales) / r.visitas) + '% de los pedidos' : '')),
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Falsos (se hacen pasar por robots)'), h('div', { class: 'n', style: r.falsos ? 'color:var(--rojo)' : '' }, num(r.falsos))),
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Pedidos con error o página inexistente'), h('div', { class: 'n', style: r.errores ? 'color:var(--rojo)' : '' }, num(r.errores))),
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Tiempo de respuesta promedio'), h('div', { class: 'n' }, num(r.ms, 0) + ' ms')),
  ));
  const caja = h('div');
  p.append(tarjeta('Robots y posicionamiento, día por día', 'Cada línea tiene su propia escala para que se vean los cambios chicos. Las banderitas son los cambios de tu bitácora. Más detalle en "Comparar".', caja));
  const ids = ['robots:ia', 'robots:buscador', 'google:clics', 'ia:total'];
  const dias = cmp.dias.slice(largo);
  graficoLineas(caja, {
    ejes: dias, escala: 'propia', marcas: marcasEn(dias, cmp.bitacora), tituloEje: fechaLarga,
    series: ids.map((id, k) => { const m = met(id); return { nombre: m.nombre, color: PALETA[k], datos: m.datos.slice(largo), menor_mejor: m.menor_mejor }; }),
  });
  caja.append(h('div', { class: 'leyenda' }, ids.map((id, k) => h('span', {}, h('i', { style: `background:${PALETA[k]}` }), met(id).nombre))));
  const ult = reg.filas.slice(0, 10);
  p.append(h('div', { class: 'grilla g2' },
    tarjeta('Últimos robots que entraron', null, ult.length ? tablaRegistro(ult, true) : h('p', { class: 'vacio' }, 'Sin visitas en este período.'), h('p', {}, h('a', { href: '#registro' }, 'Ver el registro completo →'))),
    tarjeta('Últimos cambios en la bitácora', null, cmp.bitacora.length ? cmp.bitacora.slice(0, 6).map(b => h('div', { class: 'bit-item', style: 'grid-template-columns:100px 1fr' }, h('div', { class: 'fecha' }, fechaLarga(b.fecha)), h('div', {}, h('span', { class: 'punto-cat', style: `background:${colorCat(b.categoria)}` }), b.titulo))) : h('p', { class: 'vacio' }, 'Todavía no anotaste cambios.'), h('p', {}, h('a', { href: '#bitacora' }, 'Anotar un cambio →'))),
  ));
};

/* ---------- Comparar */
PANTALLAS.comparar = async p => {
  const datos = await api('comparar', paramsFiltro());
  p.innerHTML = '';
  const C = E.cmp;
  const metricas = datos.metricas;
  C.sel = C.sel.filter(id => metricas.some(m => m.id === id));
  const color = id => PALETA[C.sel.indexOf(id) % PALETA.length];

  const selector = h('aside', { class: 'selector' });
  const buscar = h('input', { type: 'search', placeholder: 'Buscar métrica…', oninput: () => pintarSelector() });
  const listaSel = h('div');
  selector.append(h('h3', {}, 'Tildá lo que quieras ver'), buscar, listaSel);
  function pintarSelector() {
    listaSel.innerHTML = '';
    const t = buscar.value.toLowerCase();
    const grupos = {};
    metricas.forEach(m => { if (!t || (m.nombre + m.grupo).toLowerCase().includes(t)) (grupos[m.grupo] = grupos[m.grupo] || []).push(m); });
    for (const [g, ms] of Object.entries(grupos)) {
      listaSel.append(h('div', { class: 'grupo' }, h('b', {}, g), ms.map(m => {
        const tiene = m.datos.some(v => v);
        const c = h('input', { type: 'checkbox', checked: C.sel.includes(m.id), onchange: () => { if (c.checked) C.sel.push(m.id); else C.sel = C.sel.filter(x => x !== m.id); guardar(); pintarSelector(); pintar(); } });
        return h('label', { class: tiene ? '' : 'vacia', title: tiene ? '' : 'Sin datos en este período' }, c, h('span', { class: 'muestra', style: C.sel.includes(m.id) ? `background:${color(m.id)};border-color:${color(m.id)}` : '' }), m.nombre + (m.filtrado ? ' (filtrado)' : ''));
      })));
    }
  }
  const zona = h('div');
  p.append(h('div', { class: 'comparar' }, selector, zona));

  const seg = (opciones, actual, fn) => h('div', { class: 'segmentos' }, opciones.map(([v, t]) => h('button', { type: 'button', class: actual === v ? 'activo' : '', onclick: () => fn(v) }, t)));
  function pintar() {
    zona.innerHTML = '';
    const controles = h('div', { class: 'controles' },
      h('span', {}, 'Escala: '), seg([['propia', 'Cada métrica con su escala'], ['comun', 'Todas en la misma escala']], C.escala, v => { C.escala = v; guardar(); pintar(); }),
      h('span', {}, 'Ver por: '), seg([['dia', 'Día'], ['semana', 'Semana'], ['mes', 'Mes']], C.agrupar, v => { C.agrupar = v; E.zoom = null; guardar(); pintar(); }),
      h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: C.suavizar, onchange: e => { C.suavizar = e.target.checked; guardar(); pintar(); } }), 'Suavizar (promedio de 7)'),
      E.zoom ? h('button', { class: 'boton chico claro', onclick: () => { E.zoom = null; pintar(); } }, '🔍 Ver todo el período') : h('span', { class: 'sub', style: 'color:var(--suave)' }, 'Arrastrá sobre el gráfico para hacer zoom'),
    );
    zona.append(controles);
    const sel = C.sel.map(id => metricas.find(m => m.id === id)).filter(Boolean);
    let ejes = datos.dias;
    let series = sel.map(m => {
      const g = agruparSerie(datos.dias, m.datos, C.agrupar, m.suma);
      ejes = g.ejes;
      return { id: m.id, nombre: m.nombre, color: color(m.id), datos: C.suavizar ? suavizar(g.datos) : g.datos, menor_mejor: m.menor_mejor, desdeCero: !!C.ceros[m.id], decimales: m.suma ? (C.suavizar ? 1 : 0) : 1 };
    });
    let marcas = marcasEn(ejes, datos.bitacora, C.agrupar);
    if (E.zoom) {
      const [a, b] = E.zoom;
      ejes = ejes.slice(a, b + 1);
      series = series.map(se => ({ ...se, datos: se.datos.slice(a, b + 1) }));
      marcas = marcas.map(m => ({ ...m, indice: m.indice - a })).filter(m => m.indice >= 0 && m.indice < ejes.length);
    }
    const caja = h('div');
    zona.append(h('section', { class: 'tarjeta' }, caja));
    const tituloEje = x => C.agrupar === 'dia' ? fechaLarga(x) : C.agrupar === 'semana' ? 'Semana del ' + fechaLarga(x) : x.slice(5, 7) + '/' + x.slice(0, 4);
    graficoLineas(caja, {
      ejes, series, escala: C.escala, marcas, alto: 380, tituloEje,
      etiquetaEje: x => C.agrupar === 'mes' ? x.slice(5, 7) + '/' + x.slice(2, 4) : fechaCorta(x),
      onZoom: (a, b) => { const base = E.zoom ? E.zoom[0] : 0; E.zoom = [base + a, base + b]; pintar(); },
      onMarca: m => { E.marca = m; pintar(); },
    });
    // Lupas: rango de cada métrica y si arranca desde cero
    if (series.length) {
      caja.append(h('div', { class: 'lupas' }, series.map(se => {
        const v = se.datos.filter(x => x !== null && x !== undefined);
        const min = v.length ? Math.min(...v) : null, max = v.length ? Math.max(...v) : null;
        return h('div', { class: 'lupa' }, h('span', { class: 'muestra', style: `background:${se.color};width:12px;height:12px;border-radius:3px` }),
          h('span', {}, se.nombre + (se.menor_mejor ? ' (más bajo = mejor; el gráfico la da vuelta)' : '')),
          h('span', { style: 'color:var(--suave)' }, `de ${num(min, 1)} a ${num(max, 1)}`),
          C.escala === 'propia' ? h('select', { onchange: e => { C.ceros[se.id] = e.target.value === '0'; guardar(); pintar(); } },
            h('option', { value: 'a', selected: !C.ceros[se.id] }, 'Zoom: ajustada a sus valores'), h('option', { value: '0', selected: !!C.ceros[se.id] }, 'Zoom: desde cero')) : h('span'));
      })));
    }
    // Antes y después de un cambio
    const bitOpciones = datos.bitacora;
    const elegir = h('select', { onchange: e => { E.marca = bitOpciones.find(b => String(b.id) === e.target.value) || null; pintar(); } },
      h('option', { value: '' }, bitOpciones.length ? 'Elegí un cambio de la bitácora…' : 'No hay cambios anotados todavía'),
      bitOpciones.map(b => h('option', { value: b.id, selected: E.marca && E.marca.id === b.id }, fechaLarga(b.fecha) + ' · ' + b.titulo)));
    const ventana = h('select', { onchange: e => { C.ventana = +e.target.value; guardar(); pintar(); } }, [7, 14, 28, 60].map(n => h('option', { value: n, selected: C.ventana === n }, n + ' días')));
    const ad = h('section', { class: 'tarjeta antes-despues' }, h('h3', {}, 'Antes y después de un cambio'),
      h('p', { class: 'sub' }, 'Compara el promedio por día de cada métrica tildada antes y después del cambio (el día del cambio no se cuenta). También podés hacer clic en una banderita del gráfico.'),
      h('div', { class: 'controles' }, elegir, h('span', {}, 'Comparar'), ventana, h('span', {}, 'antes y después')));
    if (E.marca) ad.append(tablaAntesDespues(E.marca, sel, datos.dias, C.ventana));
    zona.append(ad);
  }
  pintarSelector();
  pintar();
};
function tablaAntesDespues(marca, sel, dias, n) {
  const i0 = dias.indexOf(marca.fecha);
  const filas = sel.map(m => {
    const antes = [], despues = [];
    dias.forEach((d, i) => {
      const dd = difDias(marca.fecha, d);
      const v = m.datos[i];
      if (v === null || v === undefined) return;
      if (dd < 0 && dd >= -n) antes.push(v);
      if (dd > 0 && dd <= n) despues.push(v);
    });
    const prom = a => a.length ? a.reduce((x, y) => x + y, 0) / a.length : null;
    const a = prom(antes), d = prom(despues);
    const pct = a ? ((d - a) / Math.abs(a)) * 100 : null;
    const bueno = pct === null ? null : (m.menor_mejor ? pct < 0 : pct > 0);
    return h('tr', {}, h('td', {}, m.nombre), h('td', { class: 'num' }, num(a, 1)), h('td', { class: 'num' }, num(d, 1)),
      h('td', { class: 'num cambio ' + (pct === null || Math.abs(pct) < 1 ? 'igual' : bueno ? 'sube' : 'baja') }, pct === null ? '–' : (pct > 0 ? '▲ ' : '▼ ') + num(Math.abs(pct), 0) + '%'),
      h('td', { style: 'color:var(--suave)' }, (antes.length < n || despues.length < n) ? `hay ${antes.length} días antes y ${despues.length} después en el período elegido` : ''));
  });
  return h('div', {},
    h('p', {}, h('span', { class: 'punto-cat', style: `background:${colorCat(marca.categoria)}` }), h('b', {}, fechaLarga(marca.fecha) + ' · ' + marca.titulo), i0 < 0 ? ' (fuera del período elegido: ampliá las fechas arriba)' : ''),
    sel.length ? h('div', { class: 'tabla-env' }, h('table', {}, h('thead', {}, h('tr', {}, h('th', {}, 'Métrica'), h('th', { class: 'num' }, `Promedio ${n} días antes`), h('th', { class: 'num' }, `Promedio ${n} días después`), h('th', { class: 'num' }, 'Cambio'), h('th', {}, ''))), h('tbody', {}, filas))) : h('p', { class: 'vacio' }, 'Tildá métricas a la izquierda.'));
}

/* ---------- Registro */
function tablaRegistro(filas, corta = false) {
  return h('div', { class: 'tabla-env' }, h('table', {},
    h('thead', {}, h('tr', {}, h('th', {}, 'Fecha y hora'), h('th', {}, 'Quién'), h('th', {}, '¿Real?'), h('th', {}, 'Página'), h('th', {}, 'Respuesta'), corta ? null : h('th', { class: 'num' }, 'Tiempo'), corta ? null : h('th', {}, 'IP'), corta ? null : h('th', {}, 'Vino desde'))),
    h('tbody', {}, filas.map(r => h('tr', { title: r.ua },
      h('td', { style: 'white-space:nowrap' }, fechaHora(r.ts)),
      h('td', {}, h('b', {}, r.quien), h('div', { style: 'color:var(--suave);font-size:12px' }, nombreFamilia(r.familia))),
      h('td', {}, chipVerif(r.verif, r.detalle)),
      h('td', { class: 'ruta' }, r.ruta, h('div', { style: 'color:var(--suave);font-family:Inter;font-size:11.5px' }, r.tipo_pagina)),
      h('td', {}, chipEstado(r.estado)),
      corta ? null : h('td', { class: 'num' }, num(r.ms, 0) + ' ms'),
      corta ? null : h('td', { class: 'ruta' }, r.ip),
      corta ? null : h('td', { class: 'ruta', style: 'max-width:220px' }, r.referer ? r.referer.replace(/^https?:\/\//, '').slice(0, 60) : ''))))));
}
PANTALLAS.registro = async p => {
  const d = await api('registro', paramsFiltro({ pagina: E.pagina }));
  p.innerHTML = '';
  const r = d.resumen;
  p.append(h('div', { class: 'kpis' },
    [['Pedidos', r.visitas], ['Robots / orígenes distintos', r.robots], ['Páginas distintas', r.paginas], ['Comprobados reales', r.reales], ['Falsos', r.falsos], ['Con error o inexistentes', r.errores], ['Tiempo promedio (ms)', r.ms]]
      .map(([t, n]) => h('div', { class: 'kpi' }, h('div', { class: 't' }, t), h('div', { class: 'n' }, num(n))))));
  const totalPag = Math.max(1, Math.ceil(d.total / d.por_pagina));
  p.append(tarjeta('Registro de visitas', 'Cada fila es un pedido: quién, cuándo, qué página, cómo respondió el sitio y cuánto tardó. "Real" significa que comprobamos que el robot es de la empresa que dice ser. Pasá el mouse por una fila para ver su "documento" completo.',
    h('div', { class: 'controles' }, h('a', { class: 'boton chico claro', href: 'api.php?' + new URLSearchParams({ accion: 'registro_csv', ...paramsFiltro() }) }, '⬇ Descargar en Excel (CSV)')),
    d.filas.length ? tablaRegistro(d.filas) : h('p', { class: 'vacio' }, 'No hay visitas con estos filtros.'),
    h('div', { class: 'paginador' },
      h('button', { class: 'boton chico claro', disabled: E.pagina <= 1, onclick: () => { E.pagina--; mostrar(); } }, '← Más nuevas'),
      h('span', {}, `Página ${E.pagina} de ${totalPag} · ${nf.format(d.total)} pedidos`),
      h('button', { class: 'boton chico claro', disabled: E.pagina >= totalPag, onclick: () => { E.pagina++; mostrar(); } }, 'Más viejas →'))));
};

/* ---------- Línea de tiempo */
PANTALLAS.tiempo = async p => {
  const [d, cmp] = await Promise.all([api('tiempo', paramsFiltro()), api('comparar', paramsFiltro())]);
  p.innerHTML = '';
  const colores = {};
  d.series.forEach((se, k) => colores[se.nombre] = PALETA[k % PALETA.length]);
  const caja = h('div');
  p.append(tarjeta(d.por_hora ? 'Pedidos de cada robot, hora por hora' : 'Pedidos de cada robot, día por día', 'Cada color es un robot. Las banderitas son los cambios de tu bitácora. Elegí "Hoy" o 1 a 3 días para verlo por hora.', caja));
  const tit = x => x.length > 10 ? fechaLarga(x.slice(0, 10)) + ' ' + x.slice(11) : fechaLarga(x);
  graficoBarras(caja, { ejes: d.ejes, series: d.series.map(se => ({ ...se, color: colores[se.nombre] })), marcas: marcasEn(d.ejes, cmp.bitacora), etiquetaEje: x => x.length > 10 ? x.slice(11) : fechaCorta(x), tituloEje: tit });

  // Posicionamiento en la misma línea de tiempo
  const caja2 = h('div');
  const ids = ['google:clics', 'google:impresiones', 'google:posicion', 'bing:clics', 'ia:total'];
  const ms = ids.map(id => cmp.metricas.find(m => m.id === id)).filter(Boolean);
  p.append(tarjeta('Y mientras tanto, en Google, Bing y las IA', 'Mismo período, cada línea con su escala. Así ves si después de que pasan los robots cambia cómo aparecés.', caja2));
  graficoLineas(caja2, { ejes: cmp.dias, escala: 'propia', alto: 220, tituloEje: fechaLarga, marcas: marcasEn(cmp.dias, cmp.bitacora), series: ms.map((m, k) => ({ nombre: m.nombre, color: PALETA[(k + 4) % PALETA.length], datos: m.datos, menor_mejor: m.menor_mejor })) });
  caja2.append(h('div', { class: 'leyenda' }, ms.map((m, k) => h('span', {}, h('i', { style: `background:${PALETA[(k + 4) % PALETA.length]}` }), m.nombre))));

  // Mapa de calor
  const max = Math.max(1, ...d.calor.flat());
  const dias = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
  const calor = h('div', { class: 'calor' }, h('div'), [...Array(24).keys()].map(hh => h('div', {}, hh)),
    d.calor.map((fila, i) => [h('div', {}, dias[i]), fila.map((v, hh) => h('div', { class: 'c', style: `background:rgba(55,138,65,${v ? 0.12 + 0.88 * (v / max) : 0.03})`, title: `${dias[i]} ${hh}h: ${v} pedidos` }))]));
  p.append(tarjeta('¿A qué hora vienen?', 'Días de la semana contra horas del día (hora de Argentina). Más oscuro = más pedidos.', calor));

  // Frecuencia
  p.append(tarjeta('Cada cuánto viene cada robot', 'Una "visita" es una tanda de pedidos seguidos; si pasan más de 30 minutos sin pedir nada, la próxima cuenta como visita nueva.',
    h('div', { class: 'tabla-env' }, h('table', {}, h('thead', {}, h('tr', {}, ['Robot', 'Visitas', 'Pedidos', 'Viene cada', 'Primera vez', 'Última vez', 'Páginas distintas', 'Lo que más mira'].map((t, i) => h('th', { class: i && i < 3 || i === 6 ? 'num' : '' }, t)))),
      h('tbody', {}, d.frecuencia.map(r => h('tr', {}, h('td', {}, h('span', { class: 'punto-cat', style: `background:${colores[r.quien] || '#999'}` }), h('b', {}, r.quien)), h('td', { class: 'num' }, num(r.visitas)), h('td', { class: 'num' }, num(r.pedidos)),
        h('td', {}, r.cada ? duracion(r.cada) : 'vino una sola vez'), h('td', {}, fechaHora(r.primera)), h('td', {}, fechaHora(r.ultima)), h('td', { class: 'num' }, num(r.distintas)), h('td', { class: 'ruta' }, r.top.join('  ·  ')))))))));

  // Matriz robot × página
  const robots = d.frecuencia.slice(0, 8).map(r => r.quien);
  const porRuta = {};
  d.matriz.forEach(r => { (porRuta[r.ruta] = porRuta[r.ruta] || {})[r.quien] = +r.n; });
  const rutas = Object.keys(porRuta).sort((a, b) => Object.values(porRuta[b]).reduce((x, y) => x + y, 0) - Object.values(porRuta[a]).reduce((x, y) => x + y, 0));
  const mx = Math.max(1, ...d.matriz.map(r => +r.n));
  p.append(tarjeta('Qué páginas ve cada robot', 'Cantidad de pedidos por página y robot (los 8 robots que más vinieron).',
    h('div', { class: 'tabla-env' }, h('table', { 'data-ver': '60' }, h('thead', {}, h('tr', {}, h('th', {}, 'Página'), robots.map(r => h('th', { class: 'num' }, r)))),
      h('tbody', {}, rutas.map(ruta => h('tr', {}, h('td', { class: 'ruta' }, ruta), robots.map(rb => { const v = porRuta[ruta][rb] || 0; return h('td', { class: 'num', style: v ? `background:rgba(55,138,65,${0.08 + 0.5 * v / mx})` : 'color:#ccc' }, v || '·'); }))))))));
};

/* ---------- Recorrido */
PANTALLAS.recorrido = async p => {
  const d = await api('recorrido', paramsFiltro());
  p.innerHTML = '';
  const r = d.resumen;
  p.append(h('div', { class: 'kpis' },
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Visitas de robots'), h('div', { class: 'n' }, num(r.visitas))),
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Páginas por visita'), h('div', { class: 'n' }, num(r.paginas_por_visita, 1))),
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Tiempo que se queda'), h('div', { class: 'n' }, duracion(r.duracion_media)), h('span', { class: 'c igual' }, 'promedio por visita')),
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Visitas de una sola página'), h('div', { class: 'n' }, num(r.una_sola_pagina) + '%'), h('span', { class: 'c igual' }, 'entra, mira una y se va')),
    h('div', { class: 'kpi' }, h('div', { class: 't' }, 'Páginas del sitemap que no vio'), h('div', { class: 'n', style: d.nunca.length ? 'color:var(--rojo)' : '' }, num(d.nunca.length)))));
  const lista = (filas, cols) => filas.length ? h('table', {}, h('thead', {}, h('tr', {}, cols.map(c => h('th', { class: c[2] || '' }, c[0])))), h('tbody', {}, filas.map(f => h('tr', {}, cols.map(c => h('td', { class: c[2] || '' }, c[1](f))))))) : h('p', { class: 'vacio' }, 'Sin datos en este período.');
  const pct = (n, t) => t ? num((100 * n) / t) + '%' : '–';
  p.append(h('div', { class: 'grilla g3' },
    tarjeta('Por dónde entran', 'La primera página de cada visita.', lista(d.entradas, [['Página', f => f.ruta, 'ruta'], ['Visitas', f => num(f.n), 'num'], ['', f => pct(f.n, r.visitas), 'num']])),
    tarjeta('Dónde se cortan', 'La última página de cada visita: ahí el robot dejó de seguir. "% de cortes" = de las veces que vio esa página, cuántas se fue después.', lista(d.salidas, [['Página', f => f.ruta, 'ruta'], ['Se fue', f => num(f.salidas), 'num'], ['% de cortes', f => num(f.pct) + '%', 'num']])),
    tarjeta('Caminos más comunes', 'De qué página pasa a cuál.', lista(d.pasos, [['De', f => f.de, 'ruta'], ['→ A', f => f.a, 'ruta'], ['Veces', f => num(f.n), 'num']]))));
  p.append(tarjeta('Todas las páginas: cuánto las miran los robots y cómo les va en Google', 'Pedidos de robots en el período y, al lado, lo que dice Search Console de esa misma página.',
    h('div', { class: 'tabla-env' }, lista(d.paginas, [['Página', f => [linkPagina(f.ruta), ' ', f.ruta], 'ruta'], ['Pedidos', f => num(f.n), 'num'], ['Robots distintos', f => num(f.robots), 'num'], ['Última vez', f => fechaHora(f.ultima)], ['Errores', f => +f.err ? h('span', { style: 'color:var(--rojo)' }, num(f.err)) : '0', 'num'], ['Tiempo (ms)', f => num(f.ms), 'num'],
      ['Clics Google', f => f.google ? num(f.google.clics) : '–', 'num'], ['Apariciones Google', f => f.google ? num(f.google.impresiones) : '–', 'num'], ['Posición', f => f.google ? num(f.google.posicion, 1) : '–', 'num']]))));
  p.append(tarjeta('Páginas que ningún robot vio en este período', 'Están en tu sitemap (la lista de páginas que le pasás a los buscadores) pero, con los filtros elegidos, nadie las pidió. Si una página importante aparece acá, conviene enlazarla más desde otras páginas.',
    d.nunca.length ? h('div', { class: 'tabla-env' }, lista(d.nunca, [['Página', f => [linkPagina(f.ruta), ' ', f.ruta], 'ruta'], ['Última vez que vino algún robot', f => f.ultima ? fechaHora(f.ultima) : 'nunca'], ['Clics Google', f => f.google ? num(f.google.clics) : '–', 'num'], ['Apariciones Google', f => f.google ? num(f.google.impresiones) : '–', 'num']])) : h('p', { class: 'aviso' }, '¡Bien! Todas las páginas del sitemap fueron vistas.')));
  p.append(tarjeta('Visitas una por una', 'Cada fila es una visita de un robot con el camino que hizo, en orden. En rojo, páginas que dieron error.',
    d.sesiones.length ? h('div', { class: 'tabla-env' }, h('table', {}, h('thead', {}, h('tr', {}, ['Inicio', 'Robot', 'Páginas', 'Duración', 'Camino'].map(t => h('th', {}, t)))),
      h('tbody', {}, d.sesiones.length > 40 ? h('tr', {}, h('td', { colspan: 5 }, h('button', { class: 'boton chico claro', onclick: ev => { const tb = ev.target.closest('tbody'); $$('tr.oculta', tb).forEach(t => t.classList.remove('oculta')); ev.target.closest('tr').remove(); } }, `Se muestran las 40 más nuevas. Ver las ${d.sesiones.length - 40} restantes`))) : null, d.sesiones.map((se, k) => h('tr', { class: k >= 40 ? 'oculta' : '' }, h('td', { style: 'white-space:nowrap' }, fechaHora(se.inicio)), h('td', {}, h('b', {}, se.quien), se.ips > 1 ? h('div', { style: 'font-size:11.5px;color:var(--suave)' }, se.ips + ' IPs') : ''), h('td', { class: 'num' }, se.paginas), h('td', {}, duracion(se.duracion)),
        h('td', {}, h('div', { class: 'camino' }, se.camino.map((c, i) => [i ? h('i', {}, '→') : null, h('span', {}, c)]), se.paginas > se.camino.length ? h('i', {}, `… y ${se.paginas - se.camino.length} más`) : null))))))) : h('p', { class: 'vacio' }, 'Sin visitas en este período.')));
};

/* ---------- Visitas de personas (estadísticas propias del sitio) */
const SUB_VISITAS = [['resumen', 'Resumen'], ['origen', 'De dónde vienen'], ['paginas', 'Páginas'], ['recorridos', 'Recorridos'], ['lista', 'Visita por visita'], ['acciones', 'Qué hacen'], ['quien', 'Quién visita']];
const NOMBRES_VF = { canal: 'Canal', fm: 'Fuente / medio', camp: 'Campaña', disp: 'Dispositivo', pais: 'País', prov: 'Provincia', so: 'Sistema', nav: 'Navegador', idioma: 'Idioma', ent: 'Entró por', nueva: 'Nueva o vuelve', pag: 'Vio la página', contacto: 'Te contactó' };
let cacheVisitas = null;
function paramsVisitas() {
  const o = { desde: E.f.desde, hasta: E.f.hasta };
  for (const [k, v] of Object.entries(E.vf)) if (v) o['f_' + k] = v;
  return o;
}
function filtrarVisitas(k, v) {
  if (v === null || v === undefined || v === '') delete E.vf[k]; else E.vf[k] = String(v);
  guardar(); mostrar();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
function filtrosVisitas(caja, soloPeriodo = false) {
  caja.hidden = false;
  const f = E.f;
  const refrescar = () => { guardar(); mostrar(); };
  const periodo = h('div', { class: 'periodo' }, [['1', 'Hoy'], ['7', '7 días'], ['30', '30 días'], ['90', '3 meses'], ['365', '12 meses']].map(([p, t]) =>
    h('button', { type: 'button', class: f.preset === p ? 'activo' : '', onclick: () => aplicarPreset(p) }, t)));
  const desde = h('input', { type: 'date', value: f.desde, max: hoy(), onchange: () => { f.desde = desde.value; f.preset = 'x'; refrescar(); } });
  const hasta = h('input', { type: 'date', value: f.hasta, max: hoy(), onchange: () => { f.hasta = hasta.value; f.preset = 'x'; refrescar(); } });
  caja.append(h('label', {}, 'Período', periodo), h('label', {}, 'Desde / hasta', h('div', { class: 'fechas' }, desde, '→', hasta)));
  if (soloPeriodo) return;
  const activos = Object.entries(E.vf).filter(([, v]) => v);
  caja.append(h('div', { class: 'chips-filtro' },
    activos.length ? [h('span', { class: 'sub' }, 'Mirando solo:'), activos.map(([k, v]) => h('button', { type: 'button', class: 'chip-filtro', title: 'Quitar este filtro', onclick: () => filtrarVisitas(k, null) }, h('b', {}, NOMBRES_VF[k] || k), ': ', v, ' ✕')),
      h('button', { type: 'button', class: 'enlace', onclick: () => { E.vf = {}; refrescar(); } }, 'Ver todo')]
      : h('span', { class: 'sub' }, 'Tocá cualquier fila de las tablas (un canal, un país, una página…) para ver solo esas visitas.')));
}

const vPct = (v, d = 0) => v === null || v === undefined ? '–' : num(v, d) + '%';
const vDur = seg => seg === null || seg === undefined ? '–' : seg < 1 ? 'menos de 1 s' : duracion(Math.round(seg));
// Celda que filtra al tocarla
const celdaFiltro = (campo, valor, texto) => h('td', {}, valor === '' || valor === null ? h('span', { class: 'vacio-txt' }, texto || '(sin dato)') :
  h('button', { type: 'button', class: 'filtrar', title: 'Ver solo estas visitas', onclick: () => filtrarVisitas(campo, valor) }, texto || valor));
const barrita = (v, max) => h('span', { class: 'barrita' }, h('i', { style: `width:${max ? Math.max(2, (100 * v) / max) : 0}%` }));

/** Tabla de visitas agrupadas por algo (canal, país, dispositivo…). */
function tablaGrupo(filas, campo, titulo, opciones = {}) {
  if (!filas.length) return h('p', { class: 'vacio' }, 'Sin visitas con estos filtros.');
  const max = Math.max(...filas.map(f => +f.visitas));
  const corta = opciones.corta;
  return h('div', { class: 'tabla-env' }, h('table', {},
    h('thead', {}, h('tr', {}, h('th', {}, titulo), h('th', { class: 'num' }, 'Visitas'), corta ? null : h('th', { class: 'num' }, 'Personas'), corta ? null : h('th', { class: 'num', title: 'Páginas que mira cada visita, en promedio' }, 'Págs./visita'),
      corta ? null : h('th', { class: 'num', title: 'Tiempo promedio que se quedan' }, 'Tiempo'), corta ? null : h('th', { class: 'num', title: 'Vieron una sola página y no tocaron nada' }, 'Se fueron sin hacer nada'),
      h('th', { class: 'num' }, 'Contactos'), h('th', { class: 'num', title: 'De cada 100 visitas, cuántas te contactaron' }, 'Conversión'))),
    h('tbody', {}, filas.map(f => h('tr', {},
      campo ? celdaFiltro(campo, f.valor ?? '', opciones.texto ? opciones.texto(f) : f.valor) : h('td', {}, f.valor),
      h('td', { class: 'num' }, h('div', { class: 'con-barra' }, barrita(+f.visitas, max), num(f.visitas))),
      corta ? null : h('td', { class: 'num' }, num(f.personas)), corta ? null : h('td', { class: 'num' }, num(f.paginas_visita, 1)), corta ? null : h('td', { class: 'num' }, vDur(f.dur)), corta ? null : h('td', { class: 'num' }, vPct(f.rebote)),
      h('td', { class: 'num' }, +f.contactos ? h('b', { class: 'sube' }, num(f.contactos)) : '0'), h('td', { class: 'num' }, vPct(f.conversion, 1)))))));
}

PANTALLAS.visitas = async p => {
  const params = paramsVisitas();
  const clave = JSON.stringify(params);
  let d;
  if (cacheVisitas && cacheVisitas.clave === clave && Date.now() - cacheVisitas.t < 60000) d = cacheVisitas.d;
  else { d = await api('personas', params); cacheVisitas = { clave, d, t: Date.now() }; }
  p.innerHTML = '';
  p.append(h('nav', { class: 'subpestanas' }, SUB_VISITAS.map(([k, t]) => h('a', { href: '#visitas' + (k === 'resumen' ? '' : '/' + k), class: E.vsub === k ? 'activa' : '' }, t))));
  if (!d.total) p.append(h('p', { class: 'aviso amarillo' }, 'Todavía no hay visitas anotadas. Empiezan a aparecer solas apenas el sitio nuevo esté publicado y entre la primera persona. Tus propias visitas no se cuentan (este navegador quedó marcado como tuyo al entrar al panel).'));
  const sub = { resumen: vResumen, origen: vOrigen, paginas: vPaginas, recorridos: vRecorridos, lista: vLista, acciones: vAcciones, quien: vQuien }[E.vsub] || vResumen;
  sub(p, d);
};

function vResumen(p, d) {
  const k = d.kpis, a = d.kpis_ant;
  const kpi = (t, v, ant, txt, menor = false, ayuda = '') => h('div', { class: 'kpi', title: ayuda }, h('div', { class: 't' }, t), h('div', { class: 'n' }, txt), cambio(v, ant, menor));
  p.append(h('div', { class: 'kpis cuatro' },
    kpi('Visitas', k.visitas, a.visitas, num(k.visitas), false, 'Cada vez que alguien entra al sitio. Si se va y vuelve después de 30 minutos, cuenta como otra visita.'),
    kpi('Personas distintas', k.personas, a.personas, num(k.personas), false, 'Navegadores distintos (una persona con celular y compu cuenta como 2).'),
    kpi('Visitas de gente nueva', k.nuevas_pct, a.nuevas_pct, vPct(k.nuevas_pct), false, 'Qué parte de las visitas es de alguien que entra por primera vez.'),
    kpi('Páginas vistas', k.paginas, a.paginas, num(k.paginas)),
    kpi('Páginas por visita', k.paginas_visita, a.paginas_visita, num(k.paginas_visita, 1)),
    kpi('Se fueron sin hacer nada', k.rebote_pct, a.rebote_pct, vPct(k.rebote_pct), true, 'Vieron una sola página y no tocaron nada (lo que Google llama "rebote"). Cuanto más bajo, mejor.'),
    kpi('Tiempo promedio por visita', k.dur, a.dur, vDur(k.dur), false, 'Tiempo que el sitio estuvo a la vista (si cambian de pestaña, no cuenta).'),
    kpi('Te contactaron', k.contactos, a.contactos, num(k.contactos), false, 'Visitas en las que tocaron para escribirte un mail, WhatsApp, llamar o enviaron un formulario.'),
    kpi('Conversión', k.conversion_pct, a.conversion_pct, vPct(k.conversion_pct, 1), false, 'De cada 100 visitas, cuántas te contactaron.'),
    kpi('Llegaron desde una IA', k.desde_ia, a.desde_ia, num(k.desde_ia), false, 'ChatGPT, Perplexity, Gemini, Copilot, Claude…'),
    kpi('Llegaron desde un buscador', k.desde_buscador, a.desde_buscador, num(k.desde_buscador), false, 'Google, Bing, DuckDuckGo…'),
  ));
  const caja = h('div');
  const tit = x => x.length > 10 ? fechaLarga(x.slice(0, 10)) + ' ' + x.slice(11) + ' h' : fechaLarga(x);
  p.append(tarjeta(d.por_hora ? 'Visitas hora por hora' : 'Visitas día por día', 'En verde oscuro, las visitas que te contactaron. Las banderitas son los cambios de tu bitácora. Elegí "Hoy" para verlo por hora.', caja));
  graficoBarras(caja, {
    ejes: d.ejes, unidad: 'visitas', marcas: d.por_hora ? [] : marcasEn(d.ejes, d.bitacora), etiquetaEje: x => x.length > 10 ? x.slice(11) : fechaCorta(x), tituloEje: tit,
    series: [{ nombre: 'Te contactaron', color: '#2b6e32', datos: d.serie.contactos }, { nombre: 'Sin contacto', color: '#8DC63F', datos: d.serie.visitas.map((v, i) => v - d.serie.contactos[i]) }],
  });
  const maxE = Math.max(1, d.embudo[0].n);
  p.append(h('div', { class: 'grilla g3' },
    tarjeta('De dónde vienen', h('a', { href: '#visitas/origen' }, 'Ver todo →'), tablaGrupo(d.canales.slice(0, 8), 'canal', 'Canal', { corta: true })),
    tarjeta('Páginas más vistas', h('a', { href: '#visitas/paginas' }, 'Ver todas →'), d.paginas.length ? h('table', {}, h('tbody', {}, d.paginas.slice(0, 8).map(r => h('tr', {}, celdaFiltro('pag', r.ruta, r.ruta), h('td', { class: 'num' }, num(r.vistas)))))) : h('p', { class: 'vacio' }, 'Sin datos.')),
    tarjeta('El embudo', 'De todas las visitas, cuántas llegan a cada paso.', h('div', { class: 'embudo' }, d.embudo.map(e => h('div', { class: 'paso' },
      h('div', { class: 'txt' }, h('span', {}, e.paso), h('b', {}, num(e.n), h('small', {}, ' ' + vPct((100 * e.n) / maxE)))), h('div', { class: 'barra-e' }, h('i', { style: `width:${Math.max(1, (100 * e.n) / maxE)}%` })))))),
  ));
}

function vOrigen(p, d) {
  p.append(tarjeta('Canales', 'Por dónde llegó cada visita. "Directo" es cuando escribieron la dirección, usaron un favorito o vinieron desde una app que no avisa de dónde viene (WhatsApp muchas veces no avisa). Tocá un canal para ver solo esas visitas en todas las pestañas.',
    tablaGrupo(d.canales, 'canal', 'Canal'),
    h('div', { class: 'grilla g3', style: 'margin-top:14px' }, Object.entries(d.entrada_canal).slice(0, 6).map(([c, l]) => h('div', { class: 'mini' }, h('b', {}, c), h('div', { class: 'sub' }, 'Entran por:'), l.map(x => h('div', { class: 'ruta' }, x.ruta, ' ', h('span', { class: 'sub' }, '(' + num(x.n) + ')'))))))));
  p.append(h('div', { class: 'grilla g2' },
    tarjeta('Desde inteligencias artificiales', 'Personas que hicieron clic en un enlace a tu sitio dentro de una respuesta de ChatGPT, Perplexity, Gemini, Copilot, Claude u otra IA.', tablaGrupo(d.ias, 'canal', 'IA', { corta: true })),
    tarjeta('Sitios que te mandan visitas', 'Otros sitios con un enlace a tu sitio que alguien tocó (incluye buscadores y redes).', d.referidos.length ? tablaGrupo(d.referidos.map(r => ({ ...r, conversion: r.visitas ? (100 * r.contactos) / r.visitas : null })), null, 'Sitio', { corta: true }) : h('p', { class: 'vacio' }, 'Sin visitas desde otros sitios.')),
  ));
  p.append(tarjeta('Fuente / medio', 'El mismo dato pero como lo muestra Google Analytics (fuente / medio). Sirve para revisar campañas con UTM.', tablaGrupo(d.fuentes, 'fm', 'Fuente / medio')));
  p.append(tarjeta('Campañas', 'Visitas que llegaron con un enlace marcado con utm_campaign (mailings, anuncios, redes).', d.campanas.length ? tablaGrupo(d.campanas, 'camp', 'Campaña') : h('p', { class: 'vacio' }, 'Ninguna visita llegó con un enlace de campaña en este período.')));
}

function vPaginas(p, d) {
  const max = Math.max(1, ...d.paginas.map(r => +r.vistas));
  p.append(tarjeta('Todas las páginas', 'Entradas: cuántas visitas empezaron en esa página. Se fueron: de las visitas que la vieron, cuántas terminaron ahí. Bajaron hasta: qué parte de la página leyeron en promedio. Tocá una página para ver solo las visitas que pasaron por ella.',
    d.paginas.length ? h('div', { class: 'tabla-env' }, h('table', {},
      h('thead', {}, h('tr', {}, ['Página', 'Vistas', 'Visitas', 'Entradas', 'Se fueron', 'Tiempo en la página', 'Bajaron hasta', 'Contactos', 'Conversión'].map((t, i) => h('th', { class: i ? 'num' : '' }, t)))),
      h('tbody', {}, d.paginas.map(r => h('tr', { title: r.titulo || '' }, h('td', {}, linkPagina(r.ruta), ' ', h('button', { type: 'button', class: 'filtrar', title: 'Ver solo las visitas que pasaron por esta página', onclick: () => filtrarVisitas('pag', r.ruta) }, r.ruta)),
        h('td', { class: 'num' }, h('div', { class: 'con-barra' }, barrita(+r.vistas, max), num(r.vistas))), h('td', { class: 'num' }, num(r.visitas)), h('td', { class: 'num' }, num(r.entradas)),
        h('td', { class: 'num' }, vPct(r.salida_pct)), h('td', { class: 'num' }, vDur(r.dur)), h('td', { class: 'num' }, vPct(r.scroll)),
        h('td', { class: 'num' }, +r.contactos ? h('b', { class: 'sube' }, num(r.contactos)) : '0'), h('td', { class: 'num' }, vPct(r.conversion, 1))))))) : h('p', { class: 'vacio' }, 'Sin visitas con estos filtros.')));
  p.append(tarjeta('Páginas que nadie vio en este período', 'Están en tu sitemap pero ninguna persona entró con los filtros elegidos.',
    d.nunca.length ? h('div', { class: 'camino' }, d.nunca.map(r => h('span', {}, r))) : h('p', { class: 'aviso' }, 'Todas las páginas del sitemap tuvieron al menos una visita.')));
}

function vRecorridos(p, d) {
  p.append(tarjeta('Caminos más comunes', 'Las primeras 4 páginas de cada visita, en orden. Así ves qué recorrido termina en contacto y cuál no.',
    d.caminos.length ? h('div', { class: 'tabla-env' }, h('table', {}, h('thead', {}, h('tr', {}, h('th', {}, 'Camino'), h('th', { class: 'num' }, 'Visitas'), h('th', { class: 'num' }, 'Contactos'))),
      h('tbody', {}, d.caminos.map(c => h('tr', {}, h('td', {}, h('div', { class: 'camino' }, c.camino.split(' → ').map((x, i) => [i ? h('i', {}, '→') : null, h('span', {}, x)]))), h('td', { class: 'num' }, num(c.n)), h('td', { class: 'num' }, +c.contactos ? h('b', { class: 'sube' }, num(c.contactos)) : '0')))))) : h('p', { class: 'vacio' }, 'Sin datos.')));
  const rutas = Object.keys(d.explorar);
  if (!rutas.length) return;
  const sel = h('select', { onchange: () => pintar() }, rutas.map(r => h('option', { value: r }, r)));
  const res = h('div', { class: 'grilla g2' });
  const lista = (obj, vacio) => { const e = Object.entries(obj); const t = e.reduce((x, [, n]) => x + n, 0); return e.length ? h('table', {}, h('tbody', {}, e.map(([r, n]) => h('tr', {}, h('td', { class: 'ruta' }, r), h('td', { class: 'num' }, num(n)), h('td', { class: 'num' }, vPct((100 * n) / t)))))) : h('p', { class: 'vacio' }, vacio); };
  function pintar() {
    const x = d.explorar[sel.value];
    res.innerHTML = '';
    res.append(h('div', {}, h('h3', {}, 'Antes de esta página estaban en…'), lista(x.antes, 'Sin datos.')), h('div', {}, h('h3', {}, 'Después fueron a…'), lista(x.despues, 'Sin datos.')));
  }
  p.append(tarjeta('Explorador: qué pasa antes y después de una página', 'Elegí una página y mirá de dónde venían y a dónde fueron después. "(se fue)" = cerraron el sitio ahí.', h('label', {}, 'Página', sel), res));
  pintar();
}

function vLista(p, d) {
  if (!d.lista.length) return p.append(h('p', { class: 'vacio' }, 'Sin visitas con estos filtros.'));
  p.append(tarjeta('Visita por visita', `Las ${d.lista.length} visitas más nuevas con todo lo que hicieron. Nadie se identifica: cada visita es un número al azar.`,
    h('div', { class: 'visitas-lista' }, d.lista.map(v => h('details', { class: 'visita' + (+v.contacto ? ' contacto' : '') },
      h('summary', {},
        h('span', { class: 'cuando' }, fechaHora(v.ts)),
        h('span', { class: 'tags' }, h('span', { class: 'chip ' + (+v.n === 1 ? 'persona' : 'real') }, +v.n === 1 ? 'Nueva' : `Volvió (${v.n}ª vez)`), +v.contacto ? h('span', { class: 'chip real' }, 'Te contactó') : null),
        h('span', { class: 'de' }, h('b', {}, v.canal), v.det && v.canal !== 'Directo' ? ' · ' + v.det : ''),
        h('span', { class: 'sub' }, [v.disp, v.pais + (v.prov ? ' (' + v.prov + ')' : ''), v.paginas + (+v.paginas === 1 ? ' página' : ' páginas'), vDur(+v.dur)].join(' · '))),
      h('div', { class: 'detalle' },
        h('p', { class: 'sub' }, [v.so, v.nav, v.idioma, v.fm, v.camp ? 'campaña: ' + v.camp : ''].filter(Boolean).join(' · ')),
        h('ol', { class: 'linea' }, [...v.vistas.map(x => ({ ...x, tipo: 'p' })), ...v.hechos.map(x => ({ ...x, tipo: 'a' }))].sort((a, b) => a.ts - b.ts).map(x => x.tipo === 'p'
          ? h('li', {}, h('span', { class: 'hora' }, fechaHora(x.ts).slice(-5)), h('span', { class: 'ruta' }, x.ruta), h('span', { class: 'sub' }, ' ' + [x.dur ? vDur(+x.dur) : '', x.scroll ? 'bajó hasta ' + x.scroll + '%' : ''].filter(Boolean).join(' · ')))
          : h('li', { class: 'accion' }, h('span', { class: 'hora' }, fechaHora(x.ts).slice(-5)), h('b', {}, '★ ' + x.nombre), x.texto ? h('span', { class: 'sub' }, ' «' + x.texto + '»') : null)))))))));
}

function vAcciones(p, d) {
  p.append(tarjeta('Qué tocan', 'Lo que hacen las personas además de mirar. Las marcadas como "contacto" son las que cuentan para la conversión. El sitio anota solo: mails, WhatsApp, teléfonos, formularios y enlaces a otros sitios.',
    d.acciones.length ? h('table', {}, h('thead', {}, h('tr', {}, h('th', {}, 'Acción'), h('th', { class: 'num' }, 'Veces'), h('th', { class: 'num' }, 'Visitas'))),
      h('tbody', {}, d.acciones.map(a => h('tr', {}, h('td', {}, a.nombre, a.contacto ? h('span', { class: 'chip real', style: 'margin-left:8px' }, 'contacto') : null), h('td', { class: 'num' }, num(a.veces)), h('td', { class: 'num' }, num(a.visitas)))))) : h('p', { class: 'vacio' }, 'Nadie tocó nada todavía en este período.')));
  const nombre = k => (d.acciones.find(a => a.accion === k) || {}).nombre || k;
  p.append(h('div', { class: 'grilla g2' },
    tarjeta('En qué página lo tocaron', null, d.acciones_pagina.length ? h('table', {}, h('tbody', {}, d.acciones_pagina.map(a => h('tr', {}, h('td', {}, nombre(a.accion)), celdaFiltro('pag', a.ruta, a.ruta), h('td', { class: 'num' }, num(a.veces)))))) : h('p', { class: 'vacio' }, 'Sin datos.')),
    tarjeta('Qué botón o enlace', 'El texto del botón que tocaron o el sitio al que fueron.', d.acciones_detalle.length ? h('table', {}, h('tbody', {}, d.acciones_detalle.map(a => h('tr', {}, h('td', {}, nombre(a.accion)), h('td', {}, a.texto || '–'), h('td', { class: 'num' }, num(a.veces)))))) : h('p', { class: 'vacio' }, 'Sin datos.')),
  ));
}

function vQuien(p, d) {
  p.append(h('div', { class: 'grilla g2' },
    tarjeta('Dispositivo', null, tablaGrupo(d.dispositivos, 'disp', 'Dispositivo', { corta: true })),
    tarjeta('¿Nuevas o vuelven?', 'Cuántas veces entró esa persona (ese navegador) contando esta visita.', tablaGrupo(d.recurrencia, null, 'Visita número', { corta: true }),
      h('div', { style: 'display:flex;gap:8px;margin-top:8px' }, h('button', { class: 'boton chico claro', onclick: () => filtrarVisitas('nueva', 'Nueva') }, 'Ver solo nuevas'), h('button', { class: 'boton chico claro', onclick: () => filtrarVisitas('nueva', 'Vuelve') }, 'Ver solo las que vuelven'))),
    tarjeta('País (aproximado)', 'Sale de la zona horaria del navegador: no usamos la IP.', tablaGrupo(d.paises, 'pais', 'País', { corta: true })),
    tarjeta('Provincia (solo Argentina, aproximada)', null, tablaGrupo(d.provincias, 'prov', 'Provincia', { corta: true })),
    tarjeta('Sistema', null, tablaGrupo(d.sistemas, 'so', 'Sistema', { corta: true })),
    tarjeta('Navegador', null, tablaGrupo(d.navegadores, 'nav', 'Navegador', { corta: true })),
    tarjeta('Tamaño de pantalla', 'Ancho en píxeles.', tablaGrupo(d.pantallas, null, 'Pantalla', { corta: true })),
    tarjeta('Idioma del navegador', null, tablaGrupo(d.idiomas, 'idioma', 'Idioma', { corta: true })),
  ));
  const cajaH = h('div'), cajaD = h('div');
  p.append(h('div', { class: 'grilla g2' }, tarjeta('A qué hora entran', 'Hora de Argentina.', cajaH), tarjeta('Qué día de la semana', null, cajaD)));
  graficoBarras(cajaH, { ejes: [...Array(24).keys()].map(String), unidad: 'visitas', alto: 220, etiquetaEje: x => x + 'h', tituloEje: x => x + ' h', series: [{ nombre: 'Visitas', color: '#378A41', datos: d.horas }] });
  const dias = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
  graficoBarras(cajaD, { ejes: dias, unidad: 'visitas', alto: 220, etiquetaEje: x => x.slice(0, 3), series: [{ nombre: 'Visitas', color: '#378A41', datos: d.dias_semana }] });
}

/* ---------- Página por página */
function irPagina(ruta) { E.pag = ruta; guardar(); if (location.hash === '#pagina') mostrar(); else location.hash = '#pagina'; window.scrollTo({ top: 0 }); }
const linkPagina = ruta => h('button', { type: 'button', class: 'ir-pagina', title: 'Ver todo lo de esta página, día por día', onclick: () => irPagina(ruta) }, '📄');
const PSEL_DEF = ['robots:ia', 'robots:buscador', 'gente:vistas', 'google:clics', 'google:impresiones', 'google:posicion'];

PANTALLAS.pagina = async p => {
  const d = await api('pagina', { desde: E.f.desde, hasta: E.f.hasta, ruta: E.pag || '/' });
  p.innerHTML = '';
  E.pag = d.ruta;
  const L = d.largo, todos = d.dias, dias = todos.slice(-L);
  const serie = id => d.series.find(s => s.id === id);
  const bitPag = d.bitacora.filter(b => !b.pagina || b.pagina === d.ruta);
  if (E.pmarcaId) { E.pmarca = d.bitacora.find(b => b.id === E.pmarcaId) || null; E.pmarcaId = null; }

  // Elegir la página
  const buscar = h('input', { type: 'search', list: 'lista-paginas', value: d.ruta, style: 'min-width:320px', onchange: () => { if (buscar.value.trim()) irPagina(buscar.value.trim()); } });
  p.append(tarjeta('Todo lo que pasó con una página, día por día', 'Elegí una página (o tocá 📄 al lado de cualquier página en las otras pantallas). Ves sus robots, sus visitas, Google y Bing, y los cambios que hiciste, todo junto.',
    h('div', { class: 'controles' }, h('label', {}, 'Página', buscar), h('datalist', { id: 'lista-paginas' }, d.paginas.map(r => h('option', { value: r }))),
      h('a', { class: 'boton chico claro', href: d.ruta, target: '_blank', rel: 'noopener' }, 'Abrir la página ↗'),
      h('button', { class: 'boton chico', onclick: () => { E.bitPagina = d.ruta; location.hash = '#bitacora'; } }, '+ Anotar un cambio en esta página')),
    h('p', { class: 'sub', style: 'margin:10px 0 0' }, `Sección: ${d.seccion === 'Portada' ? 'Portada' : '/' + d.seccion + '/'} · Tipo: ${d.tipo_pagina} · ${d.en_sitemap ? 'Está en el sitemap' : 'No está en el sitemap'}`)));

  // Números del período contra el anterior
  const partes = (id) => {
    const s = serie(id); if (!s) return [null, null];
    const f = arr => { const v = arr.filter(x => x !== null && x !== undefined); if (!v.length) return null; const t = v.reduce((a, b) => a + b, 0); return s.suma ? t : t / v.length; };
    return [f(s.datos.slice(-L)), f(s.datos.slice(0, todos.length - L))];
  };
  const kpis = [['robots:ia', 'Pedidos de robots de IA'], ['robots:buscador', 'Pedidos de Google, Bing y otros buscadores'], ['robots:err', 'Pedidos con error', 0, true],
    ['gente:vistas', 'Veces que la vieron personas'], ['gente:entradas', 'Visitas que entraron por acá'], ['gente:contactos', 'La vieron y te contactaron'],
    ['google:clics', 'Clics en Google'], ['google:impresiones', 'Veces que apareció en Google'], ['google:posicion', 'Posición en Google', 1, true],
    ['bing:clics', 'Clics en Bing'], ['bing:impresiones', 'Veces que apareció en Bing'], ['ia:llegadas', 'Personas que llegaron desde una IA']];
  p.append(h('div', { class: 'kpis cuatro' }, kpis.map(([id, t, dec = 0, menor = false]) => { const [a, b] = partes(id); return h('div', { class: 'kpi' }, h('div', { class: 't' }, t), h('div', { class: 'n' }, num(a, dec)), cambio(a, b, menor)); })));

  // Gráfico con métricas tildables
  E.psel = (E.psel || PSEL_DEF).filter(id => serie(id));
  const color = id => PALETA[E.psel.indexOf(id) % PALETA.length];
  const selector = h('aside', { class: 'selector' }, h('h3', {}, 'Tildá lo que quieras ver'));
  const grupos = {};
  d.series.forEach(s => (grupos[s.grupo] = grupos[s.grupo] || []).push(s));
  const zona = h('div');
  const soloEsta = h('input', { type: 'checkbox', checked: E.psoloEsta !== false, onchange: () => { E.psoloEsta = soloEsta.checked; pintar(); } });
  function pintarSel() {
    selector.querySelectorAll('.grupo').forEach(x => x.remove());
    for (const [g, ss] of Object.entries(grupos)) selector.append(h('div', { class: 'grupo' }, h('b', {}, g), ss.map(s => {
      const tiene = s.datos.slice(-L).some(v => v);
      const c = h('input', { type: 'checkbox', checked: E.psel.includes(s.id), onchange: () => { if (c.checked) E.psel.push(s.id); else E.psel = E.psel.filter(x => x !== s.id); guardar(); pintarSel(); pintar(); } });
      return h('label', { class: tiene ? '' : 'vacia', title: tiene ? '' : 'Sin datos en este período' }, c, h('span', { class: 'muestra', style: E.psel.includes(s.id) ? `background:${color(s.id)};border-color:${color(s.id)}` : '' }), s.nombre);
    })));
  }
  function pintar() {
    zona.innerHTML = '';
    const bits = soloEsta.checked ? bitPag : d.bitacora;
    const sel = E.psel.map(serie).filter(Boolean);
    const caja = h('div');
    zona.append(h('section', { class: 'tarjeta' }, h('div', { class: 'controles' }, h('label', { class: 'check' }, soloEsta, 'Banderitas: solo cambios de esta página y de todo el sitio'), h('span', { class: 'sub' }, 'Cada línea tiene su propia escala. La posición va dada vuelta: más arriba es mejor.')), caja));
    graficoLineas(caja, { ejes: dias, escala: 'propia', alto: 360, tituloEje: fechaLarga, marcas: marcasEn(dias, bits),
      series: sel.map(s => ({ id: s.id, nombre: s.nombre, color: color(s.id), datos: s.datos.slice(-L), menor_mejor: s.menor_mejor, decimales: s.suma ? 0 : 1 })),
      onMarca: m => { E.pmarca = m; pintar(); } });
    caja.append(h('div', { class: 'leyenda' }, sel.map(s => h('span', {}, h('i', { style: `background:${color(s.id)}` }), s.nombre))));
    // Antes y después
    const elegir = h('select', { onchange: e => { E.pmarca = bits.find(b => String(b.id) === e.target.value) || null; pintar(); } },
      h('option', { value: '' }, bits.length ? 'Elegí un cambio de la bitácora…' : 'No hay cambios anotados todavía'),
      bits.map(b => h('option', { value: b.id, selected: E.pmarca && E.pmarca.id === b.id }, fechaLarga(b.fecha) + ' · ' + b.titulo + (b.pagina ? ' (' + b.pagina + ')' : ' (todo el sitio)'))));
    const ventana = h('select', { onchange: e => { E.cmp.ventana = +e.target.value; guardar(); pintar(); } }, [7, 14, 28, 60].map(n => h('option', { value: n, selected: E.cmp.ventana === n }, n + ' días')));
    zona.append(h('section', { class: 'tarjeta antes-despues' }, h('h3', {}, 'Antes y después de un cambio, en esta página'),
      h('p', { class: 'sub' }, 'Promedio por día de cada métrica tildada antes y después del cambio (el día del cambio no se cuenta). Usa también el período anterior para tener días "antes".'),
      h('div', { class: 'controles' }, elegir, h('span', {}, 'Comparar'), ventana, h('span', {}, 'antes y después')),
      E.pmarca ? tablaAntesDespues(E.pmarca, sel, todos, E.cmp.ventana) : null));
  }
  p.append(h('div', { class: 'comparar' }, selector, zona));
  pintarSel(); pintar();

  // Día por día
  const cols = [['robots:ia', 'Robots IA'], ['robots:buscador', 'Robots buscadores'], ['robots:err', 'Errores'], ['gente:vistas', 'Vistas personas'], ['gente:entradas', 'Entradas'], ['gente:contactos', 'Contactos'],
    ['google:clics', 'Clics Google'], ['google:impresiones', 'Apariciones Google'], ['google:posicion', 'Posición Google', 1], ['bing:clics', 'Clics Bing'], ['bing:impresiones', 'Apariciones Bing']];
  const robotsCols = d.series.filter(s => s.grupo === 'Cada robot').slice(0, 6);
  const filas = dias.map((dia, k) => ({ dia, i: todos.length - L + k })).reverse();
  const valor = (id, i) => { const s = serie(id); return s ? s.datos[i] : null; };
  const csv = () => {
    const cab = ['Fecha', ...cols.map(c => c[1]), ...robotsCols.map(r => r.nombre), 'Cambios ese día'];
    const lineas = [cab, ...filas.map(f => [f.dia, ...cols.map(c => valor(c[0], f.i) ?? ''), ...robotsCols.map(r => r.datos[f.i] ?? ''), bitPag.filter(b => b.fecha === f.dia).map(b => b.titulo).join(' / ')])];
    const txt = '\ufeff' + lineas.map(l => l.map(x => `"${String(x).replace(/"/g, '""')}"`).join(';')).join('\n');
    const a = h('a', { href: URL.createObjectURL(new Blob([txt], { type: 'text/csv' })), download: 'pagina' + d.ruta.replace(/\//g, '-') + '-' + hoy() + '.csv' }); a.click();
  };
  p.append(tarjeta('Día por día', 'Cada fila es un día: qué hicieron los robots, las personas, Google y Bing en esta página, y qué cambiaste. Bing manda sus datos por página agrupados por semana.',
    h('div', { class: 'controles' }, h('button', { class: 'boton chico claro', onclick: csv }, '⬇ Descargar en Excel (CSV)')),
    h('div', { class: 'tabla-env' }, h('table', { class: 'dia-a-dia' },
      h('thead', {}, h('tr', {}, h('th', {}, 'Día'), cols.map(c => h('th', { class: 'num' }, c[1])), robotsCols.map(r => h('th', { class: 'num' }, r.nombre)), h('th', {}, 'Cambios'))),
      h('tbody', {}, filas.map(f => { const cb = bitPag.filter(b => b.fecha === f.dia); return h('tr', { class: cb.length ? 'con-cambio' : '' }, h('td', { style: 'white-space:nowrap' }, fechaLarga(f.dia)),
        cols.map(c => { const v = valor(c[0], f.i); return h('td', { class: 'num' + (v ? '' : ' cero') }, v === null || v === undefined ? '–' : num(v, c[2] || 0)); }),
        robotsCols.map(r => h('td', { class: 'num' + (r.datos[f.i] ? '' : ' cero') }, num(r.datos[f.i]))),
        h('td', {}, cb.map(b => h('div', {}, h('span', { class: 'punto-cat', style: `background:${colorCat(b.categoria)}` }), b.titulo)))); }))))));

  // Robots
  const lista = (obj, vacio) => { const e = Object.entries(obj); const t = e.reduce((x, [, n]) => x + n, 0); return e.length ? h('table', {}, h('tbody', {}, e.map(([r, n]) => h('tr', {}, h('td', { class: 'ruta' }, r.startsWith('/') ? [linkPagina(r), ' ', r] : r), h('td', { class: 'num' }, num(n)), h('td', { class: 'num' }, num((100 * n) / t) + '%'))))) : h('p', { class: 'vacio' }, vacio); };
  const rs = d.robots_ses;
  p.append(tarjeta('Qué robots la visitan', 'En el período elegido. "Días" = en cuántos días distintos vino.',
    d.robots.length ? h('div', { class: 'tabla-env' }, h('table', {}, h('thead', {}, h('tr', {}, ['Robot', 'Tipo', 'Pedidos', 'Días', 'Reales', 'Falsos', 'Errores', 'Tiempo (ms)', 'Primera vez', 'Última vez'].map((t, i) => h('th', { class: i > 1 && i < 8 ? 'num' : '' }, t)))),
      h('tbody', {}, d.robots.map(r => h('tr', {}, h('td', {}, h('b', {}, r.quien)), h('td', {}, nombreFamilia(r.familia)), h('td', { class: 'num' }, num(r.pedidos)), h('td', { class: 'num' }, num(r.dias)), h('td', { class: 'num' }, num(r.reales)),
        h('td', { class: 'num', style: +r.falsos ? 'color:var(--rojo)' : '' }, num(r.falsos)), h('td', { class: 'num', style: +r.errores ? 'color:var(--rojo)' : '' }, num(r.errores)), h('td', { class: 'num' }, num(r.ms)), h('td', {}, fechaHora(r.primera)), h('td', {}, fechaHora(r.ultima)))))))
      : h('p', { class: 'aviso amarillo' }, 'Ningún robot pidió esta página en el período elegido.' + (d.ultima_siempre.length ? ' La última vez fue ' + d.ultima_siempre[0].quien + ', el ' + fechaHora(d.ultima_siempre[0].t) + '.' : ' Nunca vino ninguno.'))));
  p.append(h('div', { class: 'grilla g3' },
    tarjeta('Robots: cómo llegan a esta página', `Aparece en ${num(rs.total)} visitas de robots. En ${num(rs.entra)} entraron directo acá.`, lista(d.robots_antes, 'Sin datos.')),
    tarjeta('Robots: a dónde siguen', `En ${num(rs.corta)} visitas el robot se fue después de esta página${rs.total ? ' (' + num((100 * rs.corta) / rs.total) + '%)' : ''}.`, lista(d.robots_despues, 'Sin datos.')),
    tarjeta('Personas: de dónde llegan', 'Canal de las visitas que entraron al sitio por esta página.', d.canales.length ? tablaGrupo(d.canales.map(c => ({ ...c, conversion: c.visitas ? (100 * c.contactos) / c.visitas : null })), null, 'Canal', { corta: true }) : h('p', { class: 'vacio' }, 'Nadie entró por acá en este período.')),
  ));
  p.append(h('div', { class: 'grilla g2' },
    tarjeta('Personas: qué vieron antes', null, lista(d.personas_antes, 'Sin datos.')),
    tarjeta('Personas: a dónde fueron después', null, lista(d.personas_despues, 'Sin datos.'))));
  p.append(tarjeta('Últimos pedidos a esta página', 'Robots y personas que llegaron desde una IA o un buscador.', d.ultimos.length ? tablaRegistro(d.ultimos) : h('p', { class: 'vacio' }, 'Sin pedidos en este período.')));
};

/* ---------- Bitácora */
PANTALLAS.bitacora = async p => {
  const { bitacora } = await api('bitacora');
  p.innerHTML = '';
  let editando = null;
  const fecha = h('input', { type: 'date', value: hoy(), required: true });
  const titulo = h('input', { placeholder: 'Qué cambiaste (ej: nuevo texto en la portada)', required: true, maxlength: 200 });
  const cat = h('input', { list: 'cats', placeholder: 'SEO, Textos, Diseño…' });
  const det = h('textarea', { placeholder: 'Detalle opcional: por qué, qué esperás que pase…' });
  const pagina = h('input', { list: 'bit-paginas', placeholder: 'Vacío = todo el sitio. Ej: /seo/', value: E.bitPagina || '' });
  E.bitPagina = null;
  api('paginas').then(r => { $('#bit-paginas')?.replaceChildren(...r.paginas.map(x => h('option', { value: x }))); }).catch(() => {});
  const boton = h('button', { class: 'boton' }, 'Guardar cambio');
  const cancelar = h('button', { class: 'boton claro', type: 'button', hidden: true, onclick: () => limpiar() }, 'Cancelar');
  const limpiar = () => { editando = null; fecha.value = hoy(); titulo.value = ''; cat.value = ''; det.value = ''; pagina.value = ''; boton.textContent = 'Guardar cambio'; cancelar.hidden = true; };
  const form = h('form', { class: 'bit-form', onsubmit: async ev => {
    ev.preventDefault();
    try {
      const r = await api('bitacora_guardar', {}, { id: editando, fecha: fecha.value, titulo: titulo.value, categoria: cat.value, detalle: det.value, pagina: pagina.value });
      limpiar(); pintarLista(r.bitacora); aviso('Cambio guardado. Ya aparece como banderita en los gráficos.');
    } catch (e) { aviso(e.message, 'error'); }
  } },
  h('label', {}, 'Fecha', fecha), h('label', {}, 'Qué cambiaste', titulo), h('label', {}, 'Tipo de cambio', cat),
  h('datalist', { id: 'cats' }, Object.keys(CATEGORIAS).map(c => h('option', { value: c }))),
  h('label', {}, '¿En qué página? (opcional)', pagina), h('datalist', { id: 'bit-paginas' }),
  h('label', { class: 'ancho' }, 'Detalle', det), h('div', { class: 'ancho', style: 'display:flex;gap:10px' }, boton, cancelar));
  const lista = h('div');
  p.append(tarjeta('Anotar un cambio en el sitio', 'Anotá cada cambio que hagas (SEO, textos, diseño, campañas…). Aparece como una banderita en todos los gráficos para comparar el antes y el después.', form));
  p.append(tarjeta('Bitácora', null, lista));
  function pintarLista(items) {
    lista.innerHTML = '';
    if (!items.length) { lista.append(h('p', { class: 'vacio' }, 'Todavía no hay cambios anotados.')); return; }
    items.forEach(b => lista.append(h('div', { class: 'bit-item' },
      h('div', { class: 'fecha' }, fechaLarga(b.fecha)),
      h('div', {}, h('div', {}, h('span', { class: 'punto-cat', style: `background:${colorCat(b.categoria)}` }), h('b', {}, b.titulo), b.categoria ? h('span', { style: 'color:var(--suave)' }, ' · ' + b.categoria) : '', b.pagina ? h('span', { class: 'ruta', style: 'margin-left:8px' }, b.pagina) : h('span', { style: 'color:var(--suave)' }, ' · todo el sitio')), b.detalle ? h('div', { class: 'det' }, b.detalle) : ''),
      h('div', { style: 'display:flex;gap:6px;align-items:start' },
        h('button', { class: 'boton chico claro', onclick: () => { if (b.pagina) { E.pag = b.pagina; guardar(); E.pmarcaId = b.id; location.hash = '#pagina'; } else { E.marca = b; location.hash = '#comparar'; } } }, 'Antes / después'),
        h('button', { class: 'boton chico claro', onclick: () => { editando = b.id; fecha.value = b.fecha; titulo.value = b.titulo; cat.value = b.categoria || ''; det.value = b.detalle || ''; pagina.value = b.pagina || ''; boton.textContent = 'Guardar cambios'; cancelar.hidden = false; scrollTo({ top: 0, behavior: 'smooth' }); } }, 'Editar'),
        h('button', { class: 'boton chico peligro', onclick: async () => { if (!confirm('¿Borrar "' + b.titulo + '"?')) return; const r = await api('bitacora_borrar', {}, { id: b.id }); pintarLista(r.bitacora); } }, 'Borrar')))));
  }
  pintarLista(bitacora);
};

/* ---------- Ajustes */
PANTALLAS.ajustes = async p => {
  const ini = await api('inicio');
  E.aj = ini.ajustes;
  const a = E.aj;
  p.innerHTML = '';
  const estado = (con, sinc, err) => h('p', { class: 'aviso ' + (err ? 'error' : con ? '' : 'amarillo') }, con ? (err ? 'Conectado, pero la última vez falló: ' + err : 'Conectado. Última actualización: ' + (sinc ? fechaHora(sinc) : 'todavía no')) : 'Sin conectar.');
  const guardarAj = async datos => { try { await api('ajustes', {}, datos); aviso('Guardado. Ahora traigo los datos…'); const r = await api('sincronizar', {}, {}); r.mensajes.forEach(m => aviso(m)); mostrar(); } catch (e) { aviso(e.message, 'error'); } };

  const gscSitio = h('input', { value: a.gsc_sitio, style: 'width:260px' });
  const gscJson = h('textarea', { placeholder: a.gsc_conectado ? 'Ya hay una llave guardada (' + a.gsc_correo + '). Pegá otra solo si querés cambiarla.' : 'Pegá acá el contenido del archivo .json de la llave de Google' });
  const gscArchivo = h('input', { type: 'file', accept: '.json,application/json', onchange: async () => { gscJson.value = await gscArchivo.files[0].text(); } });
  p.append(tarjeta('Google Search Console', 'Trae clics, apariciones (impresiones) y posición de Google, también por página. Los pasos para sacar la llave están en Ayuda.',
    estado(a.gsc_conectado, a.sinc_gsc, a.error_gsc),
    a.gsc_correo ? h('p', {}, 'Correo de la llave: ', h('b', {}, a.gsc_correo), ' (tiene que estar agregado como usuario en Search Console).') : '',
    h('div', { class: 'grilla', style: 'grid-template-columns:1fr;gap:10px' },
      h('label', {}, 'Propiedad de Search Console (ej: sc-domain:' + (window.DOMINIO || 'tusitio.com') + ')', gscSitio),
      h('label', {}, 'Archivo de la llave (.json)', gscArchivo), gscJson,
      h('div', { style: 'display:flex;gap:10px' }, h('button', { class: 'boton', onclick: () => guardarAj({ gsc_sitio: gscSitio.value, ...(gscJson.value.trim() ? { gsc_json: gscJson.value } : {}) }) }, 'Guardar y traer datos'),
        a.gsc_conectado ? h('button', { class: 'boton peligro', onclick: () => confirm('¿Desconectar Search Console? Los datos ya traídos quedan.') && guardarAj({ gsc_json: '' }) }, 'Desconectar') : ''))));

  const bingSitio = h('input', { value: a.bing_sitio, style: 'width:260px' });
  const bingClave = h('input', { type: 'password', placeholder: a.bing_conectado ? '•••••• (ya guardada)' : 'Clave de API de Bing', style: 'width:320px' });
  p.append(tarjeta('Bing Webmaster Tools', 'Trae clics, apariciones y posición en Bing (que también alimenta a Copilot y a ChatGPT).',
    estado(a.bing_conectado, a.sinc_bing, a.error_bing),
    h('div', { style: 'display:flex;gap:12px;flex-wrap:wrap;align-items:end' }, h('label', {}, 'Sitio en Bing', bingSitio), h('label', {}, 'Clave de API', bingClave),
      h('button', { class: 'boton', onclick: () => guardarAj({ bing_sitio: bingSitio.value, ...(bingClave.value.trim() ? { bing_clave: bingClave.value } : {}) }) }, 'Guardar y traer datos'),
      a.bing_conectado ? h('button', { class: 'boton peligro', onclick: () => confirm('¿Desconectar Bing?') && guardarAj({ bing_clave: '' }) }, 'Desconectar') : '')));

  p.append(tarjeta('Actualizar ahora', 'El panel se actualiza solo cada 6 horas cuando lo abrís. Con este botón lo hacés en el momento y también comprueba los robots nuevos.',
    h('button', { class: 'boton', onclick: async ev => { ev.target.disabled = true; ev.target.textContent = 'Actualizando…'; try { const r = await api('sincronizar', {}, {}); (r.mensajes.length ? r.mensajes : ['Todo al día.']).forEach(m => aviso(m)); } catch (e) { aviso(e.message, 'error'); } ev.target.disabled = false; ev.target.textContent = 'Actualizar ahora'; } }, 'Actualizar ahora')));

  // Importar CSV
  const fuente = h('select', {}, [['google', 'Google Search Console (pestaña "Fechas")'], ['bing', 'Bing Webmaster (rendimiento)'], ['bing_ia', 'Bing: rendimiento en IA / Copilot (citas)'], ['ga4', 'Google Analytics'], ['otra', 'Otra (le pongo nombre)']].map(([v, t]) => h('option', { value: v }, t)));
  const otra = h('input', { placeholder: 'Nombre corto, ej: chatgpt_menciones', hidden: true });
  fuente.addEventListener('change', () => { otra.hidden = fuente.value !== 'otra'; });
  const archivo = h('input', { type: 'file', accept: '.csv,text/csv,.txt' });
  p.append(tarjeta('Importar datos desde un archivo (CSV)', 'Sirve para datos que no se pueden traer solos, como el informe de IA de Bing, o para cargar historia vieja. El archivo necesita una columna "Fecha" (o "Date") y columnas con números (Clics, Impresiones, Posición, Citas…). Si ya había datos de ese día, se reemplazan.',
    h('div', { style: 'display:flex;gap:12px;flex-wrap:wrap;align-items:end' }, h('label', {}, 'De dónde son', fuente), otra, h('label', {}, 'Archivo', archivo),
      h('button', { class: 'boton', onclick: async () => {
        if (!archivo.files[0]) return aviso('Elegí un archivo.', 'error');
        try { const r = await api('importar', {}, { fuente: fuente.value === 'otra' ? otra.value : fuente.value, texto: await archivo.files[0].text() }); aviso(`Listo: ${r.dias} días importados (${r.metricas.join(', ')}).`); mostrar(); } catch (e) { aviso(e.message, 'error'); }
      } }, 'Importar')),
    ini.fuentes.length ? h('table', { style: 'margin-top:12px' }, h('thead', {}, h('tr', {}, ['Datos guardados', 'Días', 'Desde', 'Hasta', ''].map(t => h('th', {}, t)))),
      h('tbody', {}, ini.fuentes.map(f => h('tr', {}, h('td', {}, f.fuente), h('td', {}, f.dias), h('td', {}, fechaLarga(f.desde)), h('td', {}, fechaLarga(f.hasta)),
        h('td', {}, h('button', { class: 'boton chico peligro', onclick: async () => { if (!confirm('¿Borrar todos los datos de ' + f.fuente + '?')) return; await api('borrar_importado', {}, { fuente: f.fuente }); mostrar(); } }, 'Borrar')))))) : ''));


  const yo = h('input', { type: 'checkbox', checked: localStorage.getItem('hb_yo') === '1', onchange: () => {
    if (yo.checked) { localStorage.setItem('hb_yo', '1'); localStorage.removeItem('hb_yo_no'); aviso('Listo: tus visitas desde este navegador no se cuentan.'); }
    else { localStorage.removeItem('hb_yo'); localStorage.setItem('hb_yo_no', '1'); aviso('Listo: tus visitas desde este navegador ahora sí se cuentan.'); }
  } });
  p.append(tarjeta('Tus propias visitas', 'Para que tus entradas al sitio no inflen las estadísticas, este navegador queda marcado como tuyo cuando entrás al panel. Hacelo en cada compu y celular que uses (entrá al panel una vez desde cada uno).',
    h('label', { class: 'check' }, yo, 'No contar mis visitas desde este navegador')));

  const meses = h('select', {}, [6, 12, 24, 36].map(m => h('option', { value: m, selected: m === 24 }, m + ' meses')));
  p.append(tarjeta('Limpiar registros viejos', `Hay ${nf.format(ini.total_visitas)} pedidos guardados${ini.primera_visita ? ' desde el ' + fechaHora(ini.primera_visita) : ''}. Si algún día ocupa mucho, podés borrar los más viejos.`,
    h('div', { style: 'display:flex;gap:12px;align-items:end' }, h('label', {}, 'Borrar los de más de', meses), h('button', { class: 'boton peligro', onclick: async () => { if (!confirm('¿Borrar los pedidos de más de ' + meses.value + ' meses? No se puede deshacer.')) return; const r = await api('borrar_viejos', {}, { meses: +meses.value }); aviso(`Se borraron ${nf.format(r.borrados)} pedidos.`); } }, 'Borrar'))));
};

/* ---------- Ayuda */
PANTALLAS.ayuda = async p => {
  p.innerHTML = '';
  const fam = E.op.familias;
  p.append(h('div', { class: 'ayuda' },
    tarjeta('Cómo funciona', null,
      h('p', {}, 'Cada vez que un robot (Google, Bing, ChatGPT, Claude, Perplexity…) pide una página del sitio, el sitio la entrega como siempre y además la anota acá: quién fue, cuándo, qué página, cómo respondió el sitio y cuánto tardó. También se anotan las personas que llegan a la web desde una IA (ChatGPT, Perplexity, Copilot, Gemini, Claude) o desde un buscador.'),
      h('p', {}, 'Para saber si un robot es real, el panel hace lo que recomiendan las propias empresas: con Google, Bing y Apple pregunta a quién pertenece la dirección (IP) desde donde vino; con OpenAI, Anthropic y Perplexity la compara con la lista oficial de direcciones que publican. Si no coincide, es un "falso": alguien que se hace pasar por ese robot.'),
      h('ul', {}, Object.entries(fam).map(([k, v]) => h('li', {}, h('b', {}, v), ': ', {
        buscador: 'arma el índice de un buscador. Si no viene, no aparecés en ese buscador.',
        ia_aprende: 'lee el sitio para entrenar a la IA. Hace que la IA "conozca" al sitio a futuro.',
        ia_busqueda: 'arma el buscador propio de la IA (por ejemplo, la búsqueda de ChatGPT). Si no viene, la IA no te puede citar.',
        ia_usuario: 'entra en el momento porque alguien le preguntó algo a la IA y ella fue a leer tu página para responder. Es la señal más directa de que te están por recomendar.',
        seo: 'herramientas como Ahrefs o Semrush que analizan sitios.', otro: 'cualquier otro programa automático.',
        ia: 'una persona que hizo clic en un enlace a tu sitio dentro de una respuesta de IA.', busq: 'una persona que llegó desde los resultados de un buscador.',
      }[k] || '')))),
    tarjeta('Qué muestra cada pantalla', null, h('ul', {},
      h('li', {}, h('b', {}, 'Resumen: '), 'los números principales del período elegido comparados con el período anterior.'),
      h('li', {}, h('b', {}, 'Comparar: '), 'tildás cualquier métrica (robots, Google, Bing, IA) y las ves juntas. "Cada métrica con su escala" hace que cada línea ocupe todo el alto, así se ven los cambios chicos aunque una tenga números mucho más grandes. Arrastrá sobre el gráfico para hacer zoom en unas fechas. La posición en Google va "dada vuelta": más arriba es mejor.'),
      h('li', {}, h('b', {}, 'Visitas: '), 'las personas que entran al sitio: de dónde vienen, qué páginas ven, por dónde navegan y si te contactan.'),
      h('li', {}, h('b', {}, 'Página por página: '), 'todo lo de una sola página, día por día: qué robots la piden y de dónde llegan, cuántas personas la ven, sus clics y posición en Google y Bing, y el antes y después de cada cambio que anotes para esa página. Tocá 📄 al lado de cualquier página para abrirla acá.'),
      h('li', {}, h('b', {}, 'Registro: '), 'cada pedido, uno por uno. Se puede bajar a Excel.'),
      h('li', {}, h('b', {}, 'Línea de tiempo: '), 'cuándo viene cada robot, a qué hora y qué páginas mira.'),
      h('li', {}, h('b', {}, 'Recorrido: '), 'por dónde entra, qué camino sigue, cuántas páginas ve, cuánto se queda, dónde se corta y qué páginas nunca ve.'),
      h('li', {}, h('b', {}, 'Bitácora: '), 'anotás los cambios que hacés. Aparecen como banderitas en los gráficos y podés ver el antes y después de cada uno.'))),
    tarjeta('Conectar Google Search Console (una sola vez)', 'Google pide una "llave" para dejar que el panel lea tus datos. Son unos 10 minutos:', h('ol', {},
      h('li', {}, 'Entrá a ', h('a', { href: 'https://console.cloud.google.com/', target: '_blank', rel: 'noopener' }, 'console.cloud.google.com'), ' con tu cuenta de Google y creá un proyecto (por ejemplo "Panel robots").'),
      h('li', {}, 'En el buscador de arriba escribí "Google Search Console API" y tocá ', h('b', {}, 'Habilitar'), '.'),
      h('li', {}, 'Andá a "IAM y administración" → "Cuentas de servicio" → ', h('b', {}, 'Crear cuenta de servicio'), '. Poné un nombre (ej: panel-robots) y terminá sin darle permisos.'),
      h('li', {}, 'Entrá a esa cuenta → pestaña "Claves" → "Agregar clave" → "Crear clave nueva" → ', h('b', {}, 'JSON'), '. Se baja un archivo .json.'),
      h('li', {}, 'Copiá el correo de la cuenta de servicio (termina en ', h('code', {}, '.iam.gserviceaccount.com'), ').'),
      h('li', {}, 'En ', h('a', { href: 'https://search.google.com/search-console', target: '_blank', rel: 'noopener' }, 'Search Console'), ' → tu sitio → Configuración → Usuarios y permisos → ', h('b', {}, 'Agregar usuario'), ': pegá ese correo con permiso "Restringido".'),
      h('li', {}, 'En la pestaña ', h('a', { href: '#ajustes' }, 'Ajustes'), ' de este panel subí el archivo .json y tocá "Guardar y traer datos". Trae hasta 16 meses para atrás.'))),
    tarjeta('Conectar Bing Webmaster Tools', null, h('ol', {},
      h('li', {}, 'Entrá a ', h('a', { href: 'https://www.bing.com/webmasters', target: '_blank', rel: 'noopener' }, 'Bing Webmaster Tools'), ' con la cuenta donde está tu sitio.'),
      h('li', {}, 'Arriba a la derecha: ícono de engranaje (Configuración) → ', h('b', {}, 'Acceso a la API'), ' → "Clave de API" → Generar.'),
      h('li', {}, 'Copiá la clave y pegala en ', h('a', { href: '#ajustes' }, 'Ajustes'), '.'),
      h('li', {}, 'El informe "Rendimiento de IA" de Bing (citas en Copilot) todavía no se puede traer solo: bajalo en CSV desde Bing y subilo en Ajustes → Importar, eligiendo "Bing: rendimiento en IA".'))),
    tarjeta('Importar desde Search Console a mano (sin llave)', null, h('ol', {},
      h('li', {}, 'En Search Console → Rendimiento → elegí las fechas → ', h('b', {}, 'Exportar'), ' → "Descargar CSV". Se baja un .zip.'),
      h('li', {}, 'Abrí el .zip y usá el archivo ', h('b', {}, 'Fechas.csv'), ' (o "Dates.csv").'),
      h('li', {}, 'En Ajustes → Importar, elegí "Google Search Console" y subilo.'))),
  ));
};

/* ------------------------------------------------------------ arranque */
(async () => {
  try {
    const ini = await api('inicio');
    E.op = ini.opciones; E.aj = ini.ajustes; E.total = ini.total_visitas; window.CSRF = ini.csrf;
    (ini.mensajes || []).filter(m => /falt|error|no |dice/i.test(m)).forEach(m => aviso(m, 'amarillo'));
  } catch (e) { $('#pantalla').innerHTML = ''; $('#pantalla').append(h('p', { class: 'aviso error' }, e.message)); return; }
  mostrar();
})();
})();
