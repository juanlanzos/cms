<?php
declare(strict_types=1);
/**
 * Anota la visita de un robot (o de una persona que llega desde una IA o un buscador). Nunca falla ni demora la página.
 * - Sitios en HTML: lo llama registro.php (el .htaccess le manda solo esos pedidos).
 * - Sitios en PHP: poner al principio del encabezado común:  @include $_SERVER['DOCUMENT_ROOT'] . '/cms/modulos/robots/anotar.php';
 */
if (!function_exists('cms_robots_anotar')) {
    function cms_robots_anotar(int $estado = 200, ?string $ruta = null): void
    {
        try {
            if (!function_exists('cms_config')) require_once dirname(__DIR__, 2) . '/lib.php';
            if (!cms_modulo_instalado('robots')) return;
            require_once __DIR__ . '/quien.php';
            require_once dirname(__DIR__) . '/comun.php';
            $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);
            $pedido = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            $q = cms_robot_quien($ua);
            $tipo = 'robot';
            if (!$q) {
                $q = cms_origen_ia((string) ($_SERVER['HTTP_REFERER'] ?? ''), (string) (parse_url($pedido, PHP_URL_QUERY) ?? ''));
                $tipo = $q ? strtolower($q[1]) : '';
            }
            if (!$q) return;
            /* avisar a Bing lo que cambió en el sitio (como mucho una vez por hora, con la página ya entregada) */
            require_once __DIR__ . '/indexnow.php';
            cms_indexnow_tal_vez();
            $r = cms_ruta_limpia($ruta ?? $pedido);
            cms_dia_sumar('robots', function (array $d) use ($q, $tipo, $r, $estado, $ua) {
                $d['total'] = ($d['total'] ?? 0) + 1;
                $d['tipos'] = cms_mapa_sumar($d['tipos'] ?? [], $tipo);
                $d['quien'] = cms_mapa_sumar($d['quien'] ?? [], $q[0], 100);
                $d['familia'] = cms_mapa_sumar($d['familia'] ?? [], $tipo === 'robot' ? $q[1] : $q[0], 50);
                $d['paginas'] = cms_mapa_sumar($d['paginas'] ?? [], $r);
                if ($estado >= 400) $d['errores'] = cms_mapa_sumar($d['errores'] ?? [], $estado . ' ' . $r, 100);
                $d['ultimas'] = array_slice(array_merge($d['ultimas'] ?? [], [[date('H:i'), $q[0], $r, $estado]]), -40);
                return $d;
            });
            if (random_int(1, 500) === 1) cms_dias_limpiar('robots');
            /* informe completo (robots uno por uno, verificación, Search Console, Bing, bitácora) */
            if (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) {
                require_once __DIR__ . '/informe/lib/base.php';
                anotar_en_informe($ua, (string) ($_SERVER['HTTP_REFERER'] ?? ''), (string) (parse_url($pedido, PHP_URL_QUERY) ?? ''),
                    (string) (parse_url($ruta ?? $pedido, PHP_URL_PATH) ?? '/'), (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $estado);
            }
        } catch (Throwable $e) {
            // anotar nunca rompe la página
        }
    }
}
/* CMS_ROBOTS_MANUAL: el sitio llama cms_robots_anotar() él mismo (ej. Tasador, desde su propio registro de robots) */
if (!defined('CMS_ROBOTS_MANUAL') && basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'registro.php' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) cms_robots_anotar(http_response_code() ?: 200);
