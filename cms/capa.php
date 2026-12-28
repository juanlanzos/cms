<?php
declare(strict_types=1);
/**
 * PÁGINAS PHP ("capa"). El CMS edita páginas que arma PHP (no solo archivos .html):
 *  - En config.php del sitio: 'paginas_php' => ['/' => 'Inicio', '/faq/' => 'Preguntas', '/nosotros' => 'Nosotros'] (dirección => nombre; sin barra final = archivo nosotros.php).
 *  - El sitio llama una vez, arriba de todo de cada página (en su cabecera común):
 *        require $_SERVER['DOCUMENT_ROOT'] . '/cms/capa.php'; cms_capa_empezar();
 *  - El molde de la página es lo que PHP manda (el CMS lo pide al propio sitio con un permiso firmado).
 *  - Los cambios guardados se ponen al vuelo sobre lo que arma PHP, en cada visita. El código PHP no se toca:
 *    si se borran los cambios, la página vuelve sola a lo que dice el PHP.
 *  - Ante cualquier error, la página sale tal cual la arma PHP: nunca se rompe por el CMS.
 */
require_once __DIR__ . '/lib.php';

/** dirección => nombre, de config.php. */
function cms_capa_config(): array
{
    $o = [];
    foreach ((array) (cms_config()['paginas_php'] ?? []) as $url => $nombre) {
        $url = (string) $url;
        $u = '/' . trim($url, '/');
        /* "/faq/" = carpeta con index.php; "/nosotros" (sin barra al final) = archivo nosotros.php */
        if ($u !== '/' && (str_ends_with($url, '/') || str_ends_with($u, '/index.php'))) $u = preg_replace('#/index\.php$#', '', $u) . '/';
        $u = preg_replace('#\.php$#', '', $u);
        $o[$u] = (string) $nombre;
    }
    return $o;
}

/** Id de página en el CMS para una dirección: "/" → "index.php", "/faq/" → "faq/index.php", "/nosotros" → "nosotros.php". */
function cms_capa_id(string $url): string
{
    $u = trim($url, '/');
    if ($u === '') return 'index.php';
    return str_ends_with($url, '/') ? $u . '/index.php' : $u . '.php';
}

function cms_es_php(string $page): bool { return !empty(cms_pages()[$page]['php']); }

/* ───────────── permiso para pedir el molde (lo que arma PHP sin los cambios del CMS) ───────────── */

function cms_capa_secreto(): string
{
    $f = cms_data() . '/.capa-secreto';
    $s = is_file($f) ? trim((string) file_get_contents($f)) : '';
    if ($s === '') { $s = bin2hex(random_bytes(32)); file_put_contents($f, $s); @chmod($f, 0600); }
    return $s;
}

function cms_capa_permiso(string $page): string
{
    $exp = time() + 120;
    return $exp . '.' . hash_hmac('sha256', $page . '|' . $exp, cms_capa_secreto());
}

function cms_capa_permiso_ok(string $page, string $t): bool
{
    $p = explode('.', $t, 2);
    if (count($p) !== 2 || !ctype_digit($p[0]) || (int) $p[0] < time()) return false;
    return hash_equals(hash_hmac('sha256', $page . '|' . $p[0], cms_capa_secreto()), $p[1]);
}

/** Dirección base del sitio para pedirse a sí mismo las páginas. config 'capa_base' la pisa. */
function cms_capa_base(): string
{
    $c = cms_config();
    if (!empty($c['capa_base'])) return rtrim((string) $c['capa_base'], '/');
    $dom = (array) ($c['site_domains'] ?? []);
    if (!empty($_SERVER['HTTP_HOST'])) return 'https://' . preg_replace('/[^a-z0-9.:-]/i', '', (string) $_SERVER['HTTP_HOST']);
    return 'https://' . (string) ($dom[0] ?? 'localhost');
}

/** Baja una página del propio sitio. $local: directo a este servidor, sin pasar por internet. Devuelve [html, motivo si falló]. */
function cms_capa_bajar(string $u, bool $local = false): array
{
    static $ip = null; /* la dirección de este servidor que contestó: se usa para las demás páginas */
    $ok = static fn($html, int $code): bool => $code === 200 && is_string($html) && stripos($html, '<body') !== false;
    if (!function_exists('curl_init')) {
        if (!ini_get('allow_url_fopen')) return ['', 'el PHP no puede abrir direcciones'];
        $ctx = stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => true, 'header' => "User-Agent: CMS-capa\r\n"], 'ssl' => ['verify_peer' => true]]);
        $html = @file_get_contents($u, false, $ctx);
        $code = 0;
        foreach (($http_response_header ?? []) as $h) if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int) $m[1];
        return $ok($html, $code) ? [$html, ''] : ['', $code ? "respuesta $code" : 'sin conexión'];
    }
    $motivos = [];
    $host = (string) parse_url($u, PHP_URL_HOST);
    $puerto = (int) (parse_url($u, PHP_URL_PORT) ?: (str_starts_with($u, 'https:') ? 443 : 80));
    $ips = !$local ? [''] : ($ip !== null ? [$ip] : array_unique(array_filter([(string) ($_SERVER['SERVER_ADDR'] ?? ''), (string) @gethostbyname((string) gethostname()), '127.0.0.1'],
        static fn($x) => (bool) filter_var($x, FILTER_VALIDATE_IP))));
    foreach ($ips as $x) {
        $c = curl_init($u);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_USERAGENT => 'CMS-capa', CURLOPT_ENCODING => '']);
        /* el pedido no sale de la máquina: ahí el certificado puede ser uno propio del servidor */
        if ($x !== '') curl_setopt_array($c, [CURLOPT_RESOLVE => [$host . ':' . $puerto . ':' . (str_contains($x, ':') ? "[$x]" : $x)], CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
        $html = curl_exec($c);
        $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $err = curl_error($c);
        curl_close($c);
        if ($ok($html, $code)) { if ($x !== '') $ip = $x; return [(string) $html, '']; }
        $motivos[] = $code ? "respuesta $code" : ($err ?: 'sin conexión');
    }
    return ['', implode(', ', array_unique($motivos))];
}

/** Pide al sitio lo que arma PHP para una página (sin los cambios del CMS). */
function cms_capa_pedir(string $url, string $page): string
{
    $u = cms_capa_base() . $url . (str_contains($url, '?') ? '&' : '?') . 'cms_molde=' . rawurlencode(cms_capa_permiso($page));
    [$html, $motivo] = cms_capa_bajar($u);
    /* Hay servidores que no llegan a su propio dominio (Cloudflare o el hosting frenan el pedido): se lo piden a ellos
       mismos, sin salir a internet. */
    if ($html === '' && function_exists('curl_init')) {
        [$html, $m2] = cms_capa_bajar($u, true);
        $motivo .= ' / sin salir: ' . $m2;
    }
    $GLOBALS['cms_capa_motivo'] = $html === '' ? $motivo : '';
    return $html;
}

/**
 * Busca páginas PHP (las de config.php) y guarda su molde. Lo llama cms_scan.
 * Devuelve el informe con nuevas / actualizadas / sin_cambios / errores.
 */
function cms_capa_escanear(array &$pages, array &$report): void
{
    foreach (cms_capa_config() as $url => $nombre) {
        $id = cms_capa_id($url);
        $html = cms_capa_pedir($url, $id);
        if ($html === '') { $report['errores'][] = $url; $report['motivo'] = (string) ($GLOBALS['cms_capa_motivo'] ?? ''); if (isset($pages[$id])) $report['sin_cambios'][] = $id; continue; }
        $hash = sha1($html);
        $orig = cms_original_file($id);
        $nueva = !isset($pages[$id]) || !is_file($orig);
        if ($nueva || $hash !== ($pages[$id]['published'] ?? '')) {
            file_put_contents($orig, $html);
            $pages[$id] = ($pages[$id] ?? []) + ['title' => $nombre];
            $pages[$id]['php'] = true;
            $pages[$id]['url'] = $url;
            $pages[$id]['published'] = $hash;
            $pages[$id]['scanned'] = gmdate('c');
            $report[$nueva ? 'nuevas' : 'actualizadas'][] = $id;
        } else {
            $report['sin_cambios'][] = $id;
        }
    }
}

/** Direcciones de config.php (paginas_php) que el panel todavía no conoce: sin eso no aparecen en el Editor visual. */
function cms_capa_faltan(): array
{
    $pages = cms_pages();
    return array_values(array_filter(array_keys(cms_capa_config()), static fn($u) => !isset($pages[cms_capa_id((string) $u)])));
}

/* ───────────────────────── en cada visita ───────────────────────── */

/** Página del CMS que corresponde a la dirección pedida, o ''. */
function cms_capa_pagina_actual(): string
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = (string) preg_replace('#/index\.php$#', '/', $path);
    $t = trim($path, '/');
    /* "/faq/" o "/faq" → faq/index.php; "/nosotros" o "/nosotros.php" → nosotros.php */
    $ids = $t === '' ? ['index.php', 'index.html'] : [$t . '/index.php', preg_replace('#\.php$#', '', $t) . '.php', $t . '/index.html',
        preg_match('#\.html?$#', $t) ? $t : $t . '.html'];
    $pages = cms_pages();
    foreach ($ids as $id) {
        $p = $pages[$id] ?? null;
        if ($p && !empty($p['php']) && empty($p['draft'])) return $id;
    }
    return '';
}

/** Arranca la capa: los cambios guardados se ponen sobre lo que arme PHP. Nunca rompe la página. */
function cms_capa_empezar(): void
{
    if (!empty($GLOBALS['cms_capa_on'])) return;
    $GLOBALS['cms_capa_on'] = true;
    try {
        $page = cms_capa_pagina_actual();
        if ($page === '') return;
        /* el CMS pidiendo el molde: sale tal cual lo arma PHP */
        if (isset($_GET['cms_molde']) && cms_capa_permiso_ok($page, (string) $_GET['cms_molde'])) return;
        if (!cms_content_all($page) && !cms_meta($page) && !cms_meta('*')) return; /* sin cambios guardados: la página ni se toca */
        /* Si la página ya mandó su principio (<!DOCTYPE…<head>) antes de llamar acá, se recupera del buffer donde
           todavía está, así los cambios se ponen sobre la página entera. Si ya salió al navegador, no se toca nada. */
        $antes = '';
        if (headers_sent() && ob_get_level() === 0) return;
        if (ob_get_level() > 0) {
            $antes = (string) ob_get_contents();
            if ($antes !== '' && stripos($antes, '<html') === false) return;
            if ($antes !== '') ob_clean();
        } elseif (headers_sent()) {
            return;
        }
        $GLOBALS['cms_capa_pagina'] = $page;
        ob_start('cms_capa_poner');
        echo $antes;
    } catch (Throwable $e) {
        error_log('CMS capa: ' . $e->getMessage());
    }
}

/**
 * Cierra la capa ya (pone los cambios y suelta el HTML al buffer de abajo). Para páginas que abren su propio buffer
 * ANTES del CMS y lo cierran al final (ej. San Blas arma el FAQ con la página entera): llamarla antes de su
 * ob_get_clean(), si no, ese ob_get_clean() se llevaría el buffer de la capa sin los cambios.
 */
function cms_capa_cerrar(): void
{
    $st = ob_get_status();
    if (!empty($GLOBALS['cms_capa_pagina']) && ($st['name'] ?? '') === 'cms_capa_poner') ob_end_flush();
}

/** Pone los cambios sobre el HTML que armó PHP. Ante cualquier problema devuelve el HTML tal cual. */
function cms_capa_poner(string $html): string
{
    $page = (string) ($GLOBALS['cms_capa_pagina'] ?? '');
    if ($page === '' || trim($html) === '' || stripos($html, '<body') === false) return $html;
    try {
        if (!cms_content_all($page)) return cms_meta_poner($html, $page); /* solo metadatos: el resto de la página ni se toca */
        /* Si el sitio llama a la capa ya adentro de <head>, el principio (<!DOCTYPE…<html lang…><head>) salió antes y no
           está acá: se le pone uno para armar la página y después se le saca, así no sale repetido. */
        $sinPrincipio = !preg_match('/<html\b/i', $html);
        $GLOBALS['cms_capa_html'][$page] = $sinPrincipio ? '<!DOCTYPE html><html><head>' . $html : $html;
        $out = cms_render($page, 'live');
        unset($GLOBALS['cms_capa_html'][$page]);
        if (trim($out) === '' || stripos($out, '</body>') === false) return $html;
        if ($sinPrincipio) {
            $sacado = preg_replace('/^\s*<!doctype[^>]*>\s*<html[^>]*>\s*<head[^>]*>/i', '', $out, 1, $n);
            if ($n !== 1) return $html;
            $out = (string) $sacado;
        }
        return cms_meta_poner(cms_inject_code($out), $page);
    } catch (Throwable $e) {
        error_log('CMS capa: ' . $e->getMessage());
        return $html;
    }
}
