/* Módulo Estadísticas del CMS: páginas vistas, tiempo, clics de contacto y de reserva, de dónde vienen.
   Sin cookies ni IP: la persona se reconoce con un número al azar en su navegador (localStorage). Ver motor.php. */
(function () {
  try {
    var ls = window.localStorage, W = window, D = document;
    if (!ls || navigator.webdriver || ls.getItem('cms_nostats') || ls.getItem('sba_nostats')) return;
    /* San Blas: el contador viejo guardaba sba_*; se pasan para que la misma persona no cuente como nueva */
    ['v', 's', 'n', 't'].forEach(function (x) { if (!ls.getItem('cms_' + x) && ls.getItem('sba_' + x)) ls.setItem('cms_' + x, ls.getItem('sba_' + x)); });
    var URL_HIT = '/cms/modulos/estadisticas/contar.php', now = Date.now();
    var rid = function () { return Math.random().toString(36).slice(2, 10) + now.toString(36); };

    var v = ls.getItem('cms_v'), nuevo = 0;
    if (!v) { v = rid(); ls.setItem('cms_v', v); nuevo = 1; }

    /* una visita termina tras 30 minutos sin actividad (igual que Google Analytics) */
    var s = ls.getItem('cms_s'), ult = +ls.getItem('cms_t') || 0, n;
    if (!s || now - ult > 1800000) { s = rid(); ls.setItem('cms_s', s); n = 1; }
    else { n = (+ls.getItem('cms_n') || 0) + 1; }
    ls.setItem('cms_n', n); ls.setItem('cms_t', now);

    var send = function (o) {
      o.v = v; o.s = s; o.n = n; o.p = location.pathname;
      var body = JSON.stringify(o);
      if (navigator.sendBeacon && navigator.sendBeacon(URL_HIT, new Blob([body], { type: 'text/plain' }))) return;
      try { fetch(URL_HIT, { method: 'POST', body: body, keepalive: true }); } catch (e) {}
    };

    var q = {}, sp = new URLSearchParams(location.search);
    ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'ttclid'].forEach(function (k) {
      var x = sp.get(k); if (x) q[k] = x.slice(0, 120);
    });
    var ref = D.referrer || '';
    try { if (ref && new URL(ref).host === location.host) ref = ''; } catch (e) { ref = ''; }
    var tz = ''; try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
    /* id de Google Analytics (cookie _ga): Rezdy recibe el mismo por el _gl del link de reserva,
       y con eso se une cada venta de Rezdy con la visita que la origino (ver cms/modulos/estadisticas/venta.php) */
    var ga = (D.cookie.match(/(?:^|;\s*)_ga=GA\d\.\d\.(\d+\.\d+)/) || [])[1] || '';

    send({ t: 'pv', nv: nuevo, ti: (D.title || '').slice(0, 120), r: ref.slice(0, 300), u: q,
           w: screen.width || 0, l: (navigator.language || '').slice(0, 10), tz: tz, g: ga });

    /* el calendario abre Rezdy con window.open: avisa con esto (calendar/assets/calendar.js) */
    W.cmsEstadistica = W.sbaStatsEvent = function (k, h) { send({ t: 'ev', k: k, h: String(h || '').slice(0, 200), g: ga }); };

    /* tiempo mirando la pagina (solo cuenta con la pestana visible) */
    var visible = 0, desde = D.visibilityState === 'visible' ? Date.now() : 0, enviado = 0;
    var fin = function () {
      if (desde) { visible += Date.now() - desde; desde = 0; }
      if (visible > 500 && visible - enviado > 1000) { enviado = visible; send({ t: 'end', d: Math.round(visible) }); }
    };
    D.addEventListener('visibilitychange', function () {
      if (D.visibilityState === 'hidden') fin(); else { desde = Date.now(); ls.setItem('cms_t', Date.now()); }
    });
    W.addEventListener('pagehide', fin);

    /* clics de contacto y de reserva */
    D.addEventListener('click', function (e) {
      var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
      if (!a) return;
      var h = a.getAttribute('href') || '', k = '';
      if (/wa\.me|whatsapp\.com/i.test(h)) k = 'whatsapp';
      else if (/instagram\.com|ig\.me|^intent:/i.test(h)) k = 'instagram';
      else if (/^tel:/i.test(h)) k = 'phone';
      else if (/^mailto:/i.test(h)) k = 'email';
      else if (/rezdy\.com/i.test(h)) k = 'booking';
      else if (/book-calendar|calendar/i.test(h)) k = 'calendar';
      else if (/^https?:/i.test(h) && a.host !== location.host) k = 'outbound';
      if (k) send({ t: 'ev', k: k, h: h.slice(0, 200), g: ga });
    }, true);
    D.addEventListener('submit', function (e) {
      var f = e.target; send({ t: 'ev', k: 'form', h: (f && f.getAttribute('action') || '').slice(0, 200) });
    }, true);
  } catch (e) {}
})();
