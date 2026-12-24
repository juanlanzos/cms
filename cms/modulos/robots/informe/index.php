<?php
/* Informe de Robots del CMS: robots de buscadores e IA, personas que llegan desde una IA o un buscador, Search Console,
   Bing y la bitácora de cambios. Nació como el panel de robots de habi.ar. Se entra con la sesión del CMS. */
require __DIR__ . '/lib/sesion.php';
if (!esta_adentro()) { header('Location: ../../../'); exit; }
header('X-Robots-Tag: noindex');
iniciar_sesion();
/* Panel único: sale con el mismo encabezado y menú que el resto del panel */
require_once dirname(__DIR__, 3) . '/marco.php';
cms_marco_envolver('Robots y posicionamiento', 'robots', ['ocultar' => '.barra .marca']);
$v = '6';
$nombre = (string) (cms_config()['site_name'] ?? sitio_dominio());
/* "Visitas" (personas que cuenta el propio sitio) solo donde ya había datos de antes (Habi); el resto usa Estadísticas */
$conPersonas = false;
try {
    require_once __DIR__ . '/lib/personas.php';
    $conPersonas = (bool) dbp()->query('SELECT 1 FROM p_sesiones LIMIT 1')->fetchColumn();
} catch (Throwable $e) {}
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Robots · <?= esc($nombre) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="panel.css?v=<?= $v ?>">
</head>
<body class="app">
<header class="barra">
  <a class="marca" href="#resumen"><span><b><?= esc($nombre) ?></b> · Robots y posicionamiento</span></a>
  <nav class="pestanas" id="pestanas">
    <a href="#resumen">Resumen</a>
    <?php if ($conPersonas): ?><a href="#visitas">Visitas</a><?php endif; ?>
    <a href="#comparar">Comparar</a>
    <a href="#pagina">Página por página</a>
    <a href="#registro">Registro</a>
    <a href="#tiempo">Línea de tiempo</a>
    <a href="#recorrido">Recorrido</a>
    <a href="#bitacora">Bitácora</a>
    <a href="#ajustes">Ajustes</a>
    <a href="#ayuda">Ayuda</a>
  </nav>
</header>

<section class="filtros" id="filtros" aria-label="Filtros"></section>
<div id="avisos"></div>
<main id="pantalla" class="pantalla"><p class="cargando">Cargando…</p></main>
<div id="globo" class="globo" hidden></div>
<script>
window.CSRF = <?= json_encode($_SESSION['csrf']) ?>;
window.DOMINIO = <?= json_encode(sitio_dominio()) ?>;
window.ZONA = <?= json_encode(date_default_timezone_get()) ?>;
try { localStorage.setItem('cms_nostats', '1'); } catch (e) {}
</script>
<script src="panel.js?v=<?= $v ?>"></script>
</body>
</html>
