<?php
/* Consultas que arman lo que se ve en cada pantalla del panel. */

require_once __DIR__ . '/base.php';

/** Filtros que llegan desde la pantalla → condiciones SQL. */
function filtros(array $q, array $saltear = []): array
{
    $w = [];
    $p = [];
    $desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $q['desde'] ?? '') ? $q['desde'] : date('Y-m-d', strtotime('-29 days'));
    $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $q['hasta'] ?? '') ? $q['hasta'] : date('Y-m-d');
    $w[] = 'fecha BETWEEN ? AND ?';
    array_push($p, $desde, $hasta);
    $tipo = $q['tipo'] ?? 'robot';
    if ($tipo !== 'todos' && !in_array('tipo', $saltear)) { $w[] = 'tipo = ?'; $p[] = $tipo; }
    foreach (['quien', 'familia', 'seccion', 'tipo_pagina'] as $campo) {
        if (in_array($campo, $saltear) || empty($q[$campo])) continue;
        $vals = array_values(array_filter(explode('|', $q[$campo]), 'strlen'));
        if (!$vals) continue;
        $w[] = "$campo IN (" . implode(',', array_fill(0, count($vals), '?')) . ')';
        array_push($p, ...$vals);
    }
    if (!empty($q['verif']) && !in_array('verif', $saltear)) {
        if ($q['verif'] === 'real') $w[] = "(verif = 'real' OR tipo <> 'robot')";
        elseif ($q['verif'] === 'falso') $w[] = "verif = 'falso'";
        elseif ($q['verif'] === 'no_falso') $w[] = "verif <> 'falso'";
    }
    if (!empty($q['estado']) && preg_match('/^[2345]$/', $q['estado'])) {
        $w[] = 'estado BETWEEN ? AND ?';
        array_push($p, (int)$q['estado'] * 100, (int)$q['estado'] * 100 + 99);
    }
    if (!empty($q['ruta'])) { $w[] = 'ruta LIKE ?'; $p[] = '%' . $q['ruta'] . '%'; }
    return ['sql' => implode(' AND ', $w), 'p' => $p, 'desde' => $desde, 'hasta' => $hasta];
}

function consulta(string $sql, array $p = []): array
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->fetchAll();
}

function lista_dias(string $desde, string $hasta): array
{
    $dias = [];
    for ($t = strtotime($desde); $t <= strtotime($hasta) && count($dias) < 1200; $t = strtotime('+1 day', $t)) $dias[] = date('Y-m-d', $t);
    return $dias;
}

/* ------------------------------------------------------------ Registro */

function datos_registro(array $q): array
{
    $f = filtros($q);
    $pagina = max(1, (int)($q['pagina'] ?? 1));
    $por = 100;
    $total = (int)consulta("SELECT COUNT(*) n FROM visitas WHERE {$f['sql']}", $f['p'])[0]['n'];
    $filas = consulta("SELECT v.id, v.ts, v.tipo, v.quien, v.familia, v.ip, v.ua, v.metodo, v.ruta, v.seccion, v.tipo_pagina, v.estado, v.ms, v.bytes, v.referer, v.verif, i.detalle
                       FROM (SELECT * FROM visitas WHERE {$f['sql']}) v LEFT JOIN verif_ip i ON i.ip = v.ip AND i.quien = v.quien
                       ORDER BY v.ts DESC, v.id DESC LIMIT $por OFFSET " . (($pagina - 1) * $por), $f['p']);
    $resumen = consulta("SELECT COUNT(*) visitas, COUNT(DISTINCT quien) robots, COUNT(DISTINCT ruta) paginas,
                         ROUND(AVG(ms),1) ms, SUM(verif='real') reales, SUM(verif='falso') falsos,
                         SUM(estado >= 400) errores FROM visitas WHERE {$f['sql']}", $f['p'])[0];
    return ['total' => $total, 'pagina' => $pagina, 'por_pagina' => $por, 'filas' => $filas, 'resumen' => $resumen];
}

/* ------------------------------------------------------------ Línea de tiempo */

function datos_tiempo(array $q): array
{
    $f = filtros($q);
    $dias = lista_dias($f['desde'], $f['hasta']);
    $por_hora = count($dias) <= 3;
    $clave = $por_hora ? "fecha || ' ' || printf('%02d', hora) || 'h'" : 'fecha';
    $filas = consulta("SELECT $clave k, quien, COUNT(*) n FROM visitas WHERE {$f['sql']} GROUP BY k, quien", $f['p']);
    $ejes = [];
    if ($por_hora) foreach ($dias as $d) for ($h = 0; $h < 24; $h++) $ejes[] = sprintf('%s %02dh', $d, $h);
    else $ejes = $dias;
    $series = [];
    foreach ($filas as $r) $series[$r['quien']][$r['k']] = (int)$r['n'];
    $out = [];
    foreach ($series as $quien => $vals) {
        $out[] = ['nombre' => $quien, 'datos' => array_map(fn($e) => $vals[$e] ?? 0, $ejes)];
    }
    usort($out, fn($a, $b) => array_sum($b['datos']) <=> array_sum($a['datos']));

    // Mapa de calor: día de la semana × hora
    $calor = array_fill(0, 7, array_fill(0, 24, 0));
    foreach (consulta("SELECT CAST(strftime('%w', fecha) AS INTEGER) dw, hora, COUNT(*) n FROM visitas WHERE {$f['sql']} GROUP BY dw, hora", $f['p']) as $r) {
        $calor[($r['dw'] + 6) % 7][(int)$r['hora']] = (int)$r['n']; // lunes primero
    }

    // Cada cuánto viene cada robot
    $frec = [];
    $visitas = sesiones($f, 20000);
    foreach ($visitas as $v) $frec[$v['quien']][] = $v;
    $tabla = [];
    foreach ($frec as $quien => $vs) {
        usort($vs, fn($a, $b) => $a['inicio'] <=> $b['inicio']);
        $gaps = [];
        for ($i = 1; $i < count($vs); $i++) $gaps[] = $vs[$i]['inicio'] - $vs[$i - 1]['inicio'];
        $pags = [];
        foreach ($vs as $v) foreach ($v['camino'] as $c) $pags[$c] = ($pags[$c] ?? 0) + 1;
        arsort($pags);
        $tabla[] = [
            'quien' => $quien, 'visitas' => count($vs), 'pedidos' => array_sum(array_map(fn($v) => $v['paginas'], $vs)),
            'primera' => $vs[0]['inicio'], 'ultima' => end($vs)['inicio'],
            'cada' => $gaps ? (int)(array_sum($gaps) / count($gaps)) : null,
            'distintas' => count($pags), 'top' => array_slice(array_keys($pags), 0, 5),
        ];
    }
    usort($tabla, fn($a, $b) => $b['visitas'] <=> $a['visitas']);

    // Qué páginas ve cada robot (matriz robot × página)
    $matriz = consulta("SELECT quien, ruta, COUNT(*) n FROM visitas WHERE {$f['sql']} GROUP BY quien, ruta", $f['p']);

    return ['ejes' => $ejes, 'por_hora' => $por_hora, 'series' => $out, 'calor' => $calor, 'frecuencia' => $tabla, 'matriz' => $matriz];
}

/* ------------------------------------------------------------ Recorrido */

/** Agrupa los pedidos de cada robot en visitas (se corta si pasan 30 min sin pedir nada). */
function sesiones(array $f, int $limite = 30000): array
{
    $filas = consulta("SELECT ts, quien, ip, ruta, estado FROM visitas WHERE {$f['sql']} ORDER BY quien, ts, id LIMIT $limite", $f['p']);
    $out = [];
    $act = null;
    foreach ($filas as $r) {
        $ts = (int)$r['ts'];
        if (!$act || $act['quien'] !== $r['quien'] || $ts - $act['fin'] > PAUSA_VISITA) {
            if ($act) $out[] = $act;
            $act = ['quien' => $r['quien'], 'inicio' => $ts, 'fin' => $ts, 'camino' => [], 'errores' => 0, 'ips' => []];
        }
        $act['fin'] = $ts;
        $act['camino'][] = $r['ruta'];
        $act['ips'][$r['ip']] = 1;
        if ((int)$r['estado'] >= 400) $act['errores']++;
    }
    if ($act) $out[] = $act;
    foreach ($out as &$s) {
        $s['paginas'] = count($s['camino']);
        $s['duracion'] = $s['fin'] - $s['inicio'];
        $s['entrada'] = $s['camino'][0];
        $s['salida'] = end($s['camino']);
        $s['ips'] = count($s['ips']);
    }
    return $out;
}

function datos_recorrido(array $q): array
{
    $f = filtros($q);
    $ses = sesiones($f);
    $n = count($ses);
    $entradas = $salidas = $pasos = $vistas = $errores = [];
    foreach ($ses as $s) {
        $entradas[$s['entrada']] = ($entradas[$s['entrada']] ?? 0) + 1;
        $salidas[$s['salida']] = ($salidas[$s['salida']] ?? 0) + 1;
        for ($i = 1; $i < $s['paginas']; $i++) {
            $a = $s['camino'][$i - 1];
            $b = $s['camino'][$i];
            if ($a === $b) continue;
            $k = "$a\t$b";
            $pasos[$k] = ($pasos[$k] ?? 0) + 1;
        }
    }
    foreach (consulta("SELECT ruta, COUNT(*) n, COUNT(DISTINCT quien) robots, MAX(ts) ultima, SUM(estado >= 400) err, ROUND(AVG(ms),1) ms
                       FROM visitas WHERE {$f['sql']} GROUP BY ruta ORDER BY n DESC", $f['p']) as $r) {
        $vistas[$r['ruta']] = $r;
    }
    // Lo que Google muestra de cada página en el mismo período (Search Console)
    $gsc = [];
    foreach (consulta("SELECT ruta, SUM(clics) c, SUM(impresiones) i, SUM(posicion * impresiones) p FROM metricas_pagina
                       WHERE fuente = 'google' AND fecha BETWEEN ? AND ? GROUP BY ruta", [$f['desde'], $f['hasta']]) as $r) {
        $gsc[$r['ruta']] = ['clics' => (int)$r['c'], 'impresiones' => (int)$r['i'], 'posicion' => $r['i'] > 0 ? round($r['p'] / $r['i'], 1) : null];
    }
    foreach ($vistas as $ruta => &$v) $v['google'] = $gsc[$ruta] ?? null;
    unset($v);
    // Páginas del sitemap que ningún robot (de los filtrados) vio en el período
    $nunca = [];
    $ultima_vez = [];
    foreach (consulta("SELECT ruta, MAX(ts) t FROM visitas WHERE tipo = 'robot' GROUP BY ruta") as $r) $ultima_vez[$r['ruta']] = (int)$r['t'];
    foreach (paginas_sitemap() as $ruta) {
        if (!isset($vistas[$ruta])) $nunca[] = ['ruta' => $ruta, 'ultima' => $ultima_vez[$ruta] ?? null, 'google' => $gsc[$ruta] ?? null];
    }
    arsort($entradas);
    arsort($salidas);
    arsort($pasos);
    $tasa_salida = [];
    foreach ($salidas as $r => $c) {
        $total = (int)($vistas[$r]['n'] ?? $c);
        $tasa_salida[] = ['ruta' => $r, 'salidas' => $c, 'vistas' => $total, 'pct' => $total ? round(100 * $c / $total) : 0];
    }
    usort($ses, fn($a, $b) => $b['inicio'] <=> $a['inicio']);
    return [
        'resumen' => [
            'visitas' => $n,
            'paginas_por_visita' => $n ? round(array_sum(array_column($ses, 'paginas')) / $n, 1) : 0,
            'duracion_media' => $n ? (int)(array_sum(array_column($ses, 'duracion')) / $n) : 0,
            'una_sola_pagina' => $n ? round(100 * count(array_filter($ses, fn($s) => $s['paginas'] === 1)) / $n) : 0,
        ],
        'entradas' => array_slice(array_map(fn($k, $v) => ['ruta' => $k, 'n' => $v], array_keys($entradas), $entradas), 0, 15),
        'salidas' => array_slice($tasa_salida, 0, 15),
        'pasos' => array_slice(array_map(function ($k, $v) { [$a, $b] = explode("\t", $k); return ['de' => $a, 'a' => $b, 'n' => $v]; }, array_keys($pasos), $pasos), 0, 25),
        'paginas' => array_values($vistas),
        'nunca' => $nunca,
        'sesiones' => array_slice(array_map(function ($s) {
            $s['camino'] = array_slice($s['camino'], 0, 60);
            return $s;
        }, $ses), 0, 200),
    ];
}

/* ------------------------------------------------------------ Gráfico comparativo */

function datos_comparar(array $q): array
{
    $f = filtros($q + ['tipo' => 'todos'], ['quien', 'familia', 'tipo']);
    $dias = lista_dias($f['desde'], $f['hasta']);
    $idx = array_flip($dias);
    $metricas = [];
    $agregar = function (string $id, string $grupo, string $nombre, array $porDia, array $extra = []) use (&$metricas, $dias) {
        $metricas[] = $extra + ['id' => $id, 'grupo' => $grupo, 'nombre' => $nombre, 'suma' => true, 'menor_mejor' => false,
            'datos' => array_map(fn($d) => isset($porDia[$d]) ? (float)$porDia[$d] : 0, $dias)];
    };

    $filas = consulta("SELECT fecha, tipo, quien, familia, COUNT(*) n FROM visitas WHERE {$f['sql']} GROUP BY fecha, tipo, quien, familia", $f['p']);
    $porQuien = $porGrupo = [];
    foreach ($filas as $r) {
        $porQuien[$r['tipo']][$r['quien']][$r['fecha']] = ($porQuien[$r['tipo']][$r['quien']][$r['fecha']] ?? 0) + $r['n'];
        $g = $r['tipo'] === 'robot' ? (str_starts_with($r['familia'], 'ia_') ? 'robots_ia' : ($r['familia'] === 'buscador' ? 'robots_buscador' : 'robots_otros')) : $r['tipo'];
        $porGrupo[$g][$r['fecha']] = ($porGrupo[$g][$r['fecha']] ?? 0) + $r['n'];
        if ($r['tipo'] === 'robot') $porGrupo['robots'][$r['fecha']] = ($porGrupo['robots'][$r['fecha']] ?? 0) + $r['n'];
    }
    $agregar('robots:todos', 'Robots', 'Todos los robots (pedidos)', $porGrupo['robots'] ?? []);
    $agregar('robots:ia', 'Robots', 'Robots de IA (pedidos)', $porGrupo['robots_ia'] ?? []);
    $agregar('robots:buscador', 'Robots', 'Robots de buscadores (pedidos)', $porGrupo['robots_buscador'] ?? []);
    foreach ($porQuien['robot'] ?? [] as $quien => $v) $agregar("robot:$quien", 'Robots', $quien, $v);
    $agregar('ia:total', 'Visitas desde IA', 'Personas que llegaron desde una IA', $porGrupo['ia'] ?? []);
    foreach (['ChatGPT', 'Perplexity', 'Copilot', 'Gemini', 'Claude', 'Otras IA'] as $ia) $agregar("ia:$ia", 'Visitas desde IA', "Desde $ia", $porQuien['ia'][$ia] ?? []);
    $agregar('busq:total', 'Visitas desde buscadores', 'Personas que llegaron desde un buscador', $porGrupo['buscador'] ?? []);
    foreach ($porQuien['buscador'] ?? [] as $b => $v) $agregar("busq:$b", 'Visitas desde buscadores', "Desde $b", $v);

    // Visitas de personas medidas por el propio sitio (pestaña Visitas)
    if (function_exists('p_metricas_comparar')) {
        $pm = p_metricas_comparar($f['desde'], $f['hasta']);
        foreach ([['visitas', 'Visitas al sitio'], ['personas', 'Personas distintas'], ['paginas', 'Páginas vistas'], ['contactos', 'Visitas que te contactaron'],
                  ['ia', 'Visitas que llegaron desde una IA'], ['google', 'Visitas que llegaron desde Google'], ['ads', 'Visitas desde Google Ads'], ['directo', 'Visitas directas']] as [$m, $nombre]) {
            $agregar("gente:$m", 'Visitas de personas (medidas por el sitio)', $nombre, $pm[$m] ?? []);
        }
    }

    // Search Console, Bing y CSV importados
    $nombres_fuente = ['google' => 'Google Search Console', 'bing' => 'Bing Webmaster', 'bing_ia' => 'Bing: IA (Copilot)', 'ga4' => 'Google Analytics'];
    $nombres_met = ['clics' => 'Clics', 'impresiones' => 'Impresiones', 'posicion' => 'Posición promedio', 'ctr' => 'CTR (% de clics)', 'citas' => 'Citas en respuestas de IA'];
    $filtro_pagina = !empty($q['seccion']) || !empty($q['tipo_pagina']);
    $ext = [];
    foreach (consulta('SELECT fecha, fuente, metrica, valor FROM metricas WHERE fecha BETWEEN ? AND ?', [$f['desde'], $f['hasta']]) as $r) {
        $ext[$r['fuente']][$r['metrica']][$r['fecha']] = $r['valor'];
    }
    if ($filtro_pagina) {
        // Search Console solo de las páginas que coinciden con el filtro de sección / tipo
        $secs = array_filter(explode('|', $q['seccion'] ?? ''), 'strlen');
        $tips = array_filter(explode('|', $q['tipo_pagina'] ?? ''), 'strlen');
        $acc = [];
        foreach (consulta("SELECT fecha, ruta, clics, impresiones, posicion FROM metricas_pagina WHERE fuente = 'google' AND fecha BETWEEN ? AND ?", [$f['desde'], $f['hasta']]) as $r) {
            [$s, $t] = clasificar_ruta($r['ruta']);
            if (($secs && !in_array($s, $secs)) || ($tips && !in_array($t, $tips))) continue;
            $a = &$acc[$r['fecha']];
            $a['c'] = ($a['c'] ?? 0) + $r['clics'];
            $a['i'] = ($a['i'] ?? 0) + $r['impresiones'];
            $a['p'] = ($a['p'] ?? 0) + $r['posicion'] * $r['impresiones'];
            unset($a);
        }
        $ext['google'] = ['clics' => [], 'impresiones' => [], 'posicion' => [], 'ctr' => []];
        foreach ($acc as $d => $a) {
            $ext['google']['clics'][$d] = $a['c'];
            $ext['google']['impresiones'][$d] = $a['i'];
            if ($a['i'] > 0) { $ext['google']['posicion'][$d] = $a['p'] / $a['i']; $ext['google']['ctr'][$d] = 100 * $a['c'] / $a['i']; }
        }
    }
    foreach (['google', 'bing'] as $fu) $ext[$fu] = ($ext[$fu] ?? []) + ['clics' => [], 'impresiones' => [], 'posicion' => []];
    foreach ($ext as $fuente => $mets) {
        foreach ($mets as $met => $v) {
            $promedio = in_array($met, ['posicion', 'ctr']);
            $metricas[] = [
                'id' => "$fuente:$met", 'grupo' => $nombres_fuente[$fuente] ?? ('Importado: ' . $fuente),
                'nombre' => ($nombres_met[$met] ?? ucfirst(str_replace('_', ' ', $met))) . ' · ' . ($nombres_fuente[$fuente] ?? $fuente),
                'suma' => !$promedio, 'menor_mejor' => $met === 'posicion',
                'datos' => array_map(fn($d) => isset($v[$d]) ? round((float)$v[$d], 2) : ($promedio ? null : 0), $dias),
                'filtrado' => $fuente === 'google' && $filtro_pagina,
            ];
        }
    }
    return ['dias' => $dias, 'metricas' => $metricas, 'bitacora' => bitacora_lista()];
}

/* ------------------------------------------------------------ Bitácora */

function bitacora_lista(): array
{
    return consulta('SELECT id, fecha, titulo, categoria, detalle, pagina FROM bitacora ORDER BY fecha DESC, id DESC');
}

/* ------------------------------------------------------------ Opciones para los filtros */

function opciones_filtros(): array
{
    $robots = array_map(fn($r) => ['nombre' => $r[0], 'empresa' => $r[1], 'familia' => $r[2]], robots_conocidos());
    $vistos = array_column(consulta('SELECT quien, tipo, COUNT(*) n FROM visitas GROUP BY quien, tipo ORDER BY n DESC'), null, 'quien');
    $secciones = array_column(consulta('SELECT DISTINCT seccion FROM visitas ORDER BY seccion'), 'seccion');
    foreach (paginas_sitemap() as $r) $secciones[] = clasificar_ruta($r)[0];
    $secciones = array_values(array_unique($secciones));
    sort($secciones);
    return [
        'robots' => $robots, 'vistos' => $vistos, 'familias' => nombres_familias(),
        'secciones' => $secciones,
        'tipos_pagina' => ['Portada', 'Página de servicio', 'Página de país', 'Índice del blog', 'Artículo del blog', 'Legal',
                           'Archivo para robots (robots, sitemap, llms, .md)', 'Página que no existe o con error', 'Otra'],
        'ia' => ['ChatGPT', 'Perplexity', 'Copilot', 'Gemini', 'Claude', 'Otras IA'],
        'buscadores' => ['Google', 'Bing', 'DuckDuckGo', 'Yahoo', 'Ecosia'],
    ];
}
