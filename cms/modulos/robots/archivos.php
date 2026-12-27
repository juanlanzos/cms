<?php
declare(strict_types=1);
/**
 * Módulo Robots: robots.txt, sitemap.xml, llms.txt, llms-full.txt e IndexNow, armados solos con las páginas del sitio.
 * (Nació del seo/ de San Blas Adventures.)
 *
 * - Las páginas salen de recorrer el sitio: .html y carpetas con index.php. De cada una se lee título, descripción,
 *   idioma y si dice "noindex" (esas no van). Las páginas PHP se piden al propio sitio. Se guarda 12 horas.
 * - Los módulos instalados pueden sumar direcciones con cms_modulo_<id>_urls() (ej. el Blog con sus notas).
 * - Lo que se ajusta (panel → 🤖 Robots → Archivos para buscadores): permitir o no que las IA entrenen, carpetas
 *   que no se leen, texto de presentación y datos clave del llms.txt (acepta {{variables}}), páginas que no van.
 * - Un archivo propio del sitio (ej. un robots.txt hecho a mano) siempre gana: el .htaccess solo manda acá si no existe.
 */

require_once dirname(__DIR__, 2) . '/lib.php';
require_once dirname(__DIR__, 2) . '/capa.php';

const CMS_ROBOTS_IA = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User',
    'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Meta-ExternalAgent'];

/** Carpetas que nunca son páginas públicas. */
const CMS_ROBOTS_FUERA = ['cms', 'admin', 'includes', 'stats', 'seo', 'vendor', 'node_modules', 'tools', 'tests',
    'data', 'uploads', 'calendar/api', 'calendar/data', 'forms', 'bin', 'src', 'scripts', 'private', 'tmp', 'cgi-bin'];

function cms_robots_ajustes(): array
{
    return cms_read_json(cms_data('robots') . '/ajustes.json', []) + [
        'archivos' => false,            // servir robots.txt / sitemap / llms (el bloque del .htaccess)
        'entrenar_ia' => true,          // Content-Signal ai-train
        'bloquear' => [],               // carpetas o páginas que los robots no leen (además de /cms/)
        'excluir' => [],                // páginas que no van al sitemap ni al llms.txt
        'nombre' => '',                 // nombre del sitio en llms.txt (si no, el título de la portada)
        'presentacion' => '',           // una o dos líneas: qué es el sitio
        'datos' => '',                  // datos clave (un renglón por dato; acepta {{variables}})
        'indexnow' => true,
    ];
}

function cms_robots_ajustes_guardar(array $in): array
{
    $a = cms_robots_ajustes();
    $lineas = fn($x) => array_values(array_filter(array_map('trim', is_array($x) ? $x : preg_split('/\R/', (string) $x)), fn($l) => $l !== ''));
    foreach (['entrenar_ia', 'indexnow'] as $k) if (array_key_exists($k, $in)) $a[$k] = (bool) $in[$k];
    foreach (['bloquear', 'excluir'] as $k) if (array_key_exists($k, $in)) $a[$k] = array_slice(array_map(fn($l) => '/' . ltrim(substr($l, 0, 200), '/'), $lineas($in[$k])), 0, 100);
    foreach (['nombre' => 120, 'presentacion' => 600, 'datos' => 4000] as $k => $max) {
        if (array_key_exists($k, $in)) $a[$k] = mb_substr(trim(strip_tags((string) $in[$k])), 0, $max);
    }
    cms_write_json(cms_data('robots') . '/ajustes.json', $a);
    @unlink(cms_data('robots') . '/paginas.json');
    @unlink(cms_data('robots') . '/llms-full.txt');
    return $a;
}

/** https://dominio sin barra final. Config 'sitio_url' manda; si no, el dominio con el que entraron. */
function cms_robots_origen(): string
{
    $c = cms_config();
    if (!empty($c['sitio_url'])) return rtrim((string) $c['sitio_url'], '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return ($https ? 'https://' : 'http://') . $host;
}

/** Archivo del sitio → dirección pública ("index.html" → "/", "a/index.php" → "/a/", "a.html" → "/a.html"). */
function cms_robots_ruta(string $rel): string
{
    if (preg_match('#^(.*?)(?:^|/)index\.(?:html?|php)$#i', $rel, $m)) return '/' . ($m[1] !== '' ? rtrim($m[1], '/') . '/' : '');
    return '/' . $rel;
}

/** Archivos que pueden ser páginas públicas. */
function cms_robots_candidatos(): array
{
    $base = cms_site_dir();
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        function ($f) use ($base) {
            $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/');
            if ($f->getFilename()[0] === '.' || $f->getFilename()[0] === '_') return false;
            foreach (CMS_ROBOTS_FUERA as $x) if ($rel === $x || str_starts_with($rel, $x . '/')) return false;
            return true;
        }));
    $it->setMaxDepth(5);
    foreach ($it as $f) {
        $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/');
        if (preg_match('/\.html?$/i', $rel) && !preg_match('/(^|\/)(404|500|error|gracias|thank-?you)[^\/]*\.html?$/i', $rel)) $out[] = $rel;
        elseif (preg_match('#(^|/)index\.php$#', $rel)) $out[] = $rel;
    }
    sort($out);
    return $out;
}

/** Título, descripción, idioma y noindex de una página. */
function cms_robots_leer(string $html): array
{
    $t = preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m) ? $m[1] : '';
    $d = preg_match('#<meta\s+[^>]*name=["\']description["\'][^>]*content=["\']([^"\']*)#i', $html, $m)
      || preg_match('#<meta\s+[^>]*content=["\']([^"\']*)["\'][^>]*name=["\']description["\']#i', $html, $m) ? $m[1] : '';
    $l = preg_match('#<html[^>]*\blang=["\']([a-zA-Z\-]+)#i', $html, $m) ? strtolower(substr($m[1], 0, 2)) : '';
    $no = (bool) preg_match('#<meta\s+[^>]*name=["\']robots["\'][^>]*content=["\'][^"\']*noindex#i', $html);
    $can = preg_match('#<link\s+[^>]*rel=["\']canonical["\'][^>]*href=["\']([^"\']+)#i', $html, $m) ? $m[1] : '';
    $lim = fn($s) => trim(html_entity_decode(preg_replace('/\s+/u', ' ', strip_tags($s)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return ['titulo' => $lim($t), 'descripcion' => $lim($d), 'idioma' => $l, 'noindex' => $no, 'canonica' => $can];
}

/** Todas las páginas públicas: [ruta => [titulo, descripcion, idioma, fecha, archivo]]. Guardado 12 h. */
function cms_robots_paginas(bool $fresco = false): array
{
    $cache = cms_data('robots') . '/paginas.json';
    if (!$fresco && is_file($cache) && filemtime($cache) > time() - 43200) return cms_read_json($cache, []);
    $aj = cms_robots_ajustes();
    $origen = cms_robots_origen();
    $out = [];
    foreach (cms_robots_candidatos() as $rel) {
        $ruta = cms_robots_ruta($rel);
        if (in_array($ruta, $aj['excluir'], true)) continue;
        $abs = cms_site_dir() . '/' . $rel;
        if (str_ends_with($rel, '.php')) {
            $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true, 'header' => "User-Agent: CMS-robots\r\n"]]);
            $html = @file_get_contents((function_exists('cms_capa_base') ? cms_capa_base() : $origen) . $ruta, false, $ctx);
            $ok = false;
            foreach (($http_response_header ?? []) as $h) if (preg_match('#^HTTP/\S+\s+200#', $h)) $ok = true;
            if (!$ok || !is_string($html)) continue;
        } else {
            $html = (string) file_get_contents($abs);
        }
        $m = cms_robots_leer($html);
        if ($m['noindex']) continue;
        /* una página que dice que su dirección buena es otra (canonical) no va dos veces */
        if ($m['canonica'] !== '' && rtrim((string) parse_url($m['canonica'], PHP_URL_PATH), '/') !== rtrim($ruta, '/')) continue;
        $out[$ruta] = $m + ['fecha' => date('Y-m-d', (int) filemtime($abs)), 'archivo' => $rel];
    }
    uksort($out, fn($a, $b) => [substr_count(rtrim($a, '/'), '/'), $a] <=> [substr_count(rtrim($b, '/'), '/'), $b]);
    /* lo que suman los módulos (ej. Blog) */
    foreach (cms_modulos_instalados() as $id) {
        $f = dirname(__DIR__) . '/' . $id . '/instalar.php';
        if ($id === 'robots' || !is_file($f)) continue;
        require_once $f;
        $fn = 'cms_modulo_' . $id . '_urls';
        if (!function_exists($fn)) continue;
        foreach ((array) $fn() as $ruta => $m) {
            if (in_array($ruta, $aj['excluir'], true)) continue;
            $out[$ruta] = (array) $m + ['titulo' => '', 'descripcion' => '', 'idioma' => '', 'fecha' => '', 'modulo' => $id];
        }
    }
    cms_write_json($cache, $out);
    return $out;
}

function cms_robots_txt(): string
{
    $aj = cms_robots_ajustes();
    $senal = 'Content-Signal: search=yes, ai-input=yes, ai-train=' . ($aj['entrenar_ia'] ? 'yes' : 'no') . "\n";
    $reglas = "Allow: /\nDisallow: /cms/\nDisallow: /*?cms_edit=\n";
    foreach (array_unique(array_merge((array) (cms_config()['robots_bloquear'] ?? []), $aj['bloquear'])) as $b) $reglas .= 'Disallow: ' . $b . "\n";
    /* los robots de IA nombrados tienen su propio grupo (un grupo propio no lee el de "*"): mismas reglas */
    $o = "User-agent: *\n" . $senal . $reglas . "\n";
    foreach (CMS_ROBOTS_IA as $bot) $o .= 'User-agent: ' . $bot . "\n";
    $o .= $senal . $reglas . "\n";
    return $o . 'Sitemap: ' . cms_robots_origen() . "/sitemap.xml\n";
}

function cms_robots_sitemap(): string
{
    $x = fn($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $o = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach (cms_robots_paginas() as $ruta => $p) {
        $o .= '  <url><loc>' . $x(cms_robots_origen() . $ruta) . '</loc>' . ($p['fecha'] !== '' ? '<lastmod>' . $x($p['fecha']) . '</lastmod>' : '') . "</url>\n";
    }
    return $o . "</urlset>\n";
}

/** Texto con {{variables}} si el módulo Variables está instalado. */
function cms_robots_con_variables(string $t): string
{
    if ($t !== '' && cms_modulo_instalado('variables') && str_contains($t, '{{')) {
        require_once dirname(__DIR__) . '/variables/variables.php';
        $t = trim(strip_tags(cms_variables_poner('<p>' . htmlspecialchars($t, ENT_NOQUOTES) . '</p>')));
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    return $t;
}

function cms_robots_llms(): string
{
    $aj = cms_robots_ajustes();
    $pags = cms_robots_paginas();
    $nombre = $aj['nombre'] !== '' ? $aj['nombre'] : (string) preg_replace('/\s*[|\-–·].*$/u', '', (string) ($pags['/']['titulo'] ?? ''));
    $o = '# ' . ($nombre !== '' ? $nombre : (string) parse_url(cms_robots_origen(), PHP_URL_HOST)) . "\n\n";
    $pres = cms_robots_con_variables($aj['presentacion'] !== '' ? $aj['presentacion'] : (string) ($pags['/']['descripcion'] ?? ''));
    if ($pres !== '') $o .= '> ' . str_replace("\n", ' ', $pres) . "\n\n";
    $datos = cms_robots_con_variables($aj['datos']);
    if ($datos !== '') {
        foreach (preg_split('/\R/', $datos) as $l) if (trim($l) !== '') $o .= '- ' . ltrim(trim($l), '-• ') . "\n";
        $o .= "\n";
    }
    $o .= '- Texto completo de todas las páginas: ' . cms_robots_origen() . "/llms-full.txt\n\n";
    $linea = fn($r, $p) => '- [' . ($p['titulo'] !== '' ? $p['titulo'] : $r) . '](' . cms_robots_origen() . $r . ')' . ($p['descripcion'] !== '' ? ': ' . $p['descripcion'] : '') . "\n";
    $grupos = [];
    foreach ($pags as $r => $p) $grupos[!empty($p['modulo']) ? 'Optional' : ($p['idioma'] !== '' ? $p['idioma'] : '-')][$r] = $p;
    $principal = array_key_first(array_diff_key($grupos, ['Optional' => 1])) ?? '-';
    $nombres = ['es' => 'Español', 'en' => 'English', 'pt' => 'Português', 'fr' => 'Français', 'it' => 'Italiano', 'de' => 'Deutsch'];
    foreach ($grupos as $g => $lista) {
        if ($g === 'Optional') continue;
        $o .= '## ' . ($g === $principal ? 'Páginas' : ($nombres[$g] ?? $g)) . "\n\n";
        foreach ($lista as $r => $p) $o .= $linea($r, $p);
        $o .= "\n";
    }
    if (!empty($grupos['Optional'])) {
        $o .= "## Optional\n\n";
        foreach ($grupos['Optional'] as $r => $p) $o .= $linea($r, $p);
    }
    return $o;
}

/** Texto principal de una página (sin menú, pie ni scripts), en Markdown simple. */
function cms_robots_texto(string $html): string
{
    $html = (string) preg_replace('#<(script|style|noscript|svg|nav|header|footer|form|iframe|template)\b.*?</\1>#is', ' ', $html);
    if (preg_match('#<main\b[^>]*>(.*)</main>#is', $html, $m)) $html = $m[1];
    elseif (preg_match('#<body\b[^>]*>(.*)</body>#is', $html, $m)) $html = $m[1];
    $html = (string) preg_replace_callback('#<h([1-4])\b[^>]*>(.*?)</h\1>#is', fn($m) => "\n\n" . str_repeat('#', (int) $m[1] + 1) . ' ' . trim(strip_tags($m[2])) . "\n\n", $html);
    $html = (string) preg_replace('#<li\b[^>]*>#i', "\n- ", $html);
    $html = (string) preg_replace('#</(p|div|section|article|li|tr|dd|dt|summary|details|blockquote)>|<br\s*/?>#i', "\n", $html);
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = (string) preg_replace("/[ \t\x{00A0}]+/u", ' ', $t);
    $t = (string) preg_replace("/ *\n */", "\n", $t);
    return trim((string) preg_replace("/\n{3,}/", "\n\n", $t));
}

function cms_robots_llms_full(): string
{
    $cache = cms_data('robots') . '/llms-full.txt';
    if (is_file($cache) && filemtime($cache) > time() - 3600) return (string) file_get_contents($cache);
    $o = cms_robots_llms() . "\n---\n";
    foreach (cms_robots_paginas() as $r => $p) {
        if (!empty($p['modulo']) || empty($p['archivo'])) continue;
        $abs = cms_site_dir() . '/' . $p['archivo'];
        if (str_ends_with($p['archivo'], '.php')) {
            $ctx = stream_context_create(['http' => ['timeout' => 10, 'header' => "User-Agent: CMS-robots\r\n"]]);
            $html = (string) @file_get_contents((function_exists('cms_capa_base') ? cms_capa_base() : cms_robots_origen()) . $r, false, $ctx);
        } else {
            $html = (string) @file_get_contents($abs);
        }
        $txt = cms_robots_texto($html);
        if ($txt === '') continue;
        $o .= "\n# " . ($p['titulo'] !== '' ? $p['titulo'] : $r) . "\n\nURL: " . cms_robots_origen() . $r . "\n\n" . mb_substr($txt, 0, 30000) . "\n\n---\n";
    }
    file_put_contents($cache, $o, LOCK_EX);
    return $o;
}

/* ───────────── IndexNow: avisa a Bing (y a los que comparten IndexNow) cuando se publica una página ───────────── */

/** La clave: la de config 'indexnow_clave' (sitios desde GitHub, con <clave>.txt en la raíz del repo) o la propia del CMS. */
function cms_robots_indexnow_clave(): string
{
    $c = (string) (cms_config()['indexnow_clave'] ?? '');
    if (preg_match('/^[a-zA-Z0-9-]{8,128}$/', $c)) return $c;
    $f = cms_data('robots') . '/indexnow.key';
    if (!is_file($f)) file_put_contents($f, bin2hex(random_bytes(16)));
    return trim((string) file_get_contents($f));
}

/** La clave si el aviso está prendido; '' si no. Hace falta que la clave se pueda leer en la raíz del sitio:
    con su archivo <clave>.txt, o con los archivos del módulo prendidos (la entrega sirve.php). */
function cms_robots_indexnow_activo(): string
{
    $aj = cms_robots_ajustes();
    if (!$aj['indexnow']) return '';
    $hay = !empty(cms_config()['indexnow_clave']) || is_file(cms_data('robots') . '/indexnow.key');
    if (!$aj['archivos'] && !$hay) return '';
    $clave = cms_robots_indexnow_clave();
    return $aj['archivos'] || is_file(cms_site_dir() . '/' . $clave . '.txt') ? $clave : '';
}

/** Avisa las direcciones (rutas "/…") que cambiaron. Nunca frena ni rompe la publicación. */
function cms_robots_indexnow(array $rutas): bool
{
    try {
        $clave = cms_robots_indexnow_activo();
        if ($clave === '' || !$rutas) return false;
        $origen = cms_robots_origen();
        if (!preg_match('#^https://#', $origen) || preg_match('#localhost|127\.0\.0\.1#', $origen)) return false;
        $body = json_encode(['host' => (string) parse_url($origen, PHP_URL_HOST), 'key' => $clave,
            'keyLocation' => $origen . '/' . $clave . '.txt', 'urlList' => array_values(array_map(fn($r) => $origen . $r, array_slice($rutas, 0, 10000)))]);
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 8, 'ignore_errors' => true,
            'header' => "Content-Type: application/json; charset=utf-8\r\n", 'content' => $body]]);
        @file_get_contents('https://api.indexnow.org/indexnow', false, $ctx);
        $ok = false;
        foreach (($http_response_header ?? []) as $h) if (preg_match('#^HTTP/\S+\s+20[02]#', $h)) $ok = true;
        $log = cms_data('robots') . '/indexnow.log';
        file_put_contents($log, date('c') . ' ' . ($ok ? 'ok' : 'error') . ' ' . count($rutas) . ' ' . implode(' ', array_slice($rutas, 0, 20)) . "\n", FILE_APPEND | LOCK_EX);
        if (filesize($log) > 200000) file_put_contents($log, implode('', array_slice(file($log) ?: [], -500)));
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

/* ───────────── el bloque del .htaccess que manda estos archivos acá (si el sitio no tiene uno propio) ───────────── */

const CMS_ROBOTS_ARCH_INI = '# >>> CMS robots: archivos para buscadores (no editar: lo pone y lo saca el CMS)';
const CMS_ROBOTS_ARCH_FIN = '# <<< CMS robots: archivos para buscadores';

function cms_robots_bloque_archivos(): string
{
    return CMS_ROBOTS_ARCH_INI . "\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n"
        . "    RewriteCond %{REQUEST_FILENAME} !-f\n"
        . "    RewriteRule ^(robots\\.txt|sitemap\\.xml|llms\\.txt|llms-full\\.txt)$ /cms/modulos/robots/sirve.php?f=$1 [L]\n"
        . "    RewriteCond %{REQUEST_FILENAME} !-f\n"
        . "    RewriteRule ^([a-f0-9]{32})\\.txt$ /cms/modulos/robots/sirve.php?f=indexnow&k=$1 [L]\n"
        . "</IfModule>\n" . CMS_ROBOTS_ARCH_FIN . "\n";
}

/** Prende o apaga los archivos. En sitios desde GitHub solo anota el ajuste: el bloque va en el repo. */
function cms_robots_archivos_cambiar(bool $prender): string
{
    $a = cms_robots_ajustes();
    $a['archivos'] = $prender;
    cms_write_json(cms_data('robots') . '/ajustes.json', $a);
    if (cms_sitio_desde_repo()) return $prender ? 'Sitio desde GitHub: copiar el bloque de cms/modulos/robots/archivos.php (cms_robots_bloque_archivos) al .htaccess del repo.' : '';
    $f = cms_site_dir() . '/.htaccess';
    $txt = is_file($f) ? (string) file_get_contents($f) : '';
    $i = strpos($txt, CMS_ROBOTS_ARCH_INI);
    $j = strpos($txt, CMS_ROBOTS_ARCH_FIN);
    if ($prender === ($i !== false)) return '';
    if (is_file($f)) copy($f, cms_data('backups') . '/htaccess-' . date('Ymd-His'));
    if ($prender) {
        /* va ANTES de las demás reglas, así ninguna otra se queda con robots.txt */
        $nuevo = cms_robots_bloque_archivos() . "\n" . $txt;
    } else {
        if ($j === false) return 'No encontré el final del bloque en el .htaccess: no lo toqué.';
        $nuevo = substr($txt, 0, $i) . ltrim(substr($txt, $j + strlen(CMS_ROBOTS_ARCH_FIN)));
    }
    file_put_contents($f, $nuevo, LOCK_EX);
    return '';
}

/** Qué sirve hoy cada archivo: 'cms', 'propio' (un archivo del sitio) o 'nadie'. */
function cms_robots_archivos_estado(): array
{
    $aj = cms_robots_ajustes();
    $o = [];
    foreach (['robots.txt', 'sitemap.xml', 'llms.txt', 'llms-full.txt'] as $n) {
        $o[$n] = is_file(cms_site_dir() . '/' . $n) ? 'propio' : ($aj['archivos'] ? 'cms' : 'nadie');
    }
    return $o;
}
