/* Módulo Estadísticas del CMS: avisa una visita (sin cookies). */
(function () {
  try {
    if (navigator.webdriver || /bot|crawl|spider|headless/i.test(navigator.userAgent)) return;
    var d = new URLSearchParams({ p: location.pathname, r: document.referrer || '', s: location.search.slice(0, 200), w: String(screen.width || 0) });
    var u = '/cms/modulos/estadisticas/contar.php';
    if (!(navigator.sendBeacon && navigator.sendBeacon(u, d))) fetch(u, { method: 'POST', body: d, keepalive: true });
  } catch (e) {}
})();
