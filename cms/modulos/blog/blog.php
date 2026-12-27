<?php
declare(strict_types=1);
/**
 * Módulo Blog del CMS (nació del blog de San Blas Adventures): notas sin base de datos, un JSON por nota y un
 * índice liviano para el listado.
 *
 * config.php → 'blog' => [
 *     'datos'  => 'blog/data',     carpeta de las notas, relativa al sitio (por defecto cms/data/blog)
 *     'ruta'   => '/blog/',        dirección pública del listado; cada nota en <ruta><slug>/
 *     'plantilla' => 'index.html', página del sitio de la que se toman encabezado y pie (sitios en HTML)
 *     'por_pagina' => 9,
 * ]
 * Formato de cada nota (igual al de San Blas): slug, title, seo_title, status (publish|draft), date, modified,
 * excerpt, tags [{name, slug}], image {file, w, h, alt}, content (HTML).
 */

require_once dirname(__DIR__, 2) . '/lib.php';

function cms_blog_config(): array
{
    $c = (array) (cms_config()['blog'] ?? []);
    return [
        'datos' => trim((string) ($c['datos'] ?? ''), '/'),
        'ruta' => '/' . trim((string) ($c['ruta'] ?? 'blog'), '/') . '/',
        'plantilla' => (string) ($c['plantilla'] ?? 'index.html'),
        'por_pagina' => max(1, (int) ($c['por_pagina'] ?? 9)),
    ];
}

function cms_blog_dir(): string
{
    $d = cms_blog_config()['datos'];
    $dir = $d !== '' ? cms_site_dir() . '/' . $d : cms_data('blog');
    if (!is_dir($dir . '/posts')) @mkdir($dir . '/posts', 0755, true);
    return $dir;
}

function cms_blog_slug(string $s): string
{
    $s = strtolower(trim(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}

function cms_blog_url(string $slug = ''): string
{
    return cms_blog_config()['ruta'] . ($slug !== '' ? $slug . '/' : '');
}

function cms_blog_indice(): array
{
    $d = cms_read_json(cms_blog_dir() . '/index.json', []);
    return isset($d['posts']) && is_array($d['posts']) ? $d : ['generated' => null, 'count' => 0, 'posts' => []];
}

function cms_blog_nota(string $slug): ?array
{
    $slug = cms_blog_slug($slug);
    if ($slug === '') return null;
    $f = cms_blog_dir() . '/posts/' . $slug . '.json';
    $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($d) ? $d : null;
}

/** Guarda (con copia de la versión anterior) y rehace el índice. */
function cms_blog_guardar_nota(array $nota): void
{
    $slug = cms_blog_slug((string) ($nota['slug'] ?? ''));
    if ($slug === '') throw new InvalidArgumentException('Falta la dirección de la nota');
    $nota['slug'] = $slug;
    $f = cms_blog_dir() . '/posts/' . $slug . '.json';
    if (is_file($f)) {
        $bdir = cms_data('backups/blog');
        copy($f, $bdir . '/' . $slug . '-' . gmdate('Ymd-His') . '.json');
        $todas = (array) glob($bdir . '/' . $slug . '-*.json');
        sort($todas);
        while (count($todas) > 10) @unlink((string) array_shift($todas));
    }
    file_put_contents($f, json_encode($nota, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
    cms_touch_abs($f);
    cms_blog_rehacer_indice();
}

/** Borrar = la nota pasa a cms/data/backups/blog (se puede recuperar). */
function cms_blog_borrar_nota(string $slug): bool
{
    $slug = cms_blog_slug($slug);
    $f = cms_blog_dir() . '/posts/' . $slug . '.json';
    if ($slug === '' || !is_file($f)) return false;
    rename($f, cms_data('backups/blog') . '/' . $slug . '-borrada-' . gmdate('Ymd-His') . '.json');
    cms_touch_abs($f);
    cms_blog_rehacer_indice();
    return true;
}

function cms_blog_rehacer_indice(): void
{
    $notas = [];
    foreach (glob(cms_blog_dir() . '/posts/*.json') ?: [] as $f) {
        $d = json_decode((string) file_get_contents($f), true);
        if (!is_array($d) || empty($d['slug'])) continue;
        unset($d['content']);
        $notas[] = $d;
    }
    usort($notas, fn($a, $b) => strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));
    $f = cms_blog_dir() . '/index.json';
    file_put_contents($f, json_encode(['generated' => gmdate('c'), 'count' => count($notas), 'posts' => $notas],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
    cms_touch_abs($f);
    @unlink(cms_data('robots') . '/paginas.json');   // el sitemap se rehace con la nota nueva
}

/** Solo las publicadas (y con fecha que ya llegó), más nueva primero. */
function cms_blog_publicadas(): array
{
    $ahora = gmdate('c');
    return array_values(array_filter(cms_blog_indice()['posts'],
        fn($p) => ($p['status'] ?? 'publish') === 'publish' && (string) ($p['date'] ?? '') <= $ahora));
}

/** Dirección de la imagen de una nota (acepta "assets/img/x.jpg", "/cms/uploads/x.jpg" o https://…). */
function cms_blog_imagen(?array $nota): string
{
    $f = (string) ($nota['image']['file'] ?? '');
    if ($f === '') return '';
    return preg_match('#^(https?:)?//|^/#', $f) ? $f : '/' . $f;
}

/** Sitios que se pueden mostrar dentro de una nota (video, audio, mapa). */
function cms_blog_iframe_ok(string $etiqueta): bool
{
    if (!preg_match('#\ssrc\s*=\s*(["\'])(.*?)\1#is', $etiqueta, $m)) return false;
    $u = html_entity_decode(trim($m[2]), ENT_QUOTES, 'UTF-8');
    if (!preg_match('#^(?:https?:)?//([a-z0-9.\-]+)(/[^\s]*)?$#i', $u, $p)) return false;
    $host = strtolower($p[1]);
    if (in_array($host, ['www.google.com', 'google.com', 'maps.google.com'], true)) return str_starts_with($p[2] ?? '', '/maps');
    return in_array($host, ['www.youtube.com', 'youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com', 'player.vimeo.com', 'open.spotify.com'], true);
}

/** HTML de la nota limpio, como se guarda: sin comentarios de WordPress, sin scripts ni eventos. */
function cms_blog_limpiar(string $html): string
{
    $html = (string) preg_replace('/<!--\s*\/?(wp:|\/wp:|kg-card).*?-->/s', '', $html);
    $html = (string) preg_replace('#<script\b[^>]*>.*?</script\s*>|<script\b[^>]*>#is', '', $html);
    $html = (string) preg_replace_callback('#(<iframe\b[^>]*>)(.*?</iframe\s*>)?#is', fn($m) => cms_blog_iframe_ok($m[1]) ? $m[0] : '', $html);
    $html = (string) preg_replace('#[\s/]on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
    return (string) preg_replace('#(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2#i', '$1="#"', $html);
}

/** HTML de la nota listo para mostrar. Si usa piezas del editor (foto con tamaño, galería, botón…) lleva sus estilos. */
function cms_blog_contenido(string $html): string
{
    return cms_blog_estilos($html) . cms_blog_limpiar($html);
}

/** Estilos de las piezas del editor (notas.css), solo si la nota las usa. Un sitio con su propia vista puede llamarla. */
function cms_blog_estilos(string $html): string
{
    if (!preg_match('/class="[^"]*\bnota-/', $html)) return '';
    $css = (string) @file_get_contents(__DIR__ . '/notas.css');
    return '<style>' . trim((string) preg_replace(['#/\*.*?\*/#s', '/\s*\n\s*/'], ['', ''], $css)) . '</style>';
}

/** Versiones anteriores de una nota (las 10 últimas): [{version, fecha}], la más nueva primero. */
function cms_blog_versiones(string $slug): array
{
    $slug = cms_blog_slug($slug);
    $o = [];
    foreach (glob(cms_data('backups/blog') . '/' . $slug . '-*.json') ?: [] as $f) {
        if (preg_match('/^' . preg_quote($slug, '/') . '-(\d{8}-\d{6})\.json$/', basename($f), $m)) $o[] = ['version' => $m[1], 'fecha' => gmdate('c', (int) strtotime(str_replace('-', ' ', $m[1]) . ' UTC'))];
    }
    return array_reverse($o);
}

function cms_blog_version(string $slug, string $version): ?array
{
    $slug = cms_blog_slug($slug);
    if ($slug === '' || !preg_match('/^\d{8}-\d{6}$/', $version)) return null;
    return cms_read_json(cms_data('backups/blog') . '/' . $slug . '-' . $version . '.json', []) ?: null;
}

function cms_blog_fecha(?string $iso, string $idioma = ''): string
{
    $t = $iso ? strtotime($iso) : false;
    if (!$t) return '';
    if ($idioma === 'es') {
        $m = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return date('j', $t) . ' de ' . $m[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
    }
    return date('F j, Y', $t);
}

/** Arma una nota desde lo que manda el panel (misma lógica que el panel de San Blas). */
function cms_blog_desde_panel(array $in, ?array $antes): array
{
    $titulo = trim(strip_tags((string) ($in['title'] ?? '')));
    if ($titulo === '') throw new InvalidArgumentException('Falta el título');
    $slug = cms_blog_slug((string) ($in['slug'] ?? '')) ?: cms_blog_slug($titulo);
    if ($slug === '') throw new InvalidArgumentException('No se pudo armar la dirección de la nota');
    $tags = [];
    foreach (preg_split('/\s*,\s*/', (string) ($in['tags'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $t) {
        $tags[] = ['name' => mb_substr(strip_tags($t), 0, 60), 'slug' => cms_blog_slug($t)];
    }
    $dia = trim((string) ($in['date'] ?? ''));
    /* mismo día que antes: se deja la hora que tenía (el panel solo manda el día) */
    $ts = $dia !== '' && $antes && str_starts_with((string) ($antes['date'] ?? ''), $dia) ? strtotime((string) $antes['date'])
        : ($dia !== '' ? strtotime($dia . (strlen($dia) === 10 ? ' 12:00:00' : '')) : false);
    $img = null;
    $file = trim((string) ($in['image_file'] ?? ''));
    if ($file !== '') {
        $img = ($antes['image'] ?? null) && ($antes['image']['file'] ?? '') === $file ? $antes['image'] : ['file' => $file, 'w' => 0, 'h' => 0];
        $abs = cms_site_dir() . '/' . ltrim(rawurldecode($file), '/');
        if (empty($img['w']) && is_file($abs) && ($sz = @getimagesize($abs))) { $img['w'] = (int) $sz[0]; $img['h'] = (int) $sz[1]; }
        $img['alt'] = trim(strip_tags((string) ($in['image_alt'] ?? '')));
    }
    return [
        'id' => $antes['id'] ?? 0,
        'slug' => $slug,
        'title' => $titulo,
        'seo_title' => array_key_exists('seo_title', $in) ? trim(strip_tags((string) $in['seo_title'])) : (string) ($antes['seo_title'] ?? ''),
        'status' => ($in['status'] ?? 'publish') === 'draft' ? 'draft' : 'publish',
        'date' => gmdate('c', $ts ?: (isset($antes['date']) ? (int) strtotime((string) $antes['date']) : time())),
        'modified' => gmdate('c'),
        'excerpt' => trim(strip_tags((string) ($in['excerpt'] ?? ''))),
        'tags' => $tags,
        'image' => $img,
        'original_url' => (string) ($antes['original_url'] ?? ''),
        'content' => cms_blog_limpiar((string) ($in['content'] ?? '')),
    ];
}
