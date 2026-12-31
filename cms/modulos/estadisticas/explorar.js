/* Explorador de Estadísticas: tarjetas, gráficos, "Ver por" con columnas a elección (y calculadas), y eventos/conversiones.
   Los números llegan crudos por grupo (explorar.php); acá se sacan promedios y porcentajes, así una columna calculada
   vale igual en la tabla, en las tarjetas y en el gráfico. Las fórmulas son una lista de piezas: nunca se ejecuta código. */
(function () {
  'use strict';
  var raiz = document.getElementById('st-exp'), dat = document.getElementById('st-exp-datos');
  if (!raiz || !dat) return;
  var C = JSON.parse(dat.textContent), EN = C.en, LOC = EN ? 'en-US' : 'es-AR';
  var t = function (es, en) { return EN ? en : es; };

  /* ── armar HTML sin mezclar texto con código ── */
  function el(tag, at) {
    var svg = /^(svg|g|path|line|rect|circle|text)$/.test(tag);
    var n = svg ? document.createElementNS('http://www.w3.org/2000/svg', tag) : document.createElement(tag);
    for (var k in at || {}) {
      var v = at[k];
      if (v === false || v == null) continue;
      if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), v);
      else if (k === 'checked' || k === 'value' || k === 'disabled' || k === 'selected') n[k] = v;
      else n.setAttribute(k, v);
    }
    for (var i = 2; i < arguments.length; i++) [].concat(arguments[i]).forEach(function (h) { if (h != null && h !== false) n.append(h); });
    return n;
  }
  function boton(txt, fn, clase, at) { return el('button', Object.assign({ type: 'button', class: clase || 'ex-btn', onclick: fn }, at || {}), txt); }

  /* ── datos que se pueden mostrar ── (f: n número, p porcentaje, t tiempo, m plata, d decimal; suma: se puede apilar o repartir) */
  var gV = t('Usuarios y sesiones', 'Users and sessions'), gC = t('Conversiones', 'Conversions'), gE = t('Eventos', 'Events'), gS = t('Ventas', 'Sales'), gK = t('Calculadas por vos', 'Calculated by you');
  var div = function (a, b) { return b ? a / b : null; };
  var DATOS = {
    visitas: { n: t('Sesiones', 'Sessions'), g: gV, f: 'n', suma: 1, c: function (r) { return r.v; } },
    personas: { n: t('Usuarios', 'Users'), g: gV, f: 'n', c: function (r) { return r.per; } },
    nuevas: { n: t('Sesiones de usuarios nuevos', 'Sessions from new users'), g: gV, f: 'n', suma: 1, c: function (r) { return r.nue; } },
    pnuevas: { n: t('% usuarios nuevos', '% new users'), g: gV, f: 'p', c: function (r) { return div(r.nue, r.v); } },
    paginas: { n: t('Vistas', 'Views'), g: gV, f: 'n', suma: 1, c: function (r) { return r.pag; } },
    ppv: { n: t('Vistas por sesión', 'Views / session'), g: gV, f: 'd', c: function (r) { return div(r.pag, r.v); } },
    tiempo: { n: t('Tiempo promedio', 'Avg. time'), g: gV, f: 't', c: function (r) { return div(r.seg, r.v); } },
    rebote: { n: t('Rebote', 'Bounce rate'), g: gV, f: 'p', menos: 1, ayuda: t('Vieron una sola página y se fueron en menos de 10 segundos', 'Left after 1 page in under 10 seconds'), c: function (r) { return div(r.reb, r.v); } },
    celular: { n: t('% desde el celular', '% on mobile'), g: gV, f: 'p', c: function (r) { return div(r.cel, r.v); } },
    nuevos: { n: t('Usuarios nuevos', 'New users'), g: gV, f: 'n', c: function (r) { return r.nu; } },
    volvieron: { n: t('Usuarios que volvieron', 'Users who came back'), g: gV, f: 'n', ayuda: t('Entraron más de una vez en este período', 'Came more than once in this period'), c: function (r) { return r.vol; } },
    spu: { n: t('Sesiones por usuario', 'Sessions / user'), g: gV, f: 'd', c: function (r) { return div(r.v, r.per); } },
    vpu: { n: t('Vistas por usuario', 'Views / user'), g: gV, f: 'd', c: function (r) { return div(r.pag, r.per); } },
    tpu: { n: t('Tiempo por usuario', 'Time / user'), g: gV, f: 't', c: function (r) { return div(r.seg, r.per); } },
    pnada: { n: t('Usuarios que se fueron sin hacer nada', 'Users who left without doing anything'), g: gV, f: 'p', menos: 1, ayuda: t('Vieron una sola página y no tocaron nada', 'Saw one page and touched nothing'), c: function (r) { return div(r.nada, r.per); } },
    conversiones: { n: t('Conversiones', 'Conversions'), g: gC, f: 'n', suma: 1, ayuda: t('Cada conversión cuenta una vez por sesión', 'Each conversion counts once per session'), c: function (r) { return r.cn; } },
    convierten: { n: t('Sesiones que convierten', 'Sessions that convert'), g: gC, f: 'n', suma: 1, c: function (r) { return r.cv; } },
    pconv: { n: t('% que convierte', 'Conversion rate'), g: gC, f: 'p', ayuda: t('De cada 100 sesiones, cuántas hicieron al menos una conversión', 'Share of sessions with at least one conversion'), c: function (r) { return div(r.cv, r.v); } },
    uconv: { n: t('Usuarios que convierten', 'Users that convert'), g: gC, f: 'n', ayuda: t('Personas distintas que hicieron al menos una conversión', 'Different people with at least one conversion'), c: function (r) { return r.cu; } },
    puconv: { n: t('% de usuarios que convierte', '% of users that convert'), g: gC, f: 'p', c: function (r) { return div(r.cu, r.per); } },
    vxc: { n: t('Sesiones por conversión', 'Sessions per conversion'), g: gC, f: 'd', menos: 1, c: function (r) { return div(r.v, r.cn); } }
  };
  if (C.ventas) Object.assign(DATOS, {
    pagar: { n: t('Fueron a pagar', 'Went to pay'), g: gS, f: 'n', suma: 1, c: function (r) { return r.pagar; } },
    ventas: { n: t('Ventas', 'Sales'), g: gS, f: 'n', suma: 1, c: function (r) { return r.ven; } },
    ingresos: { n: t('Facturación', 'Revenue'), g: gS, f: 'm', suma: 1, c: function (r) { return r.ing; } },
    pventa: { n: t('% que compra', '% that buys'), g: gS, f: 'p', c: function (r) { return div(r.ven, r.v); } },
    ticket: { n: t('Venta promedio', 'Avg. sale'), g: gS, f: 'm', c: function (r) { return div(r.ing, r.ven); } }
  });
  var TIPOS = {
    whatsapp: t('Tocan WhatsApp', 'WhatsApp click'), instagram: t('Tocan Instagram', 'Instagram click'), phone: t('Tocan el teléfono', 'Phone call click'),
    email: t('Tocan el mail', 'Email click'), form: t('Envían un formulario', 'Form sent'), booking: t('Van a reservar o pagar', 'Went to book or pay'),
    calendar: t('Abren el calendario', 'Opened the calendar'), scroll: t('Leen casi toda la página', 'Read most of the page'), boton: t('Botón', 'Button'),
    link: t('Link', 'Link'), descarga: t('Descargan', 'Download'), video: t('Miran un video', 'Video'), busqueda: t('Buscan en el sitio', 'Site search'),
    outbound: t('Salen a otro sitio', 'Link to another site'), pv: t('Ven la página', 'Viewed the page'), accion: t('Acciones del sitio', 'Site actions')
  };
  var ACC = Array.isArray(C.acciones) ? {} : C.acciones || {}, COMO = { barrio: t('Lugar', 'Place'), tipo: t('Tipo', 'Type'), lugar: t('Dónde', 'Where') };
  function nombreAcc(h) { return ACC[h] || mayus(h.replace(/[_-]+/g, ' ')); }
  function nombreEv(k, h) { return k === 'accion' ? nombreAcc(h) : (TIPOS[k] || k) + (h ? ': ' + h : ''); }

  var DIMS = [
    [t('De dónde vienen', 'Where they come from'), { canal: t('Canal', 'Channel'), fm: t('Fuente / medio', 'Source / medium'), fuente: t('Fuente', 'Source'), medio: t('Medio', 'Medium'), campana: t('Campaña', 'Campaign'), anuncio: t('Anuncio', 'Ad'), palabra: t('Palabra buscada', 'Keyword'), refpag: t('Página que tenía el link', 'Page with the link') }],
    [t('Qué miran', 'What they see'), { entrada: t('Página de entrada', 'Landing page'), salida: t('Última página', 'Last page'), pagina: t('Página vista', 'Visited page') }],
    [t('Quiénes son', 'Who they are'), { nuevo: t('Nuevos o que vuelven', 'New or returning'), nses: t('Cuántas veces vinieron', 'Times they came'), pais: t('País', 'Country'), zona: t('Zona (aproximada)', 'Area (approx.)'), disp: t('Dispositivo', 'Device'), pant: t('Tamaño de pantalla', 'Screen size'), nav: t('Navegador', 'Browser'), so: t('Sistema', 'System'), idioma: t('Idioma', 'Language') }],
    [t('Cuándo', 'When'), { dsem: t('Día de la semana', 'Day of the week'), hora: t('Hora del día', 'Hour of the day') }]
  ];
  var NOMDIM = Object.assign.apply(null, [{}].concat(DIMS.map(function (d) { return d[1]; }), { v: t('Usuario', 'User') }));
  var CANAL = { Direct: 'Directo', 'Organic search': 'Buscadores', 'Paid search': 'Anuncios en buscadores', 'Organic social': 'Redes sociales', 'Paid social': 'Anuncios en redes', 'AI assistants': 'Asistentes de IA', Referral: 'Otros sitios', Email: 'Mail', Display: 'Banners', 'Other campaigns': 'Otras campañas' };
  var SUB = {
    Direct: t('Escribieron la dirección, favoritos o apps que no dicen de dónde vienen', 'Typed the address, bookmarks, or apps that hide where they come from'),
    'Organic search': t('Google, Bing y otros, sin contar anuncios', 'Google, Bing and others (not ads)'), 'Paid search': 'Google Ads, Bing Ads',
    'Organic social': t('Instagram, Facebook, TikTok… sin contar anuncios', 'Instagram, Facebook, TikTok... (not ads)'), 'Paid social': t('Anuncios de Meta o TikTok', 'Meta or TikTok ads'),
    'AI assistants': 'ChatGPT, Perplexity, Gemini, Copilot', Referral: t('Links en otros sitios', 'Links from other websites')
  };
  var SIN = { campana: t('Sin campaña', 'No campaign'), anuncio: t('Sin anuncio', 'No ad'), palabra: t('Sin palabra', 'No keyword'), refpag: t('Sin link de otro sitio', 'No link from another site') };
  var nomPais, nomIdioma;
  try { nomPais = new Intl.DisplayNames([LOC], { type: 'region' }); nomIdioma = new Intl.DisplayNames([LOC], { type: 'language' }); } catch (e) {}
  function mayus(s) { return s.charAt(0).toUpperCase() + s.slice(1); }
  var ZONA = { Buenos_Aires: 'Buenos Aires (CABA y prov.)', Cordoba: 'Córdoba, centro y norte', Tucuman: 'Tucumán', Rio_Gallegos: 'Santa Cruz', Ushuaia: 'Tierra del Fuego', Mexico_City: 'Ciudad de México', Panama: 'Panamá', Bogota: 'Bogotá' };
  var PANT = { 1: t('Celular chico (menos de 400 px)', 'Small phone (under 400 px)'), 2: t('Celular (400 a 767 px)', 'Phone (400 to 767 px)'), 3: t('Tablet o compu chica', 'Tablet or small computer'), 4: t('Compu (1200 a 1599 px)', 'Computer (1200 to 1599 px)'), 5: t('Compu grande (1600 px o más)', 'Large computer (1600 px or more)') };
  var VECES = { 1: t('Primera vez', 'First time'), 2: t('Segunda vez', 'Second time'), 3: t('3 a 5 veces', '3 to 5 times'), 6: t('6 veces o más', '6 times or more') };
  function nomVal(d, k) {
    if (k === null) return t('Ventas sin sesión encontrada', 'No session found');
    if (d === 'nses') return VECES[k] || t('Ya venían de antes (no se sabe cuántas)', 'Came before (unknown count)');
    if (k === '') return SIN[d] || t('No se sabe', 'Unknown');
    if (d === 'canal') return EN ? k : CANAL[k] || k;
    if (d === 'disp') return k === 'Mobile' ? t('Celular', 'Mobile') : k === 'Desktop' ? t('Compu', 'Desktop') : k;
    if (d === 'nuevo') return k === '1' ? t('Nuevos (primera vez)', 'New (first time)') : t('Vuelven', 'Returning');
    if (d === 'dsem') return mayus(new Date(Date.UTC(2024, 0, +k)).toLocaleDateString(LOC, { weekday: 'long', timeZone: 'UTC' }));
    if (d === 'pant') return PANT[k] || k;
    if (d === 'v') return t('Usuario ', 'User ') + k.slice(0, 5).toUpperCase();
    if (d === 'zona') { var z = k.split('/').pop(); return (!EN && ZONA[z]) || z.replace(/_/g, ' '); }
    if (d === 'hora') return ('0' + k).slice(-2) + ':00';
    if (d === 'nav' || d === 'so') return k === 'Other' ? t('Otro', 'Other') : k;
    if (d === 'fuente' || d === 'fm' || d === 'medio') return EN ? k : k.replace('(direct)', '(directo)').replace('(none)', '(ninguno)').replace('(not set)', '(sin dato)');
    try { if (d === 'pais') return nomPais.of(k) || k; if (d === 'idioma') return mayus(nomIdioma.of(k) || k); } catch (e) {}
    return k;
  }

  /* ── vista de cada persona ── */
  var FABRICA = {
    dim: 'canal', ses: 'todas', por: 'dia', tipo: 'linea', separar: false, comparar: true, orden: '', baja: true,
    metricas: ['personas'], calc: [], embudo: Array.isArray(C.embudo) ? C.embudo : [],
    tarjetas: ['personas', 'visitas', 'paginas', 'uconv', 'puconv', 'conversiones', 'tpu', 'pnada'].concat(C.ventas ? ['ventas', 'ingresos'] : []),
    cols: ['visitas', 'personas', 'ppv', 'tiempo', 'rebote', 'conversiones', 'pconv'].concat(C.ventas ? ['ventas', 'ingresos'] : [])
  };
  var S = Object.assign(JSON.parse(JSON.stringify(FABRICA)), C.vista || {});
  if (!NOMDIM[S.dim]) S.dim = 'canal';
  ['metricas', 'calc', 'tarjetas', 'cols', 'embudo'].forEach(function (k) { if (!Array.isArray(S[k])) S[k] = FABRICA[k].slice(); });
  var F = Array.isArray(C.f) ? {} : C.f, D = null, abiertas = false, evFiltro = '', evTexto = '', evOrden = 0, evBaja = true, filaTexto = '', evTodos = false, evAbierto = '', armando = false, error = '';

  var espera;
  function guardar() {
    clearTimeout(espera);
    espera = setTimeout(function () { mandar({ vista: S }).catch(function () {}); }, 700);
  }
  function mandar(x) {
    return fetch('panel.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': C.csrf }, body: JSON.stringify(x), keepalive: true })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.error || t('No se pudo guardar.', 'Could not save.')); return j; }); });
  }

  /* un dato por su id: fijo, "ev:<evento>" o "calc:<n>" */
  function dato(id) {
    if (DATOS[id]) return DATOS[id];
    if (id.slice(0, 3) === 'ev:') {
      var e = id.slice(3), i = e.indexOf('|');
      var vivo = D && D.eventos.find(function (x) { return x.id === e; });
      return { n: nombreEv(e.slice(0, i), vivo ? vivo.h : e.slice(i + 1)), g: gE, f: 'n', suma: 1, ayuda: t('Sesiones en las que pasó', 'Sessions where it happened'), c: function (r) { return r.ev[e] != null ? r.ev[e] : r === D.total && vivo ? vivo.s : 0; } };
    }
    var k = S.calc.find(function (x) { return x.id === id; });
    return k ? { n: k.n, g: gK, f: k.f, calc: 1, ayuda: textoFormula(k.p), c: function (r) { return formula(k.p, r); } } : null;
  }

  /* ── fórmulas: piezas { m: dato } | { x: número } | { o: '+ - * / ( )' } ── */
  function formula(p, r) {
    var i = 0, prof = 0;
    function nivel1() { var a = nivel2(); while (p[i] && (p[i].o === '+' || p[i].o === '-')) { var o = p[i++].o, b = nivel2(); a = o === '+' ? a + b : a - b; } return a; }
    function nivel2() { var a = pieza(); while (p[i] && (p[i].o === '*' || p[i].o === '/')) { var o = p[i++].o, b = pieza(); if (o === '/' && !b) throw 0; a = o === '*' ? a * b : a / b; } return a; }
    function pieza() {
      var x = p[i++]; if (!x || ++prof > 200) throw 1;
      if (x.x != null) return +x.x;
      if (x.o === '(') { var v = nivel1(); if (!p[i] || p[i++].o !== ')') throw 1; return v; }
      if (x.m && x.m.slice(0, 5) !== 'calc:') { var d = dato(x.m), n = d ? d.c(r) : 0; return n == null ? 0 : n; }
      throw 1;
    }
    try { var v = nivel1(); return i < p.length || !isFinite(v) ? null : v; } catch (e) { return null; }
  }
  function formulaBien(p) {   /* con todos los datos en 1 no hay divisiones por cero de los datos: solo queda ver si está bien escrita */
    var uno = { cu: 1, vol: 1, nada: 1, nu: 1, v: 1, per: 1, nue: 1, pag: 1, seg: 1, reb: 1, cel: 1, cv: 1, cn: 1, ven: 1, ing: 1, pagar: 1, ev: new Proxy({}, { get: function () { return 1; } }) };
    return p.length > 0 && (formula(p, uno) !== null || formula(p.map(function (x) { return x.m ? { x: Math.random() + 1 } : x; }), uno) !== null);
  }
  var OPS = { '*': '×', '/': '÷', '-': '−' };
  function textoFormula(p) { return p.map(function (x) { return x.o ? OPS[x.o] || x.o : x.x != null ? String(x.x) : (dato(x.m) || { n: '?' }).n; }).join(' '); }

  /* ── números ── */
  function fmt(v, f) {
    if (v == null) return '–';
    if (f === 'p') return (v * 100).toLocaleString(LOC, { maximumFractionDigits: Math.abs(v) < 0.1 ? 2 : 1 }) + '%';
    if (f === 't') { v = Math.round(v); return v < 60 ? v + ' s' : Math.floor(v / 60) + ' min' + (v % 60 ? ' ' + (v % 60) + ' s' : ''); }
    if (f === 'm') return '$' + v.toLocaleString(LOC, { maximumFractionDigits: v % 1 ? 2 : 0 });
    return v.toLocaleString(LOC, { maximumFractionDigits: f === 'n' && v % 1 === 0 ? 0 : 2 });
  }
  function dif(a, b, d) {
    if (!S.comparar || a == null || !b) return null;
    var p = Math.round((a - b) * 100 / Math.abs(b));
    if (!p) return el('span', { class: 'ex-dif' }, '=');
    return el('span', { class: 'ex-dif ' + ((p > 0) !== !!d.menos ? 'bien' : 'mal') }, (p > 0 ? '▲ ' : '▼ ') + Math.abs(p) + '%');
  }
  function fecha(d, o) { return new Date(d + 'T12:00:00Z').toLocaleDateString(LOC, Object.assign({ timeZone: 'UTC' }, o)); }
  function nomPunto(p, largo) {
    if (D.agrupar === 'hora') return p.k + ':00';
    if (D.agrupar === 'mes') return mayus(fecha(p.d, largo ? { month: 'long', year: 'numeric' } : { month: 'short' }));
    if (D.agrupar === 'semana') return largo ? t('Semana del ', 'Week of ') + fecha(p.d, { day: 'numeric', month: 'short' }) : fecha(p.d, { day: 'numeric', month: 'short' });
    return fecha(p.d, largo ? { weekday: 'short', day: 'numeric', month: 'short' } : { day: 'numeric', month: 'short' });
  }

  /* ── pedir ── */
  function consulta() {
    var q = new URLSearchParams();
    for (var k in C.q) q.set(k, C.q[k]);
    for (var d in F) F[d].forEach(function (v) { q.append('f[' + d + '][]', v); });
    return q;
  }
  var turno = 0;
  function pedir() {
    var q = consulta(), n = ++turno;
    q.set('json', 1); q.set('dim', S.dim); q.set('ses', S.ses); q.set('por', S.por);
    if (S.separar && (S.tipo === 'linea' || S.tipo === 'barras')) q.set('separar', 1);
    var ev = {};
    S.cols.concat(S.tarjetas, S.metricas).forEach(function (id) {
      if (id.slice(0, 3) === 'ev:') ev[id.slice(3)] = 1;
      var k = S.calc.find(function (x) { return x.id === id; });
      if (k) k.p.forEach(function (x) { if (x.m && x.m.slice(0, 3) === 'ev:') ev[x.m.slice(3)] = 1; });
    });
    Object.keys(ev).forEach(function (e) { q.append('ev[]', e); });
    S.embudo.forEach(function (e) { q.append('emb[]', e); });
    raiz.classList.add('cargando');
    return fetch('panel.php?' + q, { headers: { Accept: 'application/json' } }).then(function (r) { if (!r.ok) throw 0; return r.json(); })
      .then(function (j) { if (n === turno) { D = j; error = ''; } })
      .catch(function () { if (n === turno) error = t('No se pudieron traer los números. Recargá la página.', 'Could not load the numbers. Reload the page.'); })
      .then(function () { if (n === turno) { raiz.classList.remove('cargando'); pintar(); } });
  }
  /* lo de abajo (páginas, recorridos, visita por visita) y las fechas de arriba acompañan a los filtros */
  function resto() {
    var u = 'panel.php?' + consulta();
    history.replaceState(null, '', u);
    fetch(u).then(function (r) { return r.ok ? r.text() : Promise.reject(); }).then(function (h) {
      var doc = new DOMParser().parseFromString(h, 'text/html');
      ['#st-resto', '.st-bar-top'].forEach(function (s) { var a = document.querySelector(s), b = doc.querySelector(s); if (a && b) a.replaceWith(b); });
    }).catch(function () {});
  }
  /* ── solapas y botones de lo que arma el servidor ── */
  var marco = document.querySelector('.st-wrap');
  function aSolapa(x) {
    C.q.tab = x; marco.setAttribute('data-tab', x);
    [].forEach.call(document.querySelectorAll('.st-tabs a'), function (a) { if (a.getAttribute('data-tab') === x) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
    history.replaceState(null, '', 'panel.php?' + consulta());
    pintar();
  }
  marco.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey || a.target === '_blank') return;
    if (a.hasAttribute('data-tab')) { e.preventDefault(); aSolapa(a.getAttribute('data-tab')); return; }
    if (a.hasAttribute('data-pon')) { e.preventDefault(); var p = a.getAttribute('data-pon').split('='); C.q[p[0]] = p[1]; if (p[2]) aSolapa(p[2]); resto(); return; }
    if (a.matches('.st-f, .st-r')) { var u = new URL(a.href); if (!a.hasAttribute('data-fija')) u.searchParams.set('tab', C.q.tab); a.href = u; }
  });
  marco.addEventListener('change', function (e) { if (e.target.matches('[data-pon]')) { C.q[e.target.getAttribute('data-pon')] = e.target.value; resto(); } });
  marco.addEventListener('submit', function (e) { var i = e.target.querySelector('[name=tab]'); if (i) i.value = C.q.tab; });

  function filtrar(d, vals) { if (vals.length) F[d] = vals; else delete F[d]; pedir(); resto(); }
  function cambiar(x, pide) { Object.assign(S, x); guardar(); if (pide) pedir(); else pintar(); }

  /* ── pintar ── */
  function selector(op, val, fn, etiqueta) {
    return el('select', { class: 'ex-sel', 'aria-label': etiqueta, onchange: function () { fn(this.value); } }, op.map(function (o) {
      return o[1] instanceof Array ? el('optgroup', { label: o[0] }, o[1].map(function (x) { return el('option', { value: x[0], selected: x[0] === val }, x[1]); })) : el('option', { value: o[0], selected: o[0] === val }, o[1]);
    }));
  }
  function segmento(op, val, fn, etiqueta) {
    return el('div', { class: 'ex-seg', role: 'group', 'aria-label': etiqueta }, op.map(function (o) { return boton(o[1], function () { fn(o[0]); }, '', { 'aria-pressed': String(o[0] === val) }); }));
  }
  function porDim() { return selector(DIMS.map(function (g) { return [g[0], Object.keys(g[1]).map(function (k) { return [k, g[1][k]]; })]; }), S.dim, function (v) { filaTexto = ''; colores = {}; abiertas = false; cambiar({ dim: v, orden: '' }, true); }, t('Ver por', 'View by')); }

  function pintar() {
    var foco = document.activeElement && raiz.contains(document.activeElement) ? document.activeElement.getAttribute('data-f') : null;
    var pos = foco && document.activeElement.selectionStart;
    raiz.textContent = '';
    if (error) raiz.append(el('div', { class: 'ex-error', role: 'alert' }, error));
    if (!D) { if (!error) raiz.append(el('p', { class: 'ex-vacio' }, t('Calculando…', 'Loading…'))); return; }
    var caja = el('div', { class: 'ex-datos' }, filtros(), en('resumen', [tarjetas(), grafico(), embudo(), tabla()]), en('acciones', [S.embudo.length ? null : embudo(), eventos()]));
    raiz.append(caja);
    [].forEach.call(caja.querySelectorAll('[data-g]'), function (n) { if (n.clientWidth) n.dibujar(n.clientWidth); });
    if (foco) { var n = raiz.querySelector('[data-f="' + foco + '"]'); if (n) { n.focus({ preventScroll: true }); if (pos != null && n.setSelectionRange) n.setSelectionRange(pos, pos); } }
  }

  function en(solapa, nodos) { return el('div', { 'data-t': solapa }, nodos); }

  function filtros() {
    var ks = Object.keys(F);
    if (!ks.length) return null;
    return el('div', { class: 'ex-filtros' }, el('strong', {}, t('Mostrando solo las sesiones con:', 'Showing only sessions with:')),
      ks.map(function (d) { return F[d].map(function (v) { return boton(NOMDIM[d] + ': ' + nomVal(d, v) + '  ×', function () { filtrar(d, F[d].filter(function (x) { return x !== v; })); }, 'ex-chip', { title: t('Sacar este filtro', 'Remove this filter') }); }); }).flat(),
      boton(t('Sacar todos', 'Remove all'), function () { F = {}; pedir(); resto(); }, 'ex-link'));
  }

  function tarjetas() {
    var f = document.createDocumentFragment();
    f.append(el('div', { class: 'ex-kpis' }, S.tarjetas.map(function (id) {
      var d = dato(id), a = d.c(D.total), on = S.metricas.indexOf(id) >= 0;
      return boton([el('i', { 'aria-hidden': 'true' }), el('span', {}, d.n), el('b', {}, fmt(a, d.f)), dif(a, d.c(D.totalAnt), d)], function () {
        var m = on ? S.metricas.filter(function (x) { return x !== id; }) : S.metricas.concat(id);
        cambiar({ metricas: m.length ? m.slice(-4) : ['visitas'] });
      }, 'ex-kpi', { 'aria-pressed': String(on), title: d.ayuda || '', 'data-f': 'k' + id });
    })));
    f.append(el('div', { class: 'ex-nota' }, el('span', {}, t('Tildá hasta 4 tarjetas para verlas en el gráfico.', 'Tick up to 4 cards to see them in the chart.') + (S.comparar ? t(' Las flechas comparan con el período anterior (', ' Arrows compare with the previous period (') + fecha(D.antDesde, { day: 'numeric', month: 'short' }) + (D.antDesde !== D.antHasta ? ' – ' + fecha(D.antHasta, { day: 'numeric', month: 'short' }) : '') + ').' : '')),
      boton(t('Elegir tarjetas', 'Choose cards'), function () { elegir('tarjetas'); }, 'ex-link')));
    return f;
  }

  /* ── gráfico ── */
  var PALETA = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17'], colores = {};
  /* cada valor conserva su color aunque cambien los filtros */
  function color(k, juntos) {
    var ocup = juntos.map(function (x) { return colores[x]; });
    if (!colores[k]) colores[k] = PALETA.find(function (c) { return ocup.indexOf(c) < 0; }) || PALETA[0];
    return colores[k];
  }
  function grafico() {
    var tiempo = S.tipo === 'linea' || S.tipo === 'barras';
    var s = el('section', { class: 'st-card' }, el('div', { class: 'ex-barra' },
      segmento([['linea', t('Línea', 'Line')], ['barras', t('Barras', 'Bars')], ['torta', t('Torta', 'Pie')], ['puestos', t('Ranking', 'Ranking')]], S.tipo, function (v) { cambiar({ tipo: v }, S.separar); }, t('Tipo de gráfico', 'Chart type')),
      tiempo && D.agrupar !== 'hora' ? segmento([['dia', t('Día', 'Day')], ['semana', t('Semana', 'Week')], ['mes', t('Mes', 'Month')]], S.por, function (v) { cambiar({ por: v }, true); }, t('Agrupar por', 'Group by')) : null,
      tiempo ? el('label', {}, el('input', { type: 'checkbox', checked: S.separar, onchange: function () { cambiar({ separar: this.checked }, true); } }), t('Separar por', 'Split by')) : el('label', {}, t('Por', 'By')), porDim(),
      el('label', {}, el('input', { type: 'checkbox', checked: S.comparar, onchange: function () { cambiar({ comparar: this.checked }); } }), t('Comparar con el período anterior', 'Compare with the previous period'))));
    S.metricas.forEach(function (id) {
      var d = dato(id), g = el('div', { class: 'ex-graf' }, el('h3', {}, d.n, el('small', {}, tiempo ? { hora: t('por hora', 'by hour'), dia: t('por día', 'by day'), semana: t('por semana', 'by week'), mes: t('por mes', 'by month') }[D.agrupar] : t('por ', 'by ') + NOMDIM[S.dim].toLowerCase())));
      if (!D.total.v && !D.total.ven) g.append(el('p', { class: 'ex-vacio' }, t('Todavía no hay sesiones en este período.', 'No sessions in this period yet.')));
      else if (S.tipo === 'torta') torta(g, d);
      else if (S.tipo === 'puestos') puestos(g, d);
      else enTiempo(g, d);
      s.append(g);
    });
    return s;
  }

  function topes(max) {   /* escala redonda: 0, y hasta 4 pasos */
    if (!(max > 0)) return [0, 1];
    var b = Math.pow(10, Math.floor(Math.log10(max / 4))), paso = [1, 2, 2.5, 5, 10].map(function (x) { return x * b; }).find(function (x) { return x * 4 >= max; });
    var o = []; for (var i = 0; i * paso < max + paso * 0.999; i++) o.push(i * paso);
    return o;
  }
  function enTiempo(g, d) {
    var part = S.separar && D.partes.length, claves = D.partes.map(function (p) { return p.k; });
    var ser = part ? D.partes.map(function (p) { return { n: p.k === null ? t('Otros', 'Other') : nomVal(D.dim, p.k), c: p.k === null ? '#9aa8b2' : color(p.k, claves), v: p.s.map(d.c) }; }) : [{ n: d.n, c: PALETA[0], v: D.serie.map(d.c) }];
    var ant = !part && S.comparar ? D.serieAnt.slice(0, D.puntos.length).map(d.c) : null;
    if (S.separar && !part) g.append(el('p', { class: 'ex-vacio' }, t('No hay datos para separar por ', 'Nothing to split by ') + NOMDIM[S.dim].toLowerCase() + t(' en este período.', ' in this period.')));
    if (part || ant) g.append(el('div', { class: 'ex-ley' }, (part ? ser : [{ n: t('Este período', 'This period'), c: PALETA[0] }]).map(function (x) { return el('span', {}, el('i', { class: 'ex-m' + (S.tipo === 'linea' ? ' l' : ''), style: 'background:' + x.c }), x.n); }), ant ? el('span', {}, el('i', { class: 'ex-m g' }), t('Período anterior', 'Previous period')) : null));
    var apila = S.tipo === 'barras' && part && d.suma;
    var caja = el('div', { class: 'ex-svg', 'data-g': 1 });
    caja.dibujar = function (W) {
      var H = 210, a = 10, ab = 24, n = D.puntos.length;
      var max = 0;
      D.puntos.forEach(function (_, i) { var x = 0; ser.forEach(function (s) { x = apila ? x + (s.v[i] || 0) : Math.max(x, s.v[i] || 0); }); max = Math.max(max, x, ant && ant[i] || 0); });
      var ys = topes(max), tope = ys[ys.length - 1], tx = ys.map(function (y) { return fmt(y, d.f); });
      var iz = Math.max.apply(null, tx.map(function (x) { return x.length; })) * 6.6 + 10, paso = (W - iz - 6) / n;
      var X = function (i) { return iz + paso * (i + 0.5); }, Y = function (v) { return a + (H - a - ab) * (1 - v / tope); };
      var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, height: H, role: 'img', tabindex: '0', 'aria-label': d.n + ': ' + D.puntos.length + t(' puntos. Usá las flechas para recorrerlos; los números están también en la tabla.', ' points. Use the arrow keys; numbers are also in the table.') });
      ys.forEach(function (y, i) { svg.append(el('line', { x1: iz, x2: W, y1: Y(y), y2: Y(y), stroke: i ? '#eef2f5' : '#c3ced6' }), el('text', { x: iz - 8, y: Y(y) + 4, 'text-anchor': 'end' }, tx[i])); });
      var cada = Math.ceil(n / Math.max(1, Math.floor((W - iz) / 62)));
      D.puntos.forEach(function (p, i) { if (i % cada === 0) svg.append(el('text', { x: X(i), y: H - 6, 'text-anchor': 'middle' }, nomPunto(p))); });
      var traza = function (v) { var s = '', sube = true; v.forEach(function (y, i) { if (y == null) { sube = true; return; } s += (sube ? 'M' : 'L') + X(i).toFixed(1) + ' ' + Y(y).toFixed(1); sube = false; }); return s; };
      if (S.tipo === 'barras') {
        var ancho = Math.max(2, Math.min(24, paso * 0.72)), sub = apila ? ancho : Math.max(1, Math.min(ancho, paso * 0.8 / ser.length));
        D.puntos.forEach(function (_, i) {
          var base = 0, con = ser.filter(function (s) { return s.v[i]; });
          ser.forEach(function (s, j) {
            var v = s.v[i]; if (!v) return;
            var x = apila || ser.length === 1 ? X(i) - ancho / 2 : X(i) - sub * ser.length / 2 + sub * j, w = apila || ser.length === 1 ? ancho : Math.max(1, sub - 2);
            var y0 = Y(base) - (apila && base ? 2 : 0), y1 = Math.min(y0 - 1, Y(base + v)), r = !apila || s === con[con.length - 1] ? Math.min(4, w / 2, y0 - y1) : 0;
            svg.append(el('path', { fill: s.c, d: 'M' + x + ' ' + y0 + 'V' + (y1 + r) + 'q0 ' + -r + ' ' + r + ' ' + -r + 'h' + (w - 2 * r) + 'q' + r + ' 0 ' + r + ' ' + r + 'V' + y0 + 'z' }));
            if (apila) base += v;
          });
        });
        if (ant) svg.append(el('path', { d: traza(ant), fill: 'none', stroke: '#8b99a3', 'stroke-width': 2, 'stroke-dasharray': '4 4' }));
      } else {
        if (ant) svg.append(el('path', { d: traza(ant), fill: 'none', stroke: '#9aa8b2', 'stroke-width': 2, 'stroke-dasharray': '4 4' }));
        ser.forEach(function (s) {
          svg.append(el('path', { d: traza(s.v), fill: 'none', stroke: s.c, 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }));
          s.v.forEach(function (y, i) { if (y != null && (n === 1 || (s.v[i - 1] == null && s.v[i + 1] == null))) svg.append(el('circle', { cx: X(i), cy: Y(y), r: 4, fill: s.c })); });
        });
      }
      var guia = el('g', { visibility: 'hidden' }), tip = el('div', { class: 'ex-tip', hidden: '' }), act = -1;
      svg.append(guia);
      var ver = function (i) {
        if (i === act) return; act = i;
        guia.textContent = ''; tip.textContent = '';
        if (i < 0) { guia.setAttribute('visibility', 'hidden'); tip.hidden = true; return; }
        guia.setAttribute('visibility', 'visible'); tip.hidden = false;
        guia.append(el('line', { x1: X(i), x2: X(i), y1: a, y2: H - ab, stroke: '#9aa8b2' }));
        if (S.tipo === 'linea') ser.forEach(function (s) { if (s.v[i] != null) guia.append(el('circle', { cx: X(i), cy: Y(s.v[i]), r: 4.5, fill: s.c, stroke: '#fff', 'stroke-width': 2 })); });
        tip.append(el('p', {}, nomPunto(D.puntos[i], true)));
        ser.forEach(function (s) { tip.append(el('div', {}, el('span', {}, el('i', { class: 'ex-m', style: 'background:' + s.c }), s.n), el('b', {}, fmt(s.v[i], d.f)))); });
        if (ant && ant[i] !== undefined) tip.append(el('div', {}, el('span', {}, el('i', { class: 'ex-m g' }), t('Período anterior', 'Previous period')), el('b', {}, fmt(ant[i], d.f))));
        var w = tip.offsetWidth; tip.style.left = Math.max(0, Math.min(W - w, X(i) + (X(i) > W / 2 ? -w - 12 : 12))) + 'px'; tip.style.top = '8px';
      };
      var mover = function (e) { var b = svg.getBoundingClientRect(), i = Math.floor((e.clientX - b.left - iz) / paso); ver(i >= 0 && i < n ? i : -1); };
      svg.addEventListener('pointermove', mover); svg.addEventListener('pointerdown', mover);
      svg.addEventListener('pointerleave', function () { ver(-1); }); svg.addEventListener('blur', function () { ver(-1); });
      svg.addEventListener('keydown', function (e) { var m = { ArrowRight: 1, ArrowLeft: -1 }[e.key]; if (m) { e.preventDefault(); ver(Math.max(0, Math.min(n - 1, act + m))); } });
      caja.textContent = ''; caja.append(svg, tip);
    };
    g.append(caja);
  }

  function filasDeGrafico(d) {
    return D.filas.filter(function (f) { return f.k !== '' && (!F[D.dim] || F[D.dim].indexOf(f.k) >= 0); }).map(function (f) { return { k: f.k, n: nomVal(D.dim, f.k), v: d.c(f.r) }; }).filter(function (f) { return f.v; }).sort(function (a, b) { return b.v - a.v; });
  }
  function torta(g, d) {
    if (!d.suma || D.dim === 'pagina') { g.append(el('p', { class: 'ex-vacio' }, D.dim === 'pagina' ? t('Una sesión pasa por varias páginas, así que no se puede repartir en una torta. Probá con Ranking.', 'One session goes through several pages, so it cannot be split in a pie. Try Ranking.') : t('Este dato es un promedio o porcentaje: no se puede repartir en una torta. Probá con Ranking o Línea.', 'This is an average or a rate, so it cannot be split in a pie. Try Ranking or Line.'))); return; }
    var fs = filasDeGrafico(d), tot = fs.reduce(function (a, f) { return a + f.v; }, 0), ver = fs.slice(0, fs.length > 6 ? 5 : 6), otros = fs.slice(ver.length).reduce(function (a, f) { return a + f.v; }, 0);
    if (!tot) { g.append(el('p', { class: 'ex-vacio' }, t('No hubo en este período.', 'None in this period.'))); return; }
    var cl = ver.map(function (f) { return f.k; }), p = ver.map(function (f) { return { n: f.n, v: f.v, c: color(f.k, cl) }; });
    if (otros) p.push({ n: t('Otros', 'Other'), v: otros, c: '#9aa8b2' });
    var svg = el('svg', { viewBox: '-100 -100 200 200', role: 'img', 'aria-label': d.n }), ang = -Math.PI / 2;
    p.forEach(function (x) {
      var f = x.v / tot, b = ang + f * 2 * Math.PI, P = function (an, r) { return (Math.cos(an) * r).toFixed(2) + ' ' + (Math.sin(an) * r).toFixed(2); }, gr = f > 0.5 ? 1 : 0;
      var c = f > 0.9999 ? el('circle', { r: 77, fill: 'none', stroke: x.c, 'stroke-width': 38 }) : el('path', { fill: x.c, stroke: '#fff', 'stroke-width': 2, d: 'M' + P(ang, 96) + 'A96 96 0 ' + gr + ' 1 ' + P(b, 96) + 'L' + P(b, 58) + 'A58 58 0 ' + gr + ' 0 ' + P(ang, 58) + 'Z' });
      var ti = document.createElementNS('http://www.w3.org/2000/svg', 'title'); ti.textContent = x.n + ': ' + fmt(x.v, d.f); c.append(ti);
      svg.append(c); ang = b;
    });
    svg.append(el('text', { 'text-anchor': 'middle', y: 8, style: 'font-size:24px;font-weight:700;fill:#0B3C5D' }, fmt(tot, d.f)));
    g.append(el('div', { class: 'ex-torta' }, svg, el('table', {}, el('tbody', {}, p.map(function (x) { return el('tr', {}, el('td', {}, el('i', { class: 'ex-m', style: 'background:' + x.c })), el('td', {}, x.n), el('td', {}, el('b', {}, fmt(x.v / tot, 'p'))), el('td', {}, fmt(x.v, d.f))); })))));
  }
  function puestos(g, d) {
    var fs = filasDeGrafico(d); if (S.dim === 'dsem' || S.dim === 'hora') fs.sort(function (a, b) { return a.k - b.k; }); else fs = fs.slice(0, 12);
    if (!fs.length) { g.append(el('p', { class: 'ex-vacio' }, t('No hubo en este período.', 'None in this period.'))); return; }
    var max = Math.max.apply(null, fs.map(function (f) { return f.v; }));
    g.append(el('table', { class: 'ex-rank' }, el('tbody', {}, fs.map(function (f) { return el('tr', {}, el('td', {}, f.n), el('td', {}, el('i', { style: 'width:' + Math.max(0, f.v * 100 / max) + '%' })), el('td', {}, fmt(f.v, d.f))); }))));
  }

  /* ── cuadro "Ver por" ── */
  function filasOrdenadas() {
    var o = S.orden && (S.orden === 'nombre' || S.cols.indexOf(S.orden) >= 0) ? S.orden : (S.dim === 'dsem' || S.dim === 'hora' ? '' : S.cols[0]);
    var d = o && o !== 'nombre' ? dato(o) : null, s = S.baja ? -1 : 1;
    return D.filas.slice().sort(function (a, b) {
      if (!o) return a.k - b.k;
      if (SIN[D.dim] && (a.k === '') !== (b.k === '')) return a.k === '' ? 1 : -1;
      if (!d) return s * nomVal(D.dim, a.k).localeCompare(nomVal(D.dim, b.k), LOC);
      var x = d.c(a.r), y = d.c(b.r); if (x == null || y == null) return (x == null) - (y == null);
      return s * (x - y) || b.r.v - a.r.v;
    });
  }
  function plano(x) { return String(x).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
  function tabla() {
    var tot = filasOrdenadas(), pal = plano(filaTexto).split(/\s+/).filter(Boolean), fs = !pal.length ? tot : tot.filter(function (f) { var n = plano(nomVal(D.dim, f.k) + ' ' + (D.dim === 'canal' && SUB[f.k] || '')); return pal.every(function (w) { return n.indexOf(w) >= 0; }); }), ver = abiertas || S.dim === 'hora' ? fs : fs.slice(0, 12), sel = F[D.dim] || [], link = /^(entrada|salida|pagina)$/.test(D.dim);
    var cab = function (id, txt, d) { var on = S.orden === id || (!S.orden && id === S.cols[0] && S.dim !== 'dsem' && S.dim !== 'hora'); return el('th', { scope: 'col', 'aria-sort': on ? (S.baja ? 'descending' : 'ascending') : 'none', class: d && d.calc ? 'calc' : '', title: d && d.ayuda || '' }, boton(txt, function () { cambiar({ orden: id, baja: on ? !S.baja : id !== 'nombre' }); }, '', { 'data-f': 'c' + id })); };
    var celdas = function (r, a) { return S.cols.map(function (id) { var d = dato(id), v = d.c(r); return el('td', {}, fmt(v, d.f), id === 'visitas' && r !== D.total && D.todas ? el('small', {}, ' (' + fmt(r.v / D.todas, 'p') + ')') : null, dif(v, d.c(a), d)); }); };
    return el('section', { class: 'st-card', id: 'ver-por' }, el('div', { class: 'ex-cab' }, el('h2', {}, t('Sesiones por ', 'Sessions by ') + NOMDIM[D.dim].toLowerCase())),
      el('p', { class: 'st-help' }, t('Elegí por qué dato querés verlas y qué columnas mostrar. Tildá una o varias filas y todo el informe muestra solo esas sesiones.', 'Choose what to group by and which columns to show. Tick one or more rows and the whole report shows only those sessions.')),
      el('div', { class: 'ex-barra' }, el('label', {}, t('Ver por', 'View by'), porDim()),
        el('label', {}, t('Sesiones', 'Sessions'), selector([['todas', t('Todas', 'All')], ['primera', t('La primera de cada usuario', 'First of each user')], ['ultima', t('La última de cada usuario', 'Last of each user')], ['medio', t('Las del medio', 'The ones in between')]], S.ses, function (v) { cambiar({ ses: v }, true); }, t('Qué sesiones', 'Which sessions'))),
        tot.length > 8 || filaTexto ? el('input', { type: 'search', class: 'ex-busca', placeholder: t('Buscar en la tabla', 'Search this table'), 'aria-label': t('Buscar en la tabla', 'Search this table'), value: filaTexto, 'data-f': 'filb', oninput: function () { filaTexto = this.value; pintar(); } }) : null,
        el('div', { class: 'ex-fin' }, boton(t('Columnas', 'Columns'), function () { elegir('cols'); }), boton(t('Descargar', 'Download'), bajar))),
      fs.length ? el('div', { class: 'ex-tw' }, el('table', { class: 'ex-t', 'data-fija': '1' }, el('thead', {}, el('tr', {}, cab('nombre', NOMDIM[D.dim]), S.cols.map(function (id) { var d = dato(id); return cab(id, d.n, d); }))),
        el('tbody', {}, el('tr', { class: 'tot' }, el('td', {}, t('Total', 'Total')), celdas(D.total, D.totalAnt)), ver.map(function (f) {
          var n = nomVal(D.dim, f.k), on = sel.indexOf(f.k) >= 0;
          return el('tr', { class: on ? 'on' : '' }, el('td', {}, f.k === null ? n : el('label', {}, el('input', { type: 'checkbox', checked: on, 'data-f': 'f' + f.k, onchange: function () { filtrar(D.dim, on ? sel.filter(function (x) { return x !== f.k; }) : sel.concat(f.k)); } }), el('span', {}, n, link && f.k ? el('a', { href: f.k, target: '_blank', rel: 'noopener', class: 'st-ext', title: t('Abrir la página', 'Open page') }, '↗') : null, D.dim === 'canal' && SUB[f.k] ? el('small', { class: 'ex-tipo' }, SUB[f.k]) : null))), celdas(f.r, f.a));
        })))) : el('p', { class: 'ex-vacio' }, tot.length ? t('Ninguna fila coincide.', 'No rows match.') : t('Todavía no hay sesiones en este período.', 'No sessions in this period yet.')),
      el('div', { class: 'ex-pie' }, el('span', {}, D.masFilas ? t('Se muestran las primeras 2.000.', 'Showing the first 2,000.') : ''), fs.length > ver.length || abiertas ? boton(abiertas ? t('Ver menos', 'Show less') : t('Ver las ', 'Show all ') + fs.length, function () { abiertas = !abiertas; pintar(); }, 'ex-link') : null));
  }
  function bajar() {
    var sep = EN ? ',' : ';', c = function (x) { x = String(x == null ? '' : x); if (/^[=+\-@\t]/.test(x) && isNaN(x.replace(',', '.'))) x = "'" + x; return '"' + x.replace(/"/g, '""') + '"'; };
    var num = function (v, f) { return v == null ? '' : (f === 'p' ? v * 100 : v).toFixed(f === 'n' && v % 1 === 0 ? 0 : 2).replace('.', EN ? '.' : ','); };
    var ls = [[NOMDIM[D.dim]].concat(S.cols.map(function (id) { var d = dato(id); return d.n + (d.f === 't' ? t(' (segundos)', ' (seconds)') : d.f === 'p' && !/%/.test(d.n) ? ' (%)' : ''); }))];
    filasOrdenadas().forEach(function (f) { ls.push([nomVal(D.dim, f.k)].concat(S.cols.map(function (id) { var d = dato(id); return num(d.c(f.r), d.f); }))); });
    var a = el('a', { href: URL.createObjectURL(new Blob(['\ufeff' + ls.map(function (l) { return l.map(c).join(sep); }).join('\r\n')], { type: 'text/csv' })), download: 'estadisticas-' + D.dim + '-' + D.desde + '-' + D.hasta + '.csv' });
    a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000);
  }

  /* ── embudo: de todos los usuarios, cuántos llegan a cada paso ── */
  function embudo() {
    if (!S.embudo.length && !armando) return el('section', { class: 'st-card' }, el('h2', {}, t('Embudo', 'Funnel')), el('p', { class: 'st-help' }, t('Elegí los pasos que te importan (por ejemplo: ver una página, tocar un botón, escribir por WhatsApp) y mirá cuántos usuarios llegan a cada uno.', 'Choose the steps that matter (for example: see a page, tap a button, write on WhatsApp) and see how many users reach each one.')), boton(t('Armar el embudo', 'Build the funnel'), function () { armando = true; pintar(); }));
    var tot = D.total.per, num = {}; D.embudo.forEach(function (e) { num[e[0]] = e[1]; });
    var pasos = [{ n: t('Entraron al sitio', 'Came to the site'), v: tot }].concat(S.embudo.map(function (id) { return { id: id, n: dato('ev:' + id).n, v: num[id] || 0 }; }));
    var pon = function (l) { cambiar({ embudo: l }, true); };
    var g = {};
    if (armando) D.eventos.slice().sort(function (a, b) { return b.v - a.v; }).forEach(function (e) { if (S.embudo.indexOf(e.id) < 0) { var n = e.k === 'pv' ? t('Páginas', 'Pages') : TIPOS[e.k] || e.k; (g[n] = g[n] || []).length < 40 && g[n].push([e.id, nombreEv(e.k, e.h)]); } });
    return el('section', { class: 'st-card', id: 'embudo' }, el('div', { class: 'ex-cab' }, el('h2', {}, t('Embudo', 'Funnel')), boton(armando ? t('Listo', 'Done') : t('Cambiar los pasos', 'Edit steps'), function () { armando = !armando; pintar(); }, 'ex-link')),
      el('p', { class: 'st-help' }, t('De todos los usuarios del período, cuántos llegaron a cada paso.', 'Of all the users in the period, how many reached each step.')),
      el('ol', { class: 'ex-emb' }, pasos.map(function (p, i) {
        var j = i - 1, mov = function (n) { return function () { var l = S.embudo.slice(); l.splice(j, 1); l.splice(j + n, 0, p.id); pon(l); }; };
        return el('li', {}, el('span', {}, p.n), el('i', {}, el('b', { style: 'width:' + (tot ? Math.max(p.v ? 0.6 : 0, p.v * 100 / tot) : 0) + '%' })), el('em', {}, el('strong', {}, fmt(p.v, 'n')), i ? ' · ' + fmt(div(p.v, tot), 'p') : ''),
          armando && i ? el('div', {}, boton('↑', mov(-1), 'ex-ic', { disabled: !j, 'aria-label': t('Subir', 'Move up') }), boton('↓', mov(1), 'ex-ic', { disabled: j === S.embudo.length - 1, 'aria-label': t('Bajar', 'Move down') }), boton('✕', function () { pon(S.embudo.filter(function (x) { return x !== p.id; })); }, 'ex-ic', { 'aria-label': t('Sacar', 'Remove') })) : null);
      })),
      armando ? el('div', { class: 'ex-barra' }, S.embudo.length < 10 ? selector([['', t('+ Agregar un paso', '+ Add a step')]].concat(Object.keys(g).map(function (n) { return [n, g[n]]; })), '', function (v) { if (v) pon(S.embudo.concat(v)); }, t('Agregar un paso', 'Add a step')) : null, FABRICA.embudo.length ? boton(t('Volver al de fábrica', 'Reset'), function () { pon(FABRICA.embudo.slice()); }, 'ex-link') : null) : null);
  }

  /* ── eventos y conversiones ── */
  function detalle(e) {   /* cuántas veces lo hizo cada usuario y con qué datos */
    var barras = function (tit, fs) { var m = Math.max.apply(null, fs.map(function (f) { return f[1]; }).concat(1)); return el('div', {}, el('h4', {}, tit), el('table', { class: 'ex-rank' }, el('tbody', {}, fs.map(function (f) { return el('tr', {}, el('td', {}, f[0]), el('td', {}, el('i', { style: 'width:' + f[1] * 100 / m + '%' })), el('td', {}, fmt(f[1], 'n'))); })))); };
    var nv = [t('1 vez', 'Once'), t('2 veces', 'Twice'), t('3 a 5 veces', '3 to 5 times'), t('6 o más', '6 or more')];
    return el('div', { class: 'ex-det' }, barras(t('Usuarios, según cuántas veces lo hicieron', 'Users, by how many times they did it'), e.frec.map(function (n, i) { return [nv[i], n]; })),
      e.det.map(function (d) { return barras((COMO[d.c] || mayus(d.c.replace(/_/g, ' '))) + (d.n > d.v.length ? t(' (los 20 primeros de ', ' (top 20 of ') + d.n + ')' : ''), d.v); }),
      e.k !== 'pv' && e.pag.length ? barras(t('En qué páginas', 'On which pages'), e.pag) : null);
  }
  function eventos() {
    var tipos = {}; D.eventos.forEach(function (e) { tipos[e.k] = 1; });
    var b = plano(evTexto);
    var fs = D.eventos.filter(function (e) { return (evFiltro === 'si' ? e.conv : evFiltro ? e.k === evFiltro : e.k !== 'pv' || e.conv) && (!b || plano(nombreEv(e.k, e.h)).indexOf(b) >= 0); });
    if (evOrden) {
      var que = function (e) { return [nombreEv(e.k, e.h), e.n, e.s, e.v, e.s, e.conv ? 1 : 0][evOrden - 1]; };
      fs.sort(function (a, b) { var x = que(a), y = que(b); return (evBaja ? -1 : 1) * (evOrden === 1 ? x.localeCompare(y) : x - y); });
    }
    var ver = evTodos ? fs : fs.slice(0, 15);
    return el('section', { class: 'st-card', id: 'eventos' }, el('h2', {}, t('Eventos y conversiones', 'Events and conversions')),
      el('p', { class: 'st-help' }, t('Todo lo que la gente hace en el sitio: botones, links, WhatsApp, formularios, descargas. Tocá uno para ver el detalle. Prendé los que para vos son una conversión y el informe entero se recalcula, también para atrás.', 'Everything people do on the site: buttons, links, WhatsApp, forms, downloads. Tap one to see the detail. Turn on the ones that are a conversion for you and the whole report updates, past days included.')),
      el('div', { class: 'ex-convs' }, D.conversiones.length ? t('Hoy cuentan como conversión:', 'Counting as conversions now:') : t('No hay ninguna conversión elegida.', 'No conversions chosen.'), D.conversiones.map(function (c) { return el('span', {}, c.nombre || nombreEv(c.k, c.h)); }), D.deFabrica ? el('small', {}, t('(las de siempre, hasta que elijas las tuyas)', '(the usual ones, until you choose yours)')) : null),
      el('div', { class: 'ex-barra' }, selector([['', t('Todos los eventos', 'All events')], ['si', t('Solo conversiones', 'Only conversions')]].concat(Object.keys(TIPOS).filter(function (k) { return tipos[k]; }).map(function (k) { return [k, k === 'pv' ? t('Páginas (llegan a…)', 'Pages (they reach…)') : TIPOS[k]]; })), evFiltro, function (v) { evFiltro = v; evTodos = false; pintar(); }, t('Tipo de evento', 'Event type')),
        el('input', { type: 'search', class: 'ex-busca', placeholder: t('Buscar un evento', 'Search an event'), 'aria-label': t('Buscar un evento', 'Search an event'), value: evTexto, 'data-f': 'evb', oninput: function () { evTexto = this.value; pintar(); } }),
        D.integraciones && C.admin ? el('div', { class: 'ex-fin' }, el('a', { class: 'ex-link', href: '../integraciones/panel.php' }, t('Avisar a Google y Meta', 'Notify Google and Meta'))) : null),
      ver.length ? el('div', { class: 'ex-tw' }, el('table', { class: 'ex-t', 'data-fija': '1' }, el('thead', {}, el('tr', {}, [t('Evento', 'Event'), t('Veces', 'Times'), t('Sesiones', 'Sessions'), t('Usuarios', 'Users'), t('% de las sesiones', '% of sessions'), t('Es conversión', 'Is a conversion')].map(function (x, i) { var on = evOrden === i + 1; return el('th', { scope: 'col', 'aria-sort': on ? (evBaja ? 'descending' : 'ascending') : 'none' }, boton(x, function () { evBaja = on ? !evBaja : i > 0; evOrden = i + 1; pintar(); }, '', { 'data-f': 'eo' + i })); }))),
        el('tbody', {}, ver.map(function (e) {
          var pg = e.k !== 'pv' && e.pag.length ? t('en ', 'on ') + e.pag.slice(0, 2).map(function (p) { return p[0]; }).join(', ') + (e.npag > 2 ? t(' y ', ' and ') + (e.npag - 2) + t(' más', ' more') : '') : '';
          var ab = evAbierto === e.id;
          return [el('tr', {}, el('td', { title: e.pag.map(function (p) { return p[0] + ': ' + p[1]; }).join('\n') }, boton(nombreEv(e.k, e.h), function () { evAbierto = ab ? '' : e.id; pintar(); }, 'ex-abre', { 'aria-expanded': String(ab), disabled: !e.n, 'data-f': 'd' + e.id }), pg ? el('small', { class: 'ex-tipo' }, pg) : null), [fmt(e.n, 'n'), fmt(e.s, 'n'), fmt(e.v, 'n'), fmt(div(e.s, D.total.v), 'p')].map(function (x) { return el('td', {}, x); }),
            el('td', {}, el('button', { type: 'button', class: 'ex-si', role: 'switch', 'aria-checked': String(e.conv), 'aria-label': t('Es conversión: ', 'Is a conversion: ') + nombreEv(e.k, e.h), disabled: !C.admin, 'data-f': 'e' + e.id, onclick: function () { marcar(e, this); } }, el('i', {}), e.conv ? t('Sí', 'Yes') : 'No'))), ab && e.n ? el('tr', { class: 'ex-fdet' }, el('td', { colspan: 6 }, detalle(e))) : null];
        }).flat()))) : el('p', { class: 'ex-vacio' }, D.eventos.length ? t('Ningún evento coincide.', 'No event matches.') : t('Todavía no pasó nada en este período.', 'Nothing happened in this period yet.')),
      el('div', { class: 'ex-pie' }, el('span', {}, C.admin ? '' : t('Solo el Admin principal puede cambiar las conversiones.', 'Only the main admin can change conversions.')), fs.length > 15 ? boton(evTodos ? t('Ver menos', 'Show less') : t('Ver los ', 'Show all ') + fs.length, function () { evTodos = !evTodos; pintar(); }, 'ex-link') : null));
  }
  function marcar(e, b) {
    b.disabled = true;
    mandar({ k: e.k, h: e.h, si: !e.conv }).then(function () { error = ''; return pedir().then(resto); }, function (x) { error = x.message; pintar(); raiz.scrollIntoView({ block: 'start' }); });
  }

  /* ── elegir columnas o tarjetas, y armar calculadas ── */
  function elegir(que) {
    var lista = S[que].slice(), calc = JSON.parse(JSON.stringify(S.calc)), nueva = null, antes = S.calc;
    var dlg = el('dialog', { 'aria-label': que === 'cols' ? t('Columnas', 'Columns') : t('Tarjetas', 'Cards') });
    var cerrar = function () { S.calc = antes; dlg.close(); dlg.remove(); };
    dlg.addEventListener('cancel', function (e) { e.preventDefault(); cerrar(); });
    var evs = D.eventos.filter(function (e) { return e.k !== 'pv' || e.conv; }).slice(0, 60).map(function (e) { return 'ev:' + e.id; });
    var grupos = function (sinCalc) {
      var g = {};
      Object.keys(DATOS).concat(evs, lista.filter(function (x) { return x.slice(0, 3) === 'ev:' && evs.indexOf(x) < 0; }), sinCalc ? [] : calc.map(function (c) { return c.id; })).forEach(function (id) { var d = dato(id); (g[d.g] = g[d.g] || []).push(id); });
      return g;
    };
    function dibujar() {
      S.calc = calc;   /* para que dato() conozca las que se están armando */
      var alto = dlg.querySelector('.ex-dlg > div'), y = alto ? alto.scrollTop : 0, g = grupos();
      dlg.textContent = '';
      dlg.append(el('div', { class: 'ex-dlg' }, el('header', {}, el('h2', {}, que === 'cols' ? t('Columnas del cuadro', 'Table columns') : t('Tarjetas de arriba', 'Cards at the top')), boton('✕', cerrar, 'ex-ic', { 'aria-label': t('Cerrar', 'Close') })),
        el('div', {}, el('div', { class: 'ex-dos' },
          el('div', {}, el('h3', {}, t('Qué podés mostrar', 'What you can show')), Object.keys(g).map(function (n) { return [el('h4', {}, n)].concat(g[n].map(function (id) { var d = dato(id); return el('label', { class: 'ex-op', title: d.ayuda || '' }, el('input', { type: 'checkbox', checked: lista.indexOf(id) >= 0, onchange: function () { lista = this.checked ? lista.concat(id) : lista.filter(function (x) { return x !== id; }); dibujar(); } }), d.n); })); }).flat()),
          el('div', {}, el('h3', {}, t('En este orden', 'In this order')), el('ol', { class: 'ex-ord' }, lista.map(function (id, i) {
            var c = calc.find(function (x) { return x.id === id; }), mov = function (n) { return function () { lista.splice(i, 1); lista.splice(i + n, 0, id); dibujar(); }; };
            return el('li', {}, el('span', {}, dato(id).n), c ? boton('✎', function () { nueva = JSON.parse(JSON.stringify(c)); dibujar(); }, 'ex-ic', { 'aria-label': t('Cambiar la cuenta', 'Edit formula') }) : null, boton('↑', mov(-1), 'ex-ic', { disabled: !i, 'aria-label': t('Subir', 'Move up') }), boton('↓', mov(1), 'ex-ic', { disabled: i === lista.length - 1, 'aria-label': t('Bajar', 'Move down') }), boton('✕', function () { lista.splice(i, 1); dibujar(); }, 'ex-ic', { 'aria-label': t('Sacar', 'Remove') }));
          })), nueva ? null : boton(t('+ Crear una columna calculada', '+ Create a calculated column'), function () { nueva = { id: 'calc:' + Date.now().toString(36), n: '', f: 'd', p: [] }; dibujar(); }), nueva ? armar() : null))),
        el('footer', {}, boton(t('Volver a las de fábrica', 'Reset'), function () { lista = FABRICA[que].slice(); dibujar(); }, 'ex-link'), boton(t('Cancelar', 'Cancel'), cerrar), boton(t('Listo', 'Done'), function () {
          if (!lista.length) lista = FABRICA[que].slice();
          var x = { calc: calc }; x[que] = lista; dlg.close(); dlg.remove();
          x.metricas = S.metricas.filter(dato); if (que === 'cols') x.tarjetas = S.tarjetas.filter(dato); else x.cols = S.cols.filter(dato);
          cambiar(x, true);
        }, 'ex-btn p', { disabled: !!nueva }))));
      var n = dlg.querySelector('.ex-dlg > div'); n.scrollTop = y;
    }
    function armar() {
      var g = grupos(true), bien = formulaBien(nueva.p), pon = function (x) { return function () { nueva.p.push(x); dibujar(); }; }, cta = el('input', { type: 'number', step: 'any', style: 'width:84px', 'aria-label': t('Un número', 'A number'), placeholder: '100' });
      var existe = calc.some(function (c) { return c.id === nueva.id; });
      return el('div', { class: 'ex-calc' }, el('h3', {}, t('Columna calculada', 'Calculated column')),
        el('input', { type: 'text', maxlength: 40, style: 'width:100%', placeholder: t('Nombre, ej. WhatsApp cada 100 sesiones', 'Name, e.g. WhatsApp per 100 sessions'), 'aria-label': t('Nombre', 'Name'), value: nueva.n, oninput: function () { nueva.n = this.value; ok.disabled = !bien || !nueva.n.trim(); } }),
        el('div', { class: 'f', 'aria-live': 'polite' }, nueva.p.length ? nueva.p.map(function (x) { return x.o ? el('em', {}, OPS[x.o] || x.o) : el('span', {}, x.m ? (dato(x.m) || { n: '?' }).n : String(x.x).replace('.', EN ? '.' : ',')); }) : el('small', {}, t('Armá la cuenta con los botones de abajo', 'Build the formula with the buttons below'))),
        el('div', { class: 'ex-tec' }, selector([['', t('+ Agregar un dato', '+ Add a value')]].concat(Object.keys(g).map(function (n) { return [n, g[n].map(function (id) { return [id, dato(id).n]; })]; })), '', function (v) { if (v) pon({ m: v })(); }, t('Agregar un dato', 'Add a value')),
          ['+', '-', '*', '/', '(', ')'].map(function (o) { return boton(OPS[o] || o, pon({ o: o })); }), cta, boton(t('Poner número', 'Add number'), function () { if (cta.value !== '' && isFinite(cta.value)) pon({ x: +cta.value })(); }), boton('⌫', function () { nueva.p.pop(); dibujar(); }, 'ex-btn', { 'aria-label': t('Borrar lo último', 'Delete last'), disabled: !nueva.p.length })),
        el('p', { class: 'ex-tipo', style: 'margin:10px 0' }, !nueva.p.length ? '' : bien ? t('Con el total de este período da ', 'With this period\'s total it gives ') + fmt(formula(nueva.p, D.total), nueva.f) : t('A la cuenta le falta algo.', 'The formula is not complete.')),
        el('div', { class: 'ex-tec' }, el('label', {}, t('Mostrar como ', 'Show as '), selector([['d', t('Número', 'Number')], ['p', t('Porcentaje', 'Percentage')], ['t', t('Tiempo (segundos)', 'Time (seconds)')], ['m', t('Plata', 'Money')]], nueva.f, function (v) { nueva.f = v; dibujar(); }, t('Mostrar como', 'Show as')))),
        el('div', { class: 'ex-tec', style: 'margin-top:12px' }, ok = boton(existe ? t('Guardar la columna', 'Save column') : t('Agregar la columna', 'Add column'), function () {
          nueva.n = nueva.n.trim(); calc = calc.filter(function (c) { return c.id !== nueva.id; }).concat(nueva); if (lista.indexOf(nueva.id) < 0) lista.push(nueva.id); nueva = null; dibujar();
        }, 'ex-btn p', { disabled: !bien || !nueva.n.trim() }), boton(t('Descartar', 'Discard'), function () { nueva = null; dibujar(); }), existe ? boton(t('Borrarla', 'Delete it'), function () { var id = nueva.id; calc = calc.filter(function (c) { return c.id !== id; }); lista = lista.filter(function (x) { return x !== id; }); nueva = null; dibujar(); }, 'ex-link') : null));
    }
    var ok;
    raiz.append(dlg); dibujar(); dlg.showModal();
  }

  var ancho = 0;
  new ResizeObserver(function () { var w = raiz.clientWidth; if (Math.abs(w - ancho) > 4) { ancho = w; [].forEach.call(raiz.querySelectorAll('[data-g]'), function (n) { n.dibujar(n.clientWidth); }); } }).observe(raiz);
  /* lo guardado puede nombrar datos que ya no están (ej. ventas en un sitio que las sacó) */
  ['metricas', 'tarjetas', 'cols'].forEach(function (k) { S[k] = S[k].filter(dato); if (!S[k].length) S[k] = FABRICA[k].slice(); });
  pintar(); pedir();
})();
