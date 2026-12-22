<?php
declare(strict_types=1);
/* Módulo Robots: entrega robots.txt, sitemap.xml, llms.txt, llms-full.txt y la clave de IndexNow (ver archivos.php).
   Llega acá por el bloque del .htaccess, solo si el sitio no tiene ese archivo propio. */
require_once __DIR__ . '/archivos.php';

$f = (string) ($_GET['f'] ?? '');
if (!cms_modulo_instalado('robots') || !cms_robots_ajustes()['archivos']) { http_response_code(404); exit; }
header('Cache-Control: public, max-age=3600');
try {
    switch ($f) {
        case 'robots.txt':
            header('Content-Type: text/plain; charset=utf-8');
            echo cms_robots_txt();
            break;
        case 'sitemap.xml':
            header('Content-Type: application/xml; charset=utf-8');
            echo cms_robots_sitemap();
            break;
        case 'llms.txt':
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Robots-Tag: noindex');
            echo cms_robots_llms();
            break;
        case 'llms-full.txt':
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Robots-Tag: noindex');
            echo cms_robots_llms_full();
            break;
        case 'indexnow':
            if (!hash_equals(cms_robots_indexnow_clave(), (string) ($_GET['k'] ?? ''))) { http_response_code(404); exit; }
            header('Content-Type: text/plain; charset=utf-8');
            echo cms_robots_indexnow_clave();
            break;
        default:
            http_response_code(404);
    }
} catch (Throwable $e) {
    http_response_code(503);
    header('Retry-After: 600');
}
