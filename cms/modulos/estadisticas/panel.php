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

/* Ventas de Rezdy: solo en los sitios que las usan (config 'ventas_rezdy' => true, o si ya llegó alguna). */
$conVentas = !empty(cms_config()['ventas_rezdy']) || (is_file(CMS_EST_VENTAS) && filesize(CMS_EST_VENTAS) > 0);
/* El informe está escrito en inglés; se muestra en castellano salvo que la ficha diga 'idioma_panel' => 'en'. */
if ((cms_config()['idioma_panel'] ?? 'es') !== 'en') {
    $tradEs = require __DIR__ . '/es.php';
    ob_start(function (string $html) use ($tradEs): string {
        $html = strtr($html, $tradEs);
        $mes = ['Jan' => 'ene', 'Feb' => 'feb', 'Mar' => 'mar', 'Apr' => 'abr', 'May' => 'may', 'Jun' => 'jun', 'Jul' => 'jul', 'Aug' => 'ago',
                'Sep' => 'sep', 'Oct' => 'oct', 'Nov' => 'nov', 'Dec' => 'dic', 'Mon' => 'lun', 'Tue' => 'mar', 'Wed' => 'mié', 'Thu' => 'jue',
                'Fri' => 'vie', 'Sat' => 'sáb', 'Sun' => 'dom'];
        return (string) preg_replace_callback('/(?<=[>\s(])(' . implode('|', array_keys($mes)) . ')\b(?=[^<]*<)/', fn($m) => $mes[$m[1]], $html);
    });
}

$e   = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$hoy = date('Y-m-d');

/* ---------- periodo ---------- */
$rangos = [
    'today' => ['Today', $hoy, $hoy],
    'yesterday' => ['Yesterday', date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    '7d' => ['Last 7 days', date('Y-m-d', strtotime('-6 days')), $hoy],
    '30d' => ['Last 30 days', date('Y-m-d', strtotime('-29 days')), $hoy],
    '90d' => ['Last 90 days', date('Y-m-d', strtotime('-89 days')), $hoy],
    'month' => ['This month', date('Y-m-01'), $hoy],
    'lastmonth' => ['Last month', date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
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
        $f[$k] = $v;
    }
}

$base = ['r' => $r];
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
    '<a class="st-f" href="' . $e($url(['f' => [$campo => $valor]])) . '" title="Show only these visits">' . $e($texto) . '</a>';

/* ---------- datos ---------- */
$todas    = cms_est_visitas($desde, $hasta);
$visitas  = cms_est_filtrar($todas, $f);
$anterior = cms_est_filtrar(cms_est_visitas($antDesde, $antHasta), $f);
/* ventas de Rezdy, unidas con la visita que las origino (hasta 30 dias antes) */
$unirVentas = function (string $d, string $h, array $visitasPeriodo) use ($f) {
    $ventas = cms_est_ventas($d, $h);
    if (!$ventas) {
        return [];
    }
    $largas = cms_est_visitas(date('Y-m-d', strtotime($d . ' -30 days')), $h);
    $u = cms_est_unir_ventas($ventas, $largas);
    if ($f) {
        $u = array_values(array_filter($u, fn($x) => $x['visita'] !== null && cms_est_filtrar([$x['visita']], $f)));
    }
    return $u;
};
$unidas    = $unirVentas($desde, $hasta, $visitas);
$unidasAnt = $unirVentas($antDesde, $antHasta, $anterior);
$sumar = function (array $r, array $u) {
    $r['ventas'] = count($u);
    $r['ingresos'] = round(array_sum(array_map(fn($x) => $x['venta']['total'], $u)), 2);
    $r['conversion'] = $r['visitas'] ? round($r['ventas'] * 100 / $r['visitas'], 2) : 0;
    $r['ticket'] = $r['ventas'] ? round($r['ingresos'] / $r['ventas'], 2) : 0;
    return $r;
};
$act      = $sumar(cms_est_resumen($visitas), $unidas);
$ant      = $sumar(cms_est_resumen($anterior), $unidasAnt);
$ventaDeVisita = [];
foreach ($unidas as $u) {
    if ($u['visita'] !== null) {
        $ventaDeVisita[$u['visita']['id']][] = $u['venta'];
    }
}
$hayVentasNunca = is_file(CMS_EST_VENTAS) && filesize(CMS_EST_VENTAS) > 0;
$serie    = cms_est_serie($visitas, $desde, $hasta);
$ahora    = cms_est_ahora();
$hayDatos = (bool) glob(CMS_EST_DIR . '/*.jsonl');

$canales  = cms_est_por($visitas, fn($s) => $s['canal'], 50, $unidas, 'No visit found');
$fuentes  = cms_est_por($visitas, fn($s) => $s['fuente'] . ' / ' . $s['medio'], 30, $unidas);
$campanas = array_values(array_filter(cms_est_por($visitas, fn($s) => $s['campana'], 30, $unidas), fn($r) => $r['nombre'] !== ''));
$referidos = cms_est_por(array_filter($visitas, fn($s) => $s['ref'] !== ''), function ($s) {
    $u = parse_url($s['ref']);
    return preg_replace('/^www\./', '', (string) ($u['host'] ?? '')) . rtrim((string) ($u['path'] ?? ''), '/');
}, 30);
$paginas  = cms_est_paginas($visitas);
$entradas = cms_est_por($visitas, fn($s) => $s['entrada'], 30, $unidas);
$recorr   = cms_est_recorridos($visitas);
$siguient = cms_est_siguientes($visitas);
$eventos  = cms_est_eventos($visitas);
$paises   = cms_est_por($visitas, fn($s) => $s['pais'], 30, $unidas);
$disps    = cms_est_por($visitas, fn($s) => $s['disp'] ?: 'Unknown', 50, $unidas);
$navs     = cms_est_por($visitas, fn($s) => $s['nav'] ?: 'Unknown');
$sistemas = cms_est_por($visitas, fn($s) => $s['so'] ?: 'Unknown');
$idiomas  = cms_est_por($visitas, fn($s) => $s['idioma'] ?: '?', 15);
$tipoVis  = cms_est_por($visitas, fn($s) => $s['nuevo'] ? '1' : '0', 50, $unidas);
$horas    = cms_est_por($visitas, fn($s) => sprintf('%02d', $s['hora']), 24);
usort($horas, fn($a, $b) => strcmp($a['nombre'], $b['nombre']));

/* ---------- formato ---------- */
$tiempo = function (int $s): string {
    if ($s < 60) {
        return $s . 's';
    }
    return intdiv($s, 60) . 'm ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's';
};
$num = fn($n) => number_format((float) $n, is_float($n) && floor($n) != $n ? 1 : 0);
$plata = fn($n) => '$' . number_format((float) $n, floor((float) $n) == (float) $n ? 0 : 2);
$cambio = function ($a, $b, bool $menosEsMejor = false) {
    if (!$b) {
        return '';
    }
    $pct = round(($a - $b) * 100 / $b);
    if ($pct == 0) {
        return '<span class="st-delta">= same as before</span>';
    }
    $bien = $menosEsMejor ? $pct < 0 : $pct > 0;
    return '<span class="st-delta ' . ($bien ? 'st-up' : 'st-down') . '">' . ($pct > 0 ? '&#9650; +' : '&#9660; ') . $pct . '%</span>';
};
$nombreEvento = ['whatsapp' => 'WhatsApp click', 'instagram' => 'Instagram click', 'phone' => 'Phone call click', 'email' => 'Email click',
                 'form' => 'Form sent', 'booking' => 'Went to pay on Rezdy', 'calendar' => 'Opened the calendar page', 'outbound' => 'Link to another site'];
$descCanal = [
    'Direct' => 'Typed the address, bookmarks, or apps that hide where they come from',
    'Organic search' => 'Google, Bing and other search engines (not ads)',
    'Paid search' => 'Google Ads / Bing Ads',
    'Organic social' => 'Instagram, Facebook, TikTok... posts and bio links (not ads)',
    'Paid social' => 'Meta / TikTok ads',
    'AI assistants' => 'ChatGPT, Perplexity, Gemini, Copilot...',
    'Referral' => 'Links from other websites',
    'Email' => 'Email campaigns and webmail',
    'Display' => 'Banner ads',
    'Other campaigns' => 'Links with utm tags that do not fit the other groups',
];

/** Tabla generica: columnas = [titulo => funcion(fila) => html]. */
$tabla = function (array $filas, array $cols, string $vacio = 'No data for this period yet.') use ($conVentas) {
    if (!$conVentas) {
        unset($cols['Sales'], $cols['Revenue']);
    }
    if (!$filas) {
        return '<p class="st-empty">' . $vacio . '</p>';
    }
    $h = '<div class="st-scroll"><table class="st-t"><thead><tr>';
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
$barra = fn($pct) => '<span class="st-bar"><span style="width:' . max(1, min(100, (float) $pct)) . '%"></span></span>';
$colsVisitas = fn() => [
    'Visits' => fn($r) => $num($r['visitas']),
    '%' => fn($r) => $r['pct'] . '%' . $barra($r['pct']),
    'Pages / visit' => fn($r) => $r['ppv'],
    'Avg. time' => fn($r) => $tiempo($r['dur']),
    'Bounce' => fn($r) => $r['rebote'] . '%',
    'Contacts' => fn($r) => $r['contactos'] . ($r['contactos'] ? ' <small>(' . $r['tasa'] . '%)</small>' : ''),
    'Sales' => fn($r) => $r['ventas'] ? '<b>' . $r['ventas'] . '</b> <small>(' . $r['conversion'] . '%)</small>' : '0',
    'Revenue' => fn($r) => $r['ingresos'] ? '<b>' . $plata($r['ingresos']) . '</b>' : '-',
];
$pagLink = fn(string $p) => '<a href="' . $e($p) . '" target="_blank" rel="noopener" class="st-ext" title="Open page">&#8599;</a>';

foreach ($unidas as $u) {
    $k = $desde === $hasta ? date('H', $u['venta']['ts']) . ':00' : date('Y-m-d', $u['venta']['ts']);
    if (isset($serie[$k])) {
        $serie[$k]['ventas'] = ($serie[$k]['ventas'] ?? 0) + 1;
        $serie[$k]['ingresos'] = ($serie[$k]['ingresos'] ?? 0) + $u['venta']['total'];
    }
}
$esHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$urlVenta = ($esHttps ? 'https://' : 'http://') . preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) . '/cms/modulos/estadisticas/venta.php';
$codigoRezdy = '<!-- Ventas para el informe de Estadísticas del sitio -->' . "\n"
    . '<script>(function(){var g=(document.cookie.match(/(?:^|;\\s*)_ga=GA\\d\\.\\d\\.(\\d+\\.\\d+)/)||[])[1]||"";'
    . 'new Image().src="' . $urlVenta . '?o="+encodeURIComponent("###ORDER_NUMBER###")'
    . '+"&t="+encodeURIComponent("###ORDER_TOTAL###")+"&d="+encodeURIComponent("###ORDER_DUE_NOW###")'
    . '+"&p="+encodeURIComponent("###ORDER_TOTAL_PARTICIPANTS###")+"&g="+g;})();</script>' . "\n"
    . '<noscript><img src="' . $urlVenta . '?o=###ORDER_NUMBER###&t=###ORDER_TOTAL###&d=###ORDER_DUE_NOW###&p=###ORDER_TOTAL_PARTICIPANTS###" width="1" height="1" alt=""></noscript>';
$maxSerie = max(1, ...array_column($serie, 'visitas'));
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
<?php if ($conNumeros) echo CMS_NUMEROS_SOLAPAS_CSS; ?>
.st-wrap { max-width:1200px; margin:0 auto; padding:24px 20px 60px; }
.st-bar-top { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:0 0 14px; }
.st-bar-top a.st-r { padding:6px 12px; border-radius:999px; background:#fff; border:1px solid #d3dce3; color:#0B3C5D; text-decoration:none; font-size:13px; font-weight:600; }
.st-bar-top a.st-r.on { background:#0B3C5D; color:#fff; border-color:#0B3C5D; }
.st-bar-top form { display:flex; gap:6px; align-items:center; font-size:13px; margin-left:auto; }
.st-bar-top input[type=date] { padding:5px 8px; border:1px solid #d3dce3; border-radius:8px; font:inherit; }
.st-filtros { display:flex; flex-wrap:wrap; gap:8px; align-items:center; background:#fff7e0; border:1px solid #f1d98a; border-radius:10px; padding:10px 14px; margin:0 0 16px; font-size:14px; }
.st-chip { background:#fff; border:1px solid #e0c56a; border-radius:999px; padding:3px 10px; text-decoration:none; color:#5b4500; }
.st-chip:hover { text-decoration:line-through; }
.st-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(120px,1fr)); gap:12px; margin:0 0 18px; }
.st-kpi { background:#fff; border:1px solid #e3eaee; border-radius:12px; padding:14px 16px; }
.st-kpi b { display:block; font-size:26px; color:#0B3C5D; line-height:1.15; }
.st-kpi span.l { font-size:12px; color:#6b7a87; text-transform:uppercase; letter-spacing:.04em; font-weight:700; }
.st-kpi small { display:block; font-size:12px; color:#6b7a87; margin-top:2px; }
.st-delta { font-size:12px; font-weight:700; color:#6b7a87; }
.st-kpi-v { border-color:#b9e7cf; background:#f4fbf7; }
.st-code { width:100%; min-height:120px; font:12px/1.45 ui-monospace,Menlo,Consolas,monospace; border:1px solid #d3dce3; border-radius:8px; padding:10px; background:#f7fafb; }
.st-up { color:#0f7a52; } .st-down { color:#b42318; }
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
.st-bar { display:block; height:4px; background:#eef2f5; border-radius:2px; margin-top:3px; min-width:60px; }
.st-bar span { display:block; height:4px; background:#12A5A5; border-radius:2px; }
.st-empty { color:#6b7a87; font-size:14px; margin:6px 0; }
.st-chart { display:flex; align-items:flex-end; gap:2px; height:170px; padding:8px 0 0; border-bottom:1px solid #d3dce3; position:relative; }
.st-col { flex:1; display:flex; flex-direction:column; justify-content:flex-end; height:100%; position:relative; min-width:3px; }
.st-col i { display:block; background:#12A5A5; border-radius:4px 4px 0 0; min-height:0; }
.st-col:hover i { background:#0B3C5D; }
.st-col .tip { display:none; position:absolute; bottom:100%; left:50%; transform:translateX(-50%); background:#0B2B3C; color:#fff; font-size:12px; padding:6px 9px; border-radius:6px; white-space:nowrap; z-index:5; pointer-events:none; }
.st-col:hover .tip { display:block; }
.st-axis { display:flex; justify-content:space-between; font-size:11.5px; color:#6b7a87; margin-top:4px; }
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
.st-nav { display:flex; flex-wrap:wrap; gap:6px; margin:0 0 16px; font-size:13px; }
.st-nav a { color:#0B3C5D; background:#fff; border:1px solid #e3eaee; border-radius:8px; padding:4px 10px; text-decoration:none; }
@media (max-width:860px) { .st-t th { font-size:10.5px; letter-spacing:0; white-space:normal; vertical-align:bottom; } .st-t th, .st-t td { padding-left:5px; padding-right:5px; } .st-t td:first-child { min-width:112px; } .st-bar { min-width:44px; } .st-f { word-break:normal; overflow-wrap:anywhere; } .st-wrap { padding:16px 10px 32px; } .st-card { padding:14px 12px; } .st-grid2 { grid-template-columns:minmax(0,1fr); gap:0; } .st-bar-top form { margin-left:0; flex-wrap:wrap; max-width:100%; } .st-bar-top input[type=date] { flex:1 1 130px; min-width:0; } }
</style>
</head>
<body class="sba-admin">

<header class="sba-topbar">
  <div class="sba-crumbs">
    <a href="../../">CMS</a><span>/</span><strong>Statistics</strong>
  </div>
</header>

<main class="st-wrap">
  <?php if ($conNumeros) echo cms_numeros_solapas('visitas'); ?>
  <div class="sba-head" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
    <h1 style="margin:0 0 12px">Statistics <small style="font-size:15px;color:#6b7a87;font-weight:400"><?php echo $e($titulo); ?></small></h1>
    <span class="st-live"><?php echo (int) $ahora['visitas']; ?> on the site right now</span>
  </div>

  <?php if (!$hayDatos): ?>
    <div class="st-info">
      <strong>The counter just started.</strong> From now on every visit to the website is counted here
      (it does not include earlier visits). Come back in a few hours to see the first numbers.
      Your own visits from this browser are not counted.
    </div>
  <?php endif; ?>

  <div class="st-bar-top">
    <?php foreach ($rangos as $k => [$nom]): ?>
      <a class="st-r<?php echo $r === $k ? ' on' : ''; ?>" href="<?php echo $e('?' . http_build_query(['r' => $k] + ($f ? ['f' => $f] : []))); ?>"><?php echo $e($nom); ?></a>
    <?php endforeach; ?>
    <form method="get">
      <input type="hidden" name="r" value="custom">
      <?php foreach ($f as $k => $v): ?><input type="hidden" name="f[<?php echo $e($k); ?>]" value="<?php echo $e($v); ?>"><?php endforeach; ?>
      <input type="date" name="desde" value="<?php echo $e($desde); ?>" max="<?php echo $hoy; ?>">
      <span>to</span>
      <input type="date" name="hasta" value="<?php echo $e($hasta); ?>" max="<?php echo $hoy; ?>">
      <button class="sba-btn sba-btn-ghost" type="submit">Go</button>
    </form>
  </div>

  <?php if ($f): ?>
    <div class="st-filtros">
      <strong>Showing only visits with:</strong>
      <?php foreach ($f as $k => $v):
          $txt = $k === 'pais' ? cms_est_nombre_pais($v) : ($k === 'nuevo' ? ($v === '1' ? 'New visitors' : 'Returning visitors') : $v); ?>
        <a class="st-chip" href="<?php echo $e($url(['f' => [$k => null]])); ?>" title="Remove this filter"><?php echo $e($nombresFiltro[$k] . ': ' . $txt); ?> &times;</a>
      <?php endforeach; ?>
      <a href="<?php echo $e($url([], true)); ?>">Remove all</a>
    </div>
  <?php endif; ?>

  <nav class="st-nav">
    <a href="#sources">Traffic sources</a><a href="#pages">Pages</a><a href="#journeys">Journeys</a>
    <?php if ($conVentas): ?><a href="#sales">Sales</a><?php endif; ?><a href="#contacts">Contacts</a><a href="#audience">Audience</a><a href="#recent">Visit by visit</a>
  </nav>

  <div class="st-kpis">
    <div class="st-kpi"><span class="l">Visits</span><b><?php echo $num($act['visitas']); ?></b><?php echo $cambio($act['visitas'], $ant['visitas']); ?></div>
    <div class="st-kpi"><span class="l">Visitors</span><b><?php echo $num($act['visitantes']); ?></b><?php echo $cambio($act['visitantes'], $ant['visitantes']); ?><small><?php echo $act['nuevos']; ?>% new</small></div>
    <div class="st-kpi"><span class="l">Pages seen</span><b><?php echo $num($act['paginas']); ?></b><?php echo $cambio($act['paginas'], $ant['paginas']); ?><small><?php echo $act['ppv']; ?> per visit</small></div>
    <div class="st-kpi"><span class="l">Avg. visit time</span><b><?php echo $tiempo($act['dur']); ?></b><?php echo $cambio($act['dur'], $ant['dur']); ?></div>
    <div class="st-kpi"><span class="l">Bounce rate</span><b><?php echo $act['rebote']; ?>%</b><?php echo $cambio($act['rebote'], $ant['rebote'], true); ?><small>left after 1 page, &lt;10s</small></div>
    <div class="st-kpi"><span class="l">Contacts</span><b><?php echo $num($act['contactos']); ?></b><?php echo $cambio($act['contactos'], $ant['contactos']); ?><small><?php echo $act['tasa']; ?>% of visits</small></div>
    <?php if ($conVentas): ?><div class="st-kpi"><span class="l">Went to pay</span><b><?php echo $num($act['reservar']); ?></b><?php echo $cambio($act['reservar'], $ant['reservar']); ?><small>visits that opened Rezdy</small></div><?php endif; ?>
    <?php if ($conVentas): ?><div class="st-kpi st-kpi-v"><span class="l">Sales (Rezdy)</span><b><?php echo $num($act['ventas']); ?></b><?php echo $cambio($act['ventas'], $ant['ventas']); ?><small><?php echo $act['conversion']; ?>% of visits</small></div><?php endif; ?>
    <?php if ($conVentas): ?><div class="st-kpi st-kpi-v"><span class="l">Revenue</span><b><?php echo $plata($act['ingresos']); ?></b><?php echo $cambio($act['ingresos'], $ant['ingresos']); ?><small><?php echo $act['ventas'] ? 'avg. ' . $plata($act['ticket']) . ' per sale' : 'from website bookings'; ?></small></div><?php endif; ?>
  </div>
  <p style="margin:-8px 0 16px;font-size:12.5px;color:#6b7a87">Arrows compare with the previous <?php echo $dias; ?> day<?php echo $dias > 1 ? 's' : ''; ?> (<?php echo $e(date('M j', strtotime($antDesde)) . ' - ' . date('M j', strtotime($antHasta))); ?>). "Contacts" = visits that clicked WhatsApp, Instagram, phone or email, or sent a form.<?php echo $conVentas ? ' "Sales" = bookings paid on Rezdy that came from the website.' : ''; ?></p>

  <section class="st-card">
    <h2>Visits <?php echo $desde === $hasta ? 'by hour' : 'by day'; ?></h2>
    <div class="st-chart" role="img" aria-label="Visits per <?php echo $desde === $hasta ? 'hour' : 'day'; ?>">
      <?php foreach ($serie as $k => $d):
          $et = $desde === $hasta ? $k : date('D M j', strtotime($k)); ?>
        <div class="st-col"><i style="height:<?php echo round($d['visitas'] * 100 / $maxSerie, 1); ?>%"></i>
          <span class="tip"><?php echo $e($et); ?><br><?php echo $d['visitas']; ?> visits &middot; <?php echo $d['paginas']; ?> pages &middot; <?php echo $d['contactos']; ?> contacts<?php if (!empty($d['ventas'])): ?><br><?php echo $d['ventas']; ?> sales &middot; <?php echo $plata($d['ingresos']); ?><?php endif; ?></span></div>
      <?php endforeach; ?>
    </div>
    <?php $ks = array_keys($serie); ?>
    <div class="st-axis"><span><?php echo $e($desde === $hasta ? $ks[0] : date('M j', strtotime($ks[0]))); ?></span><span>max <?php echo $maxSerie === 1 && !$act['visitas'] ? 0 : $maxSerie; ?> visits</span><span><?php echo $e($desde === $hasta ? end($ks) : date('M j', strtotime((string) end($ks)))); ?></span></div>
  </section>

  <!-- ================= FUENTES ================= -->
  <section class="st-card" id="sources">
    <h2>Traffic sources: where visitors come from</h2>
    <p class="st-help">Counted on the first page of each visit. Click a name to see only those visits in the whole report.</p>
    <?php echo $tabla($canales, ['Channel' => fn($r) => $filtroLink('canal', $r['nombre'], $r['nombre']) . '<span class="st-sub">' . $e($descCanal[$r['nombre']] ?? '') . '</span>'] + $colsVisitas()); ?>
  </section>

  <div class="st-grid2">
    <section class="st-card">
      <h2>Source / medium</h2>
      <p class="st-help">The exact site or campaign tag (utm_source / utm_medium).</p>
      <?php echo $tabla($fuentes, [
          'Source / medium' => fn($r) => $filtroLink('fuente', explode(' / ', $r['nombre'])[0], $r['nombre']),
          'Visits' => fn($r) => $num($r['visitas']), 'Pages/visit' => fn($r) => $r['ppv'], 'Contacts' => fn($r) => $r['contactos'],
          'Sales' => fn($r) => $r['ventas'], 'Revenue' => fn($r) => $r['ingresos'] ? $plata($r['ingresos']) : '-',
      ]); ?>
    </section>
    <section class="st-card">
      <h2>Referring pages</h2>
      <p class="st-help">The exact page that had the link to your site.</p>
      <?php echo $tabla($referidos, [
          'Page with the link' => fn($r) => '<span style="word-break:break-all">' . $e($r['nombre']) . '</span>',
          'Visits' => fn($r) => $num($r['visitas']), 'Contacts' => fn($r) => $r['contactos'],
      ], 'No visits from links on other sites in this period.'); ?>
    </section>
  </div>

  <section class="st-card">
    <h2>Campaigns</h2>
    <p class="st-help">Links tagged with utm_campaign (ads, Instagram bio, emails...).</p>
    <?php echo $tabla($campanas, ['Campaign' => fn($r) => $filtroLink('campana', $r['nombre'], $r['nombre'])] + $colsVisitas(), 'No tagged campaigns in this period.'); ?>
  </section>

  <!-- ================= PAGINAS ================= -->
  <section class="st-card" id="pages">
    <h2>Pages</h2>
    <p class="st-help"><b>Views</b>: times the page was opened. <b>Visits</b>: visits that saw it at least once. <b>Time</b>: average time looking at it.
      <b>Entrances</b>: visits that started there. <b>Exits</b>: visits that left the site from there. Click a page to see only the visits that went through it.</p>
    <?php echo $tabla($paginas, [
        'Page' => fn($r) => $filtroLink('pagina', $r['nombre'], $r['nombre']) . $pagLink($r['nombre']) . '<span class="st-sub">' . $e($r['titulo']) . '</span>',
        'Views' => fn($r) => $num($r['vistas']), 'Visits' => fn($r) => $num($r['unicas']), 'Time' => fn($r) => $tiempo($r['tiempo']),
        'Entrances' => fn($r) => $num($r['entradas']), 'Exits' => fn($r) => $num($r['salidas']) . ' <small>(' . $r['salidaPct'] . '%)</small>',
        'Contacts here' => fn($r) => $num($r['contactos']),
    ]); ?>
  </section>

  <section class="st-card">
    <h2>Landing pages: the first page of each visit</h2>
    <p class="st-help">How well each entry page keeps people on the site and gets contacts.</p>
    <?php echo $tabla($entradas, ['Landing page' => fn($r) => $filtroLink('entrada', $r['nombre'], $r['nombre']) . $pagLink($r['nombre'])] + $colsVisitas()); ?>
  </section>

  <!-- ================= RECORRIDOS ================= -->
  <div class="st-grid2" id="journeys">
    <section class="st-card">
      <h2>Most common journeys</h2>
      <p class="st-help">The order of pages people follow (first 4 steps, visits with 2+ pages).</p>
      <?php echo $tabla($recorr, [
          'Journey' => function ($r) use ($e) {
              $h = '<span class="st-path">';
              foreach ($r['pasos'] as $i => $p) {
                  $h .= ($i ? '<span class="st-arrow">&#8594;</span>' : '') . '<span class="st-step">' . $e($p) . '</span>';
              }
              return $h . ($r['mas'] ? '<span class="st-arrow">&#8594; ...</span>' : '') . '</span>';
          },
          'Visits' => fn($r) => $num($r['visitas']), 'Contacts' => fn($r) => $num($r['contactos']),
      ], 'No visits with more than one page yet.'); ?>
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
  <section class="st-card" id="sales">
    <h2>Sales from Rezdy</h2>
    <p class="st-help">Each booking paid on Rezdy after coming from the website, with the visit that brought it. Bookings made by agents,
      OTAs or directly in Rezdy are not here. Revenue = the order total in Rezdy.</p>
    <?php
    $como = ['ga' => 'same person (Google Analytics id)', 'tiempo' => 'by time: went to pay just before', '' => ''];
    echo $tabla($unidas, [
        'Date' => fn($u) => $e(date('M j, H:i', $u['venta']['ts'])),
        'Order' => fn($u) => '<b>' . $e($u['venta']['o']) . '</b>' . ($u['venta']['pax'] ? '<span class="st-sub">' . (int) $u['venta']['pax'] . ' people</span>' : ''),
        'Total' => fn($u) => '<b>' . $plata($u['venta']['total']) . '</b>' . ($u['venta']['pagado'] && $u['venta']['pagado'] != $u['venta']['total'] ? '<span class="st-sub">paid now ' . $plata($u['venta']['pagado']) . '</span>' : ''),
        'Came from' => fn($u) => $u['visita'] ? $e($u['visita']['canal']) . '<span class="st-sub">' . $e($u['visita']['fuente'] . ($u['visita']['campana'] !== '' ? ' · ' . $u['visita']['campana'] : '')) . '</span>' : '<span class="st-sub">No visit found</span>',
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

  <!-- ================= CONTACTOS ================= -->
  <section class="st-card" id="contacts">
    <h2>Contacts and clicks</h2>
    <p class="st-help">Clicks on the WhatsApp / Instagram buttons, phone, email, forms and booking calendar. The "Pages" table shows on which page they clicked.</p>
    <?php echo $tabla($eventos, [
        'Action' => fn($r) => $e($nombreEvento[$r['nombre']] ?? $r['nombre']),
        'Clicks' => fn($r) => $num($r['clics']), 'Visits' => fn($r) => $num($r['visitas']),
    ], 'No contact clicks in this period.'); ?>
  </section>

  <!-- ================= AUDIENCIA ================= -->
  <div class="st-grid2" id="audience">
    <section class="st-card">
      <h2>Countries</h2>
      <?php echo $tabla($paises, [
          'Country' => fn($r) => $filtroLink('pais', $r['nombre'], cms_est_nombre_pais($r['nombre'])),
          'Visits' => fn($r) => $num($r['visitas']), '%' => fn($r) => $r['pct'] . '%' . $barra($r['pct']), 'Contacts' => fn($r) => $r['contactos'],
          'Sales' => fn($r) => $r['ventas'], 'Revenue' => fn($r) => $r['ingresos'] ? $plata($r['ingresos']) : '-',
      ]); ?>
    </section>
    <section class="st-card">
      <h2>Devices</h2>
      <?php echo $tabla($disps, [
          'Device' => fn($r) => $filtroLink('disp', $r['nombre'], $r['nombre']),
          'Visits' => fn($r) => $num($r['visitas']), '%' => fn($r) => $r['pct'] . '%' . $barra($r['pct']),
          'Pages/visit' => fn($r) => $r['ppv'], 'Bounce' => fn($r) => $r['rebote'] . '%', 'Contacts' => fn($r) => $r['contactos'],
          'Sales' => fn($r) => $r['ventas'], 'Revenue' => fn($r) => $r['ingresos'] ? $plata($r['ingresos']) : '-',
      ]); ?>
      <h2 style="margin-top:18px">New vs returning</h2>
      <?php echo $tabla($tipoVis, [
          'Visitor' => fn($r) => $filtroLink('nuevo', $r['nombre'], $r['nombre'] === '1' ? 'New (first time)' : 'Returning'),
          'Visits' => fn($r) => $num($r['visitas']), '%' => fn($r) => $r['pct'] . '%', 'Contacts' => fn($r) => $r['contactos'],
          'Sales' => fn($r) => $r['ventas'], 'Revenue' => fn($r) => $r['ingresos'] ? $plata($r['ingresos']) : '-',
      ]); ?>
    </section>
  </div>

  <div class="st-grid2">
    <section class="st-card">
      <h2>Browsers and apps</h2>
      <p class="st-help">"Instagram app" / "Facebook app" = opened inside those apps.</p>
      <?php echo $tabla($navs, ['Browser' => fn($r) => $e($r['nombre']), 'Visits' => fn($r) => $num($r['visitas']), '%' => fn($r) => $r['pct'] . '%']); ?>
      <h2 style="margin-top:18px">Operating system</h2>
      <?php echo $tabla($sistemas, ['System' => fn($r) => $e($r['nombre']), 'Visits' => fn($r) => $num($r['visitas']), '%' => fn($r) => $r['pct'] . '%']); ?>
    </section>
    <section class="st-card">
      <h2>Browser language</h2>
      <?php echo $tabla($idiomas, ['Language' => fn($r) => $e($r['nombre']), 'Visits' => fn($r) => $num($r['visitas']), '%' => fn($r) => $r['pct'] . '%', 'Contacts' => fn($r) => $r['contactos']]); ?>
      <h2 style="margin-top:18px">Time of day <small style="font-weight:400;color:#6b7a87">(<?php echo $e(str_replace('_', ' ', date_default_timezone_get())); ?>)</small></h2>
      <?php echo $tabla($horas, ['Hour' => fn($r) => $e($r['nombre'] . ':00'), 'Visits' => fn($r) => $num($r['visitas']) . $barra($r['pct'] * 3), 'Contacts' => fn($r) => $r['contactos']]); ?>
    </section>
  </div>

  <!-- ================= VISITA POR VISITA ================= -->
  <section class="st-card" id="recent">
    <h2>Visit by visit</h2>
    <p class="st-help">The last 100 visits of the period. Open one to see every page in order, how long they stayed and what they clicked. Visitors are anonymous.</p>
    <?php if (!$visitas): ?><p class="st-empty">No visits in this period yet.</p><?php endif; ?>
    <?php foreach (array_slice($visitas, 0, 100) as $s): ?>
      <details class="st-ses">
        <summary>
          <strong><?php echo $e(date('M j, H:i', $s['ts'])); ?></strong>
          <span class="st-tag"><?php echo $e($s['canal']); ?></span>
          <span class="st-meta"><?php echo $e($s['fuente']); ?><?php echo $s['campana'] !== '' ? ' &middot; ' . $e($s['campana']) : ''; ?></span>
          <span class="st-meta"><?php echo $e(cms_est_nombre_pais($s['pais'])); ?> &middot; <?php echo $e($s['disp']); ?> &middot; <?php echo $e($s['nav']); ?></span>
          <span class="st-meta"><?php echo count($s['paginas']); ?> page<?php echo count($s['paginas']) > 1 ? 's' : ''; ?> &middot; <?php echo $tiempo($s['dur']); ?></span>
          <?php if (!$s['nuevo']): ?><span class="st-tag">returning</span><?php endif; ?>
          <?php if ($s['contacto']): ?><span class="st-tag ok">contacted</span><?php endif; ?>
          <?php if (isset($s['tipos']['booking'])): ?><span class="st-tag">went to pay</span><?php endif; ?>
          <?php foreach ($ventaDeVisita[$s['id']] ?? [] as $vv): ?><span class="st-tag ok">&#128176; booked <?php echo $plata($vv['total']); ?></span><?php endforeach; ?>
        </summary>
        <div class="st-path">
          <?php
          $evPorPag = [];
          foreach ($s['eventos'] as $ev) {
              $evPorPag[$ev['p']][] = $ev['k'];
          }
          foreach ($s['paginas'] as $i => $pg): ?>
            <?php if ($i): ?><span class="st-arrow">&#8594;</span><?php endif; ?>
            <span class="st-step" title="<?php echo $e($pg['ti'] . ' - ' . date('H:i:s', $pg['ts'])); ?>"><?php echo $e($pg['p']); ?><em><?php echo $pg['seg'] !== null ? $tiempo((int) $pg['seg']) : ''; ?></em></span>
            <?php foreach (array_unique($evPorPag[$pg['p']] ?? []) as $k): unset($evPorPag[$pg['p']]); ?>
              <span class="st-step st-ev"><?php echo $e($nombreEvento[$k] ?? $k); ?></span>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>
        <?php if ($s['ref'] !== ''): ?><div class="st-meta" style="word-break:break-all">Came from: <?php echo $e($s['ref']); ?></div><?php endif; ?>
      </details>
    <?php endforeach; ?>
  </section>

  <p style="font-size:12.5px;color:#6b7a87">How it works: the website counts visits by itself (no Google needed). A visit ends after 30 minutes without activity.
    It does not save IP addresses or personal data. Robots are not counted, and neither are your own visits from a browser where you opened this page.
    Numbers can be a bit lower than Google Analytics because of ad blockers, and a bit different because each tool counts in its own way.</p>
</main>
</body>
</html>
