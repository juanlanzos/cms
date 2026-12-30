<?php
declare(strict_types=1);
/**
 * CAPA HTML: entrega las páginas .html del sitio con los cambios del panel puestos al vuelo.
 * Para sitios que se publican desde GitHub o se arman con un programa (config 'capa_html' => true): el archivo .html
 * queda como lo dejó la publicación y los cambios del panel viven en cms/data, así no se pierden al volver a publicar.
 * El .htaccess de la raíz manda acá las páginas (ver docs/MODULOS.md → "Capa HTML").
 * Nunca rompe: si algo falla, sale el archivo tal cual. También anota robots (si el módulo está instalado).
 */
error_reporting(0);
ini_set('display_errors', '0');

$raiz = rtrim((string) realpath(dirname(__DIR__)), '/');
$ruta = rawurldecode((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/'));
$query = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_QUERY) ?? '');
$archivo = null;
$estado = 200;
if (str_contains($ruta, '..') || str_contains($ruta, "\0") || preg_match('#/\.#', $ruta)) {
    $estado = 404;
} elseif (str_ends_with($ruta, '/')) {
    foreach (['index.html', 'index.htm'] as $i) if (is_file($raiz . $ruta . $i)) { $archivo = $raiz . $ruta . $i; break; }
    if (!$archivo) $estado = 404;
} elseif (preg_match('#\.html?$#i', $ruta) && is_file($raiz . $ruta)) {
    $archivo = $raiz . $ruta;
} elseif (is_dir($raiz . $ruta)) {
    header('Location: ' . $ruta . '/' . ($query !== '' ? '?' . $query : ''), true, 301);
    $estado = 301;
} elseif (is_file($raiz . $ruta . '.html')) {
    $archivo = $raiz . $ruta . '.html';
} else {
    $estado = 404;
}

/* robots: anotar al terminar, con la respuesta real */
if (is_file(__DIR__ . '/modulos/robots/anotar.php')) {
    define('CMS_ROBOTS_MANUAL', true);
    register_shutdown_function(function () use ($ruta) {
        try { require_once __DIR__ . '/modulos/robots/anotar.php'; cms_robots_anotar(http_response_code() ?: 200, $ruta); } catch (Throwable $e) {}
    });
}

if ($estado === 301) exit;
header('Content-Type: text/html; charset=utf-8');
if ($estado === 404) {
    http_response_code(404);
    $p404 = $raiz . '/404.html';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo is_file($p404) ? file_get_contents($p404) : '<!doctype html><meta charset="utf-8"><title>404</title><h1>404</h1>';
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
try {
    require_once __DIR__ . '/lib.php';
    require_once __DIR__ . '/modulos.php';
    if (cms_modulo_instalado('marca')) { require_once __DIR__ . '/modulos/marca/marca.php'; cms_marca_empezar(); }
} catch (Throwable $e) {
    // sin marca: la página sale con sus colores de siempre
}
try {
    /* con el editor que escribe en el archivo ('editor_html') no hay capa: acá se llega solo por la Marca */
    if (empty(cms_config()['editor_html'])) { require_once __DIR__ . '/capa.php'; cms_capa_empezar(); }
} catch (Throwable $e) {
    // sin capa: sale el archivo tal cual
}
if (empty($GLOBALS['cms_marca_puesta']['prueba'])) header('Cache-Control: no-cache');
readfile($archivo);
