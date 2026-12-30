<?php
/**
 * Robots (sitios en HTML). El .htaccess de la raíz manda acá SOLO los pedidos de robots y de personas que llegan
 * desde una IA o un buscador (ver instalar.php). Este archivo:
 *   1. entrega la misma página que entregaría el servidor (lo más importante: nunca debe fallar), y
 *   2. anota la visita (anotar.php).
 * Las personas que entran directo no pasan por acá.
 */
error_reporting(0);
ini_set('display_errors', '0');

$raiz = rtrim((string) realpath(dirname(__DIR__, 3)), '/');
$pedido = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$ruta = rawurldecode((string) (parse_url($pedido, PHP_URL_PATH) ?? '/'));
$query = (string) (parse_url($pedido, PHP_URL_QUERY) ?? '');
$metodo = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$tipos = [
    'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'md' => 'text/markdown; charset=utf-8',
    'txt' => 'text/plain; charset=utf-8', 'xml' => 'application/xml; charset=utf-8', 'json' => 'application/json; charset=utf-8',
    'pdf' => 'application/pdf',
];

/* capa HTML (config 'capa_html'): las páginas salen con los cambios del panel, también para los robots.
   Lo mismo si hay una marca publicada (cms/data/marca.json): los robots ven los mismos colores que las personas.
   capa-html.php entrega la página y anota la visita igual que este archivo. */
if (preg_match('#(/|\.html?)$#i', $ruta) && !preg_match('#^/cms(/|$)#', $ruta)) {
    $capaOn = false;
    try { require_once dirname(__DIR__, 2) . '/lib.php'; $capaOn = !empty(cms_config()['capa_html']) || is_file(cms_data() . '/marca.json'); } catch (Throwable $e) {}
    if ($capaOn && is_file(dirname(__DIR__, 2) . '/capa-html.php')) { require dirname(__DIR__, 2) . '/capa-html.php'; exit; }
}

$estado = 200;
$archivo = null;
$destino = null;
if (str_contains($ruta, '..') || str_contains($ruta, "\0") || preg_match('#/\.|^/cms(/|$)#', $ruta)) {
    $estado = 404;
} else {
    $completo = $raiz . $ruta;
    if (str_ends_with($ruta, '/')) {
        foreach (['index.html', 'index.htm'] as $i) if (is_file($completo . $i)) { $archivo = $completo . $i; break; }
        if (!$archivo) $estado = 404;
    } elseif (is_file($completo)) {
        $archivo = $completo;
    } elseif (is_dir($completo)) {
        $destino = $ruta . '/' . ($query !== '' ? '?' . $query : '');
        $estado = 301;
    } elseif (is_file($completo . '.html')) {
        $archivo = $completo . '.html';
    } else {
        $estado = 404;
    }
    if ($archivo && !isset($tipos[strtolower(pathinfo($archivo, PATHINFO_EXTENSION))])) { $archivo = null; $estado = 404; }
}

if ($estado === 301) {
    header('Location: ' . $destino, true, 301);
} elseif ($estado === 404) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    $p404 = $raiz . '/404.html';
    if ($metodo !== 'HEAD') echo is_file($p404) ? file_get_contents($p404) : '<!doctype html><meta charset="utf-8"><title>404</title><h1>404</h1>';
} else {
    $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
    $modif = (int) filemtime($archivo);
    $tam = (int) filesize($archivo);
    $etag = '"' . dechex($modif) . '-' . dechex($tam) . '"';
    header('Content-Type: ' . $tipos[$ext]);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modif) . ' GMT');
    header('ETag: ' . $etag);
    if ($ext === 'html' || $ext === 'htm') header('Cache-Control: no-cache');
    $inm = (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
    $ims = (string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '');
    if (($inm !== '' && trim($inm) === $etag) || ($inm === '' && $ims !== '' && strtotime($ims) >= $modif)) {
        $estado = 304;
        http_response_code(304);
    } else {
        header('Content-Length: ' . $tam);
        if ($metodo !== 'HEAD') readfile($archivo);
    }
}

if (function_exists('litespeed_finish_request')) litespeed_finish_request();
elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
else flush();

require __DIR__ . '/anotar.php';
cms_robots_anotar($estado, $ruta);
