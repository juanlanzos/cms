/**
 * Prueba de UX/UI del panel del CMS.
 * Correr en la consola del panel (cms/), en el Editor visual, con un admin principal,
 * sobre una COPIA LOCAL del sitio: cambia contenido y publica.
 * Devuelve una tabla { prueba: 'OK' | 'FALLA: ...' }.
 */
(async function () {
  var R = {};
  var wait = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
  var F = document.getElementById('frame');
  var W = function () { return F.contentWindow; };
  var D = function () { return F.contentDocument; };
  var side = document.getElementById('side');
  window.confirm = function () { return true; };
  async function t(nombre, fn) {
    try { var r = await fn(); R[nombre] = r === true ? 'OK' : 'FALLA: ' + r; }
    catch (e) { R[nombre] = 'FALLA: ' + e.message; }
  }
  function px(el, p) { return W().getComputedStyle(el)[p]; }
  function sel() { return D().querySelector('[data-cms-sel]'); }
  function campo(re) { return Array.prototype.find.call(side.querySelectorAll('.field'), function (x) { return re.test(x.querySelector('span').textContent); }); }
  function tab(nombre) { var b = Array.prototype.find.call(side.querySelectorAll('.tabs button, [class*=tab] button'), function (x) { return x.textContent.indexOf(nombre) >= 0; }); if (b) b.click(); return !!b; }
  async function elegir(el) { W().postMessage({ cms: 1, cmd: 'select', k: el.getAttribute('data-cms-k'), tell: true }, location.origin); await wait(400); }
  async function clic(el) {
    el.scrollIntoView({ block: 'center' }); await wait(200);
    var r = el.getBoundingClientRect();
    el.dispatchEvent(new (W().MouseEvent)('click', { bubbles: true, cancelable: true, clientX: r.left + r.width / 2, clientY: r.top + Math.min(r.height / 2, 20), detail: 1, view: W() }));
    await wait(500);
  }
  async function tecla(k, target) { (target || D()).dispatchEvent(new KeyboardEvent('keydown', { key: k, bubbles: true, cancelable: true })); await wait(400); }
  async function disp(d) { document.querySelector('#devSeg [data-dev="' + d + '"]').click(); await wait(1000); }

  await t('01 Panel carga listo para editar, sin modos', function () { return !!side.querySelector('.intro') && !document.getElementById('modeSeg') || 'sin intro o con modos'; });
  await t('02 Accesibilidad: todos los controles tienen nombre', function () {
    var malos = Array.prototype.filter.call(document.querySelectorAll('button, a[href], input, select, textarea'), function (e) {
      if (e.offsetParent === null) return false;
      var n = (e.getAttribute('aria-label') || e.textContent || '').trim();
      return !/[a-záéíóúñ0-9]/i.test(n) && !(e.labels && e.labels.length);
    });
    return !malos.length || malos.length + ' sin nombre: ' + malos[0].outerHTML.slice(0, 60);
  });
  await t('03 Accesibilidad: roles y aria-pressed', function () {
    return document.querySelector('header.top').getAttribute('role') === 'toolbar' && side.getAttribute('role') === 'region' &&
      document.querySelector('#devSeg [aria-pressed="true"]') !== null && document.getElementById('toast').getAttribute('aria-live') === 'polite' || 'faltan roles';
  });

  var titulo = D().querySelector('h1[data-cms-on], h2[data-cms-on]');
  await t('04 Elegir parte: pestañas Contenido / Estilo / Avanzado', async function () {
    await elegir(titulo);
    var txt = side.textContent;
    return (sel() === titulo && /Contenido/.test(txt) && /Estilo/.test(txt) && /Avanzado/.test(txt)) || 'no abrió el editor';
  });
  await t('05 Espaciado en rem con 🔗 (4 lados)', async function () {
    tab('Avanzado');
    var f = campo(/padding/); var box = f.querySelector('.box4');
    var s = box.querySelector('select'); s.value = 'rem'; s.dispatchEvent(new Event('change', { bubbles: true }));
    var lnk = box.querySelector('.boxlink'); if (!lnk.classList.contains('on')) lnk.click();
    var i = box.querySelector('input'); i.value = '2'; i.dispatchEvent(new Event('input', { bubbles: true }));
    await wait(300);
    var ok = ['paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft'].every(function (p) { return px(titulo, p) === '32px'; });
    return ok || 'padding ' + px(titulo, 'paddingTop') + ' / ' + px(titulo, 'paddingLeft');
  });
  await t('06 Ancho en % con selector de unidad', async function () {
    tab('Estilo');
    var f = campo(/^Ancho$/); var u = f.querySelector('select.unit'); u.value = '%'; u.dispatchEvent(new Event('change', { bubbles: true }));
    var n = f.querySelector('input[type=number]'); n.value = '50'; n.dispatchEvent(new Event('change', { bubbles: true }));
    await wait(300);
    var ancho = parseFloat(px(titulo, 'width')), padre = titulo.parentElement.getBoundingClientRect().width;
    return Math.abs(ancho - padre / 2) < 3 || 'ancho ' + ancho + ' de ' + padre;
  });
  await t('07 Filtro en una imagen: blanco y negro', async function () {
    var img = D().querySelector('img[data-cms-on]'); if (!img) return 'sin imagen habilitada';
    await elegir(img); tab('Estilo');
    var f = campo(/blanco y negro|gris/i); var n = f.querySelector('input[type=number]'); n.value = '100'; n.dispatchEvent(new Event('change', { bubbles: true }));
    await wait(300);
    var ok = /grayscale\(1\)|grayscale\(100%\)/.test(px(img, 'filter')) || px(img, 'filter');
    await elegir(titulo);
    return ok;
  });
  await t('08 Animación al aparecer genera la regla', async function () {
    tab('Avanzado');
    var f = campo(/^Animación$|Animación al aparecer|Efecto de entrada/i) || campo(/Animaci/);
    var s = f.querySelector('select'); s.value = 'up'; s.dispatchEvent(new Event('change', { bubbles: true }));
    await wait(300);
    return /animation:cms-a-up/.test(D().getElementById('cms-css').textContent) || 'sin regla';
  });
  await t('09 Borrador local guardado', function () {
    return Object.keys(localStorage).some(function (k) { return k.indexOf('cmsDraft:') === 0; }) || 'sin borrador';
  });
  await t('10 Deshacer (botón ↶) vuelve atrás', async function () {
    var antes = px(titulo, 'animationName');
    await wait(800); document.getElementById('btnUndo').click(); await wait(3000);
    return !/animation:cms-a-up/.test(D().getElementById('cms-css').textContent) || 'la animación sigue';
  });

  /* una parte que nadie habilitó: el admin principal la edita igual */
  var libre = Array.prototype.find.call(D().querySelectorAll('[data-cms-k]:not([data-cms-on])'), function (e) {
    var r = e.getBoundingClientRect(); return r.width > 40 && r.height > 20 && !e.closest('#siteMenu') && e.tagName !== 'HEADER';
  });
  await t('11 Clic en cualquier parte abre su editor, sin habilitarla', async function () {
    if (!libre) return true;
    await elegir(libre);
    return (sel() === libre && !side.querySelector('.card.locked') && !!side.querySelector('.tabs')) || 'no abrió el editor';
  });
  await t('12 El menú de la izquierda se pliega y se despliega', async function () {
    var b = document.querySelector('.pplegar'), m = document.querySelector('.pmenu'), antes = m.offsetWidth;
    b.click(); await wait(400); var plegado = m.offsetWidth;
    document.querySelector('.pplegar').click(); await wait(400);
    return (plegado < antes && document.querySelector('.pmenu').offsetWidth === antes) || antes + ' / ' + plegado;
  });
  await t('12b Abrir una categoría del menú cierra las otras', async function () {
    var g = document.querySelectorAll('.pmenu .pgrupo'), otra = g[g.length - 1];
    otra.click(); await wait(100);
    var abiertas = document.querySelectorAll('.pmenu .pgrupo[aria-expanded=true]');
    return (abiertas.length === 1 && abiertas[0] === otra && otra.nextElementSibling.offsetHeight > 0 && !g[0].nextElementSibling.offsetHeight) || 'abiertas: ' + abiertas.length;
  });
  await t('13 Esc suelta la parte', async function () { await tecla('Escape'); return !sel() || 'sigue elegida'; });

  var menuLink = D().querySelector('#siteMenu a[data-cms-on]');
  await t('14 Elegir algo del menú cerrado lo abre solo', async function () {
    if (!menuLink) return 'sin menú';
    await elegir(menuLink); await wait(400);
    return D().getElementById('siteMenu').getAttribute('aria-hidden') === 'false' || 'menú cerrado';
  });
  await t('15 Flecha ↓ pasa a la parte vecina', async function () {
    var a = sel(); await tecla('ArrowDown'); return (sel() && sel() !== a) || 'no se movió';
  });
  await t('16 Botón ✕ del sitio cierra el menú con un clic', async function () {
    var x = D().getElementById('menuClose'); if (!x) return 'sin ✕';
    await clic(x); await wait(400);
    return D().getElementById('siteMenu').getAttribute('aria-hidden') === 'true' || 'sigue abierto';
  });
  await t('17 Botón ☰ del sitio abre el menú con un clic', async function () {
    var b = D().getElementById('menuOpen'); await clic(b); await wait(400);
    var ok = D().getElementById('siteMenu').getAttribute('aria-hidden') === 'false';
    await clic(D().getElementById('menuClose'));
    return ok || 'no abrió';
  });
  await t('18 Supr esconde la parte y Ctrl+Z la devuelve', async function () {
    titulo = D().querySelector('[data-cms-k="' + titulo.getAttribute('data-cms-k') + '"]');
    await elegir(titulo); await tecla('Delete'); await wait(400);
    var oculto = px(titulo, 'display') === 'none';
    document.getElementById('btnUndo').click(); await wait(3000);
    var t2 = D().querySelector('[data-cms-k="' + titulo.getAttribute('data-cms-k') + '"]');
    return (oculto && px(t2, 'display') !== 'none') || 'oculto=' + oculto;
  });

  titulo = D().querySelector('[data-cms-k="' + titulo.getAttribute('data-cms-k') + '"]');
  await t('19 Tablet: estilo propio sin tocar compu; celular lo hereda', async function () {
    await elegir(titulo);
    var desk = px(titulo, 'fontSize');
    await disp('t'); tab('Estilo');
    var f = campo(/Tamaño de letra/); var n = f.querySelector('input[type=number]'); n.value = '31'; n.dispatchEvent(new Event('change', { bubbles: true }));
    await wait(300);
    var tab_ = px(titulo, 'fontSize');
    await disp('d'); var desk2 = px(titulo, 'fontSize');
    await disp('m'); var mob = px(titulo, 'fontSize');
    await disp('d');
    return (tab_ === '31px' && desk2 === desk && mob === '31px') || [desk, tab_, desk2, mob].join(' / ');
  });
  await t('20 Módulos muestra el encabezado y el pie comunes', async function () {
    document.getElementById('btnModules').click(); await wait(600);
    var ok = side.querySelectorAll('button').length && /Encabezado|Pie de página|Menú/.test(side.textContent);
    document.getElementById('btnModules').click(); await wait(300);
    return !!ok || 'vacío';
  });
  console.table(R);
  return R;
})();
