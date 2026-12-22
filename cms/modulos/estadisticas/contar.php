<?php
/**
 * Módulo Estadísticas: recibe los avisos de contar.js y los anota, uno por renglón, en
 * cms/data/estadisticas/AAAA-MM-DD.jsonl (ver motor.php). No guarda la IP. Los robots conocidos se descartan.
 * Si llega el aviso del contar.js viejo (formulario en vez de JSON), lo suma como antes (viejo.php).
 */
declare(strict_types=1);
error_reporting(0);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
http_response_code(204);

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') exit;
    $raw = (string) file_get_contents('php://input', false, null, 0, 4096);
    if ($raw === '' || $raw[0] !== '{') {
        require __DIR__ . '/viejo.php';
        cms_est_contar_viejo();
        exit;
    }
    require_once dirname(__DIR__, 2) . '/lib.php';
    if (!cms_modulo_instalado('estadisticas')) exit;
    require_once __DIR__ . '/motor.php';
    $in = json_decode($raw, true);
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!is_array($in) || cms_est_es_robot($ua)) exit;
    $hit = cms_est_limpiar($in, $ua, (string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? ''));
    if ($hit !== null) cms_est_anotar($hit);
} catch (Throwable $e) {
}
