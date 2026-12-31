/* Módulo Integraciones del CMS: carga lo que está conectado y avisa las conversiones.
   - Espera a que la página termine de cargar (o al primer toque), así no la hace más lenta.
   - Lo que ya carga Tag Manager no se vuelve a cargar: se usa el que está.
   - Si el sitio pide permiso de cookies y la persona no aceptó, no carga ni avisa nada. */
(function (W, D) {
  var C = W.cmsIntegraciones;
  if (!C || W.cmsAvisar || navigator.webdriver && !W.cmsProbando) return;
  try { if (localStorage.getItem('cms_nostats')) return; } catch (e) {}
  var I = C.i, porTM = function (x) { return C.tm.indexOf(x) >= 0; };
  var dl = W.dataLayer = W.dataLayer || [];
  var gtag = function () { dl.push(arguments); };
  var script = function (u) { var s = D.createElement('script'); s.async = true; s.src = u; D.head.appendChild(s); };
  var hay = function (t) { return !!D.querySelector('script[src*="' + t + '"]'); };

  /* permiso de cookies: modo de consentimiento de Google, o el aviso {event:'consent_update', consent:'all'} */
  var permiso = function () {
    var ok = true;
    for (var i = 0; i < dl.length; i++) {
      var x = dl[i];
      if (x && x[0] === 'consent' && x[2] && x[2].ad_storage) ok = x[2].ad_storage === 'granted';
      else if (x && x.event === 'consent_update' && x.consent) ok = x.consent === 'all';
    }
    return ok;
  };

  var cargado = false;
  var cargar = function () {
    if (cargado || !permiso()) return;
    cargado = true;
    if (I.gtm && !porTM('gtm') && !hay(I.gtm)) { dl.push({ 'gtm.start': Date.now(), event: 'gtm.js' }); script('https://www.googletagmanager.com/gtm.js?id=' + I.gtm); }
    var g = ['ga4', 'ads'].filter(function (x) { return I[x] && !porTM(x) && !hay(I[x]); });
    if (g.length) {
      gtag('js', new Date());
      g.forEach(function (x) { gtag('config', I[x]); });
      script('https://www.googletagmanager.com/gtag/js?id=' + I[g[0]]);
    }
    if (I.meta && !porTM('meta') && !W.fbq) {
      var n = W.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
      W._fbq = W._fbq || n; n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
      script('https://connect.facebook.net/en_US/fbevents.js');
      W.fbq('init', I.meta); W.fbq('track', 'PageView');
    }
    if (I.clarity && !porTM('clarity') && !W.clarity) {
      W.clarity = function () { (W.clarity.q = W.clarity.q || []).push(arguments); };
      script('https://www.clarity.ms/tag/' + I.clarity);
    }
    if (I.hotjar && !porTM('hotjar') && !W.hj) {
      W.hj = function () { (W.hj.q = W.hj.q || []).push(arguments); }; W._hjSettings = { hjid: +I.hotjar, hjsv: 6 };
      script('https://static.hotjar.com/c/hotjar-' + I.hotjar + '.js?sv=6');
    }
    if (I.chatgpt && !W.oaiq) {
      var q = W.oaiq = function () { q.q.push(arguments); }; q.q = [];
      script('https://bzrcdn.openai.com/sdk/oaiq.min.js');
      W.oaiq('init', { pixelId: I.chatgpt }); W.oaiq('measure', 'page_viewed', { type: 'contents' });
    }
    if (I.reddit && !W.rdt) {
      var p = W.rdt = function () { p.sendEvent ? p.sendEvent.apply(p, arguments) : p.callQueue.push(arguments); }; p.callQueue = [];
      script('https://www.redditstatic.com/ads/pixel.js');
      W.rdt('init', I.reddit); W.rdt('track', 'PageVisit');
    }
  };

  var galleta = function (n) { var m = D.cookie.match('(?:^|; )' + n + '=([^;]*)'); return m ? m[1] : ''; };
  var ultimo = {};
  var avisar = function (r, usadas) {
    var ya = Date.now();
    if (!permiso() || ya - (ultimo[r.id] || 0) < 3000) return;   /* doble clic = una sola conversión */
    ultimo[r.id] = ya;
    cargar();
    var n = r.id + '_' + ya.toString(36) + Math.random().toString(36).slice(2, 8), a = {};
    usadas = usadas || {};                                          /* un clic que cumple dos reglas avisa una sola vez a cada plataforma */
    for (var k in r.a) if (!usadas[k]) { usadas[k] = 1; a[k] = r.a[k]; }
    var uno = function (f) { try { f(); } catch (e) {} };          /* si una plataforma falla, las otras siguen */
    if (a.ga4) uno(function () { gtag('event', a.ga4, { send_to: I.ga4, metodo: r.c }); });
    if (a.ads) uno(function () { gtag('event', 'conversion', { send_to: I.ads + '/' + a.ads }); });
    if (a.gtm) uno(function () { dl.push({ event: a.gtm, metodo: r.c }); });
    if (a.meta) uno(function () { 
      if (!W.fbq) return;
      if (I.meta) W.fbq('trackSingle', I.meta, a.meta, {}, { eventID: n }); else W.fbq('track', a.meta, {}, { eventID: n });
    });
    if (a.chatgpt) uno(function () { W.oaiq('measure', a.chatgpt, { type: 'customer_action' }, { event_id: n }); });
    if (a.reddit) uno(function () { W.rdt('track', a.reddit, { conversionId: n }); });
    if (a.meta && C.s) uno(function () {
      navigator.sendBeacon('/cms/modulos/integraciones/servidor.php', new Blob([JSON.stringify({ r: r.id, n: n, u: location.origin + location.pathname, fbp: galleta('_fbp'), fbc: galleta('_fbc') })], { type: 'text/plain' }));
    });
  };
  W.cmsAvisar = avisar;

  var llano = function (s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim(); };
  D.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('a[href],button,[role=button],input[type=submit]') : null;
    if (!b) return;
    var h = b.getAttribute('href') || '', t = llano(b.innerText || b.value || b.getAttribute('aria-label')), usadas = {};
    C.r.forEach(function (r) {
      if (r.c === 'whatsapp' ? /wa\.me|whatsapp\.com|^whatsapp:/i.test(h) : r.c === 'instagram' ? /instagram\.com|ig\.me/i.test(h) : r.c === 'telefono' ? /^tel:/i.test(h) : r.c === 'mail' ? /^mailto:/i.test(h)
        : r.c === 'boton' && (t.indexOf(llano(r.v)) >= 0 || (h && llano(h).indexOf(llano(r.v)) >= 0))) avisar(r, usadas);
    });
  }, true);
  D.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || f.getAttribute('role') === 'search' || (f.method || '').toLowerCase() === 'get' || (f.checkValidity && !f.checkValidity())) return;
    C.r.forEach(function (r) { if (r.c === 'formulario') avisar(r); });
  }, true);
  /* lo que solo reconoce Estadísticas (descargas, videos, scroll…): contar.js lo anuncia y acá se avisa */
  var deEst = { descarga: 'descarga', video: 'video', scroll: 'scroll', booking: 'reserva', calendar: 'calendario', outbound: 'salida' };
  D.addEventListener('cms:evento', function (e) {
    var x = e.detail || {}, c = deEst[x.k];
    if (c) C.r.forEach(function (r) { if (r.c === c && llano(x.h).indexOf(llano(r.v)) >= 0) avisar(r); });
  });
  C.r.forEach(function (r) {
    if (r.c !== 'pagina') return;
    var p = '/' + r.v.replace(/^https?:\/\/[^/]+/i, '').replace(/^\/+|\/+$/g, '');
    if (location.pathname.replace(/\/+$/, '') !== p.replace(/\/+$/, '')) return;
    try { if (sessionStorage.getItem('cms_int_' + r.id)) return; sessionStorage.setItem('cms_int_' + r.id, '1'); } catch (e) {}   /* recargar /gracias no suma otra */
    if (D.readyState === 'complete') avisar(r); else W.addEventListener('load', function () { setTimeout(function () { avisar(r); }, 1500); });
  });

  /* carga: 2 segundos después de terminar la página, o al primer toque. Si aceptan las cookies más tarde, en ese momento. */
  var luego = function () { setTimeout(cargar, 2000); };
  if (D.readyState === 'complete') luego(); else W.addEventListener('load', luego);
  ['pointerdown', 'keydown'].forEach(function (x) { W.addEventListener(x, cargar, { once: true, passive: true, capture: true }); });
  var espera = setInterval(function () { cargar(); if (cargado) clearInterval(espera); }, 3000);
})(window, document);
