<?php
declare(strict_types=1);
/**
 * CMS HTML - nucleo.
 *
 * Idea general (en criollo):
 *  - La carpeta "cms/" se copia al lado de los .html de un cliente.
 *  - "Escanear" busca todos los .html y guarda una copia intacta de cada uno
 *    (data/originals). Esa copia NUNCA se toca: es el molde.
 *  - El admin principal marca que partes del molde se pueden editar y que
 *    propiedades de cada parte (texto, color, tamaño, filtro, padding...).
 *    Eso se guarda en data/schema/<pagina>.json
 *  - El admin de contenidos cambia los valores. Se guardan en
 *    data/content/<pagina>.json
 *  - "Publicar" arma el HTML final = molde + valores y lo escribe encima del
 *    .html del sitio (antes deja una copia en data/backups por las dudas).
 *
 * No hay base de datos: todo son archivos JSON. Funciona en cualquier hosting
 * con PHP 8.
 */

/* ───────────────────────── rutas y archivos ───────────────────────── */

function cms_site_dir(): string { return dirname(__DIR__); }

function cms_data(string $sub = ''): string
{
    $d = __DIR__ . '/data' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) mkdir($d, 0755, true);
    return $d;
}

function cms_config(): array
{
    static $c = null;
    if ($c === null) {
        $f = __DIR__ . '/config.php';
        $c = is_file($f) ? (array) require $f : [];
        $c += ['setup_code' => '', 'site_name' => 'Mi sitio',
            'update_repo' => 'juanlanzos/cms', 'update_branch' => 'main', 'update_token' => '',
            'git_repo' => '', 'git_branch' => 'contenido', 'git_path' => '', 'git_token' => ''];
    }
    return $c;
}

/** URL donde viven los .html del sitio (la carpeta de arriba de cms/). */
function cms_site_url(): string
{
    $s = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/cms/index.php')));
    return rtrim(str_replace('\\', '/', dirname($s)), '/') . '/';
}

function cms_read_json(string $file, $default = [])
{
    if (!is_file($file)) return $default;
    $d = json_decode((string) file_get_contents($file), true);
    return is_array($d) ? $d : $default;
}

function cms_write_json(string $file, $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    /* se escribe aparte y se reemplaza de una: quien lee al mismo tiempo nunca ve el archivo a medias */
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    if (!@rename($tmp, $file)) { @unlink($file); if (!@rename($tmp, $file)) { @unlink($tmp); throw new RuntimeException('No se pudo guardar ' . basename($file)); } }
    cms_touch_abs($file);
}

/** "blog/nota.html" -> "blog__nota.html" para usarlo como nombre de archivo. */
function cms_fname(string $page): string { return str_replace('/', '__', $page); }

/* ───────────────────────── usuarios y sesion ───────────────────────── */

const CMS_ROLES = ['super' => 'Admin principal', 'editor' => 'Admin de contenidos'];

function cms_users(): array { return cms_read_json(cms_data() . '/users.json', []); }
function cms_save_users(array $u): void { cms_write_json(cms_data() . '/users.json', $u); }

function cms_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('cmshtml');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function cms_user(): ?array
{
    cms_session();
    $n = (string) ($_SESSION['user'] ?? '');
    if ($n === '') return null;
    $u = cms_users()[$n] ?? null;
    return $u ? ['username' => $n, 'role' => $u['role']] : null;
}

function cms_login(string $user, string $pass): bool
{
    cms_session();
    $u = cms_users()[$user] ?? null;
    if (!$u || !password_verify($pass, (string) $u['hash'])) { sleep(1); return false; }
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    return true;
}

function cms_csrf(): string { cms_session(); return (string) $_SESSION['csrf']; }

/* ───────────────────────── paginas (escaneo) ───────────────────────── */

/** Todos los .html del sitio, sin entrar a cms/ ni a carpetas ocultas. */
function cms_find_html(): array
{
    $base = cms_site_dir();
    $out  = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            function ($f) use ($base) {
                $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/');
                if ($f->getFilename()[0] === '.') return false;
                if ($rel === 'cms' || str_starts_with($rel, 'cms/')) return false;
                return true;
            }
        )
    );
    $it->setMaxDepth(5);
    foreach ($it as $f) {
        if (!preg_match('/\.html?$/i', $f->getFilename())) continue;
        $out[] = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/');
    }
    sort($out);
    return $out;
}

function cms_pages(): array { return cms_read_json(cms_data() . '/pages.json', []); }

function cms_page_ok(string $page): bool { return $page !== '' && isset(cms_pages()[$page]); }

function cms_original_file(string $page): string { return cms_data('originals') . '/' . cms_fname($page); }

/**
 * Escanea el sitio. Para cada .html:
 *  - si es nuevo, guarda su molde;
 *  - si alguien subio una version nueva del archivo (no la que publicamos
 *    nosotros), la toma como molde nuevo.
 */
function cms_scan(): array
{
    $pages  = cms_pages();
    $report = ['nuevas' => [], 'actualizadas' => [], 'sin_cambios' => [], 'borradas' => []];
    $found  = cms_find_html();

    foreach ($found as $rel) {
        $live = cms_site_dir() . '/' . $rel;
        $html = (string) file_get_contents($live);
        $hash = sha1($html);
        $orig = cms_original_file($rel);

        if (!isset($pages[$rel]) || !is_file($orig)) {
            file_put_contents($orig, $html);
            cms_touch_abs($orig);
            $pages[$rel] = ['title' => cms_title($html, $rel), 'published' => $hash, 'scanned' => gmdate('c')];
            $report['nuevas'][] = $rel;
        } elseif ($hash !== ($pages[$rel]['published'] ?? '')) {
            file_put_contents($orig, $html);
            cms_touch_abs($orig);
            $pages[$rel]['title']     = cms_title($html, $rel);
            $pages[$rel]['published'] = $hash;
            $pages[$rel]['scanned']   = gmdate('c');
            $report['actualizadas'][] = $rel;
        } else {
            $report['sin_cambios'][] = $rel;
        }
        $pages[$rel]['count'] = cms_count_parts($rel);
    }
    foreach (array_keys($pages) as $rel) {
        /* una pagina en borrador no tiene archivo publicado: no se da por borrada */
        if (!in_array($rel, $found, true) && empty($pages[$rel]['draft'])) { unset($pages[$rel]); $report['borradas'][] = $rel; }
    }
    ksort($pages);
    cms_write_json(cms_data() . '/pages.json', $pages);
    return $report;
}

function cms_title(string $html, string $rel): string
{
    if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
        $t = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        if ($t !== '') return mb_substr($t, 0, 80);
    }
    return $rel;
}

/** Cuantas partes con contenido (textos + imagenes) tiene la pagina. */
function cms_count_parts(string $page): int
{
    $n = 0;
    $dom = cms_load($page);
    if (!$dom) return 0;
    cms_walk($dom['body'], '', function (DOMElement $el) use (&$n) {
        $t = cms_type($el);
        if ($t === 'texto' || $t === 'imagen' || $t === 'enlace') $n++;
    });
    return $n;
}

/* ───────────────────────── catalogo de propiedades ─────────────────────────
   Todo lo que se puede llegar a editar de un elemento. El admin principal
   elige cuales de estas habilita para cada parte. */

function cms_catalog(): array
{
    $filtros = [
        ''                                   => 'Sin filtro',
        'grayscale(100%)'                    => 'Blanco y negro',
        'sepia(100%)'                        => 'Sepia',
        'blur(3px)'                          => 'Desenfocado',
        'brightness(130%)'                   => 'Más claro',
        'brightness(70%)'                    => 'Más oscuro',
        'contrast(140%)'                     => 'Más contraste',
        'saturate(180%)'                     => 'Colores fuertes',
        'grayscale(100%) brightness(80%)'    => 'B/N oscuro',
    ];
    return [
        'texto'        => ['label' => 'Texto',               'kind' => 'textarea'],
        'enlace'       => ['label' => 'Link (a dónde va)',   'kind' => 'text'],
        'imagen'       => ['label' => 'Imagen',              'kind' => 'image'],
        'alt'          => ['label' => 'Descripción de la imagen (SEO)', 'kind' => 'text'],
        'fondo_imagen' => ['label' => 'Imagen de fondo',     'kind' => 'image'],
        'color'        => ['label' => 'Color del texto',     'kind' => 'color'],
        'fondo'        => ['label' => 'Color de fondo',      'kind' => 'color'],
        'tamano_letra' => ['label' => 'Tamaño de letra',     'kind' => 'range', 'min' => 8, 'max' => 120, 'unit' => 'px'],
        'peso'         => ['label' => 'Grosor de letra',     'kind' => 'select', 'options' => ['' => 'Como está', '300' => 'Fina', '400' => 'Normal', '700' => 'Negrita', '900' => 'Extra negrita']],
        'alineacion'   => ['label' => 'Alineación',          'kind' => 'select', 'options' => ['' => 'Como está', 'left' => 'Izquierda', 'center' => 'Centro', 'right' => 'Derecha', 'justify' => 'Justificado']],
        'ancho'        => ['label' => 'Ancho',               'kind' => 'size'],
        'alto'         => ['label' => 'Alto',                'kind' => 'size'],
        'filtro'       => ['label' => 'Filtro',              'kind' => 'select', 'options' => $filtros],
        'opacidad'     => ['label' => 'Opacidad',            'kind' => 'range', 'min' => 0, 'max' => 100, 'unit' => '%'],
        'redondeo'     => ['label' => 'Bordes redondeados',  'kind' => 'range', 'min' => 0, 'max' => 100, 'unit' => 'px'],
        'margen'       => ['label' => 'Espacio por fuera (margin)',  'kind' => 'box'],
        'relleno'      => ['label' => 'Espacio por dentro (padding)', 'kind' => 'box'],
        'visible'      => ['label' => 'Mostrar en la página', 'kind' => 'toggle'],
        'lista'        => ['label' => 'Lista de bloques (agregar, borrar y ordenar lo de adentro)', 'kind' => 'list'],
    ];
}

/** Propiedades de estilo: son las unicas que pueden ser distintas en celular. */
const CMS_STYLE_PROPS = ['color', 'fondo', 'fondo_imagen', 'tamano_letra', 'peso', 'alineacion', 'ancho', 'alto',
                         'filtro', 'opacidad', 'redondeo', 'margen', 'relleno', 'visible'];

/** Ancho a partir del cual se considera "celular". */
const CMS_MOBILE_MAX = 767;

/** Que propiedades tienen sentido para cada tipo de parte. */
function cms_props_for(string $type): array
{
    return [
        'texto'  => ['texto', 'color', 'tamano_letra', 'peso', 'alineacion', 'fondo', 'margen', 'relleno', 'visible'],
        'enlace' => ['texto', 'enlace', 'color', 'fondo', 'tamano_letra', 'peso', 'redondeo', 'relleno', 'margen', 'visible'],
        'imagen' => ['imagen', 'alt', 'ancho', 'alto', 'filtro', 'redondeo', 'opacidad', 'margen', 'relleno', 'visible'],
        'bloque' => ['lista', 'fondo', 'fondo_imagen', 'relleno', 'margen', 'alineacion', 'redondeo', 'opacidad', 'visible'],
    ][$type] ?? [];
}

/** Las que vienen tildadas por defecto cuando se habilita una parte. */
function cms_default_props(string $type): array
{
    return [
        'texto'  => ['texto'],
        'enlace' => ['texto', 'enlace'],
        'imagen' => ['imagen', 'alt'],
        'bloque' => ['fondo', 'relleno'],
    ][$type] ?? [];
}

/* ───────────────────────── saneado de valores ───────────────────────── */

/** Limpia un valor segun su tipo. Devuelve null si no sirve. */
function cms_clean_value(string $prop, $v)
{
    $cat = cms_catalog()[$prop] ?? null;
    if (!$cat) return null;
    switch ($cat['kind']) {
        case 'textarea':
            return mb_substr(str_replace("\r", '', (string) $v), 0, 5000);
        case 'text':
            $v = trim(mb_substr((string) $v, 0, 500));
            if ($prop === 'enlace' && $v !== '' && !cms_url_ok($v)) return null;
            return $v;
        case 'image':
            $v = trim((string) $v);
            return ($v === '' || cms_url_ok($v)) ? $v : null;
        case 'color':
            $v = trim((string) $v);
            return ($v === '' || preg_match('/^#[0-9a-f]{3,8}$/i', $v)) ? $v : null;
        case 'range':
            if ($v === '' || $v === null) return '';
            return max($cat['min'], min($cat['max'], (float) $v));
        case 'select':
            $v = (string) $v;
            return array_key_exists($v, $cat['options']) ? $v : null;
        case 'size':
            $v = trim((string) $v);
            return ($v === '' || $v === 'auto' || preg_match('/^\d{1,4}(\.\d+)?(px|%|vw|vh|rem|em)$/', $v)) ? $v : null;
        case 'box':
            if (!is_array($v)) return null;
            $o = [];
            foreach (['t', 'r', 'b', 'l'] as $s) {
                $x = $v[$s] ?? '';
                $o[$s] = ($x === '' || $x === null) ? '' : max(-500, min(500, (int) $x));
            }
            return $o;
        case 'toggle':
            return (bool) $v;
        case 'list':
            return null;
    }
    return null;
}

/** Links: anclas, rutas del sitio, http(s), mailto y tel. Nada de javascript:. */
function cms_url_ok(string $u): bool
{
    $u = trim($u);
    if ($u === '') return true;
    if (preg_match('/^\s*(javascript|data|vbscript):/i', $u)) return false;
    return (bool) preg_match('#^(https?://|mailto:|tel:|/|\#|\./|\.\./|[a-z0-9_\-][^:]*$)#i', $u);
}

/* ───────────────────────── HTML: leer y recorrer ───────────────────────── */

/** Etiquetas que nunca se tocan. */
function cms_blind(): array
{
    return ['script' => 1, 'style' => 1, 'noscript' => 1, 'template' => 1, 'iframe' => 1,
            'head' => 1, 'title' => 1, 'meta' => 1, 'link' => 1, 'br' => 1, 'hr' => 1,
            'source' => 1, 'track' => 1, 'input' => 1, 'select' => 1, 'option' => 1, 'textarea' => 1];
}

/**
 * Carga el molde de una pagina en un DOM.
 * Los <svg> se sacan antes (el parser les rompe el viewBox) y vuelven al final.
 */
function cms_load(string $page): ?array
{
    $f = cms_original_file($page);
    if (!is_file($f)) return null;
    $html = (string) file_get_contents($f);

    $svgs = [];
    /* los comentarios se saltean enteros: un <svg> dentro de un comentario queda como esta
       (si no, el comentario quedaba sin cerrar y la pagina se cortaba ahi) */
    $html = (string) preg_replace_callback('#<!--.*?-->|<svg\b.*?</svg>#is', function ($m) use (&$svgs) {
        if (strncmp($m[0], '<!--', 4) === 0) return $m[0];
        $svgs[] = $m[0];
        return '<!--cms-svg-' . (count($svgs) - 1) . '-->';
    }, $html);

    $doc  = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    foreach (iterator_to_array($doc->childNodes) as $n) {
        if ($n->nodeType === XML_PI_NODE) $doc->removeChild($n);
    }
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) return null;
    $head = $doc->getElementsByTagName('head')->item(0);
    $doctype = preg_match('/^\s*<!doctype[^>]*>/i', (string) file_get_contents($f), $m) ? $m[0] : '<!DOCTYPE html>';
    return ['doc' => $doc, 'body' => $body, 'head' => $head, 'svgs' => $svgs, 'doctype' => $doctype];
}

function cms_save_dom(array $dom): string
{
    $doc = $dom['doc'];
    $out = '';
    foreach ($doc->childNodes as $n) {
        if ($n->nodeType === XML_DOCUMENT_TYPE_NODE) continue;
        $out .= $doc->saveHTML($n);
    }
    $out = (string) preg_replace_callback('#<!--cms-svg-(\d+)-->#', fn($m) => $dom['svgs'][(int) $m[1]] ?? '', $out);
    return $dom['doctype'] . "\n" . $out;
}

/**
 * Recorre los elementos del body y les da una "direccion" por posicion:
 * "2.0.3" = hijo 3 del hijo 0 del hijo 2 del body. Como el molde no cambia,
 * la direccion de cada parte tampoco.
 */
function cms_walk(DOMNode $parent, string $path, callable $fn): void
{
    $i = 0;
    foreach (iterator_to_array($parent->childNodes) as $n) {
        if (!($n instanceof DOMElement)) continue;
        $k = $path === '' ? (string) $i : $path . '.' . $i;
        $i++;
        if (isset(cms_blind()[strtolower($n->tagName)])) continue;
        $fn($n, $k);
        cms_walk($n, $k, $fn);
    }
}

/** Que tipo de parte es: texto, imagen, enlace o bloque. */
function cms_type(DOMElement $el): string
{
    $tag = strtolower($el->tagName);
    if ($tag === 'img' || $tag === 'picture') return 'imagen';
    if ($tag === 'a' || $tag === 'button') return 'enlace';
    foreach ($el->childNodes as $c) {
        if ($c->nodeType === XML_TEXT_NODE && trim((string) $c->nodeValue) !== '') return 'texto';
    }
    return 'bloque';
}

/* ───────────────────────── armado de la pagina ───────────────────────── */

function cms_schema(string $page): array  { return cms_read_json(cms_data('schema') . '/' . cms_fname($page) . '.json', []); }
function cms_content(string $page): array { return cms_read_json(cms_data('content') . '/' . cms_fname($page) . '.json', []); }

/**
 * Direccion "de molde" de una parte. Las copias de un bloque se llaman como el
 * original mas "@id": "2.0.1@k3f" es la parte 2.0.1 dentro de la copia k3f.
 * La configuracion del admin principal es una sola para el original y sus copias.
 */
function cms_base_key(string $k): string { return (string) preg_replace('/@.*$/', '', $k); }

/* Direccion de una parte: "2.0.1" en la pagina, o "g-menu/0.1" dentro de la
   parte comun "menu" (el 0 es la parte comun misma). Las copias: "...@id". */
/* una copia dentro de una copia (un logo copiado en una seccion duplicada) lleva dos sufijos */
const CMS_KEY_RE = '/^(g-[a-z0-9]{1,20}\/)?\d+(\.\d+)*(@[a-z0-9]{1,12}){0,3}$/';
const CMS_SCHEMA_KEY_RE = '/^(g-[a-z0-9]{1,20}\/)?\d+(\.\d+)*$/';

/* ───────────────────────── partes comunes ─────────────────────────
   Una parte comun (el menu, el pie) se configura y se edita una sola vez
   y se aplica en todas las paginas que la tienen. Se la reconoce en cada
   pagina por su "firma": etiqueta + id (header#siteHeader) o etiqueta +
   clases (footer.site-footer). Lo de adentro se ubica por posicion contando
   desde ella, asi que tiene que tener la misma forma en todas las paginas. */

function cms_globals(): array { return cms_read_json(cms_data() . '/globals.json', []); }
function cms_save_globals(array $g): void { cms_write_json(cms_data() . '/globals.json', $g); }

/** De que parte comun es una direccion ('' si es de la pagina). */
function cms_gid($k): string { return preg_match('#^g-([a-z0-9]{1,20})/#', (string) $k, $m) ? $m[1] : ''; }

function cms_sig_ok(string $sig): bool
{
    return (bool) preg_match('/^[a-z][a-z0-9]*(#[A-Za-z][\w\-]*|(\.[A-Za-z_][\w\-]*)+)$/', $sig);
}

/** La firma de un elemento, o '' si no tiene id ni clases. */
function cms_sig_of(DOMElement $el): string
{
    $tag = strtolower($el->tagName);
    $id  = trim((string) $el->getAttribute('id'));
    if ($id !== '' && preg_match('/^[A-Za-z][\w\-]*$/', $id)) return $tag . '#' . $id;
    $cls = array_values(array_filter(preg_split('/\s+/', trim((string) $el->getAttribute('class'))) ?: [],
        fn($c) => (bool) preg_match('/^[A-Za-z_][\w\-]*$/', $c)));
    return $cls ? $tag . '.' . implode('.', $cls) : '';
}

/** El primer elemento del body con esa firma. */
function cms_find_sig(DOMDocument $doc, string $sig): ?DOMElement
{
    if (!cms_sig_ok($sig) || !preg_match('/^([a-z][a-z0-9]*)(.*)$/', $sig, $m)) return null;
    $q = '//body//' . $m[1];
    if ($m[2][0] === '#') {
        $q .= '[@id="' . substr($m[2], 1) . '"]';
    } else {
        foreach (explode('.', ltrim($m[2], '.')) as $c) $q .= '[contains(concat(" ", normalize-space(@class), " "), " ' . $c . ' ")]';
    }
    $n = (new DOMXPath($doc))->query($q)->item(0);
    return $n instanceof DOMElement ? $n : null;
}

/**
 * Todas las partes de una pagina con su direccion: las propias y las de las
 * partes comunes que aparecen en ella. Devuelve [direccion => elemento].
 */
function cms_keymap(array $dom): array
{
    $map = [];
    cms_walk($dom['body'], '', function (DOMElement $el, string $k) use (&$map) { $map[$k] = $el; });
    foreach (cms_globals() as $id => $g) {
        $root = cms_find_sig($dom['doc'], (string) ($g['sig'] ?? ''));
        if (!$root || !in_array($root, $map, true)) continue; /* no esta, o esta dentro de otra comun */
        $adentro = new SplObjectStorage();
        $adentro->attach($root);
        foreach ($root->getElementsByTagName('*') as $e) $adentro->attach($e);
        foreach ($map as $k => $e) if ($adentro->contains($e)) unset($map[$k]);
        $p = 'g-' . $id . '/0';
        $map[$p] = $root;
        cms_walk($root, $p, function (DOMElement $el, string $k) use (&$map) { $map[$k] = $el; });
    }
    return $map;
}

/** Que partes comunes aparecen en una pagina. */
function cms_page_globals(string $page): array
{
    $dom = cms_load($page);
    if (!$dom) return [];
    $ids = [];
    foreach (array_keys(cms_keymap($dom)) as $k) { $g = cms_gid($k); if ($g !== '') $ids[$g] = 1; }
    return array_keys($ids);
}

/** Lo que el admin principal habilito: la pagina mas sus partes comunes. */
function cms_schema_all(string $page, ?array $ids = null): array
{
    $out = cms_schema($page);
    $gl  = cms_globals();
    foreach ($ids ?? cms_page_globals($page) as $id) $out += (array) ($gl[$id]['schema'] ?? []);
    return $out;
}

function cms_content_all(string $page, ?array $ids = null): array
{
    $out = cms_content($page);
    $gl  = cms_globals();
    foreach ($ids ?? cms_page_globals($page) as $id) $out += (array) ($gl[$id]['content'] ?? []);
    return $out;
}

/** Separa lo que viene del panel: lo de la pagina y lo de cada parte comun. */
function cms_split(array $all): array
{
    $page = [];
    $glob = [];
    foreach ($all as $k => $v) {
        $g = cms_gid((string) $k);
        if ($g === '') $page[$k] = $v; else $glob[$g][$k] = $v;
    }
    return [$page, $glob];
}

/** Publica de nuevo todas las paginas que tienen alguna de esas partes comunes. */
function cms_publish_with(array $ids, string $who, string $except = ''): int
{
    $n = 0;
    foreach (array_keys(cms_pages()) as $p) {
        if ($p === $except) continue;
        if (array_intersect($ids, cms_page_globals($p))) { cms_publish($p, $who); $n++; }
    }
    return $n;
}

/** Convierte un elemento de la pagina en parte comun. Devuelve el id. */
function cms_make_global(string $page, string $k, string $label): string
{
    $dom = cms_load($page);
    if (!$dom) throw new RuntimeException('Página desconocida');
    $map = cms_keymap($dom);
    $el  = $map[$k] ?? null;
    if (!$el || cms_gid($k) !== '') throw new RuntimeException('Elegí una parte de la página que no sea común todavía');
    $sig = cms_sig_of($el);
    if ($sig === '') throw new RuntimeException('Esta parte no tiene id ni clases: elegí lo que la contiene (por ejemplo, todo el <header> o el <footer>)');
    if (cms_find_sig($dom['doc'], $sig) !== $el) throw new RuntimeException('Hay otra parte igual más arriba en la página: elegí una que la contenga');
    foreach (cms_globals() as $g) if (($g['sig'] ?? '') === $sig) throw new RuntimeException('Esa parte ya es común');
    $label = trim(mb_substr($label, 0, 40)) ?: 'Parte común';
    $base  = trim((string) preg_replace('/[^a-z0-9]+/', '', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $label) ?: $label)), '') ?: 'parte';
    $base  = substr($base, 0, 16);
    $gl = cms_globals();
    $id = $base;
    for ($i = 2; isset($gl[$id]); $i++) $id = $base . $i;
    $gl[$id] = ['label' => $label, 'sig' => $sig, 'schema' => [], 'content' => []];
    cms_save_globals($gl);

    /* lo que la pagina tenia habilitado ahi adentro ya no aplica */
    $quitar = fn(array $a) => array_filter($a, fn($x) => (string) $x !== $k && !str_starts_with(cms_base_key((string) $x), $k . '.'), ARRAY_FILTER_USE_KEY);
    cms_write_json(cms_data('schema') . '/' . cms_fname($page) . '.json', $quitar(cms_schema($page)));
    cms_write_json(cms_data('content') . '/' . cms_fname($page) . '.json', $quitar(cms_content($page)));
    return $id;
}

/**
 * Busca en una pagina lo que parece menu, encabezado o pie y que se repite en
 * la mayoria de las paginas del sitio, para ofrecer hacerlo comun con un clic.
 */
function cms_suggest_globals(string $page): array
{
    $dom = cms_load($page);
    if (!$dom) return [];
    $pages = array_keys(cms_pages());
    $docs = [];
    foreach ($pages as $p) { $d = cms_load((string) $p); if ($d) $docs[] = $d['doc']; }
    $ya = array_column(cms_globals(), 'sig');
    $out = [];
    $elegidos = [];
    foreach (cms_keymap($dom) as $k => $el) {
        $k = (string) $k;
        if (cms_gid($k) !== '' || substr_count($k, '.') > 2) continue;
        $tag = strtolower($el->tagName);
        $sig = cms_sig_of($el);
        if ($sig === '' || in_array($sig, $ya, true)) continue;
        $pareceMenu = in_array($tag, ['header', 'footer', 'nav'], true) || preg_match('/(header|footer|menu|nav|navbar|pie)/i', $sig);
        if (!$pareceMenu || cms_find_sig($dom['doc'], $sig) !== $el) continue;
        /* si ya se eligio algo que lo contiene, no hace falta */
        for ($p = $el->parentNode; $p instanceof DOMElement; $p = $p->parentNode) {
            if (in_array($p, $elegidos, true)) continue 2;
        }
        $n = 0;
        foreach ($docs as $d) if (cms_find_sig($d, $sig)) $n++;
        if ($n < max(2, (int) ceil(count($docs) * 0.6))) continue;
        $elegidos[] = $el;
        $label = $tag === 'footer' || preg_match('/(footer|pie)/i', $sig) ? 'Pie de página'
               : ($tag === 'header' || preg_match('/header/i', $sig) ? 'Encabezado' : 'Menú');
        $out[] = ['k' => $k, 'sig' => $sig, 'label' => $label, 'pages' => $n, 'total' => count($docs),
                  'text' => mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) $el->textContent)), 0, 60)];
    }
    /* nombres repetidos: "Menú", "Menú 2" */
    $vistos = [];
    foreach ($out as &$o) { $b = $o['label']; $vistos[$b] = ($vistos[$b] ?? 0) + 1; if ($vistos[$b] > 1) $o['label'] = $b . ' ' . $vistos[$b]; }
    return $out;
}

/* ───────────────────────── crear y borrar paginas ───────────────────────── */

/** Direccion publica de una pagina: "about-us/index.html" -> "/about-us/". */
function cms_page_url(string $page): string
{
    $u = preg_replace('#(^|/)index\.html?$#i', '$1', $page);
    return cms_site_url() . $u;
}

/** Normaliza la direccion que escribe el usuario: "Nueva Página" -> "nueva-pagina". */
function cms_slug(string $s): string
{
    $s = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', trim($s)) ?: $s);
    $parts = [];
    foreach (explode('/', $s) as $seg) {
        $seg = trim((string) preg_replace('/[^a-z0-9]+/', '-', $seg), '-');
        if ($seg !== '') $parts[] = substr($seg, 0, 80);
    }
    return implode('/', array_slice($parts, 0, 4));
}

/**
 * Crea una pagina nueva copiando otra: mismo diseño, mismas partes
 * habilitadas y mismos contenidos. Despues se cambia lo que haga falta.
 */
function cms_create_page(string $from, string $title, string $slug, string $who): string
{
    if (!cms_page_ok($from)) throw new RuntimeException('Elegí la página de base');
    $title = trim(mb_substr($title, 0, 120));
    if ($title === '') throw new RuntimeException('Poné un título');
    $slug = cms_slug($slug !== '' ? $slug : $title);
    if ($slug === '' || $slug === 'cms' || str_starts_with($slug, 'cms/')) throw new RuntimeException('Esa dirección no se puede usar');

    $plana = !preg_match('#(^|/)index\.html?$#i', $from); /* el sitio usa nombre.html en vez de carpeta/index.html */
    $dest  = $plana ? $slug . '.html' : $slug . '/index.html';
    if (isset(cms_pages()[$dest]) || file_exists(cms_site_dir() . '/' . $dest)) throw new RuntimeException('Ya existe una página en /' . $slug . '/');

    $html = (string) file_get_contents(cms_original_file($from));
    /* con rutas relativas (css/estilo.css, ../img) la pagina tiene que quedar a la misma profundidad */
    $prof = fn($p) => substr_count($p, '/');
    if ($prof($dest) !== $prof($from) && preg_match('#\s(?:src|href)=["\'](?!https?:|//|/|\#|mailto:|tel:|data:)[^"\']+#i', $html)) {
        $dir = trim(dirname($from), './');
        throw new RuntimeException('Esta página usa rutas relativas: la nueva tiene que ir en la misma carpeta' . ($dir !== '' ? ' (' . $dir . '/…)' : ' (sin "/")'));
    }

    $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    /* con callback: un $ o una \ del titulo no se toman como referencias ("$100" no se pierde) */
    $html = (string) preg_replace_callback('#<title[^>]*>.*?</title>#is', fn() => '<title>' . $t . '</title>', $html, 1);
    $html = (string) preg_replace_callback('#(<meta[^>]+property=["\']og:title["\'][^>]+content=["\'])[^"\']*#i', fn($m) => $m[1] . $t, $html, 1);
    $url  = preg_replace('#(^|/)index\.html?$#i', '$1', $dest);
    $html = (string) preg_replace_callback('#(<link[^>]+rel=["\']canonical["\'][^>]+href=["\'])([^"\']*)#i', function ($m) use ($url) {
        $p = parse_url($m[2]);
        $origen = isset($p['scheme'], $p['host']) ? $p['scheme'] . '://' . $p['host'] : '';
        return $m[1] . $origen . '/' . $url;
    }, $html, 1);

    $live = cms_site_dir() . '/' . $dest;
    if (!is_dir(dirname($live))) mkdir(dirname($live), 0755, true);
    file_put_contents(cms_original_file($dest), $html);
    cms_touch_abs(cms_original_file($dest));
    file_put_contents($live, $html, LOCK_EX);
    cms_touch_abs($live);
    cms_write_json(cms_data('schema') . '/' . cms_fname($dest) . '.json', cms_schema($from));
    cms_write_json(cms_data('content') . '/' . cms_fname($dest) . '.json', cms_content($from));

    $pages = cms_pages();
    $pages[$dest] = ['title' => $title, 'published' => sha1($html), 'scanned' => gmdate('c'),
                     'created' => gmdate('c'), 'created_by' => $who, 'from' => $from];
    ksort($pages);
    cms_write_json(cms_data() . '/pages.json', $pages);
    $pages[$dest]['count'] = cms_count_parts($dest);
    cms_write_json(cms_data() . '/pages.json', $pages);
    cms_publish($dest, $who);
    return $dest;
}

/** Borra una pagina creada desde el panel. Las del sitio original no se borran. */
function cms_delete_page(string $page): void
{
    $pages = cms_pages();
    if (!isset($pages[$page])) throw new RuntimeException('Página desconocida');
    if (cms_is_home($page) || preg_match('#^404\.html?$#i', $page)) throw new RuntimeException('La página de inicio y la de error no se pueden borrar');
    $live = cms_site_dir() . '/' . $page;
    $bdir = cms_data('backups/' . cms_fname($page));
    if (is_file($live)) { copy($live, $bdir . '/' . gmdate('Ymd-His') . '-borrada.html'); unlink($live); cms_touch_abs($live); }
    $dir = dirname($live);
    if ($dir !== cms_site_dir() && is_dir($dir) && count((array) scandir($dir)) === 2) @rmdir($dir);
    foreach ([cms_original_file($page), cms_data('schema') . '/' . cms_fname($page) . '.json', cms_data('content') . '/' . cms_fname($page) . '.json'] as $f) {
        if (is_file($f)) { unlink($f); cms_touch_abs($f); }
    }
    unset($pages[$page]);
    cms_write_json(cms_data() . '/pages.json', $pages);
}

/* ───────────────────────── configuracion central ───────────────────────── */

/** Si el admin de contenidos puede ver y editar esa pagina. */
function cms_page_open(string $page): bool { return empty(cms_pages()[$page]['locked']); }

function cms_set_locked(array $locked): void
{
    $pages = cms_pages();
    foreach ($pages as $p => $_) {
        if (!array_key_exists($p, $locked)) continue;
        if ($locked[$p]) $pages[$p]['locked'] = true; else unset($pages[$p]['locked']);
    }
    cms_write_json(cms_data() . '/pages.json', $pages);
}

/** Un nombre corto para el panel a partir de lo que dice la parte. */
function cms_auto_label(DOMElement $el, string $type): string
{
    if ($type === 'imagen') {
        $img = strtolower($el->tagName) === 'img' ? $el : ($el->getElementsByTagName('img')->item(0));
        $t = $img instanceof DOMElement ? trim((string) $img->getAttribute('alt')) : '';
        return 'Imagen' . ($t !== '' ? ': ' . mb_substr($t, 0, 30) : '');
    }
    $t = trim((string) preg_replace('/\s+/', ' ', (string) $el->textContent));
    $t = mb_substr($t, 0, 40);
    if ($t !== '') return $t;
    if ($type === 'enlace') {
        /* links sin texto (logo, iconos): se nombran por lo que muestran o a donde van */
        $t = trim((string) ($el->getAttribute('aria-label') ?: $el->getAttribute('title')));
        $img = $el->getElementsByTagName('img')->item(0);
        if ($t === '' && $img instanceof DOMElement) $t = trim((string) $img->getAttribute('alt'));
        $href = trim((string) $el->getAttribute('href'));
        if ($t === '' && preg_match('#(instagram|facebook|linkedin|vimeo|youtube|tiktok|twitter|x\.com|whatsapp|wa\.me)#i', $href, $m)) $t = ucfirst(strtolower($m[1]));
        if ($t === '' && ($href === '/' || $href === './' || $href === 'index.html')) $t = 'Logo (va al inicio)';
        if ($t === '' && str_starts_with($href, 'mailto:')) $t = 'Email';
        if ($t === '' && $href !== '') $t = 'Link a ' . mb_substr($href, 0, 30);
        return $t !== '' ? mb_substr($t, 0, 40) : 'Botón / link';
    }
    return 'Texto';
}

/**
 * "Habilitar todo": deja editables todas las partes de los tipos elegidos
 * (texto, imagen, enlace) de una pagina, con sus propiedades por defecto.
 * $donde: 'pagina' (solo lo propio), 'comunes' (solo menu/pie) o 'todo'.
 * Lo que ya estaba habilitado no se toca. Devuelve cuantas agrego.
 */
function cms_enable_all(string $page, array $types, string $donde = 'pagina', string $solo = ''): int
{
    $types = array_values(array_intersect(['texto', 'imagen', 'enlace', 'bloque'], $types));
    $dom = cms_load($page);
    if (!$dom || !$types) return 0;
    $map = cms_keymap($dom);
    [$sp] = [cms_schema($page)];
    $gl = cms_globals();
    $n = 0;
    $bloques = in_array('bloque', $types, true) ? cms_block_plan($map, cms_sections_key($page)) : [];
    foreach ($map as $k => $el) {
        $k = (string) $k;
        $g = cms_gid($k);
        if (($donde === 'pagina' && $g !== '') || ($donde === 'comunes' && $g === '')) continue;
        if ($solo !== '' && $k !== $solo && !str_starts_with($k, $solo . '.')) continue;
        /* en el menu y el pie, las tiras de links quedan como lista: asi se pueden
           agregar, sacar y ordenar paginas */
        if ($g !== '' && in_array('enlace', $types, true) && !isset($gl[$g]['schema'][$k]) && cms_es_tira_de_links($el)) {
            $gl[$g]['schema'][$k] = ['label' => 'Lista de links: ' . cms_auto_label($el, 'texto'), 'type' => 'bloque',
                                     'tag' => strtolower($el->tagName), 'props' => ['lista']];
            $n++;
        }
        if (isset($bloques[$k])) {
            /* se suman las propiedades a lo que ya hubiera (no se pisa nada) */
            $b = $bloques[$k];
            if ($g === '') $cur =& $sp; else $cur =& $gl[$g]['schema'];
            if (!isset($cur[$k])) { $cur[$k] = $b; $n++; }
            elseif (($cur[$k]['type'] ?? '') === 'bloque') {
                $antes = (array) $cur[$k]['props'];
                $cur[$k]['props'] = array_values(array_unique(array_merge($antes, $b['props'])));
                if (count($cur[$k]['props']) > count($antes)) $n++;
            }
            unset($cur);
        }
        $type = cms_type($el);
        if (!in_array($type, $types, true) || $type === 'bloque') continue;
        $tag = strtolower($el->tagName);
        /* la <img> de un <picture> ya va con el picture; lo de adentro de un link, con el link */
        if ($tag === 'img' && $el->parentNode instanceof DOMElement && strtolower($el->parentNode->tagName) === 'picture') continue;
        if ($type === 'texto') {
            /* un texto con links o fotos adentro se perderia al reemplazarlo */
            if ($el->getElementsByTagName('a')->length || $el->getElementsByTagName('img')->length) continue;
            for ($p = $el->parentNode; $p instanceof DOMElement; $p = $p->parentNode) {
                if (in_array(strtolower($p->tagName), ['a', 'button'], true) && in_array('enlace', $types, true)) continue 2;
            }
        }
        $entry = ['label' => cms_auto_label($el, $type), 'type' => $type, 'tag' => $tag, 'props' => cms_default_props($type)];
        if ($g === '') {
            if (isset($sp[$k])) continue;
            $sp[$k] = $entry;
        } else {
            if (isset($gl[$g]['schema'][$k])) continue;
            $gl[$g]['schema'][$k] = $entry;
        }
        $n++;
    }
    if ($n) {
        cms_write_json(cms_data('schema') . '/' . cms_fname($page) . '.json', $sp);
        cms_save_globals($gl);
    }
    return $n;
}

/** Un contenedor con 3 o mas hijos donde la mayoria son (o tienen) un link: un menu. */
function cms_es_tira_de_links(DOMElement $el): bool
{
    $kids = cms_children($el);
    if (count($kids) < 3) return false;
    $links = 0;
    foreach ($kids as $c) {
        $t = strtolower($c->tagName);
        if ($t === 'a' || ($c->getElementsByTagName('a')->length === 1 && $c->getElementsByTagName('*')->length <= 3)) $links++;
    }
    return $links >= 3 && $links * 2 >= count($kids);
}

/** Saca todo lo habilitado de una pagina (no toca menu/pie ni los contenidos guardados). */
function cms_disable_all(string $page): void
{
    cms_write_json(cms_data('schema') . '/' . cms_fname($page) . '.json', []);
}

/** Los hijos "de verdad" de un elemento, con el mismo numero que les da cms_walk. */
function cms_children(DOMElement $el): array
{
    $out = [];
    $i = 0;
    foreach ($el->childNodes as $n) {
        if (!($n instanceof DOMElement)) continue;
        if (!isset(cms_blind()[strtolower($n->tagName)])) $out[$i] = $n;
        $i++;
    }
    return $out;
}

/** Elementos de la lista tal como vienen en el molde: uno por hijo. */
function cms_list_defaults(string $page, array $schema): array
{
    $out = [];
    $lists = array_map('strval', array_keys(array_filter($schema, fn($s) => in_array('lista', (array) ($s['props'] ?? []), true))));
    if (!$lists) return $out;
    $dom = cms_load($page);
    if (!$dom) return $out;
    foreach (cms_keymap($dom) as $k => $el) {
        if (!in_array((string) $k, $lists, true)) continue;
        $out[$k] = [];
        foreach (array_keys(cms_children($el)) as $i) $out[$k][] = ['src' => $i, 'id' => ''];
    }
    return $out;
}

/**
 * Limpia todo lo que manda el panel antes de guardarlo o de mostrarlo.
 * Devuelve [contenido limpio, error o ''].
 */
function cms_clean_content(array $raw, array $schema, bool $tolerante = false): array
{
    $cat = cms_catalog();
    $out = [];
    foreach ($raw as $k => $vals) {
        $k = (string) $k;
        if (!preg_match(CMS_KEY_RE, $k) || !is_array($vals)) continue;
        $s = $schema[cms_base_key($k)] ?? null;
        if (!$s) continue;
        $props = (array) $s['props'];
        foreach ($vals as $prop => $v) {
            $prop = (string) $prop;
            if ($prop === '@m') {
                if (!is_array($v)) continue;
                foreach ($v as $mp => $mv) {
                    if (!in_array($mp, $props, true) || !in_array($mp, CMS_STYLE_PROPS, true)) continue;
                    $c = cms_clean_value((string) $mp, $mv);
                    if ($c === null) { if ($tolerante) continue; return [[], 'Valor no válido en "' . $cat[$mp]['label'] . '" (celular)']; }
                    $out[$k]['@m'][$mp] = $c;
                }
                continue;
            }
            if ($prop === '_items') {
                if (!in_array('lista', $props, true) || str_contains($k, '@') || !is_array($v)) continue;
                $items = [];
                $vistos = [];
                foreach (array_slice($v, 0, 200) as $it) {
                    if (!is_array($it)) continue;
                    $src = (int) ($it['src'] ?? -1);
                    $id  = (string) ($it['id'] ?? '');
                    if ($src < 0 || $src > 5000) continue;
                    if ($id !== '' && !preg_match('/^[a-z0-9]{1,12}$/', $id)) continue;
                    $marca = $id === '' ? 'o' . $src : $id;
                    if (isset($vistos[$marca])) continue;
                    $vistos[$marca] = 1;
                    $items[] = ['src' => $src, 'id' => $id];
                }
                $out[$k]['_items'] = $items;
                continue;
            }
            if (!in_array($prop, $props, true) || $prop === 'lista') continue;
            $c = cms_clean_value($prop, $v);
            if ($c === null) { if ($tolerante) continue; return [[], 'Valor no válido en "' . ($cat[$prop]['label'] ?? $prop) . '"']; }
            $out[$k][$prop] = $c;
        }
    }
    return [$out, ''];
}

/**
 * Arma el HTML de una pagina.
 *   $mode = 'live'   -> lo que ve el publico
 *           'super'  -> vista del admin principal (todo se puede marcar)
 *           'editor' -> vista del admin de contenidos (solo lo habilitado)
 * $content permite mostrar cambios todavia sin guardar (vista previa).
 */
function cms_render(string $page, string $mode = 'live', ?array $content = null): string
{
    $dom = cms_load($page);
    if (!$dom) return '';
    $map     = cms_keymap($dom);
    $ids     = [];
    foreach (array_keys($map) as $k) { $g = cms_gid((string) $k); if ($g !== '') $ids[$g] = 1; }
    $schema  = cms_schema_all($page, array_keys($ids));
    $content = $content ?? cms_content_all($page, array_keys($ids));
    $doc     = $dom['doc'];
    $xp      = new DOMXPath($doc);

    /* 1. cada elemento recibe su direccion de molde (las partes comunes, la suya) */
    $ocultos = cms_hidden_modules($page);
    foreach ($map as $k => $el) {
        $el->setAttribute('data-cms-p', (string) $k);
        if (!preg_match('#^g-([a-z0-9]+)/0$#', (string) $k, $gm)) continue;
        /* la raiz de un modulo: se marca para el panel y, si esta apagado en esta pagina, se saca */
        if ($mode !== 'live') {
            $el->setAttribute('data-cms-g', $gm[1]);
            $el->setAttribute('data-cms-gl', (string) (cms_globals()[$gm[1]]['label'] ?? ''));
        }
        if (in_array($gm[1], $ocultos, true)) {
            if ($mode === 'live') $el->parentNode->removeChild($el);
            else $el->setAttribute('data-cms-off', '1');
        }
    }

    /* 2. listas: se reordenan, duplican o borran los bloques de adentro */
    /* de adentro hacia afuera: asi una seccion duplicada se lleva sus listas ya armadas */
    $listas = array_filter($schema, fn($s) => in_array('lista', (array) $s['props'], true));
    uksort($listas, fn($a, $b) => substr_count((string) $b, '.') <=> substr_count((string) $a, '.'));
    foreach ($listas as $k => $s) {
        $el = $xp->query('//*[@data-cms-p="' . $k . '"]')->item(0);
        if (!($el instanceof DOMElement)) continue;
        $items = $content[$k]['_items'] ?? null;
        cms_apply_list($el, (string) $k, is_array($items) ? $items : null, $mode !== 'live');
    }

    /* 3. valores de cada parte */
    $css = ['d' => [], 'm' => []];
    foreach (iterator_to_array($xp->query('//*[@data-cms-p]')) as $el) {
        /** @var DOMElement $el */
        $k = $el->getAttribute('data-cms-p');
        $el->removeAttribute('data-cms-p');
        $s = $schema[cms_base_key($k)] ?? null;
        $v = $s ? ($content[$k] ?? []) : [];
        $props = $s ? array_flip((array) $s['props']) : [];
        $dv = array_intersect_key($v, $props);
        $mv = is_array($v['@m'] ?? null) ? array_intersect_key($v['@m'], $props) : [];

        if ($dv) cms_apply_dom($el, $dv, $doc);
        $dcss = cms_css($dv);
        $mcss = cms_css($mv, isset($dv['visible']) && $dv['visible'] === false);
        $sel = '[data-cms-k="' . $k . '"]';
        if ($dcss !== '') $css['d'][] = $sel . '{' . $dcss . '}';
        if ($mcss !== '') $css['m'][] = $sel . '{' . $mcss . '}';

        $marcar = $mode === 'super' || ($mode === 'editor' && $s) || $dcss !== '' || $mcss !== '';
        if ($marcar) $el->setAttribute('data-cms-k', $k);
        if ($mode === 'super') {
            $el->setAttribute('data-cms-t', cms_type($el));
            if ($s) $el->setAttribute('data-cms-on', '1');
        } elseif ($mode === 'editor' && $s) {
            $el->setAttribute('data-cms-t', (string) ($s['type'] ?? cms_type($el)));
            $el->setAttribute('data-cms-on', '1');
        }
    }

    $hoja = implode("\n", $css['d']);
    if ($css['m']) $hoja .= "\n@media (max-width: " . CMS_MOBILE_MAX . "px) {\n" . implode("\n", $css['m']) . "\n}";
    if ($dom['head'] && ($hoja !== '' || $mode !== 'live')) {
        $st = $doc->createElement('style');
        $st->setAttribute('id', 'cms-css');
        $st->appendChild($doc->createTextNode("\n" . $hoja . "\n"));
        $dom['head']->appendChild($st);
    }

    if ($mode !== 'live') {
        /* la vista previa vive en /cms/preview.php: con <base> las rutas
           relativas del sitio (css/, img/) siguen funcionando */
        $dir  = trim(dirname($page), './');
        $base = cms_site_url() . ($dir !== '' ? $dir . '/' : '');
        if ($dom['head']) {
            $b = $doc->createElement('base');
            $b->setAttribute('href', $base);
            $dom['head']->insertBefore($b, $dom['head']->firstChild);
            $l = $doc->createElement('link');
            $l->setAttribute('rel', 'stylesheet');
            $l->setAttribute('href', cms_site_url() . 'cms/assets/frame.css?v=14');
            $dom['head']->appendChild($l);
        }
        $js = $doc->createElement('script');
        $js->setAttribute('src', cms_site_url() . 'cms/assets/frame.js?v=17');
        $js->setAttribute('data-mode', $mode);
        $dom['body']->appendChild($js);
    }
    return cms_save_dom($dom);
}

/** Reordena / duplica / borra los bloques de una lista. */
function cms_apply_list(DOMElement $list, string $k, ?array $items, bool $marcar): void
{
    $kids = cms_children($list);
    if ($items === null) {
        $items = [];
        foreach (array_keys($kids) as $i) $items[] = ['src' => $i, 'id' => ''];
    }
    $usados = [];
    $nuevos = [];
    foreach ($items as $it) {
        $src = (int) ($it['src'] ?? -1);
        $id  = (string) ($it['id'] ?? '');
        if (!isset($kids[$src])) continue;
        if ($id === '' && !isset($usados[$src])) {
            $usados[$src] = 1;
            $nodo = $kids[$src];
        } else {
            if ($id === '') continue;
            $nodo = $kids[$src]->cloneNode(true);
            /* la copia y todo lo de adentro llevan el sufijo de la copia */
            $todos = array_merge([$nodo], iterator_to_array($nodo->getElementsByTagName('*')));
            foreach ($todos as $e) {
                if ($e->hasAttribute('data-cms-p')) $e->setAttribute('data-cms-p', $e->getAttribute('data-cms-p') . '@' . $id);
                /* una lista de adentro de la copia ya no es la del original (el panel no la confunde) */
                if ($e->hasAttribute('data-cms-list')) $e->setAttribute('data-cms-list', $e->getAttribute('data-cms-list') . '@' . $id);
                if ($e->hasAttribute('id')) $e->removeAttribute('id'); /* no repetir ids del HTML */
            }
        }
        $nuevos[] = $nodo;
    }
    /* sale todo lo que habia (sin tocar scripts ni comentarios) y entra la lista nueva */
    foreach ($kids as $n) if ($n->parentNode === $list) $list->removeChild($n);
    $ref = null;
    foreach ($list->childNodes as $n) { if ($n instanceof DOMElement) { $ref = $n; break; } }
    foreach ($nuevos as $pos => $n) {
        if ($marcar) {
            $n->setAttribute('data-cms-list', $k);
            $n->setAttribute('data-cms-item', (string) $pos);
        }
        $list->insertBefore($n, $ref);
        $list->insertBefore($list->ownerDocument->createTextNode("\n"), $ref);
    }
}

/** Cambios que no son de estilo: texto, link, imagen y descripcion. */
function cms_apply_dom(DOMElement $el, array $v, DOMDocument $doc): void
{
    $tag = strtolower($el->tagName);

    if (isset($v['texto']) && $v['texto'] !== '' && $tag !== 'img') {
        while ($el->firstChild) $el->removeChild($el->firstChild);
        foreach (explode("\n", (string) $v['texto']) as $i => $line) {
            if ($i > 0) $el->appendChild($doc->createElement('br'));
            $el->appendChild($doc->createTextNode($line));
        }
    }
    if (isset($v['enlace']) && $v['enlace'] !== '' && $tag === 'a') $el->setAttribute('href', (string) $v['enlace']);
    if (isset($v['imagen']) && $v['imagen'] !== '') {
        if ($tag === 'img') {
            $el->setAttribute('src', (string) $v['imagen']);
            $el->removeAttribute('srcset'); /* si no, el navegador sigue mostrando la vieja */
        } elseif ($tag === 'picture') {
            foreach ($el->getElementsByTagName('img') as $img) { $img->setAttribute('src', (string) $v['imagen']); $img->removeAttribute('srcset'); }
            foreach (iterator_to_array($el->getElementsByTagName('source')) as $s) $s->parentNode->removeChild($s);
        }
    }
    if (isset($v['alt']) && $v['alt'] !== '' && $tag === 'img') $el->setAttribute('alt', (string) $v['alt']);
}

/**
 * Traduce los valores de estilo a CSS. Va con !important para ganarle a la
 * hoja de estilos del sitio. $ocultoEnCompu: si en compu esta oculto y en
 * celular se pide mostrar, hay que "des-ocultarlo".
 */
function cms_css(array $v, bool $ocultoEnCompu = false): string
{
    $c = [];
    if (!empty($v['color']))        $c[] = 'color:' . $v['color'];
    if (!empty($v['fondo']))        $c[] = 'background-color:' . $v['fondo'];
    if (!empty($v['fondo_imagen'])) {
        $c[] = "background-image:url('" . str_replace(["'", '"', ')', '(', '\\', '<', '>'], '', (string) $v['fondo_imagen']) . "')";
        $c[] = 'background-size:cover';
        $c[] = 'background-position:center';
    }
    if (($v['tamano_letra'] ?? '') !== '') $c[] = 'font-size:' . (float) $v['tamano_letra'] . 'px';
    if (!empty($v['peso']))         $c[] = 'font-weight:' . $v['peso'];
    if (!empty($v['alineacion']))   $c[] = 'text-align:' . $v['alineacion'];
    if (!empty($v['ancho']))        $c[] = 'width:' . $v['ancho'];
    if (!empty($v['alto']))         { $c[] = 'height:' . $v['alto']; $c[] = 'object-fit:cover'; }
    if (!empty($v['filtro']))       $c[] = 'filter:' . $v['filtro'];
    if (($v['opacidad'] ?? '') !== '') $c[] = 'opacity:' . ((float) $v['opacidad'] / 100);
    if (($v['redondeo'] ?? '') !== '') $c[] = 'border-radius:' . (float) $v['redondeo'] . 'px';
    foreach (['margen' => 'margin', 'relleno' => 'padding'] as $p => $css) {
        if (!is_array($v[$p] ?? null)) continue;
        foreach (['t' => 'top', 'r' => 'right', 'b' => 'bottom', 'l' => 'left'] as $s => $side) {
            if (($v[$p][$s] ?? '') !== '') $c[] = $css . '-' . $side . ':' . (int) $v[$p][$s] . 'px';
        }
    }
    if (array_key_exists('visible', $v)) {
        if ($v['visible'] === false) $c[] = 'display:none';
        elseif ($ocultoEnCompu) $c[] = 'display:revert';
    }
    return $c ? implode(' !important;', $c) . ' !important' : '';
}

/* ───────────────────────── publicar ───────────────────────── */

/** Escribe el HTML final encima del archivo del sitio, con copia de seguridad. */
function cms_publish(string $page, string $who): void
{
    /* en borrador se guarda todo pero no se escribe el archivo publico */
    if (!empty(cms_pages()[$page]['draft'])) return;
    $html = cms_render($page, 'live');
    if ($html === '') return;
    $html = cms_inject_code($html);
    $live = cms_site_dir() . '/' . $page;

    $bdir = cms_data('backups/' . cms_fname($page));
    if (is_file($live)) copy($live, $bdir . '/' . gmdate('Ymd-His') . '.html');
    $todas = (array) glob($bdir . '/*.html');
    sort($todas);
    while (count($todas) > 20) @unlink((string) array_shift($todas));

    file_put_contents($live, $html, LOCK_EX);
    cms_touch_abs($live);

    $pages = cms_pages();
    if (isset($pages[$page])) {
        $pages[$page]['published']    = sha1($html);
        $pages[$page]['published_at'] = gmdate('c');
        $pages[$page]['published_by'] = $who;
        cms_write_json(cms_data() . '/pages.json', $pages);
    }
}

/* ───────────────────────── GitHub ───────────────────────── */

/** Anota un archivo que cambio, para el commit automatico (ver git.php). */
function cms_touch_abs(string $abs): void
{
    $base = str_replace('\\', '/', cms_site_dir()) . '/';
    $abs  = str_replace('\\', '/', $abs);
    if (str_starts_with($abs, $base)) cms_touch(substr($abs, strlen($base)));
}

require_once __DIR__ . '/git.php';

/* ───────────────────────── borrador / activa ───────────────────────── */

function cms_is_home(string $page): bool { return (bool) preg_match('#^index\.html?$#i', $page); }

/**
 * Pasa una pagina a borrador (sale del sitio: el archivo publico se guarda
 * como copia y se saca) o la vuelve a activar (se publica de nuevo).
 * En borrador se puede seguir editando desde el panel.
 */
function cms_set_draft(string $page, bool $draft, string $who): void
{
    $pages = cms_pages();
    if (!isset($pages[$page])) throw new RuntimeException('Página desconocida');
    if ($draft && (cms_is_home($page) || preg_match('#^404\.html?$#i', $page))) {
        throw new RuntimeException('La página de inicio y la de error no pueden pasar a borrador');
    }
    $live = cms_site_dir() . '/' . $page;
    if ($draft) {
        if (is_file($live)) {
            copy($live, cms_data('backups/' . cms_fname($page)) . '/' . gmdate('Ymd-His') . '-borrador.html');
            unlink($live);
            cms_touch_abs($live);
        }
        $pages[$page]['draft'] = true;
        cms_write_json(cms_data() . '/pages.json', $pages);
    } else {
        unset($pages[$page]['draft']);
        cms_write_json(cms_data() . '/pages.json', $pages);
        if (!is_dir(dirname($live))) mkdir(dirname($live), 0755, true);
        cms_publish($page, $who);
    }
}

/* ───────────────────────── modulos por pagina ─────────────────────────
   Los modulos son las partes comunes (encabezado, menu, pie). Cada pagina
   puede mostrarlos o no: se guarda en pages.json como "hide": [ids]. */

/** Que modulos estan apagados en una pagina. */
function cms_hidden_modules(string $page): array
{
    $h = cms_pages()[$page]['hide'] ?? [];
    return is_array($h) ? array_values(array_map('strval', $h)) : [];
}

/** Prende o apaga un modulo en varias paginas: [pagina => true (se ve) | false (oculto)]. */
function cms_set_module_pages(string $id, array $usar, string $who): int
{
    if (!isset(cms_globals()[$id])) throw new RuntimeException('No existe ese módulo');
    $pages = cms_pages();
    $cambio = [];
    foreach ($usar as $p => $on) {
        $p = (string) $p;
        if (!isset($pages[$p])) continue;
        $h = array_values(array_diff(cms_hidden_modules($p), [$id]));
        if (!$on) $h[] = $id;
        $antes = $pages[$p]['hide'] ?? [];
        if ($h) $pages[$p]['hide'] = $h; else unset($pages[$p]['hide']);
        if (($pages[$p]['hide'] ?? []) != $antes) $cambio[] = $p;
    }
    cms_write_json(cms_data() . '/pages.json', $pages);
    foreach ($cambio as $p) cms_publish($p, $who);
    return count($cambio);
}

function cms_rename_global(string $id, string $label): void
{
    $gl = cms_globals();
    if (!isset($gl[$id])) throw new RuntimeException('No existe ese módulo');
    $label = trim(mb_substr($label, 0, 40));
    if ($label === '') throw new RuntimeException('Poné un nombre');
    $gl[$id]['label'] = $label;
    cms_save_globals($gl);
}

/** Para el panel: cada modulo, en que paginas esta y en cuales se ve. */
function cms_modules_overview(): array
{
    $out = [];
    foreach (cms_globals() as $id => $g) {
        $out[$id] = ['label' => $g['label'] ?? $id, 'sig' => $g['sig'] ?? '', 'parts' => count((array) ($g['schema'] ?? [])), 'pages' => []];
    }
    foreach (array_keys(cms_pages()) as $p) {
        $p = (string) $p;
        $ocultos = cms_hidden_modules($p);
        foreach (cms_page_globals($p) as $id) {
            if (isset($out[$id])) $out[$id]['pages'][$p] = !in_array($id, $ocultos, true);
        }
    }
    return $out;
}

/* ───────────────────────── secciones ─────────────────────────
   Las secciones de una pagina son los bloques de su contenedor principal
   (normalmente <main>). Se manejan como una lista: duplicar, ordenar,
   ocultar y sacar, sin tocar el molde. */

/** Direccion del contenedor de secciones de una pagina ('' si no se encuentra). */
function cms_sections_key(string $page): string
{
    $dom = cms_load($page);
    if (!$dom) return '';
    $mejor = '';
    $max = 0;
    foreach (cms_keymap($dom) as $k => $el) {
        $k = (string) $k;
        if (cms_gid($k) !== '') continue;
        $n = count(cms_children($el));
        if (strtolower($el->tagName) === 'main' && $n >= 2) return $k;
        if (substr_count($k, '.') > 1 || $n < 3) continue;
        $bloques = 0;
        foreach (cms_children($el) as $c) if (in_array(strtolower($c->tagName), ['section', 'article', 'div'], true)) $bloques++;
        if ($bloques >= 3 && $bloques > $max) { $max = $bloques; $mejor = $k; }
    }
    return $mejor;
}

/** Habilita el manejo de secciones en una pagina. Devuelve la direccion del contenedor. */
function cms_enable_sections(string $page): string
{
    $k = cms_sections_key($page);
    if ($k === '') throw new RuntimeException('No encontré las secciones de esta página');
    $sc = cms_schema($page);
    if (!in_array('lista', (array) ($sc[$k]['props'] ?? []), true)) {
        $sc[$k] = ['label' => 'Secciones de la página', 'type' => 'bloque', 'tag' => 'main',
                   'props' => array_values(array_unique(array_merge((array) ($sc[$k]['props'] ?? []), ['lista'])))];
        cms_write_json(cms_data('schema') . '/' . cms_fname($page) . '.json', $sc);
    }
    return $k;
}

/* ───────────────────────── contenedores editables ─────────────────────────
   "Habilitar todo" con la opcion de bloques deja editable la estructura:
   - grupos de cosas repetidas (logos, tarjetas, fotos) como LISTA: agregar,
     sacar, duplicar y ordenar, mas sus espacios;
   - cada seccion: espacios, fondo e imagen de fondo;
   - los contenedores entre la seccion y una lista (el carrusel, la grilla):
     espacios. */

/** Firma de un elemento para comparar hermanos: etiqueta + clases. */
function cms_firma(DOMElement $el): string
{
    $cls = preg_split('/\s+/', trim((string) $el->getAttribute('class'))) ?: [];
    $cls = array_filter($cls, fn($c) => $c !== '' && !in_array($c, ['reveal', 'is-active', 'active', 'is-open'], true));
    sort($cls);
    return strtolower($el->tagName) . '.' . implode('.', $cls);
}

/** Un contenedor cuyos hijos son "lo mismo repetido": un grupo de logos, tarjetas, fotos. */
function cms_es_repetido(DOMElement $el): bool
{
    $kids = cms_children($el);
    if (count($kids) < 2) return false;
    $cuenta = [];
    foreach ($kids as $c) $cuenta[cms_firma($c)] = ($cuenta[cms_firma($c)] ?? 0) + 1;
    arsort($cuenta);
    $firma = (string) array_key_first($cuenta);
    $iguales = reset($cuenta);
    if ($iguales < 2 || $iguales < count($kids) * 0.8) return false;
    /* que sean "cosas", no parrafos sueltos: con clase, o items de lista, o con imagen/link adentro */
    [$tag, $clases] = array_pad(explode('.', $firma, 2), 2, '');
    if ($clases !== '' || in_array($tag, ['li', 'article', 'figure'], true)) return true;
    foreach ($kids as $c) if ($c->getElementsByTagName('img')->length || $c->getElementsByTagName('a')->length || in_array(strtolower($c->tagName), ['img', 'a'], true)) return true;
    return false;
}

/** Nombre legible de un contenedor a partir de su clase: "logo-carousel__track" -> "logo carousel track". */
function cms_block_name(DOMElement $el): string
{
    $hd = null;
    foreach (['h1', 'h2', 'h3', 'h4'] as $h) { $hd = $el->getElementsByTagName($h)->item(0); if ($hd) break; }
    $cls = array_values(array_diff(preg_split('/\s+/', trim((string) $el->getAttribute('class'))) ?: [], ['cmsw', 'reveal', '']));
    $c = trim((string) ($cls[0] ?? ''));
    $c = trim((string) preg_replace('/[-_]+/', ' ', $c));
    /* los bloques del CMS: "cmsw slider track" -> "slider track" */
    $c = trim((string) preg_replace('/^cmsw\b\s*/', '', $c)) ?: ($c !== '' ? 'bloque' : '');
    return $c !== '' ? $c : ($hd ? mb_substr(trim((string) preg_replace('/\s+/', ' ', $hd->textContent)), 0, 30) : strtolower($el->tagName));
}

/**
 * Que contenedores de la pagina quedan editables y con que propiedades.
 * Devuelve [direccion => entrada de schema].
 */
function cms_block_plan(array $map, string $secciones): array
{
    $plan = [];
    $padre = fn(string $k) => strpos($k, '.') === false ? (str_contains($k, '/') ? '' : '') : substr($k, 0, (int) strrpos($k, '.'));
    $listas = [];
    foreach ($map as $k => $el) {
        $k = (string) $k;
        if ($k === $secciones || !preg_match(CMS_SCHEMA_KEY_RE, $k)) continue;
        if (cms_es_repetido($el)) {
            $listas[] = $k;
            $kids = cms_children($el);
            $primero = reset($kids);
            $que = $primero && $primero->getElementsByTagName('img')->length ? 'imágenes' : 'bloques';
            $plan[$k] = ['label' => 'Lista de ' . $que . ': ' . cms_block_name($el), 'type' => 'bloque', 'tag' => strtolower($el->tagName),
                         'props' => ['lista', 'relleno', 'margen']];
        }
    }
    /* secciones: espacios y fondo */
    if ($secciones !== '') {
        foreach ($map as $k => $el) {
            $k = (string) $k;
            if ($padre($k) !== $secciones || cms_type($el) !== 'bloque') continue;
            $plan[$k] = ['label' => 'Sección: ' . cms_block_name($el), 'type' => 'bloque', 'tag' => strtolower($el->tagName),
                         'props' => array_values(array_unique(array_merge($plan[$k]['props'] ?? [], ['relleno', 'margen', 'fondo', 'fondo_imagen'])))];
        }
    }
    /* entre la seccion y la lista (el carrusel, la grilla): espacios */
    foreach ($listas as $L) {
        for ($k = $padre($L); $k !== '' && $k !== $secciones && $padre($k) !== $secciones && isset($map[$k]); $k = $padre($k)) {
            if (cms_type($map[$k]) !== 'bloque' || isset($plan[$k])) continue;
            $plan[$k] = ['label' => 'Contenedor: ' . cms_block_name($map[$k]), 'type' => 'bloque', 'tag' => strtolower($map[$k]->tagName),
                         'props' => ['relleno', 'margen']];
        }
    }
    return $plan;
}
/* ───────────────────────── agregar bloques ─────────────────────────
   Un bloque nuevo (de la biblioteca o copiado de otra pagina) se agrega al
   FINAL del contenedor de secciones del molde: asi ninguna otra parte cambia
   de direccion. Despues se ubica donde se quiera con el orden de la lista. */

/** El HTML de una parte de una pagina, tal cual (con sus <svg>). */
function cms_part_html(string $page, string $k): string
{
    $dom = cms_load($page);
    if (!$dom) throw new RuntimeException('Página desconocida');
    $el = cms_keymap($dom)[$k] ?? null;
    if (!$el) throw new RuntimeException('No encontré esa sección');
    $html = $dom['doc']->saveHTML($el);
    return (string) preg_replace_callback('#<!--cms-svg-(\d+)-->#', fn($m) => $dom['svgs'][(int) $m[1]] ?? '', $html);
}

/**
 * Agrega un bloque a una pagina. $after = posicion de la seccion despues de la
 * cual va (-1 = al principio, null = al final). $src = [pagina, direccion] si
 * es copia de otra pagina (se copian tambien sus partes editables y contenidos).
 * Devuelve la direccion nueva.
 */
function cms_insert_block(string $page, string $html, ?int $after, ?array $src, string $who, ?array $afterItem = null): string
{
    $L = cms_enable_sections($page);
    $dom = cms_load($page);
    $cont = cms_keymap($dom)[$L] ?? null;
    if (!$cont) throw new RuntimeException('No encontré dónde agregar');

    /* los <svg> se guardan aparte, igual que al cargar el molde */
    $html = (string) preg_replace_callback('#<!--.*?-->|<svg\b.*?</svg>#is', function ($m) use (&$dom) {
        if (strncmp($m[0], '<!--', 4) === 0) return $m[0];
        $dom['svgs'][] = $m[0];
        return '<!--cms-svg-' . (count($dom['svgs']) - 1) . '-->';
    }, $html);
    $tmp = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $tmp->loadHTML('<?xml encoding="UTF-8"><div id="cms-nuevo">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $wrap = $tmp->getElementById('cms-nuevo');
    $nodo = null;
    foreach ($wrap ? $wrap->childNodes : [] as $c) if ($c instanceof DOMElement) { $nodo = $c; break; }
    if (!$nodo) throw new RuntimeException('El bloque está vacío');

    $i = 0;
    foreach ($cont->childNodes as $c) if ($c instanceof DOMElement) $i++;
    $cont->appendChild($dom['doc']->createTextNode("\n"));
    $cont->appendChild($dom['doc']->importNode($nodo, true));
    $nuevo = $L . '.' . $i;

    file_put_contents(cms_original_file($page), cms_save_dom($dom));
    cms_touch_abs(cms_original_file($page));

    /* copia de otra pagina: se traen sus partes editables y contenidos */
    $sc = cms_schema($page);
    $co = cms_content($page);
    if ($src) {
        [$sp, $sk] = $src;
        $mover = function (array $a) use ($sk, $nuevo) {
            $o = [];
            foreach ($a as $k => $v) {
                $k = (string) $k;
                $b = cms_base_key($k);
                if ($b === $sk || str_starts_with($b, $sk . '.')) $o[$nuevo . substr($k, strlen($sk))] = $v;
            }
            return $o;
        };
        $sc += $mover(cms_schema((string) $sp));
        $co += $mover(cms_content((string) $sp));
    }
    /* el orden: se agrega a la lista de secciones en el lugar pedido */
    $items = $co[$L]['_items'] ?? null;
    if (!is_array($items)) {
        $items = [];
        for ($j = 0; $j < $i; $j++) $items[] = ['src' => $j, 'id' => ''];
        $items = array_values(array_filter($items, fn($it) => isset(cms_children($cont)[$it['src']])));
    }
    $pos = $after === null ? count($items) : max(0, min(count($items), $after + 1));
    /* el panel dice despues de cual seccion (no solo el numero): asi vale aunque el orden
       que se ve todavia no estuviera publicado */
    if ($afterItem !== null && $after !== null && $after >= 0) {
        foreach ($items as $j => $it) {
            if ((int) $it['src'] === (int) ($afterItem['src'] ?? -1) && (string) ($it['id'] ?? '') === (string) ($afterItem['id'] ?? '')) { $pos = $j + 1; break; }
        }
    }
    array_splice($items, $pos, 0, [['src' => $i, 'id' => '']]);
    $co[$L]['_items'] = $items;
    cms_write_json(cms_data('schema') . '/' . cms_fname($page) . '.json', $sc);
    cms_write_json(cms_data('content') . '/' . cms_fname($page) . '.json', $co);

    /* un bloque de la biblioteca queda todo editable */
    if (!$src) cms_enable_all($page, ['texto', 'imagen', 'enlace', 'bloque'], 'pagina', $nuevo);
    cms_publish($page, $who);
    return $nuevo;
}

/** Todas las secciones de todas las paginas, para la biblioteca "De este sitio". */
function cms_site_sections(): array
{
    $out = [];
    foreach (cms_pages() as $p => $x) {
        $p = (string) $p;
        if (preg_match('#^404#', $p)) continue;
        $L = cms_sections_key($p);
        if ($L === '') continue;
        $dom = cms_load($p);
        $cont = cms_keymap($dom)[$L] ?? null;
        if (!$cont) continue;
        foreach (cms_children($cont) as $i => $el) {
            $hd = null;
            foreach (['h1', 'h2', 'h3', 'h4'] as $h) { $hd = $el->getElementsByTagName($h)->item(0); if ($hd) break; }
            $t = $hd ? trim((string) preg_replace('/\s+/', ' ', $hd->textContent)) : '';
            if ($t === '') $t = cms_block_name($el);
            $img = $el->getElementsByTagName('img')->item(0);
            $out[] = ['page' => $p, 'k' => $L . '.' . $i, 'name' => mb_substr($t, 0, 50),
                      'kind' => $el->getElementsByTagName('video')->length ? 'video' : ($el->getElementsByTagName('img')->length > 2 ? 'galeria' : ($img ? 'imagen' : 'texto')),
                      'thumb' => $img instanceof DOMElement ? (string) $img->getAttribute('src') : ''];
        }
    }
    return $out;
}
/* ───────────────────────── código del sitio ─────────────────────────
   Analytics, Tag Manager, píxeles: se pegan una vez en ⚙ Configuración y
   el CMS los agrega a TODAS las páginas al publicar (como el "Custom code"
   de Elementor). El molde no se toca. */

function cms_site_code(): array
{
    $c = cms_read_json(cms_data() . '/site.json', []);
    return ['head' => (string) ($c['head'] ?? ''), 'body' => (string) ($c['body'] ?? '')];
}

function cms_save_site_code(string $head, string $body): void
{
    $c = cms_read_json(cms_data() . '/site.json', []);
    $c['head'] = $head;
    $c['body'] = $body;
    cms_write_json(cms_data() . '/site.json', $c);
}

/** Agrega el código del sitio: el de <head> justo después de <head>, el de <body> al abrir el body. */
function cms_inject_code(string $html): string
{
    $c = cms_site_code();
    if (trim($c['head']) !== '') {
        $html = (string) preg_replace_callback('#<head\b[^>]*>#i', fn($m) => $m[0] . "\n<!-- cms:codigo-head -->\n" . $c['head'] . "\n<!-- /cms:codigo-head -->", $html, 1);
    }
    if (trim($c['body']) !== '') {
        $html = (string) preg_replace_callback('#<body\b[^>]*>#i', fn($m) => $m[0] . "\n<!-- cms:codigo-body -->\n" . $c['body'] . "\n<!-- /cms:codigo-body -->", $html, 1);
    }
    return $html;
}