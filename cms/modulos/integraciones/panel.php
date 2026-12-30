<?php
declare(strict_types=1);
/* Pantalla Integraciones y conversiones (panel único: sale con el encabezado y el menú de siempre). */
require_once __DIR__ . '/datos.php';
require_once dirname(__DIR__, 2) . '/marco.php';
$u = cms_user();
if (!$u || ($u['role'] ?? '') !== 'super' || !cms_modulo_instalado('integraciones')) { header('Location: ../../'); exit; }
header('Cache-Control: no-store');
$csrf = cms_csrf();
cms_marco_envolver('Integraciones y conversiones', 'integraciones');
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><title>Integraciones y conversiones</title>
<link rel="stylesheet" href="panel.css">
</head><body>
<div id="integra" class="integra" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>"><p class="nota">Cargando…</p></div>
<script src="panel.js?v=<?= filemtime(__DIR__ . '/panel.js') ?>"></script>
</body></html>
