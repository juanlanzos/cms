<?php
declare(strict_types=1);
/* Lo que hace la pantalla. Solo Admin principal, con sesión del panel y su código anti-falsificación. */
require_once __DIR__ . '/datos.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$fin = static function (bool $ok, $x, int $cod = 200): void {
    http_response_code($cod);
    echo json_encode($ok ? ['ok' => true, 'estado' => $x] : ['ok' => false, 'error' => $x], JSON_UNESCAPED_UNICODE);
    exit;
};
$u = cms_user();
if (!$u || ($u['role'] ?? '') !== 'super') $fin(false, 'Solo el Admin principal puede ver y cambiar esto', 403);
if (!cms_modulo_instalado('integraciones')) $fin(false, 'El módulo no está instalado', 404);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals(cms_csrf(), (string) ($_SERVER['HTTP_X_CSRF'] ?? ''))) $fin(false, 'La sesión venció: volvé a cargar la página', 403);
    $in = (array) json_decode((string) file_get_contents('php://input'), true);
    $quien = (string) $u['username'];
    $id = (string) ($in['id'] ?? '');
    try {
        switch ((string) ($in['a'] ?? '')) {
            case 'conectar':
                $antes = (string) (cms_int_leer()['conectadas']['whatsapp']['id'] ?? '');
                cms_int_conectar((string) $in['cual'], (array) ($in['datos'] ?? []), $quien);
                /* cambió el número: las páginas que usan {{whatsapp}} se publican de nuevo */
                if ($in['cual'] === 'whatsapp' && $antes !== cms_int_leer()['conectadas']['whatsapp']['id'] && cms_modulo_instalado('variables')) {
                    require_once dirname(__DIR__) . '/variables/variables.php';
                    foreach (cms_variables_usos()['whatsapp'] ?? [] as $p) cms_publish($p, $quien);
                }
                break;
            case 'quitar': cms_int_quitar((string) $in['cual']); break;
            case 'conversion': cms_int_conversion_guardar($in, $quien); break;
            case 'prender': cms_int_cambiar(function (array &$d) use ($id, $in) { if (isset($d['conversiones'][$id])) $d['conversiones'][$id]['activa'] = !empty($in['si']); }); break;
            case 'borrar': cms_int_cambiar(function (array &$d) use ($id) { unset($d['conversiones'][$id]); }); break;
            case 'revisar':
                $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
                cms_int_revisar((string) (cms_config()['integraciones_portada'] ?? '') ?: ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/');
                break;
            default: $fin(false, 'No entendí el pedido', 400);
        }
    } catch (InvalidArgumentException | RuntimeException $e) { $fin(false, $e->getMessage(), 400); }
}
$fin(true, cms_int_estado());
