<?php
declare(strict_types=1);
/** Miniatura de una foto de la biblioteca (solo para quien entró al panel). mini.php?f=cms/uploads/foto.jpg&v=<fecha> */
require __DIR__ . '/medios.php';
$quien = cms_user();
session_write_close();   // muchas miniaturas a la vez: que no se esperen entre ellas
$abs = $quien ? cms_medio_abs((string) ($_GET['f'] ?? '')) : '';
if ($abs === '') { http_response_code($quien ? 404 : 401); exit; }
$m = cms_medio_mini($abs);
$f = $m !== '' ? $m : $abs;
$tipo = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'svg' => 'image/svg+xml'][strtolower(pathinfo($f, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
header('Content-Type: ' . $tipo);
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=31536000, immutable');
header('Content-Length: ' . filesize($f));
readfile($f);
