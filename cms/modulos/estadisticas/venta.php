<?php
/**
 * Recibe cada venta (Rezdy u otro sistema). En Rezdy se pega en
 * Integrations > Custom Conversion Tracking (la pagina de "gracias" despues de pagar).
 * Ver el codigo para pegar en el informe de Estadísticas, pestaña Ventas.
 *
 *   /cms/modulos/estadisticas/venta.php?o=###ORDER_NUMBER###&t=###ORDER_TOTAL###&d=###ORDER_DUE_NOW###&p=###ORDER_TOTAL_PARTICIPANTS###&g=<id de GA>
 *
 * Responde siempre una imagen de 1x1 (se llama como <img>, asi no hay problemas de CORS).
 */
declare(strict_types=1);
require_once __DIR__ . '/motor.php';

require_once dirname(__DIR__, 2) . '/lib.php';
$instalado = cms_modulo_instalado('estadisticas');
$venta = $instalado ? cms_est_venta_limpiar($_GET) : null;
if ($venta !== null && !cms_est_es_robot((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
    cms_est_venta_anotar($venta);
}

header('Content-Type: image/gif');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
