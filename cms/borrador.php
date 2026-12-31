<?php
declare(strict_types=1);
/** Link para mostrar un borrador antes de publicarlo. No pide usuario: alcanza con el link, que vence solo. */
require __DIR__ . '/lib.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: SAMEORIGIN');

$b = null;
if (cms_editor_prendido() && cms_literal() !== '') {
    $b = cms_borrador_por_token((string) ($_GET['t'] ?? ''));
}
if ($b) {
    try { echo cms_borrador_html($b); exit; } catch (Throwable $e) { error_log('CMS borrador: ' . $e->getMessage()); }
}
http_response_code(404);
echo '<!DOCTYPE html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Borrador</title>'
   . '<body style="font:16px/1.5 system-ui,sans-serif;display:grid;place-items:center;min-height:90vh;margin:0;padding:20px;text-align:center"><p>Este borrador ya no está disponible.<br>Puede que ya se haya publicado o que el link haya vencido.</p>';
