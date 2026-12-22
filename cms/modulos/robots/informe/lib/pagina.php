<?php
/*
 * Pantalla "Página por página": todo lo que pasó con UNA página, día por día.
 * Robots (cuáles, cuántos, por dónde llegan y a dónde siguen), visitas de personas,
 * Google Search Console y Bing de esa página, y los cambios de la bitácora.
 */

require_once __DIR__ . '/personas.php';

/** Todas las páginas conocidas: sitemap + las que pidieron robots o personas + las que informan Google y Bing. */
function lista_paginas(): array
{
    dbp();
    $todas = array_fill_keys(paginas_sitemap(), 1);
    foreach (consulta("SELECT ruta, COUNT(*) n FROM visitas WHERE estado < 400 GROUP BY ruta ORDER BY n DESC LIMIT 400") as $r) $todas[$r['ruta']] = 1;
    foreach (consulta("SELECT DISTINCT ruta FROM p_vistas LIMIT 400") as $r) $todas[$r['ruta']] = 1;
    foreach (consulta("SELECT DISTINCT ruta FROM metricas_pagina LIMIT 400") as $r) $todas[$r['ruta']] = 1;
    $out = array_keys($todas);
    sort($out);
    // Fuera archivos que no son páginas (imágenes, css…)
    return array_values(array_filter($out, fn($r) => !preg_match('/\.(css|js|png|jpe?g|svg|webp|gif|ico|woff2?|xml|txt|json)$/i', $r)));
}

function datos_pagina(array $q): array
{
    dbp();
    $paginas = lista_paginas();
    $ruta = normalizar_ruta((string)($q['ruta'] ?? '/'));
    $ff = filtros($q);
    $desde = $ff['desde'];
    $hasta = $ff['hasta'];
    $largo = (int)round((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
    // Se manda también el período anterior (mismo largo) para comparar
    $desdeAnt = date('Y-m-d', strtotime("$desde -$largo days"));
    $dias = lista_dias($desdeAnt, $hasta);
    $idx = array_flip($dias);
    $vacio = array_fill(0, count($dias), 0);
    $series = [];
    $poner = function (string $id, string $grupo, string $nombre, array $porDia, array $extra = []) use (&$series, $dias, $idx) {
        $datos = array_fill(0, count($dias), $extra['nulos'] ?? false ? null : 0);
        foreach ($porDia as $d => $v) if (isset($idx[$d])) $datos[$idx[$d]] = $v === null ? null : round((float)$v, 2);
        unset($extra['nulos']);
        $series[] = $extra + ['id' => $id, 'grupo' => $grupo, 'nombre' => $nombre, 'menor_mejor' => false, 'suma' => true, 'datos' => $datos];
    };

    // Robots
    $porRobot = $porGrupo = [];
    foreach (consulta("SELECT fecha, quien, familia, COUNT(*) n, SUM(estado >= 400) err FROM visitas WHERE tipo = 'robot' AND ruta = ? AND fecha BETWEEN ? AND ? GROUP BY fecha, quien, familia", [$ruta, $desdeAnt, $hasta]) as $r) {
        $porRobot[$r['quien']][$r['fecha']] = ($porRobot[$r['quien']][$r['fecha']] ?? 0) + $r['n'];
        $g = str_starts_with($r['familia'], 'ia_') ? 'ia' : ($r['familia'] === 'buscador' ? 'buscador' : 'otros');
        $porGrupo[$g][$r['fecha']] = ($porGrupo[$g][$r['fecha']] ?? 0) + $r['n'];
        $porGrupo['todos'][$r['fecha']] = ($porGrupo['todos'][$r['fecha']] ?? 0) + $r['n'];
        $porGrupo['err'][$r['fecha']] = ($porGrupo['err'][$r['fecha']] ?? 0) + $r['err'];
    }
    $poner('robots:todos', 'Robots en esta página', 'Pedidos de robots (todos)', $porGrupo['todos'] ?? []);
    $poner('robots:ia', 'Robots en esta página', 'Pedidos de robots de IA', $porGrupo['ia'] ?? []);
    $poner('robots:buscador', 'Robots en esta página', 'Pedidos de robots de buscadores', $porGrupo['buscador'] ?? []);
    $poner('robots:err', 'Robots en esta página', 'Pedidos con error (404 / 5xx)', $porGrupo['err'] ?? [], ['menor_mejor' => true]);
    uasort($porRobot, fn($a, $b) => array_sum($b) <=> array_sum($a));
    foreach (array_slice($porRobot, 0, 12, true) as $quien => $v) $poner("robot:$quien", 'Cada robot', $quien, $v);

    // Personas que llegan desde IA o buscadores a esta página (registradas por el servidor)
    $llegadas = [];
    foreach (consulta("SELECT fecha, tipo, COUNT(*) n FROM visitas WHERE tipo IN ('ia', 'buscador') AND ruta = ? AND fecha BETWEEN ? AND ? GROUP BY fecha, tipo", [$ruta, $desdeAnt, $hasta]) as $r) $llegadas[$r['tipo']][$r['fecha']] = $r['n'];

    // Personas (estadísticas propias)
    $pv = [];
    foreach (consulta("SELECT fecha, COUNT(*) vistas, COUNT(DISTINCT s) visitas, AVG(NULLIF(dur, 0)) dur, AVG(NULLIF(scroll, 0)) scroll FROM p_vistas WHERE ruta = ? AND fecha BETWEEN ? AND ? GROUP BY fecha", [$ruta, $desdeAnt, $hasta]) as $r) $pv[$r['fecha']] = $r;
    $ent = [];
    foreach (consulta("SELECT fecha, COUNT(*) entradas, SUM(contacto) contactos FROM p_sesiones WHERE ent = ? AND fecha BETWEEN ? AND ? GROUP BY fecha", [$ruta, $desdeAnt, $hasta]) as $r) $ent[$r['fecha']] = $r;
    $cont = [];
    foreach (consulta("SELECT x.fecha, COUNT(*) n FROM p_sesiones x WHERE x.contacto = 1 AND x.fecha BETWEEN ? AND ? AND x.s IN (SELECT s FROM p_vistas WHERE ruta = ?) GROUP BY x.fecha", [$desdeAnt, $hasta, $ruta]) as $r) $cont[$r['fecha']] = $r['n'];
    $col = fn($arr, $k) => array_map(fn($r) => $r[$k], $arr);
    $poner('gente:vistas', 'Personas en esta página', 'Veces que la vieron personas', $col($pv, 'vistas'));
    $poner('gente:entradas', 'Personas en esta página', 'Visitas que entraron al sitio por esta página', $col($ent, 'entradas'));
    $poner('gente:contactos', 'Personas en esta página', 'Visitas que la vieron y te contactaron', $cont);
    $poner('gente:dur', 'Personas en esta página', 'Tiempo promedio en la página (segundos)', $col($pv, 'dur'), ['suma' => false, 'nulos' => true]);
    $poner('gente:scroll', 'Personas en esta página', 'Hasta dónde bajan (%)', $col($pv, 'scroll'), ['suma' => false, 'nulos' => true]);
    $poner('ia:llegadas', 'Personas en esta página', 'Personas que llegaron desde una IA', $llegadas['ia'] ?? []);
    $poner('busq:llegadas', 'Personas en esta página', 'Personas que llegaron desde un buscador', $llegadas['buscador'] ?? []);

    // Google y Bing de esta página
    $mp = [];
    foreach (consulta("SELECT fecha, fuente, clics, impresiones, posicion FROM metricas_pagina WHERE ruta = ? AND fecha BETWEEN ? AND ?", [$ruta, $desdeAnt, $hasta]) as $r) $mp[$r['fuente']][$r['fecha']] = $r;
    foreach (['google' => 'Google', 'bing' => 'Bing'] as $fu => $nom) {
        $f = $mp[$fu] ?? [];
        $poner("$fu:clics", "$nom en esta página", "Clics en $nom", $col($f, 'clics'));
        $poner("$fu:impresiones", "$nom en esta página", "Veces que apareció en $nom", $col($f, 'impresiones'));
        $poner("$fu:posicion", "$nom en esta página", "Posición promedio en $nom", $col($f, 'posicion'), ['menor_mejor' => true, 'suma' => false, 'nulos' => true]);
        $ctr = [];
        foreach ($f as $d => $r) if ($r['impresiones'] > 0) $ctr[$d] = 100 * $r['clics'] / $r['impresiones'];
        $poner("$fu:ctr", "$nom en esta página", "% de clics en $nom (CTR)", $ctr, ['suma' => false, 'nulos' => true]);
    }

    // Robots: tabla por robot (período elegido)
    $robots = consulta("SELECT v.quien, MAX(v.familia) familia, COUNT(*) pedidos, SUM(COALESCE(i.resultado, v.verif) = 'real') reales, SUM(COALESCE(i.resultado, v.verif) = 'falso') falsos,
                               SUM(v.estado >= 400) errores, ROUND(AVG(v.ms)) ms, MIN(v.ts) primera, MAX(v.ts) ultima, COUNT(DISTINCT v.fecha) dias
                        FROM (SELECT * FROM visitas WHERE tipo = 'robot' AND ruta = ? AND fecha BETWEEN ? AND ?) v LEFT JOIN verif_ip i ON i.ip = v.ip AND i.quien = v.quien
                        GROUP BY v.quien ORDER BY pedidos DESC", [$ruta, $desde, $hasta]);
    $ultimaSiempre = consulta("SELECT quien, MAX(ts) t FROM visitas WHERE tipo = 'robot' AND ruta = ? GROUP BY quien ORDER BY t DESC", [$ruta]);

    // Recorrido de los robots: de dónde vienen a esta página y a dónde siguen
    $f = filtros(['desde' => $desde, 'hasta' => $hasta, 'tipo' => 'robot']);
    $antesR = $despuesR = [];
    $sesR = ['total' => 0, 'entra' => 0, 'corta' => 0];
    foreach (sesiones($f) as $s) {
        $c = $s['camino'];
        $hay = false;
        foreach ($c as $i => $r) {
            if ($r !== $ruta) continue;
            $hay = true;
            $a = $i ? $c[$i - 1] : '(empezó acá)';
            $b = $c[$i + 1] ?? '(se cortó acá)';
            if ($a !== $ruta) $antesR[$a] = ($antesR[$a] ?? 0) + 1;
            if ($b !== $ruta) $despuesR[$b] = ($despuesR[$b] ?? 0) + 1;
        }
        if ($hay) {
            $sesR['total']++;
            if ($c[0] === $ruta) $sesR['entra']++;
            if (end($c) === $ruta) $sesR['corta']++;
        }
    }
    arsort($antesR);
    arsort($despuesR);

    // Recorrido de las personas
    $antesP = $despuesP = [];
    $seqs = [];
    foreach (consulta("SELECT s, ruta FROM p_vistas WHERE fecha BETWEEN ? AND ? AND s IN (SELECT s FROM p_vistas WHERE ruta = ? AND fecha BETWEEN ? AND ?) ORDER BY s, ts, rowid", [$desde, $hasta, $ruta, $desde, $hasta]) as $r) $seqs[$r['s']][] = $r['ruta'];
    foreach ($seqs as $c) {
        foreach ($c as $i => $r) {
            if ($r !== $ruta) continue;
            $a = $i ? $c[$i - 1] : '(llegó al sitio)';
            $b = $c[$i + 1] ?? '(se fue)';
            if ($a !== $ruta) $antesP[$a] = ($antesP[$a] ?? 0) + 1;
            if ($b !== $ruta) $despuesP[$b] = ($despuesP[$b] ?? 0) + 1;
        }
    }
    arsort($antesP);
    arsort($despuesP);
    $canales = consulta("SELECT canal valor, COUNT(*) visitas, SUM(contacto) contactos FROM p_sesiones WHERE ent = ? AND fecha BETWEEN ? AND ? GROUP BY canal ORDER BY visitas DESC LIMIT 12", [$ruta, $desde, $hasta]);

    // Últimos pedidos de robots a esta página
    $ultimos = consulta("SELECT v.*, COALESCE(i.resultado, v.verif) verif, i.detalle FROM (SELECT * FROM visitas WHERE ruta = ? AND fecha BETWEEN ? AND ? ORDER BY ts DESC LIMIT 60) v LEFT JOIN verif_ip i ON i.ip = v.ip AND i.quien = v.quien ORDER BY v.ts DESC", [$ruta, $desde, $hasta]);

    [$seccion, $tipo] = clasificar_ruta($ruta);
    return [
        'ruta' => $ruta, 'seccion' => $seccion, 'tipo_pagina' => $tipo, 'paginas' => $paginas,
        'en_sitemap' => in_array($ruta, paginas_sitemap(), true),
        'desde' => $desde, 'hasta' => $hasta, 'largo' => $largo, 'dias' => $dias, 'series' => $series,
        'robots' => $robots, 'ultima_siempre' => $ultimaSiempre,
        'robots_antes' => array_slice($antesR, 0, 10, true), 'robots_despues' => array_slice($despuesR, 0, 10, true), 'robots_ses' => $sesR,
        'personas_antes' => array_slice($antesP, 0, 10, true), 'personas_despues' => array_slice($despuesP, 0, 10, true), 'canales' => $canales,
        'ultimos' => $ultimos, 'bitacora' => bitacora_lista(),
    ];
}
