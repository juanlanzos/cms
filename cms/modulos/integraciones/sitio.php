<?php
declare(strict_types=1);
/* Lo único que carga el visitante: los códigos públicos + avisar.js. Se guarda 5 minutos en su navegador.
   Si el módulo no está o algo falla, sale vacío: el sitio nunca se rompe por esto. */
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: public, max-age=300');
header('X-Content-Type-Options: nosniff');
try {
    require_once __DIR__ . '/datos.php';
    if (!cms_modulo_instalado('integraciones')) exit;
    $p = cms_int_publico();
    if (!(array) $p['i'] && !$p['r']) exit;
    echo 'window.cmsIntegraciones=' . json_encode($p, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ";\n";
    readfile(__DIR__ . '/avisar.js');
} catch (Throwable $e) { }
