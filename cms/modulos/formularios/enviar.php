<?php
/**
 * POST /cms/modulos/formularios/enviar.php : recibe el formulario de contacto del sitio.
 * Campos: name, email, message (obligatorios), brand, phone, page o return, ts (ms desde que cargó la página),
 * website (trampa oculta: debe ir vacío). Con fetch (Accept: application/json) responde { ok, message };
 * si no, vuelve a la página con ?sent=1 o ?error=1. Ver docs del módulo en README.
 */
declare(strict_types=1);
require __DIR__ . '/form.php';

if (!cms_modulo_instalado('formularios')) { http_response_code(404); exit; }

$isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
       || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Location: /'); exit; }

[$ok, $msg] = cms_form_handle($_POST);

if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
$ret = (string) ($_POST['return'] ?? '');
$target = (preg_match('#^/[a-zA-Z0-9/_.-]*$#', $ret) && !str_contains($ret, '..')) ? $ret : '/';
header('Location: ' . $target . ($ok ? '?sent=1' : '?error=1') . '#contact');
exit;
