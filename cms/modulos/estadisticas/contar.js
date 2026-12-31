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
    /* si el sitio ya tenía su propio número para cada persona (window.cmsPersona = { v: número, n: veces que entró }), se usa ese */
    var pr = W.cmsPersona || {}, pv = /^[a-z0-9]{6,24}$/.test(pr.v || '') ? pr.v : '';
    if (!v) { v = pv || rid(); ls.setItem('cms_v', v); nuevo = pr.n > 1 ? 0 : 1; }
    else if (pv && pv !== v) { v = pv; ls.setItem('cms_v', v); }
    if (pr.n > 1 && !ls.getItem('cms_ns')) ls.setItem('cms_ns', pr.n - 1);

    /* una visita termina tras 30 minutos sin actividad (igual que Google Analytics) */
    var s = ls.getItem('cms_s'), ult = +ls.getItem('cms_t') || 0, n;
    var ns = +ls.getItem('cms_ns') || 0;   /* cuántas veces entró; quien ya venía de antes de contarlas queda en 0 (no se sabe) */
    if (!s || now - ult > 1800000) { s = rid(); ls.setItem('cms_s', s); n = 1; if (ns || nuevo) ls.setItem('cms_ns', ++ns); }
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

    send({ t: 'pv', nv: nuevo, ns: ns, ti: (D.title || '').slice(0, 120), r: ref.slice(0, 300), u: q,
           w: screen.width || 0, l: (navigator.language || '').slice(0, 10), tz: tz, g: ga });

    /* Todo lo que hace la persona pasa por acá. El mismo toque dos veces en menos de un segundo cuenta una.
       "cms:evento" lo escucha el módulo Integraciones, para avisar a Google, Meta y demás. */
    var ultimo = '', cuando = 0;
    var evento = function (k, h, x) {
      h = String(h || '').replace(/\s+/g, ' ').trim().slice(0, 200);
      var t = Date.now(); if (ultimo === k + h && t - cuando < 800) return;
      ultimo = k + h; cuando = t;
      send(x ? { t: 'ev', k: k, h: h, x: x, g: ga } : { t: 'ev', k: k, h: h, g: ga });
      try { D.dispatchEvent(new CustomEvent('cms:evento', { detail: { k: k, h: h } })); } catch (e) {}
    };
    /* el calendario abre Rezdy con window.open: avisa con esto (calendar/assets/calendar.js).
       Acciones propias del sitio: cmsEstadistica('accion', 'tasacion_resultado', { barrio: 'Palermo' }) */
    W.cmsEstadistica = W.sbaStatsEvent = evento;

    /* tiempo mirando la pagina (solo cuenta con la pestana visible) */
    var hasta = 0, medir = function () {
      var alto = D.documentElement.scrollHeight - W.innerHeight;
      hasta = Math.max(hasta, alto > 20 ? Math.min(100, Math.round((W.scrollY || 0) * 100 / alto)) : 100);
    };
    W.addEventListener('scroll', medir, { passive: true });
    var visible = 0, desde = D.visibilityState === 'visible' ? Date.now() : 0, enviado = 0;
    var fin = function () {
      if (desde) { visible += Date.now() - desde; desde = 0; }
      if (visible > 500 && visible - enviado > 1000) { enviado = visible; medir(); send({ t: 'end', d: Math.round(visible), sc: hasta }); }
    };
    D.addEventListener('visibilitychange', function () {
      if (D.visibilityState === 'hidden') fin(); else { desde = Date.now(); ls.setItem('cms_t', Date.now()); }
    });
    W.addEventListener('pagehide', fin);

    /* texto del botón o link: data-evento (si el sitio quiere ponerle nombre), lo que dice, o la foto que tiene adentro */
    var texto = function (el) {
      var img = el.querySelector && el.querySelector('img[alt]');
      return (el.getAttribute('data-evento') || (el.innerText || '').trim() || el.getAttribute('aria-label') || el.getAttribute('title')
        || (/^(submit|button)$/.test(el.type) && el.value) || (img && img.alt) || '').slice(0, 80);
    };
    D.addEventListener('click', function (e) {
      var a = e.target && e.target.closest ? e.target.closest('a[href],button,[role="button"],input[type="submit"],input[type="button"],[data-evento]') : null;
      if (!a) return;
      var h = a.getAttribute('href') || '', k = '';
      if (/wa\.me|whatsapp\.com/i.test(h)) k = 'whatsapp';
      else if (/instagram\.com|ig\.me|^intent:/i.test(h)) k = 'instagram';
      else if (/^tel:/i.test(h)) k = 'phone';
      else if (/^mailto:/i.test(h)) k = 'email';
      else if (/rezdy\.com/i.test(h)) k = 'booking';
      else if (/\.(pdf|docx?|xlsx?|pptx?|zip|rar|csv|dwg|skp)(\?|#|$)/i.test(h)) { k = 'descarga'; h = h.split(/[?#]/)[0].split('/').pop(); }
      else if (/book-calendar|calendar/i.test(h)) k = 'calendar';
      else if (/^https?:/i.test(h) && a.host !== location.host) k = 'outbound';
      else { k = h && !/^(#|javascript:)/i.test(h) ? 'link' : 'boton'; h = texto(a); if (!h) return; }
      evento(k, h);
    }, true);
    D.addEventListener('submit', function (e) {
      var f = e.target, b = f && f.querySelector && f.querySelector('input[type="search"],input[name="q"],input[name="s"],input[name="buscar"]');
      if (b) evento('busqueda', String(b.value || '').toLowerCase().slice(0, 80));   /* un buscador no es un formulario de contacto */
      else evento('form', f && f.getAttribute('action'));
    }, true);
    /* un video cuenta si la persona lo puso: los de fondo arrancan solos (con autoplay o desde un programa) */
    var toque = 0;
    ['pointerdown', 'keydown'].forEach(function (t) { D.addEventListener(t, function () { toque = Date.now(); }, true); });
    D.addEventListener('play', function (e) {
      var x = e.target; if (!x || x.tagName !== 'VIDEO' || x.autoplay || x.cmsVisto || Date.now() - toque > 3000) return;
      x.cmsVisto = 1; evento('video', (x.currentSrc || '').split(/[?#]/)[0].split('/').pop());
    }, true);
    /* llegó al 75 % de la página (solo si hay que bajar para verlo) */
    var bajo = 0;
    W.addEventListener('scroll', function () {
      if (bajo) return;
      var alto = D.documentElement.scrollHeight, vista = W.innerHeight;
      if (alto > vista * 1.5 && (W.scrollY || 0) + vista >= alto * 0.75) { bajo = 1; evento('scroll', ''); }
    }, { passive: true });
  } catch (e) {}
})();
