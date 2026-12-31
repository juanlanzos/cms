<?php
/**
 * Módulo Estadísticas del CMS: informe completo (visitas, páginas, recorridos, fuentes, clics de contacto y ventas).
 * Nació como el panel de San Blas Adventures. Se abre desde el CMS → Estadísticas → "Informe completo".
 * Visitas, paginas, recorridos y fuentes de trafico, con filtros por clic.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/lib.php';
require __DIR__ . '/motor.php';

if (!cms_user()) {
    header('Location: ../../');
    exit;
}
if (!cms_modulo_instalado('estadisticas')) {
    http_response_code(404);
    exit('El módulo Estadísticas no está instalado.');
}
header('X-Robots-Tag: noindex');
/* Ventas de Rezdy: solo en los sitios que las usan (config 'ventas_rezdy' => true, o si ya llegó alguna). */
$conVentas = !empty(cms_config()['ventas_rezdy']) || (is_file(CMS_EST_VENTAS) && filesize(CMS_EST_VENTAS) > 0);
$e   = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$hoy = date('Y-m-d');

/* ---------- periodo ---------- */
$rangos = [
    'today' => ['Today', $hoy, $hoy],
    'yesterday' => ['Yesterday', date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    'week' => ['This week', date('Y-m-d', strtotime('monday this week')), $hoy],
    '7d' => ['Last 7 days', date('Y-m-d', strtotime('-6 days')), $hoy],
    '30d' => ['Last 30 days', date('Y-m-d', strtotime('-29 days')), $hoy],
    '90d' => ['Last 90 days', date('Y-m-d', strtotime('-89 days')), $hoy],
    'month' => ['This month', date('Y-m-01'), $hoy],
    'lastmonth' => ['Last month', date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    '365d' => ['Last year', date('Y-m-d', strtotime('-364 days')), $hoy],
    'all' => ['Everything', max(cms_est_primer_dia(), date('Y-m-d', strtotime('-399 days'))), $hoy],
];
$r = (string) ($_GET['r'] ?? '7d');
$okFecha = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
if ($r === 'custom' && $okFecha($_GET['desde'] ?? null) && $okFecha($_GET['hasta'] ?? null)) {
    $desde = min($_GET['desde'], $_GET['hasta']);
    $hasta = max($_GET['desde'], $_GET['hasta']);
    if ((strtotime($hasta) - strtotime($desde)) / 86400 > 366) {
        $desde = date('Y-m-d', strtotime($hasta . ' -366 days'));
    }
    $titulo = date('M j, Y', strtotime($desde)) . ' - ' . date('M j, Y', strtotime($hasta));
} else {
    if (!isset($rangos[$r])) {
        $r = '7d';
    }
    [$titulo, $desde, $hasta] = $rangos[$r];
}
$dias = (int) round((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
$antHasta = date('Y-m-d', strtotime($desde . ' -1 day'));
$antDesde = date('Y-m-d', strtotime($antHasta . ' -' . ($dias - 1) . ' days'));

/* ---------- filtros (clic en una fila) ---------- */
$nombresFiltro = cms_est_filtros();
$f = [];
foreach ((array) ($_GET['f'] ?? []) as $k => $v) {
    if (isset($nombresFiltro[$k]) && is_string($v) && strlen($v) <= 300) {
        $f[$k] = [$v];
    } elseif (isset($nombresFiltro[$k]) && is_array($v)) {
        $f[$k] = array_slice(array_values(array_filter($v, fn($x) => is_string($x) && strlen($x) <= 300)), 0, 50);
        if (!$f[$k]) unset($f[$k]);
    }
}

/* solapa a la vista, página elegida en "Antes y después" y qué usuarios se listan */
$solapas = ['resumen' => 'Summary', 'paginas' => 'Pages', 'recorridos' => 'Journeys', 'usuarios' => 'Users', 'sesiones' => 'Session by session', 'acciones' => 'What they do'];
$tab = isset($solapas[$_GET['tab'] ?? '']) ? (string) $_GET['tab'] : 'resumen';
$pa = is_string($_GET['pa'] ?? null) ? mb_substr($_GET['pa'], 0, 200) : '';
$us = in_array($_GET['us'] ?? '', ['vuelven', 'convierten'], true) ? (string) $_GET['us'] : '';

$base = ['r' => $r, 'tab' => $tab] + ($pa !== '' ? ['pa' => $pa] : []) + ($us !== '' ? ['us' => $us] : []);
if ($r === 'custom') {
    $base += ['desde' => $desde, 'hasta' => $hasta];
}
$url = function (array $cambios = [], bool $sinFiltros = false) use ($base, $f) {
    $q = $base + ['f' => $sinFiltros ? [] : $f];
    foreach ($cambios as $k => $v) {
        if ($k === 'f') {
            foreach ($v as $fk => $fv) {
                if ($fv === null) {
                    unset($q['f'][$fk]);
                } else {
                    $q['f'][$fk] = $fv;
                }
            }
        } else {
            $q[$k] = $v;
        }
    }
    if (empty($q['f'])) {
        unset($q['f']);
    }
    return '?' . http_build_query($q);
};
$filtroLink = fn(string $campo, string $valor, string $texto) =>
    '<a class="st-f" href="' . $e($url(['f' => [$campo => $valor]])) . '" title="Show only these sessions">' . $e($texto) . '</a>';

/* ---------- datos ---------- */
require __DIR__ . '/explorar.php';
/* ventas de Rezdy, unidas con la visita que las origino (hasta 30 dias antes) */
$unirVentas = function (string $d, string $h, array $filtro) use ($conVentas): array {
    $ventas = $conVentas ? cms_est_ventas($d, $h) : [];
    if (!$ventas) {
        return [];
    }
    static $unidas = [];
    $u = $unidas["$d $h"] ??= cms_est_unir_ventas($ventas, cms_est_visitas(date('Y-m-d', strtotime($d . ' -30 days')), $h));
    return $filtro ? array_values(array_filter($u, fn($x) => $x['visita'] !== null && cms_est_filtrar([$x['visita']], $filtro))) : $u;
};

/* ---------- pedidos de explorar.js: datos (GET json=1), guardar la vista y marcar conversiones (POST) ---------- */
$usuario = cms_user();
$esAdmin = $usuario['role'] === 'super';
$csrf = cms_csrf();
if (isset($_GET['json']) || $_SERVER['REQUEST_METHOD'] === 'POST') {
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $sale = function (int $codigo, array $x): void {
        http_response_code($codigo);
        echo json_encode($x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $sale(200, cms_est_explorar($_GET, $desde, $hasta, $antDesde, $antHasta, $f, $unirVentas));
    }
    if (!hash_equals($csrf, (string) ($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        $sale(403, ['error' => 'La sesión venció. Recargá la página.']);
    }
    $in = json_decode((string) file_get_contents('php://input', false, null, 0, 40000), true);
    try {
        if (is_array($in) && is_array($in['vista'] ?? null)) {
            cms_est_vista_guardar($usuario['username'], $in['vista']);
        } elseif (is_array($in) && is_string($in['k'] ?? null) && is_string($in['h'] ?? null)) {
            if (!$esAdmin) {
                $sale(403, ['error' => 'Solo el Admin principal elige las conversiones.']);
            }
            cms_est_conv_marcar($in['k'], $in['h'], !empty($in['si']), $usuario['username']);
        } else {
            $sale(400, ['error' => 'Pedido incompleto.']);
        }
        $sale(200, ['ok' => true]);
    } catch (InvalidArgumentException $x) {
        $sale(422, ['error' => $x->getMessage()]);
    } catch (Throwable $x) {
        $sale(500, ['error' => 'No se pudo guardar.']);
    }
}

/* Panel único: sale con el mismo encabezado y menú que el resto del panel (va antes de la traducción) */
require_once dirname(__DIR__, 2) . '/marco.php';
cms_marco_envolver('Estadísticas', 'estadisticas', ['ocultar' => '.sba-topbar']);

/* Segunda pestaña: publicidad y buscadores, con lo que manda Site Control. Solo Admin principal y si ya llegó algo. */
require_once __DIR__ . '/numeros.php';
$conNumeros = (cms_user()['role'] ?? '') === 'super' ? cms_numeros_leer() : null;
if ($conNumeros && ($_GET['ver'] ?? '') === 'publicidad') {
    require __DIR__ . '/publicidad.php';
    exit;
}

/* El informe está escrito en inglés; se muestra en castellano salvo que la ficha diga 'idioma_panel' => 'en'. */
if ((cms_config()['idioma_panel'] ?? 'es') !== 'en') {
    $tradEs = require __DIR__ . '/es.php';
    ob_start(function (string $html) use ($tradEs): string {
        $html = strtr($html, $tradEs);
        $mes = ['Jan' => 'ene', 'Feb' => 'feb', 'Mar' => 'mar', 'Apr' => 'abr', 'May' => 'may', 'Jun' => 'jun', 'Jul' => 'jul', 'Aug' => 'ago',
                'Sep' => 'sep', 'Oct' => 'oct', 'Nov' => 'nov', 'Dec' => 'dic', 'Mon' => 'lun', 'Tue' => 'mar', 'Wed' => 'mié', 'Thu' => 'jue',
                'Fri' => 'vie', 'Sat' => 'sáb', 'Sun' => 'dom'];
        $html = (string) preg_replace_callback('/(?<=[>\s(])(' . implode('|', array_keys($mes)) . ')\b(?=[^<]*<)/', fn($m) => $mes[$m[1]], $html);
        return (string) preg_replace('/(?<=[>\s])(' . implode('|', array_slice($mes, 0, 12)) . ') (\d{1,2}), (\d\d:\d\d)/', '$2 $1, $3', $html);
    });
}

$visitas  = cms_est_con_eventos(cms_est_filtrar(cms_est_visitas($desde, $hasta), $f));
$unidas   = $unirVentas($desde, $hasta, $f);
$ventaDeVisita = [];
foreach ($unidas as $u) {
    if ($u['visita'] !== null) {
        $ventaDeVisita[$u['visita']['id']][] = $u['venta'];
    }
}
$hayVentasNunca = is_file(CMS_EST_VENTAS) && filesize(CMS_EST_VENTAS) > 0;
$ahora    = cms_est_ahora();
$hayDatos = (bool) glob(CMS_EST_DIR . '/*.jsonl');

$paginas  = cms_est_paginas($visitas, 1000);
$recorr   = cms_est_recorridos($visitas, 500);
$siguient = cms_est_siguientes($visitas, 500);
$titulos = [];
foreach ($visitas as $s) foreach ($s['paginas'] as $pg) if ($pg['ti'] !== '') $titulos[$pg['p']] ??= $pg['ti'];
if ($pa === '' && $paginas) $pa = $paginas[0]['nombre'];
$alrededor = $pa !== '' ? cms_est_alrededor($visitas, $pa) : ['antes' => [], 'despues' => []];
/* usuarios: todas las sesiones de una misma persona juntas, del más reciente al más viejo */
$usuarios = [];
foreach ($visitas as $s) $usuarios[$s['v']][] = $s;
$nUsuarios = count($usuarios);
$vuelven = array_filter($usuarios, fn($l) => count($l) > 1);
$convierten = array_filter($usuarios, fn($l) => (bool) array_filter($l, fn($s) => $s['conv']));
$usuariosVer = $us === 'vuelven' ? $vuelven : ($us === 'convierten' ? $convierten : $usuarios);
$en = (cms_config()['idioma_panel'] ?? 'es') === 'en';
$tr = fn(string $es, string $in) => $en ? $in : $es;
$acciones = (array) (cms_config()['estadisticas_acciones'] ?? []);

/* ---------- formato ---------- */
$tiempo = function (int $s): string {
    if ($s < 60) {
        return $s . 's';
    }
    return intdiv($s, 60) . 'm ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's';
};
$num = fn($n) => number_format((float) $n, is_float($n) && floor($n) != $n ? 1 : 0);
$plata = fn($n) => '$' . number_format((float) $n, floor((float) $n) == (float) $n ? 0 : 2);
$nombreEvento = ['whatsapp' => 'WhatsApp click', 'instagram' => 'Instagram click', 'phone' => 'Phone call click', 'email' => 'Email click',
                 'form' => 'Form sent', 'booking' => 'Went to pay on Rezdy', 'calendar' => 'Opened the calendar page', 'outbound' => 'Link to another site',
                 'boton' => 'Button', 'link' => 'Link', 'descarga' => 'Download', 'video' => 'Video', 'busqueda' => 'Site search', 'scroll' => 'Read most of the page'];
/** Cómo se lee un evento: [nombre, detalle]. */
$leerEvento = function (array $ev) use ($nombreEvento, $acciones): array {
    $h = (string) ($ev['h'] ?? '');
    if ($ev['k'] === 'accion') {
        $det = [];
        foreach ((array) ($ev['x'] ?? []) as $c => $x) if ($c !== 'pagina') $det[] = str_replace('_', ' ', (string) $c) . ': ' . $x;
        return [(string) ($acciones[$h] ?? ucfirst(str_replace(['_', '-'], ' ', $h))), implode(', ', $det)];
    }
    return [$nombreEvento[$ev['k']] ?? $ev['k'], in_array($ev['k'], ['boton', 'link', 'descarga', 'video', 'busqueda', 'outbound'], true) ? mb_strimwidth($h, 0, 80, '…') : ''];
};
$nombrePag = fn(string $p) => '<span class="st-step" title="' . $e($titulos[$p] ?? '') . '">' . $e($p) . '</span>';

/** Tabla generica: columnas = [titulo => funcion(fila) => html]. */
$tabla = function (array $filas, array $cols, string $vacio = 'No data for this period yet.') {
    if (!$filas) {
        return '<p class="st-empty">' . $vacio . '</p>';
    }
    $h = '<div class="st-scroll"><table class="st-t" data-ver="25"><thead><tr>';
    foreach (array_keys($cols) as $i => $t) {
        $h .= '<th' . ($i ? ' class="n"' : '') . '>' . $t . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach ($filas as $fila) {
        $h .= '<tr>';
        $i = 0;
        foreach ($cols as $fn) {
            $h .= '<td' . ($i++ ? ' class="n"' : '') . '>' . $fn($fila) . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
};
$pagLink = fn(string $p) => '<a href="' . $e($p) . '" target="_blank" rel="noopener" class="st-ext" title="Open page">&#8599;</a>';

$esHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$urlVenta = ($esHttps ? 'https://' : 'http://') . preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) . '/cms/modulos/estadisticas/venta.php';
$codigoRezdy = '<!-- Ventas para el informe de Estadísticas del sitio -->' . "\n"
    . '<script>(function(){var g=(document.cookie.match(/(?:^|;\\s*)_ga=GA\\d\\.\\d\\.(\\d+\\.\\d+)/)||[])[1]||"";'
    . 'new Image().src="' . $urlVenta . '?o="+encodeURIComponent("###ORDER_NUMBER###")'
    . '+"&t="+encodeURIComponent("###ORDER_TOTAL###")+"&d="+encodeURIComponent("###ORDER_DUE_NOW###")'
    . '+"&p="+encodeURIComponent("###ORDER_TOTAL_PARTICIPANTS###")+"&g="+g;})();</script>' . "\n"
    . '<noscript><img src="' . $urlVenta . '?o=###ORDER_NUMBER###&t=###ORDER_TOTAL###&d=###ORDER_DUE_NOW###&p=###ORDER_TOTAL_PARTICIPANTS###" width="1" height="1" alt=""></noscript>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Statistics</title>
<style>
body { margin:0; background:#f3f6f8; font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; color:#1f2d36; }
.sba-topbar { background:#0B3C5D; color:#fff; padding:12px 20px; }
.sba-topbar a { color:#cfe6f5; text-decoration:none; } .sba-topbar span { margin:0 8px; opacity:.6; }
.sba-btn { padding:6px 12px; border-radius:8px; border:1px solid #0B3C5D; background:#0B3C5D; color:#fff; font:inherit; cursor:pointer; }
.sba-btn-ghost { background:#fff; color:#0B3C5D; }
</style>
<script>try { localStorage.setItem('cms_nostats', '1'); } catch (e) {} /* el que usa el panel no cuenta como visita */</script>
<style>
<?php readfile(__DIR__ . '/explorar.css'); ?>
<?php if ($conNumeros) echo CMS_NUMEROS_SOLAPAS_CSS; ?>
.st-pasos { list-style:none; margin:10px 0 4px; padding:0; } .st-pasos li { border-left:3px solid #d3dce3; padding:4px 0 4px 12px; overflow-wrap:anywhere; } .st-pasos li.ev { border-color:#22b573; } .st-pasos li small { color:#6b7a87; }
.st-chips { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 12px; } .st-chips a { padding:6px 12px; border:1px solid #d3dce3; border-radius:999px; font-size:13px; font-weight:600; color:#0B3C5D; text-decoration:none; } .st-chips a.on { background:#0B3C5D; color:#fff; border-color:#0B3C5D; }
.st-elige { width:100%; max-width:520px; padding:8px 10px; border:1px solid #d3dce3; border-radius:8px; background:#fff; font:inherit; font-size:14px; margin:0 0 12px; }
.st-card h3 { font-size:14px; margin:0 0 6px; color:#1f2d36; }
.st-wrap { max-width:1200px; margin:0 auto; padding:24px 20px 60px; }
.st-bar-top { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:0 0 14px; }
.st-bar-top a.st-r { padding:6px 12px; border-radius:999px; background:#fff; border:1px solid #d3dce3; color:#0B3C5D; text-decoration:none; font-size:13px; font-weight:600; }
.st-bar-top a.st-r.on { background:#0B3C5D; color:#fff; border-color:#0B3C5D; }
.st-bar-top form { display:flex; gap:6px; align-items:center; font-size:13px; margin-left:auto; }
.st-bar-top input[type=date] { padding:5px 8px; border:1px solid #d3dce3; border-radius:8px; font:inherit; }
.st-code { width:100%; min-height:120px; font:12px/1.45 ui-monospace,Menlo,Consolas,monospace; border:1px solid #d3dce3; border-radius:8px; padding:10px; background:#f7fafb; }
.st-card { background:#fff; border:1px solid #e3eaee; border-radius:12px; padding:16px 18px; margin:0 0 18px; }
.st-card h2 { margin:0 0 4px; font-size:17px; color:#0B3C5D; }
.st-card p.st-help { margin:0 0 12px; font-size:13px; color:#6b7a87; }
.st-grid2 { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:18px; }
.st-grid2 > .st-card { margin:0 0 18px; }
.st-scroll { overflow-x:auto; }
.st-t { width:100%; border-collapse:collapse; font-size:13.5px; }
.st-t th { text-align:left; font-size:11.5px; text-transform:uppercase; letter-spacing:.04em; color:#6b7a87; border-bottom:1px solid #e3eaee; padding:6px 8px; white-space:nowrap; }
.st-t td { padding:7px 8px; border-bottom:1px solid #f0f3f5; vertical-align:top; }
.st-t tr:hover td { background:#f7fafb; }
.st-t .n { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
.st-t small { color:#6b7a87; }
.st-f { color:#0B3C5D; text-decoration:none; font-weight:600; word-break:break-all; }
.st-f:hover { text-decoration:underline; color:#12A5A5; }
.st-ext { text-decoration:none; color:#9aa8b2; margin-left:4px; font-size:12px; }
.st-sub { display:block; font-size:12px; color:#6b7a87; font-weight:400; }
.st-empty { color:#6b7a87; font-size:14px; margin:6px 0; }
.st-path { display:flex; flex-wrap:wrap; gap:4px; align-items:center; }
.st-step { background:#eef6f6; border:1px solid #cfe6e6; border-radius:6px; padding:1px 7px; font-size:12.5px; color:#0B3C5D; word-break:break-all; }
.st-step em { font-style:normal; color:#6b7a87; font-size:11.5px; margin-left:4px; }
.st-arrow { color:#9aa8b2; font-size:12px; }
.st-ev { background:#e8f8f0; border-color:#b9e7cf; color:#0f7a52; font-weight:700; }
details.st-ses { border-bottom:1px solid #f0f3f5; padding:8px 0; font-size:13.5px; }
details.st-ses summary { cursor:pointer; display:flex; flex-wrap:wrap; gap:6px 14px; align-items:center; list-style:none; }
details.st-ses summary::-webkit-details-marker { display:none; }
details.st-ses .st-meta { color:#6b7a87; font-size:12.5px; }
details.st-ses .st-path { margin:8px 0 2px 0; }
.st-tag { font-size:11.5px; border-radius:999px; padding:1px 8px; background:#eef2f5; color:#3c4c56; font-weight:700; }
.st-tag.ok { background:#e8f8f0; color:#0f7a52; }
.st-live { display:inline-flex; align-items:center; gap:6px; font-size:13px; color:#0f7a52; font-weight:700; }
.st-live::before { content:''; width:8px; height:8px; border-radius:50%; background:#22b573; box-shadow:0 0 0 3px rgba(34,181,115,.2); }
.st-info { background:#fff; border:1px solid #e3eaee; border-radius:12px; padding:14px 18px; margin:0 0 18px; font-size:14px; color:#3c4c56; }
@media (max-width:860px) { .st-t th { font-size:10.5px; letter-spacing:0; white-space:normal; vertical-align:bottom; } .st-t th, .st-t td { padding-left:5px; padding-right:5px; } .st-t td:first-child { min-width:112px; } .st-f { word-break:normal; overflow-wrap:anywhere; } .st-wrap { padding:16px 10px 32px; } .st-card { padding:14px 12px; } .st-grid2 { grid-template-columns:minmax(0,1fr); gap:0; } .st-bar-top form { margin-left:0; flex-wrap:wrap; max-width:100%; } .st-bar-top input[type=date] { flex:1 1 130px; min-width:0; } }
</style>
</head>
<body class="sba-admin">

<header class="sba-topbar">
  <div class="sba-crumbs">
    <a href="../../">CMS</a><span>/</span><strong>Statistics</strong>
  </div>
</header>

<main class="st-wrap" data-tab="<?php echo $tab; ?>">
  <?php if ($conNumeros) echo cms_numeros_solapas('visitas'); ?>
  <div class="sba-head" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
    <h1 style="margin:0 0 12px">Statistics <small style="font-size:15px;color:#6b7a87;font-weight:400"><?php echo $e($titulo); ?></small></h1>
    <span class="st-live"><?php echo (int) $ahora['visitas']; ?> sessions on the site right now</span>
  </div>

  <?php if (!$hayDatos): ?>
    <div class="st-info">
      <strong>The counter just started.</strong> From now on every session to the website is counted here
      (it does not include earlier sessions). Come back in a few hours to see the first numbers.
      Your own sessions from this browser are not counted.
    </div>
  <?php endif; ?>

  <div class="st-bar-top">
    <?php foreach ($rangos as $k => [$nom]): ?>
      <a class="st-r<?php echo $r === $k ? ' on' : ''; ?>" href="<?php echo $e('?' . http_build_query(['r' => $k, 'tab' => $tab] + ($f ? ['f' => $f] : []))); ?>"><?php echo $e($nom); ?></a>
    <?php endforeach; ?>
    <form method="get">
      <input type="hidden" name="r" value="custom"><input type="hidden" name="tab" value="<?php echo $tab; ?>">
      <?php foreach ($f as $k => $vs) foreach ($vs as $v): ?><input type="hidden" name="f[<?php echo $e($k); ?>][]" value="<?php echo $e($v); ?>"><?php endforeach; ?>
      <input type="date" name="desde" value="<?php echo $e($desde); ?>" max="<?php echo $hoy; ?>">
      <span>to</span>
      <input type="date" name="hasta" value="<?php echo $e($hasta); ?>" max="<?php echo $hoy; ?>">
      <button class="sba-btn sba-btn-ghost" type="submit">Go</button>
    </form>
  </div>

  <nav class="st-tabs" aria-label="<?php echo $tr('Partes del informe', 'Report sections'); ?>">
    <?php foreach ($solapas as $k => $nom): ?><a href="<?php echo $e($url(['tab' => $k])); ?>" data-tab="<?php echo $k; ?>"<?php echo $k === $tab ? ' aria-current="page"' : ''; ?>><?php echo $e($nom); ?></a><?php endforeach; ?>
  </nav>

  <div id="st-exp" class="ex"></div>
  <script type="application/json" id="st-exp-datos"><?php echo json_encode([
      'q' => $base, 'acciones' => (object) $acciones, 'embudo' => array_values((array) (cms_config()['estadisticas_embudo'] ?? [])), 'f' => (object) $f, 'dias' => $dias, 'ventas' => $conVentas, 'admin' => $esAdmin, 'csrf' => $csrf,
      'en' => (cms_config()['idioma_panel'] ?? 'es') === 'en', 'vista' => cms_est_vista($usuario['username']), 'zona' => CMS_EST_TZ,
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
  <script src="../../assets/tablas.js?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/tablas.js'); ?>" defer></script>
  <script src="explorar.js?v=<?php echo filemtime(__DIR__ . '/explorar.js'); ?>" defer></script>

  <div id="st-resto">
  <!-- ================= PAGINAS ================= -->
  <section class="st-card" id="pages" data-t="paginas">
    <h2>Pages</h2>
    <p class="st-help"><?php echo $tr('<b>Vistas</b>: veces que se abrió. <b>Entradas</b> y <b>Salidas</b>: sesiones que empezaron o terminaron ahí. <b>Bajaron hasta</b>: cuánto de la página recorrieron, en promedio. <b>Convirtieron</b>: de los usuarios que la vieron, cuántos hicieron una conversión en algún momento. Tocá una página para ver todo el informe solo con las sesiones que pasaron por ella.',
      '<b>Views</b>: times it was opened. <b>Entrances</b> and <b>Exits</b>: sessions that started or ended there. <b>Scrolled to</b>: how much of the page they went through, on average. <b>Converted</b>: of the users who saw it, how many converted at some point. Click a page to see the whole report only with the sessions that went through it.'); ?></p>
    <?php echo $tabla($paginas, [
        'Page' => fn($r) => $filtroLink('pagina', $r['nombre'], $r['nombre']) . $pagLink($r['nombre']) . '<span class="st-sub">' . $e($r['titulo']) . '</span>',
        'Views' => fn($r) => $num($r['vistas']), 'Users' => fn($r) => $num($r['usuarios']), 'Sessions' => fn($r) => $num($r['unicas']), 'Time' => fn($r) => $r['segN'] ? $tiempo($r['tiempo']) : '–',
        $tr('Bajaron hasta', 'Scrolled to') => fn($r) => $r['bajo'] === null ? '–' : $r['bajo'] . '%',
        'Entrances' => fn($r) => $num($r['entradas']), 'Exits' => fn($r) => $num($r['salidas']) . ' <small>(' . $r['salidaPct'] . '%)</small>',
        'Conversions here' => fn($r) => $num($r['conv']),
        $tr('Convirtieron', 'Converted') => fn($r) => $num($r['usuariosConv']) . ' <small>(' . round($r['usuariosConv'] * 100 / max(1, $r['usuarios'])) . '%)</small>',
    ]); ?>
  </section>

  <!-- ================= RECORRIDOS ================= -->
  <section class="st-card" id="alrededor" data-t="recorridos">
    <h2><?php echo $tr('Antes y después de una página', 'Before and after a page'); ?></h2>
    <p class="st-help"><?php echo $tr('Elegí una página: a la izquierda, de dónde llegaron; a la derecha, a dónde fueron después.', 'Choose a page: on the left, where they came from; on the right, where they went next.'); ?></p>
    <select class="st-elige" data-pon="pa" aria-label="<?php echo $tr('Página', 'Page'); ?>">
      <?php foreach ($paginas as $x): ?><option value="<?php echo $e($x['nombre']); ?>"<?php echo $x['nombre'] === $pa ? ' selected' : ''; ?>><?php echo $e($x['nombre'] . ' (' . $x['vistas'] . ')'); ?></option><?php endforeach; ?>
    </select>
    <div class="st-grid2"><?php
      foreach ([[$tr('Antes venían de…', 'Before, they came from…'), 'antes'], [$tr('Después fueron a…', 'Next, they went to…'), 'despues']] as [$tit, $lado]) {
          echo '<div><h3>' . $tit . '</h3>' . $tabla(array_map(null, array_map('strval', array_keys($alrededor[$lado])), $alrededor[$lado]), [
              'Page' => fn($x) => $x[0][0] === '@' ? '<b>' . $tr('Entraron por acá', 'Landed here') . '</b> <small>' . $e(substr($x[0], 1)) . '</small>'
                  : ($x[0][0] === '/' ? '<a class="st-f" data-pon="pa=' . $e($x[0]) . '" href="' . $e($url(['pa' => $x[0]])) . '">' . $e($x[0]) . '</a>' : '<b>' . $e($x[0]) . '</b>'),
              $tr('Veces', 'Times') => fn($x) => $num($x[1]),
          ]) . '</div>';
      }
    ?></div>
  </section>
  <div class="st-grid2" id="journeys" data-t="recorridos">
    <section class="st-card">
      <h2>Most common journeys</h2>
      <p class="st-help">The order of pages people follow (first 4 steps, sessions with 2+ pages).</p>
      <?php echo $tabla($recorr, [
          'Journey' => function ($r) use ($e) {
              $h = '<span class="st-path">';
              foreach ($r['pasos'] as $i => $p) {
                  $h .= ($i ? '<span class="st-arrow">&#8594;</span>' : '') . '<span class="st-step">' . $e($p) . '</span>';
              }
              return $h . ($r['mas'] ? '<span class="st-arrow">&#8594; ...</span>' : '') . '</span>';
          },
          'Users' => fn($r) => $num(count($r['v'])), 'Sessions' => fn($r) => $num($r['visitas']), 'Conversions' => fn($r) => $num($r['conv']),
      ], 'No sessions with more than one page yet.'); ?>
    </section>
    <section class="st-card">
      <h2>Where they go next</h2>
      <p class="st-help">After each page, the 3 most common next steps.</p>
      <?php echo $tabla($siguient, [
          'From page' => fn($r) => '<span class="st-step">' . $e($r['nombre']) . '</span>',
          'Next' => function ($r) use ($e) {
              $h = '';
              foreach ($r['sig'] as $p => $c) {
                  $h .= '<div style="text-align:left">' . $e($p) . ' <small>' . round($c * 100 / $r['total']) . '%</small></div>';
              }
              return $h;
          },
      ]); ?>
    </section>
  </div>


  <!-- ================= VENTAS ================= -->
  <?php if ($conVentas): ?>
  <section class="st-card" id="sales" data-t="resumen">
    <h2>Sales from Rezdy</h2>
    <p class="st-help">Each booking paid on Rezdy after coming from the website, with the session that brought it. Bookings made by agents,
      OTAs or directly in Rezdy are not here. Revenue = the order total in Rezdy.</p>
    <?php
    $como = ['ga' => 'same person (Google Analytics id)', 'tiempo' => 'by time: went to pay just before', '' => ''];
    echo $tabla($unidas, [
        'Date' => fn($u) => $e(date('M j, H:i', $u['venta']['ts'])),
        'Order' => fn($u) => '<b>' . $e($u['venta']['o']) . '</b>' . ($u['venta']['pax'] ? '<span class="st-sub">' . (int) $u['venta']['pax'] . ' people</span>' : ''),
        'Total' => fn($u) => '<b>' . $plata($u['venta']['total']) . '</b>' . ($u['venta']['pagado'] && $u['venta']['pagado'] != $u['venta']['total'] ? '<span class="st-sub">paid now ' . $plata($u['venta']['pagado']) . '</span>' : ''),
        'Came from' => fn($u) => $u['visita'] ? $e($u['visita']['canal']) . '<span class="st-sub">' . $e($u['visita']['fuente'] . ($u['visita']['campana'] !== '' ? ' · ' . $u['visita']['campana'] : '')) . '</span>' : '<span class="st-sub">No session found</span>',
        'First page' => fn($u) => $u['visita'] ? $e($u['visita']['entrada']) . '<span class="st-sub">' . $e(cms_est_nombre_pais($u['visita']['pais']) . ' · ' . $u['visita']['disp']) . '</span>' : '',
        'Matched' => fn($u) => '<small>' . $e($como[$u['como']] ?? '') . '</small>',
    ], $hayVentasNunca ? 'No sales in this period.' : 'No sales received yet. Paste the code below in Rezdy to connect it.'); ?>

    <details style="margin-top:14px"<?php echo $hayVentasNunca ? '' : ' open'; ?>>
      <summary style="cursor:pointer;font-weight:700;color:#0B3C5D">How to connect Rezdy (one time only)</summary>
      <ol style="font-size:14px;color:#3c4c56;line-height:1.6">
        <li>In Rezdy go to <b>Integrations &gt; Custom Conversion Tracking</b>.</li>
        <li>In <b>Custom code for thank-you page</b>, paste this code at the end (keep anything that is already there).</li>
        <li>Click <b>Save Conversion Tracking</b>. From the next booking on, sales appear here.</li>
      </ol>
      <textarea class="st-code" readonly onclick="this.select()"><?php echo $e($codigoRezdy); ?></textarea>
    </details>
  </section>

  <?php endif; ?>

  <!-- ================= USUARIOS ================= -->
  <section class="st-card" id="users" data-t="usuarios">
    <h2>Users</h2>
    <p class="st-help"><?php echo $tr('Cada fila es una persona (un navegador), con todas sus sesiones del período juntas. Si alguien entra desde el celular y desde la compu, cuenta como dos. Son anónimos.', 'Each row is a person (one browser) with all their sessions in the period. Someone who uses a phone and a computer counts as two. They are anonymous.'); ?></p>
    <div class="st-chips">
      <?php foreach (['' => [$tr('Todos', 'All'), $nUsuarios], 'vuelven' => [$tr('Volvieron', 'Came back'), count($vuelven)], 'convierten' => [$tr('Convirtieron', 'Converted'), count($convierten)]] as $k => [$nom, $n]): ?>
        <a href="<?php echo $e($url(['us' => $k])); ?>" data-pon="us=<?php echo $k; ?>" class="<?php echo $us === $k ? 'on' : ''; ?>"><?php echo $nom . ' (' . $num($n) . ')'; ?></a>
      <?php endforeach; ?>
    </div>
    <?php if (!$usuariosVer): ?><p class="st-empty"><?php echo $tr('No hay usuarios así en este período.', 'No users like that in this period.'); ?></p><?php endif; ?>
    <?php foreach (array_slice($usuariosVer, 0, 150, true) as $idU => $l):
      $ult = $l[0]; $pri = end($l); $hizo = [];
      foreach (array_reverse($l) as $s) foreach ($s['eventos'] as $ev) if (!in_array($ev['k'], ['scroll', 'boton', 'link'], true)) { $n = $leerEvento($ev)[0]; $hizo[$n] = ($hizo[$n] ?? 0) + 1; } ?>
      <details class="st-ses">
        <summary>
          <strong><?php echo $tr('Usuario ', 'User ') . $e(strtoupper(substr((string) $idU, 0, 5))); ?></strong>
          <span class="st-meta"><?php echo $tr('última vez ', 'last seen ') . $e(date('M j, H:i', $ult['ts'])); ?></span>
          <?php foreach (array_unique(array_column($l, 'canal')) as $c): ?><span class="st-tag"><?php echo $e($c); ?></span><?php endforeach; ?>
          <span class="st-meta"><?php echo $e(cms_est_nombre_pais($ult['pais'])); ?> &middot; <?php echo $e($ult['disp']); ?> &middot; <?php echo $e($ult['nav']); ?></span>
          <span class="st-meta"><?php echo count($l) . ' ' . $tr(count($l) > 1 ? 'sesiones' : 'sesión', count($l) > 1 ? 'sessions' : 'session') . ' &middot; ' . array_sum(array_map(fn($s) => count($s['paginas']), $l)) . ' ' . $tr('vistas', 'views') . ' &middot; ' . $tiempo((int) array_sum(array_column($l, 'dur'))); ?></span>
          <?php if (!$pri['nuevo']): ?><span class="st-tag"><?php echo $tr('ya venía de antes', 'came before'); ?></span><?php endif; ?>
          <?php if (array_filter($l, fn($s) => $s['conv'])): ?><span class="st-tag ok">converted</span><?php endif; ?>
        </summary>
        <ul class="st-pasos">
          <?php foreach (array_reverse($l) as $s): ?><li><b><?php echo $e(date('M j, H:i', $s['ts'])); ?></b> <span class="st-tag"><?php echo $e($s['canal']); ?></span> <small><?php echo $tiempo($s['dur']); ?></small>
            <div class="st-path" style="margin-top:4px"><?php echo implode('<span class="st-arrow">&#8594;</span>', array_map(fn($pg) => $nombrePag($pg['p']), $s['paginas'])); ?></div></li><?php endforeach; ?>
          <?php if ($hizo): ?><li class="ev"><?php echo $e(implode(' · ', array_map(fn($n, $c) => $n . ($c > 1 ? ' (' . $c . ')' : ''), array_keys($hizo), $hizo))); ?></li><?php endif; ?>
        </ul>
        <a class="st-f" href="<?php echo $e($url(['f' => ['v' => $idU], 'tab' => 'sesiones'])); ?>" data-fija><?php echo $tr('Ver sus sesiones paso a paso', 'See their sessions step by step'); ?></a>
      </details>
    <?php endforeach; ?>
    <?php if (count($usuariosVer) > 150): ?><p class="st-help"><?php echo $tr('Se muestran los 150 más recientes.', 'Showing the 150 most recent.'); ?></p><?php endif; ?>
  </section>

  <!-- ================= VISITA POR VISITA ================= -->
  <section class="st-card" id="recent" data-t="sesiones">
    <h2>Session by session</h2>
    <p class="st-help">The last 200 sessions of the period. Open one to see every page in order, how long they stayed and what they clicked. Users are anonymous.</p>
    <?php if (!$visitas): ?><p class="st-empty">No sessions in this period yet.</p><?php endif; ?>
    <?php foreach (array_slice($visitas, 0, 200) as $s): ?>
      <details class="st-ses">
        <summary>
          <strong><?php echo $e(date('M j, H:i', $s['ts'])); ?></strong>
          <span class="st-tag"><?php echo $e($s['canal']); ?></span>
          <span class="st-meta"><?php echo $e($s['fuente']); ?><?php echo $s['campana'] !== '' ? ' &middot; ' . $e($s['campana']) : ''; ?></span>
          <span class="st-meta"><?php echo $e(cms_est_nombre_pais($s['pais'])); ?> &middot; <?php echo $e($s['disp']); ?> &middot; <?php echo $e($s['nav']); ?></span>
          <span class="st-meta"><?php echo count($s['paginas']); ?> page<?php echo count($s['paginas']) > 1 ? 's' : ''; ?> &middot; <?php echo $tiempo($s['dur']); ?></span>
          <?php if (!$s['nuevo']): ?><span class="st-tag">returning</span><?php endif; ?>
          <?php if ($s['conv']): ?><span class="st-tag ok">converted</span><?php endif; ?>
          <?php if (isset($s['tipos']['booking'])): ?><span class="st-tag">went to pay</span><?php endif; ?>
          <?php foreach ($ventaDeVisita[$s['id']] ?? [] as $vv): ?><span class="st-tag ok">&#128176; booked <?php echo $plata($vv['total']); ?></span><?php endforeach; ?>
        </summary>
        <ul class="st-pasos">
          <?php
          $pasos = [];
          foreach ($s['paginas'] as $i => $pg) $pasos[] = [$pg['ts'], 0, $i, $pg];
          foreach ($s['eventos'] as $i => $ev) if ($ev['k'] !== 'scroll') $pasos[] = [$ev['ts'], 1, $i, $ev];
          usort($pasos, fn($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
          foreach ($pasos as [$cuando, $esEv, , $x]):
            if ($esEv): [$n, $det] = $leerEvento($x); ?>
              <li class="ev"><small><?php echo date('H:i', $cuando); ?></small> <?php echo $e($n) . ($det !== '' ? ': <small>' . $e($det) . '</small>' : ''); ?></li>
            <?php else: ?>
              <li><small><?php echo date('H:i', $cuando); ?></small> <b><?php echo $e($x['ti'] !== '' ? $x['ti'] : $x['p']); ?></b> <small><?php echo $e($x['p']);
                echo $x['seg'] !== null ? ' &middot; ' . $tiempo((int) $x['seg']) : ''; echo $x['sc'] !== null ? ' &middot; ' . $tr('bajó hasta el ', 'scrolled to ') . $x['sc'] . '%' : ''; ?></small></li>
            <?php endif;
          endforeach; ?>
        </ul>
        <a class="st-f" href="<?php echo $e($url(['f' => ['v' => $s['v']], 'tab' => 'sesiones'])); ?>" data-fija><?php echo $tr('Ver todas las sesiones de este usuario', 'See all sessions of this user'); ?></a>
        <?php if ($s['ref'] !== ''): ?><div class="st-meta" style="word-break:break-all">Came from: <?php echo $e($s['ref']); ?></div><?php endif; ?>
      </details>
    <?php endforeach; ?>
  </section>

  </div>

  <p style="font-size:12.5px;color:#6b7a87">How it works: the website counts sessions by itself (no Google needed). A session ends after 30 minutes without activity.
    It does not save IP addresses or personal data. Robots are not counted, and neither are your own sessions from a browser where you opened this page.
    Numbers can be a bit lower than Google Analytics because of ad blockers, and a bit different because each tool counts in its own way.</p>
</main>
</body>
</html>
