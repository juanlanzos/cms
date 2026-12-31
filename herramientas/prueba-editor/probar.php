<?php
declare(strict_types=1);
/**
 * Prueba del editor literal, sin internet y sin tocar ningún sitio. Arma un sitio chiquito en una carpeta temporal.
 *   php herramientas/prueba-editor/probar.php            escribe en el archivo
 *   php herramientas/prueba-editor/probar.php git        guarda en un GitHub de mentira
 */
$_SERVER['SCRIPT_NAME'] = '/cms/api.php';
$modo = ($argv[1] ?? '') === 'git' ? 'git' : 'archivo';
$aca = __DIR__;
$tmp = sys_get_temp_dir() . '/prueba-editor-' . getmypid();
$sh = function (string $c): string { exec($c . ' 2>&1', $o, $r); if ($r) { fwrite(STDERR, "FALLÓ: $c\n" . implode("\n", $o) . "\n"); exit(1); } return implode("\n", $o); };
$sitio = $tmp . '/sitio';
mkdir($sitio . '/otra', 0755, true);
$pie = "    <footer class=\"pie\"><p>Tel. 123</p><a href=\"/\">Inicio</a></footer>\n";
$uno = <<<H
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Uno</title>
    <meta name="description" content="Vieja">
    <style>.a{background:url("x.svg")} /* <svg> nombrado */</style>
  </head>
<body>
  <main>
    <!-- Portada -->
    <section id="portada"><h1>Hola   <strong>mundo</strong> &amp; más</h1><p>Un párrafo sin cerrar
      <img src="/a.jpg" srcset="/a2.jpg 2x" alt='vieja'></section>
    <!-- blog:inicio -->
    <!-- Notas del blog -->
    <section class='notas'><ul><li>Uno<li>Dos<li>Tres</ul></section>
    <!-- blog:fin -->

    <section class="c"><svg viewBox="0 0 1 1"><a href="#"></a></svg><a href="/x" class="btn">Ver</a></section>
  </main>
$pie</body>
</html>

H;
file_put_contents($sitio . '/index.html', $uno);
file_put_contents($sitio . '/otra/index.html', "<!doctype html><html><head><title>Otra</title></head><body><main><h1>Otra</h1><p>Texto</p></main>\n$pie</body></html>");
$srv = null;
if ($modo === 'git') {
    $sh('cd ' . $sitio . ' && git init -q -b main && git add -A && git -c user.name=a -c user.email=a@a commit -qm inicio && git clone -q --bare . ' . $tmp . '/hub.git && git remote add origin ' . $tmp . '/hub.git && git fetch -q && git branch -q -u origin/main');
    $puerto = 20000 + getmypid() % 20000;
    $srv = proc_open(['php', '-S', '127.0.0.1:' . $puerto, $aca . '/github-falso.php'], [['pipe', 'r'], ['file', $tmp . '/hub.log', 'w'], ['file', $tmp . '/hub.log', 'a']], $x, null, ['GF_REPO' => $tmp . '/hub.git', 'GF_CARRERA' => $tmp . '/carrera.sh'] + getenv());
    register_shutdown_function(function () use ($srv) { proc_terminate($srv); });
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $puerto); $i++) usleep(100000);
}
$sh('cp -r ' . escapeshellarg(dirname($aca, 2) . '/cms') . ' ' . $sitio . '/cms && rm -rf ' . $sitio . '/cms/data ' . $sitio . '/cms/config.local.php');
file_put_contents($sitio . '/cms/config.php', '<?php return ' . var_export(['editor_html' => $modo === 'git' ? 'git' : true, 'git_repo' => 'a/b', 'git_branch' => 'main', 'git_token' => $modo === 'git' ? 'llave-de-prueba' : '',
    'git_api' => 'http://127.0.0.1:' . ($puerto ?? 0), 'indexnow_clave' => ''], true) . ';');
if ($modo === 'git') file_put_contents($sitio . '/.git/info/exclude', "cms/\n");
require $sitio . '/cms/lib.php';
require_once $sitio . '/cms/marco.php';
$mal = 0;
$ok = function (bool $b, string $q) use (&$mal): void { echo($b ? '  bien  ' : '  MAL   ') . $q . "\n"; if (!$b) $mal++; };
$leer = function (string $p = 'index.html') use ($modo, $tmp, $sh, $sitio): string {
    if ($modo === 'git') return (string) shell_exec('git -C ' . $tmp . '/hub.git show main:' . $p);
    return (string) file_get_contents($sitio . '/' . $p);
};
$renglones = fn(string $a, string $b): int => count(array_diff_assoc(explode("\n", $b), explode("\n", $a)));
$guardar = fn(array $c, string $m = '', string $p = 'index.html') => cms_lit_guardar_contenido($p, $c, $m ?: cms_lit_marca($p), 'prueba');

cms_scan();
$ok(count(cms_pages()) === 2 && !is_dir($sitio . '/cms/data/originals') || !glob($sitio . '/cms/data/originals/*'), 'encuentra las páginas sin guardar copias aparte');
$gid = cms_make_global('index.html', '1', 'Pie');

echo "Textos, links y fotos\n";
$guardar(['0.0.0' => ['texto' => 'Hola mundo & mucho más']]);
$ok($leer() === str_replace('&amp; más', '&amp; mucho más', $uno), 'cambia solo las palabras tocadas y conserva la negrita y los espacios');
$a = $leer();
$guardar(['0.2.0' => ['texto' => 'Entrar "ya"', 'enlace' => '/y?a=1&b=2']]);
$ok($leer() === str_replace('<a href="/x" class="btn">Ver</a>', '<a href="/y?a=1&amp;b=2" class="btn">Entrar "ya"</a>', $a), 'link y texto del botón');
file_put_contents($sitio . '/cms/uploads/foto.jpg', 'FOTO');
$a = $leer();
$guardar(['0.0.1.0' => ['imagen' => '/cms/uploads/foto.jpg', 'alt' => 'Nueva "foto"']]);
$ok($leer() === str_replace('<img src="/a.jpg" srcset="/a2.jpg 2x" alt=\'vieja\'>', '<img src="' . cms_site_url() . 'assets/subidas/foto.jpg" alt="Nueva &quot;foto&quot;">', $a), 'foto: queda fuera de cms/ y sin el tamaño viejo');
$ok($leer('assets/subidas/foto.jpg') === 'FOTO', 'la foto está en la carpeta del sitio');

echo "Estilos\n";
$a = $leer();
$antesAncho = $leer();
$guardar(['0.0.0' => ['ancho' => '940px']]);
$ok(str_contains($leer(), '{width:940px !important;max-width:100% !important}'), 'un ancho fijo no se sale de la pantalla en el celular');
$guardar(['0.0.0' => ['ancho' => '940px', 'ancho_max' => '500px']]);
$ok(str_contains($leer(), 'max-width:500px !important') && !str_contains($leer(), 'max-width:100%'), 'si se elige un ancho máximo, manda ese');
$guardar(['0.0.0' => []]);
$ok($leer() === $antesAncho, 'al sacar el ancho, la página queda como estaba');
$guardar(['0.0.0' => ['color' => '#ff0000', '@m' => ['tamano_letra' => 20]], '0.2' => ['visible' => false, 'animacion' => 'up', 'fondo_imagen' => '/x*/y</style>.jpg']]);
$b = $leer();
$ok(preg_match('#<h1 data-e="(\w+)">#', $b, $m) && str_contains($b, '[data-e="' . $m[1] . '"]{color:#ff0000 !important}') && str_contains($b, '@media (max-width:767px)'), 'color y tamaño en celular quedan en la página');
$c = cms_content('index.html');
$ok($c['0.0.0'] == ['color' => '#ff0000', '@m' => ['tamano_letra' => 20]] && $c['0.2']['fondo_imagen'] === '/x*/y</style>.jpg', 'el editor los vuelve a leer de la propia página');
$ok(substr_count($b, '</style>') === 2, 'un valor raro no corta la hoja de estilos');
$guardar([]);
$ok($leer() === $a, 'al sacarlos, la página vuelve a ser idéntica');

echo "Secciones\n";
$guardar(['0' => ['_items' => [['src' => 1, 'id' => ''], ['src' => 0, 'id' => ''], ['src' => 2, 'id' => '']]]]);
$b = $leer();
$ok(preg_match('#<main>\s*<!-- blog:inicio -->\s*<!-- Notas del blog -->\s*<section class=\'notas\'>.*?</section>\s*<!-- blog:fin -->\s*<!-- Portada -->\s*<section id="portada">#s', $b) === 1, 'al mover una sección viajan sus marcas');
$guardar(['0' => ['_items' => [['src' => 1, 'id' => ''], ['src' => 0, 'id' => ''], ['src' => 2, 'id' => '']]]]);
$ok($leer() === $a, 'al volver el orden, la página es idéntica');
$guardar(['0.1.0' => ['_items' => [['src' => 0, 'id' => ''], ['src' => 0, 'id' => 'k1'], ['src' => 2, 'id' => '']]], '0.1.0.0@k1' => ['texto' => 'Copia', 'color' => '#00ff00']]);
$ok(preg_match('#<ul><li>Uno<li data-e="\w+">Copia<li>Tres</ul>#', (string) preg_replace('/\n/', '', $leer())) === 1, 'duplicar, sacar y cambiar un renglón de una lista: ' . (preg_match('#<ul>.*?</ul>#s', $leer(), $m) ? $m[0] : '?'));
$guardar(['0.1.0' => ['_items' => [['src' => 0, 'id' => '']]]] + cms_content('index.html'));
$k = cms_insert_block('index.html', '<section class="nueva"><h2>Nueva</h2></section>', 0, null, 'prueba', ['src' => 0, 'id' => '']);
$ok($k === '0.1' && str_contains($leer(), '<section class="nueva"><h2>Nueva</h2></section>') && isset(cms_schema('index.html')['0.1.0']), 'bloque nuevo en su lugar, listo para editar (' . $k . ')');
$k = cms_insert_block('otra/index.html', '', null, ['index.html', '0.1'], 'prueba');
$ok(str_contains($leer('otra/index.html'), '<section class="nueva"><h2>Nueva</h2></section>'), 'copiar una sección a otra página');

echo "Pie en todas las páginas\n";
$n = $guardar(["g-$gid/0.0" => ['texto' => 'Tel. 456']]);
$ok($n === 1 && str_contains($leer(), 'Tel. 456') && str_contains($leer('otra/index.html'), 'Tel. 456'), 'se cambia una vez y queda escrito en las dos');
cms_set_module_pages($gid, ['otra/index.html' => false], 'prueba');
$ok(cms_hidden_modules('otra/index.html') === [$gid] && cms_hidden_modules('index.html') === [], 'se puede ocultar en una sola página');

echo "Metadatos y código\n";
$a = $leer();
cms_lit_meta(['index.html' => ['title' => 'Título <nuevo>', 'description' => 'Otra', 'og_image' => 'https://x/y.jpg']], 'prueba');
$ok(str_contains($leer(), '<title>Título &lt;nuevo&gt;</title>') && str_contains($leer(), '<meta name="description" content="Otra">') && str_contains($leer(), 'og:image'), 'título, descripción y foto');
$a = $leer();
cms_save_site_code('<script>1</script>', ''); cms_lit_codigo('prueba');
cms_save_site_code('<script>2</script>', ''); cms_lit_codigo('prueba');
$ok(substr_count($leer(), 'cms:codigo-head -->') === 2 && str_contains($leer(), '<script>2</script>') && !str_contains($leer(), '<script>1</script>'), 'el código del sitio se reemplaza, no se suma');
cms_save_site_code('', ''); cms_lit_codigo('prueba');
$ok($leer() === $a, 'y al sacarlo la página queda igual que antes');

echo "Variables\n";
cms_modulo_cambiar('variables', true, 'prueba');
require_once $sitio . '/cms/modulos/variables/variables.php';
cms_variables_guardar([['nombre' => 'precio', 'valor' => '$635'], ['nombre' => 'tel', 'valor' => '+54 9']]);
$guardar(['0.0.1' => ['texto' => 'Sale {{precio}} hoy'], '0.3.0' => ['enlace' => 'tel:{{tel}}']] + cms_content('index.html'));
$ok(str_contains($leer(), 'Sale <span data-v="precio">$635</span><!--/v--> hoy') && str_contains($leer(), 'href="tel:+54%209" ') , 'el valor queda escrito en la página');
$ok(!str_contains(strip_tags($leer()), '{{'), 'nunca se ve {{…}} en el sitio');

echo "Páginas\n";
$p = cms_create_page('index.html', 'Página $1 nueva', 'nueva-pagina', 'prueba', true);
$ok($p === 'nueva-pagina.html' || $p === 'nueva-pagina/index.html', 'crear una en borrador (' . $p . ')');
$ok(!is_file($sitio . '/' . $p) && trim($leer('index.html')) !== '', 'el borrador no está publicado');
$guardar(['0.0' => ['color' => '#123456']], '', $p);
cms_set_draft($p, false, 'prueba');
$ok(str_contains($leer($p), '#123456') && str_contains($leer($p), '<title>Página $1 nueva</title>'), 'al activarla sale con lo editado');
if ($modo === 'git') { cms_scan(); $ok(isset(cms_pages()[$p]), 'no se pierde mientras llega al sitio'); }
cms_delete_page($p, 'prueba');
$ok(!isset(cms_pages()[$p]) && ($modo === 'git' ? trim($sh('git -C ' . $tmp . '/hub.git ls-tree --name-only -r main | grep -c nueva-pagina || true')) === '0' : !is_file($sitio . '/' . $p)), 'borrarla');

echo "Volver atrás\n";
$a = $leer();
$guardar(['0.0.0' => ['texto' => 'Me equivoqué']] + cms_content('index.html'));
cms_lit_volver('index.html', cms_lit_versiones('index.html')[0]['id'], 'prueba');
$ok($leer() === $a, 'la versión anterior vuelve idéntica');

echo "Bloques guardados y borradores\n";
$a = $leer();
$m = cms_lit_marca('index.html');
$c = cms_lit_contenido(cms_lit_leer('index.html'));
$kBoton = '';
foreach (cms_lit_abrir($a)['map'] as $k => $i) if (str_contains($x = cms_lit_fuente(cms_lit_abrir($a), $i), 'class="btn"') && str_starts_with($x, '<a')) { $kBoton = (string) $k; break; }
$b = cms_bloque_guardar('index.html', $kBoton, 'Botón', [$kBoton => ['texto' => 'Guardado', 'color' => '#00ff00']] + $c, $m, 'prueba');
$ok($leer() === $a && str_contains($b['html'], '>Guardado</a>') && count($b['reglas']) === 1 && !str_contains($b['html'], 'data-cms') && !$b['seccion'], 'guardar un bloque lleva lo no publicado y no toca la página');
$o = $leer('otra/index.html');
$kP = '';
foreach (cms_lit_abrir($o)['map'] as $k => $i) if (cms_lit_fuente(cms_lit_abrir($o), $i) === '<p>Texto</p>') $kP = (string) $k;
cms_lit_insertar('otra/index.html', '', null, null, 'prueba', null, cms_bloque_buscar($b['id']), $kP);
$ok(preg_match('#<p>Texto</p>\s*<a href="[^"]*" class="btn"[^>]* data-e="(\w+)">Guardado</a>#', $leer('otra/index.html'), $x) === 1 && str_contains($leer('otra/index.html'), '[data-e="' . $x[1] . '"]{color:#00ff00'), 'se pone en otra página, al lado de la parte elegida y con su estilo');
$s = cms_bloque_guardar('index.html', cms_sections_key('index.html') . '.0', 'Portada', $c, $m, 'prueba');
$ok($s['seccion'] && !str_contains($s['html'], 'id="portada"'), 'una sección entera, sin repetir su id');
$ok(cms_lit_rutas('<img src="img/a.jpg" srcset="img/a.jpg 1x, ../b.jpg 2x">', 'blog/x/index.html') === '<img src="' . cms_site_url() . 'blog/x/img/a.jpg" srcset="' . cms_site_url() . 'blog/x/img/a.jpg 1x, ' . cms_site_url() . 'blog/b.jpg 2x">', 'las fotos con dirección relativa sirven en otra carpeta');
cms_lit_insertar('otra/index.html', '', null, null, 'prueba', null, cms_bloque_buscar($s['id']));
$ok(substr_count($leer('otra/index.html'), '<h1') === 1 && preg_match('#<h2>.*</h2>#', $leer('otra/index.html')) === 1, 'nunca quedan dos títulos principales en una página');
try { cms_lit_lugar(cms_lit_abrir($a), 'g-' . $gid . '/0.0', 'a'); $ok(false, 'dejó poner en el pie'); } catch (RuntimeException $e) { $ok(true, 'en el menú y el pie no se ponen'); }
$kH = '0.0.0';
$d = cms_borrador_guardar('index.html', [$kH => ['texto' => 'Título en borrador']] + $c, [], $m, 'prueba');
$t = substr($d['link'], -32);
$h = cms_borrador_html(cms_borrador_por_token($t));
$ok($leer() === $a && str_contains($h, 'Título en borrador') && str_contains($h, 'noindex') && str_contains($h, '<base '), 'guardar sin publicar: el link lo muestra y la página no cambia');
$ok(cms_borrador_guardar('index.html', [$kH => ['texto' => 'Título dos']] + $c, [], $m, 'prueba')['link'] === $d['link'], 'guardar de nuevo mantiene el link');
$ok(cms_borrador_por_token(str_repeat('0', 32)) === null && cms_borrador_por_token('../x') === null, 'un link inventado no muestra nada');
$guardar(['0.3.0' => ['texto' => 'Otro tocó esto']] + $c);
$x = cms_borrador_abrir('index.html');
$ok($x['content'][$kH]['texto'] === 'Título dos' && $x['marca'] === cms_lit_marca('index.html'), 'si la página cambió en otra parte, se puede seguir');
$guardar(['0.0.0' => ['texto' => 'Otro título']] + $c);
try { cms_borrador_abrir('index.html'); $ok(false, 'no avisó'); } catch (CmsConflicto $e) { $ok(true, 'si tocaron lo mismo, avisa'); }
$ok(str_contains(cms_borrador_html(cms_borrador_por_token($t)), 'Título dos'), 'y el link sigue mostrando el borrador');
cms_borrador_borrar('index.html');
$ok(cms_borrador_por_token($t) === null, 'borrado: el link deja de andar');

echo "Dos personas a la vez\n";
$marca = cms_lit_marca('index.html');
$guardar(['0.0.0' => ['texto' => 'Cambio de Ana']] + cms_content('index.html'));
$guardar(['0.3.0' => ['texto' => 'Cambio de Beto']] + cms_lit_contenido(cms_lit_marcada($marca, '')), $marca);
$ok(str_contains($leer(), 'Cambio de Ana') && str_contains($leer(), 'Cambio de Beto'), 'los dos cambios quedan');
$a = $leer();
try { $guardar(['0.0.0' => ['texto' => 'Pisa a Ana']], $marca); $ok(false, 'no avisó'); } catch (CmsConflicto $e) { $ok($leer() === $a, 'si tocaron lo mismo, avisa y no pisa'); }

if ($modo === 'git') {
    echo "GitHub\n";
    $ok(trim($sh('git -C ' . $sitio . ' status --porcelain')) === '', 'el servidor queda limpio: nada escrito sin guardar en GitHub');
    $ok(count(cms_lit_pendientes()) === 2, 'mientras tanto el panel muestra lo recién guardado');
    $sh('git -C ' . $sitio . ' pull -q --ff-only');
    $ok(file_get_contents($sitio . '/index.html') === $leer() && cms_lit_pendientes() === [], 'la publicación de siempre lo trae');
    /* otro programa (el blog diario) sube un cambio en la misma página y el servidor todavía no lo tiene */
    $otro = 'rm -rf ' . $tmp . '/otro; git clone -q ' . $tmp . '/hub.git ' . $tmp . '/otro && cd ' . $tmp . '/otro && sed -i "s/<li>Uno/<li>Nota del día/" index.html && sed -i "s#<main>#<main><div class=\"aviso\">Aviso</div>#" index.html && git -c user.name=b -c user.email=b@b commit -qam blog && git push -q';
    $sh($otro);
    $guardar(['0.0.0' => ['texto' => 'Después del blog']]);
    $ok(str_contains($leer(), 'Nota del día') && str_contains($leer(), '<div class="aviso">') && str_contains($leer(), '<h1>Después del blog'), 'no pisa lo que subió otro programa, aunque haya corrido las partes de lugar');
    $sh('git -C ' . $sitio . ' pull -q --ff-only');
    file_put_contents($tmp . '/carrera.sh', str_replace(['Nota del día', '<li>Uno'], ['Nota dos', '<li>Nota del día'], preg_replace('/ && sed -i "s#<main>.*?index.html/', '', $otro)));
    $guardar(['0.4.0' => ['texto' => 'Justo a la vez']] + cms_content('index.html'));
    $ok(str_contains($leer(), 'Nota dos') && str_contains($leer(), 'Justo a la vez'), 'si alguien sube algo en el mismo segundo, reintenta y quedan los dos');
}

echo "Sacar el editor\n";
if ($modo === 'git') $sh('git -C ' . $sitio . ' pull -q --ff-only');
$h = array_map(fn($p) => sha1_file($sitio . '/' . $p), ['index.html', 'otra/index.html']);
$ok(cms_modulo_instalado('editorVisual'), 'un sitio que ya usaba el editor lo tiene instalado');
cms_modulo_cambiar('editorVisual', false, 'prueba');
$ok(!cms_editor_prendido() && array_map(fn($p) => sha1_file($sitio . '/' . $p), ['index.html', 'otra/index.html']) === $h, 'desinstalado: las páginas quedan idénticas');
$ok(!in_array('editor', array_column(cms_panel_secciones(['role' => 'super']), 'id'), true), 'desaparece del menú del panel');
cms_modulo_cambiar('editorVisual', true, 'prueba');
$ok(cms_editor_prendido() && cms_content('index.html') !== null, 'se vuelve a instalar y sigue donde estaba');
$sh('rm -rf ' . $sitio . '/cms');
$ok(array_map(fn($p) => sha1_file($sitio . '/' . $p), ['index.html', 'otra/index.html']) === $h && !preg_match('#["\'(]/?cms/#', (string) file_get_contents($sitio . '/index.html')), 'aunque se borre toda la carpeta cms/, y no hay nada en la página que dependa de ella');
if ($mal) echo "\n$mal mal. Carpeta: $tmp\n"; else { $sh('rm -rf ' . $tmp); echo "\nTodo bien.\n"; }
exit($mal ? 1 : 0);
