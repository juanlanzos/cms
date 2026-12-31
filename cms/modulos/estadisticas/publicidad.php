<?php
declare(strict_types=1);
/**
 * Estadísticas → Publicidad y buscadores. Lo incluye panel.php (ya revisó quién entra y dejó los datos en $conNumeros).
 * Los textos vienen armados de Site Control (lib/paquete.ts); acá solo se dibujan.
 */
if (!isset($conNumeros) || !is_array($conNumeros)) { http_response_code(404); exit; }

$e = static fn($s) => htmlspecialchars(is_scalar($s) ? (string) $s : '', ENT_QUOTES, 'UTF-8');
$lista = static fn($x) => is_array($x) ? $x : [];
$orden = ['hoy', 'ayer', '7', '30', 'mes', 'anterior'];
$pers = $lista($conNumeros['periodos']);
$p = is_string($_GET['p'] ?? null) && isset($pers[$_GET['p']]) ? $_GET['p'] : '30';
$v = $lista($pers[$p] ?? []);

$cambio = static function ($c) use ($e): string {
    if (!is_array($c) || !is_numeric($c['pct'] ?? null)) return '';
    $n = (float) $c['pct'];
    $n = round($n);
    if ($n == 0) return '<span class="st-delta">igual que antes</span>';
    $cl = isset($c['bueno']) ? ($c['bueno'] ? ' st-up' : ' st-down') : '';
    return '<span class="st-delta' . $cl . '">' . ($n > 0 ? '&#9650; +' : '&#9660; ') . $e(number_format($n, 0, ',', '.')) . '%</span>';
};
$tarjetas = static function (array $l) use ($e, $cambio): string {
    $h = '<div class="st-kpis">';
    foreach ($l as $t) {
        if (!is_array($t)) continue;
        $h .= '<div class="st-kpi"><span class="l">' . $e($t['titulo'] ?? '') . '</span><b>' . $e($t['valor'] ?? '') . '</b>' . $cambio($t['c'] ?? null)
            . (!empty($t['detalle']) ? '<small>' . $e($t['detalle']) . '</small>' : '') . '</div>';
    }
    return $h . '</div>';
};
$grafico = static function (array $s) use ($e, $lista): string {
    $pts = array_values(array_filter($lista($s['puntos'] ?? []), 'is_array'));
    if (!$pts) return '';
    $max = max(1, ...array_map(static fn($x) => (float) ($x[1] ?? 0), $pts));
    $h = '<section class="st-card"><h2>' . $e($s['titulo'] ?? '') . '</h2><div class="st-chart">';
    foreach ($pts as $i => $x) {
        $lado = $i < count($pts) / 4 ? ' izq' : ($i > count($pts) * 3 / 4 ? ' der' : '');
        $h .= '<div class="st-col' . $lado . '"><i style="height:' . round((float) ($x[1] ?? 0) * 100 / $max, 1) . '%"></i><span class="tip">' . $e($x[0] ?? '') . ': <b>' . $e($x[2] ?? '') . '</b></span></div>';
    }
    $h .= '</div><div class="st-axis">';
    if (count($pts) <= 7) foreach ($pts as $x) $h .= '<span>' . $e($x[0] ?? '') . '</span>';
    else $h .= '<span>' . $e($pts[0][0] ?? '') . '</span><span>' . $e($pts[intdiv(count($pts), 2)][0] ?? '') . '</span><span>' . $e($pts[count($pts) - 1][0] ?? '') . '</span>';
    return $h . '</div></section>';
};
$barras = static function (array $l, string $campo, callable $texto) use ($e): string {
    $max = max(1, ...array_map(static fn($x) => (float) ($x[$campo] ?? 0), $l ?: [[]]));
    $h = '<ul class="st-bl">';
    foreach ($l as $x) $h .= '<li><span>' . $e($x['texto'] ?? '') . '</span><b>' . $texto($x) . '</b><i class="st-bar"><span style="width:' . max(1, round((float) ($x[$campo] ?? 0) * 100 / $max)) . '%"></span></i></li>';
    return $h . '</ul>';
};
$tabla = static function (array $cab, array $filas) use ($e): string {
    $h = '<div class="st-scroll"><table class="st-t" data-ver="25"><thead><tr>';
    foreach ($cab as $i => $c) $h .= '<th' . ($i ? ' class="n"' : '') . '>' . $e($c) . '</th>';
    $h .= '</tr></thead><tbody>';
    foreach ($filas as $f) {
        $h .= '<tr>';
        foreach (array_values($f) as $i => $c) $h .= '<td' . ($i ? ' class="n"' : '') . '>' . $e($c) . '</td>';
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
};
$miles = static fn($n) => number_format((float) $n, 0, ',', '.');

/* Cada paso con su porcentaje: del anterior, o de lo que diga Site Control ("sobre"). */
$pasos = static function (array $l): array {
    $antes = 0.0;
    $r = [];
    foreach ($l as $x) {
        if (!is_array($x)) continue;
        $n = (float) ($x['valor'] ?? 0);
        $de = is_array($x['sobre'] ?? null) ? (float) ($x['sobre']['valor'] ?? 0) : $antes;
        $pct = $de > 0 ? $n * 100 / $de : null;
        $r[] = ['texto' => $x['texto'] ?? '', 'valor' => $n, 'nota' => $pct === null ? '' : number_format($pct, $pct < 10 ? 1 : 0, ',', '.') . '% ' . (string) ($x['sobre']['texto'] ?? 'del paso anterior')];
        $antes = $n;
    }
    return $r;
};

$fuentes = [];
$ultima = 0;
$falla = [];
foreach ($lista($conNumeros['cuentas']) as $c) {
    if (!is_array($c)) continue;
    $n = (string) ($c['fuente'] ?? '');
    $fuentes[$n] = true;
    $ultima = max($ultima, (int) strtotime((string) ($c['actualizado'] ?? '')));
    if (!empty($c['falla'])) $falla[$n] = true;
}
$hace = static function (int $t): string {
    $m = intdiv(max(0, time() - $t), 60);
    return $m < 2 ? 'recién' : ($m < 90 ? "hace $m minutos" : ($m < 2880 ? 'hace ' . round($m / 60) . ' horas' : 'hace ' . intdiv($m, 1440) . ' días'));
};
$tars = $lista($v['tarjetas'] ?? []);
$camp = array_values(array_filter($lista($v['campanas'] ?? []), 'is_array'));
$can = array_values(array_filter($lista($v['canales'] ?? []), 'is_array'));
$bus = array_values(array_filter($lista($conNumeros['busquedas'] ?? []), 'is_array'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Publicidad y buscadores</title>
<style>
<?php echo CMS_NUMEROS_SOLAPAS_CSS; ?>

body { margin:0; background:#f3f6f8; font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; color:#1f2d36; }
.st-wrap { max-width:1200px; margin:0 auto; padding:24px 20px 60px; }
.st-wrap h1 { margin:0 0 4px; }
.st-help { margin:0 0 14px; font-size:13px; color:#5b6a76; }
.st-bar-top { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 14px; }
.st-r { padding:6px 12px; border-radius:999px; background:#fff; border:1px solid #d3dce3; color:#0B3C5D; text-decoration:none; font-size:13px; font-weight:600; }
.st-r.on { background:#0B3C5D; color:#fff; border-color:#0B3C5D; }
.st-kpis { display:grid; grid-template-columns:repeat(auto-fill,minmax(170px,1fr)); gap:12px; margin:0 0 18px; }
.st-kpi { background:#fff; border:1px solid #e3eaee; border-radius:12px; padding:14px 16px; min-width:0; }
.st-kpi b { display:block; font-size:23px; color:#0B3C5D; line-height:1.25; overflow-wrap:anywhere; }
.st-kpi span.l { font-size:12.5px; color:#5b6a76; font-weight:700; }
.st-kpi small { display:block; font-size:12px; color:#5b6a76; margin-top:2px; }
.st-delta { font-size:12px; font-weight:700; color:#5b6a76; }
.st-up { color:#0f7a52; } .st-down { color:#b42318; }
.st-card { background:#fff; border:1px solid #e3eaee; border-radius:12px; padding:16px 18px; margin:0 0 18px; min-width:0; }
.st-card h2 { margin:0 0 8px; font-size:17px; color:#0B3C5D; }
.st-card .st-kpis { margin:0; } .st-card .st-kpi { background:#f7fafb; }
.st-grid2 { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:0 18px; align-items:start; }
.st-grid2 > :last-child:nth-child(odd) { grid-column:1/-1; }
.st-scroll { overflow-x:auto; }
.st-t { width:100%; border-collapse:collapse; font-size:13.5px; }
.st-t th { text-align:left; font-size:12px; color:#5b6a76; border-bottom:1px solid #e3eaee; padding:6px 8px; white-space:nowrap; }
.st-t td { padding:7px 8px; border-bottom:1px solid #f0f3f5; vertical-align:top; }
.st-t td:first-child { min-width:120px; overflow-wrap:anywhere; }
.st-t .n { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
.st-chart { display:flex; align-items:flex-end; gap:2px; height:150px; padding:8px 0 0; border-bottom:1px solid #d3dce3; }
.st-col { flex:1; display:flex; flex-direction:column; justify-content:flex-end; height:100%; position:relative; min-width:2px; }
.st-col i { display:block; background:#12A5A5; border-radius:4px 4px 0 0; }
.st-col:hover i { background:#0B3C5D; }
.st-col .tip { display:none; position:absolute; bottom:40%; left:50%; transform:translateX(-50%); background:#0B2B3C; color:#fff; font-size:12px; padding:6px 9px; border-radius:6px; white-space:nowrap; z-index:5; pointer-events:none; }
.st-col.izq .tip { left:0; transform:none; } .st-col.der .tip { left:auto; right:0; transform:none; }
.st-col:hover .tip { display:block; }
.st-axis { display:flex; justify-content:space-between; font-size:11.5px; color:#5b6a76; margin-top:4px; }
.st-bl { list-style:none; margin:0; padding:0; font-size:14px; }
.st-bl li { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:0 10px; padding:5px 0; }
.st-bl b { font-variant-numeric:tabular-nums; } .st-bl small { color:#5b6a76; font-weight:400; }
.st-bar { grid-column:1/-1; display:block; height:6px; background:#eef2f5; border-radius:3px; margin-top:3px; }
.st-bar span { display:block; height:6px; background:#12A5A5; border-radius:3px; }
.st-info { background:#fff7e0; border:1px solid #f1d98a; border-radius:12px; padding:12px 16px; margin:0 0 18px; font-size:14px; color:#5b4500; }
.st-vacio { background:#fff; border:1px solid #e3eaee; border-radius:12px; padding:18px; color:#5b6a76; margin:0 0 18px; }
@media (max-width:860px) { .st-grid2 { grid-template-columns:minmax(0,1fr); } .st-wrap { padding:16px 12px 40px; } .st-kpis { grid-template-columns:repeat(2,minmax(0,1fr)); } .st-kpi { padding:12px; } .st-kpi b { font-size:19px; } }
</style>
</head>
<body>
<main class="st-wrap">
  <?php echo cms_numeros_solapas('publicidad'); ?>
  <h1>Publicidad y buscadores</h1>
  <p class="st-help"><?php echo $e(implode(', ', array_keys($fuentes))); ?>. <?php echo $ultima ? 'Actualizado ' . $e($hace($ultima)) . '.' : 'Todavía no llegaron los números.'; ?></p>

  <?php if ($falla): ?><div class="st-info">No se pudo actualizar <?php echo $e(implode(' ni ', array_keys($falla))); ?>. Se muestra lo último que llegó.</div><?php endif; ?>

  <div class="st-bar-top">
    <?php foreach ($orden as $k): if (!isset($pers[$k])) continue; ?>
      <a class="st-r<?php echo $p === $k ? ' on' : ''; ?>"<?php echo $p === $k ? ' aria-current="true"' : ''; ?> href="?ver=publicidad&amp;p=<?php echo $e($k); ?>"><?php echo $e($pers[$k]['nombre'] ?? $k); ?></a>
    <?php endforeach; ?>
  </div>
  <p class="st-help"><?php echo $e($v['rango'] ?? ''); ?>, comparado con <?php echo $e($v['antes'] ?? ''); ?>.</p>

  <?php echo $tars ? $tarjetas($tars) : '<p class="st-vacio">No hubo movimiento en estas fechas.</p>'; ?>

  <?php if ($r = $lista($v['rinde'] ?? [])): ?><section class="st-card"><h2>Cómo rinde</h2><?php echo $tarjetas($r); ?></section><?php endif; ?>

  <div class="st-grid2"><?php foreach ($lista($v['series'] ?? []) as $s) if (is_array($s)) echo $grafico($s); ?></div>

  <?php if ($camp): $cab = array_merge(['Campaña', 'Dónde'], array_map(static fn($c) => (string) ($c[0] ?? ''), $lista($camp[0]['celdas'] ?? []))); ?>
    <section class="st-card"><h2>Campañas</h2>
      <?php echo $tabla($cab, array_map(static fn($c) => array_merge([$c['nombre'] ?? '', $c['donde'] ?? ''], array_map(static fn($x) => $x[1] ?? '', $lista($c['celdas'] ?? []))), $camp)); ?>
    </section>
  <?php endif; ?>

  <div class="st-grid2">
    <?php foreach ($lista($v['lado'] ?? []) as $l): if (!is_array($l)) continue; ?>
      <section class="st-card"><h2><?php echo $e($l['titulo'] ?? ''); ?></h2><?php echo $tabla(['', 'Meta', 'Google'], $lista($l['filas'] ?? [])); ?></section>
    <?php endforeach; ?>
    <?php foreach ($lista($v['embudos'] ?? []) as $l): if (!is_array($l) || !$lista($l['pasos'] ?? [])) continue; ?>
      <section class="st-card"><h2><?php echo $e($l['titulo'] ?? ''); ?></h2>
        <?php echo $barras($pasos($lista($l['pasos'])), 'valor', static fn($x) => $e($miles($x['valor'] ?? 0)) . ($x['nota'] !== '' ? ' <small>' . $e($x['nota']) . '</small>' : '')); ?>
      </section>
    <?php endforeach; ?>
    <?php if ($can): ?><section class="st-card"><h2>De dónde llegan</h2><?php echo $barras($can, 'valor', static fn($x) => $e($miles($x['valor'] ?? 0))); ?></section><?php endif; ?>
    <?php if ($bus): ?><section class="st-card"><h2>Qué buscan en Google</h2><p class="st-help">Últimos 28 días. Puesto: en qué lugar aparece el sitio.</p>
      <?php echo $tabla(['Búsqueda', 'Clics', 'Veces que se vio', 'Puesto'], array_map(static fn($b) => [$b['texto'] ?? '', $b['clics'] ?? '', $b['vistas'] ?? '', $b['pos'] ?? ''], $bus)); ?></section><?php endif; ?>
    <?php foreach ($lista($conNumeros['catalogos'] ?? []) as $c): if (!is_array($c)) continue; ?>
      <section class="st-card"><h2>Productos en Google</h2><?php echo $tarjetas([['titulo' => 'Cargados', 'valor' => $c['total'] ?? ''], ['titulo' => 'Aprobados', 'valor' => $c['aprobados'] ?? ''], ['titulo' => 'Pendientes', 'valor' => $c['pendientes'] ?? ''], ['titulo' => 'Rechazados', 'valor' => $c['rechazados'] ?? '']]); ?></section>
    <?php endforeach; ?>
  </div>

  <div class="st-grid2"><?php foreach ($lista($conNumeros['meses'] ?? []) as $s) if (is_array($s)) echo $grafico($s); ?></div>
</main>
<script src="../../assets/tablas.js?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/tablas.js'); ?>" defer></script>
</body>
</html>
