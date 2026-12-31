<?php
/**
 * Estadísticas: lo que alimenta el explorador del informe (explorar.js). Tarjetas, gráfico, "Ver por" y eventos.
 * Todo sale en números crudos por grupo; los promedios, porcentajes y columnas calculadas se hacen en el navegador.
 *
 * Conversiones: qué eventos cuentan. Una sola lista: si está instalado el módulo Integraciones, manda la suya
 * (integraciones/datos.php); si no, se guarda acá en cms/data/estadisticas-conversiones.json.
 */
declare(strict_types=1);

/** Se marcan enteros (todo WhatsApp, todo teléfono…). El resto se marca por su detalle (qué botón, qué página…). */
const CMS_EST_POR_TIPO = ['whatsapp', 'instagram', 'phone', 'email', 'form', 'booking', 'calendar', 'scroll'];
/** Mientras nadie eligió, cuentan los contactos de siempre. */
const CMS_EST_CONV_DE_FABRICA = ['whatsapp', 'instagram', 'phone', 'email', 'form'];

/** Las de fábrica de este sitio: las de la ficha ('estadisticas_conversiones' => ['whatsapp', 'accion|tasacion_resultado']) o las de siempre. */
function cms_est_conv_fabrica(): array
{
    $l = [];
    foreach ((array) (cms_config()['estadisticas_conversiones'] ?? CMS_EST_CONV_DE_FABRICA) as $x) {
        [$k, $h] = explode('|', (string) $x, 2) + [1 => ''];
        if (in_array($k, CMS_EST_EVENTOS, true)) $l[] = ['k' => $k, 'h' => $h];
    }
    return $l;
}

function cms_est_conv_archivo(): string { return cms_data() . '/estadisticas-conversiones.json'; }
function cms_est_vistas_archivo(): string { return cms_data() . '/estadisticas-vistas.json'; }

/** Escribe un JSON de una vez y sin subirlo a GitHub (cms_write_json lo anota para subir). */
function cms_est_guardar_json(string $f, callable $cambiar): void
{
    $llave = fopen($f . '.lock', 'c');
    if (!$llave || !flock($llave, LOCK_EX)) throw new RuntimeException('No se pudo guardar.');
    try {
        $json = json_encode($cambiar(cms_read_json($f, [])), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $f)) {
            @unlink($tmp);
            throw new RuntimeException('No se pudo guardar.');
        }
    } finally {
        flock($llave, LOCK_UN);
        fclose($llave);
    }
}

/** ¿La lista de conversiones la lleva el módulo Integraciones? */
function cms_est_conv_integraciones(): bool
{
    static $si = null;
    if ($si !== null) return $si;
    $f = dirname(__DIR__) . '/integraciones/datos.php';
    if (!cms_modulo_instalado('integraciones') || !is_file($f)) return $si = false;
    require_once $f;
    return $si = function_exists('cms_int_conversiones') && function_exists('cms_int_conversion_de') && function_exists('cms_int_conversion_marcar');
}

/** El detalle con el que se compara y se agrupa: vacío en los tipos que se marcan enteros. */
function cms_est_ev_detalle(string $k, string $h): string
{
    return in_array($k, CMS_EST_POR_TIPO, true) ? '' : trim($h);
}

function cms_est_ev_id(string $k, string $h): string
{
    return $k . '|' . mb_strtolower(cms_est_ev_detalle($k, $h));
}

/**
 * Función que dice si un evento es conversión y con qué nombre se cuenta: fn(k, h, página) => id o ''.
 * Se llama una vez por cada evento distinto (se recuerda la respuesta).
 */
function cms_est_conv_regla(): callable
{
    $memo = [];
    if (cms_est_conv_integraciones()) {
        $lista = !cms_est_conv_de_fabrica();
        $fab = array_fill_keys(array_map(fn($x) => cms_est_ev_id($x['k'], $x['h']), cms_est_conv_fabrica()), 1);
        return function (string $k, string $h, string $p) use (&$memo, $lista, $fab): string {
            $c = $k . '|' . $h . '|' . $p;
            if (!isset($memo[$c])) {
                $memo[$c] = $lista ? cms_int_conversion_de($k, $h, $p) : (isset($fab[$id = cms_est_ev_id($k, $h)]) ? $id : '');
            }
            return $memo[$c];
        };
    }
    $si = array_fill_keys(array_map(fn($x) => cms_est_ev_id($x['k'], $x['h']), cms_est_conv_lista()), 1);
    return function (string $k, string $h, string $p) use (&$memo, $si): string {
        $c = $k . '|' . $h;
        return $memo[$c] ??= isset($si[$id = cms_est_ev_id($k, $h)]) ? $id : '';
    };
}

/** Todavía nadie eligió: cuentan los contactos de siempre. */
function cms_est_conv_de_fabrica(): bool
{
    return !is_file(cms_est_conv_archivo()) && (!cms_est_conv_integraciones() || !cms_int_conversiones());
}

/** Las que cuentan, para mostrar: [ ['k', 'h'] ] o, si las lleva Integraciones, [ ['nombre'] ]. */
function cms_est_conv_mostrar(): array
{
    if (!cms_est_conv_integraciones() || cms_est_conv_de_fabrica()) return cms_est_conv_lista();
    return array_map(fn($c) => ['nombre' => $c['nombre']], cms_int_conversiones());
}

/** Lista propia (sin Integraciones): [ ['k' => 'whatsapp', 'h' => ''], … ]. */
function cms_est_conv_lista(): array
{
    if (!is_file(cms_est_conv_archivo())) return cms_est_conv_fabrica();
    $l = [];
    foreach ((array) (cms_read_json(cms_est_conv_archivo(), [])['eventos'] ?? []) as $x) {
        if (is_array($x) && is_string($x['k'] ?? null) && ($x['k'] === 'pv' || in_array($x['k'], CMS_EST_EVENTOS, true))) {
            $l[] = ['k' => $x['k'], 'h' => (string) ($x['h'] ?? '')];
        }
    }
    return $l;
}

/** Marca o desmarca un evento como conversión. Si no se puede, InvalidArgumentException con el motivo. */
function cms_est_conv_marcar(string $k, string $h, bool $si, string $quien): void
{
    if ($k !== 'pv' && !in_array($k, CMS_EST_EVENTOS, true)) throw new InvalidArgumentException('Ese evento no existe.');
    $h = cms_est_str(cms_est_ev_detalle($k, $h), 200);
    if ($h === '' && !in_array($k, CMS_EST_POR_TIPO, true)) throw new InvalidArgumentException('Falta decir cuál.');
    if (cms_est_conv_integraciones()) {
        if (cms_est_conv_de_fabrica()) {   // la primera vez, las de siempre pasan a ser una elección de verdad
            foreach (cms_est_conv_fabrica() as $x) cms_int_conversion_marcar($x['k'], $x['h'], true, $quien);
            cms_est_guardar_json(cms_est_conv_archivo(), fn() => ['eventos' => cms_est_conv_lista(), 'quien' => $quien, 'cuando' => date('c')]);
        }
        cms_int_conversion_marcar($k, $h, $si, $quien);
        unset($GLOBALS['cms_int_lista']);
        if (!$si && cms_int_conversion_de($k, $h, $k === 'pv' ? $h : '/') !== '') {
            throw new InvalidArgumentException('Sigue contando por otra conversión que la incluye. Cambiala en Integraciones y conversiones.');
        }
        return;
    }
    $lista = cms_est_conv_lista();
    cms_est_guardar_json(cms_est_conv_archivo(), function () use ($lista, $k, $h, $si, $quien) {
        $id = cms_est_ev_id($k, $h);
        $l = array_values(array_filter($lista, fn($x) => cms_est_ev_id($x['k'], $x['h']) !== $id));
        if ($si) $l[] = ['k' => $k, 'h' => $h];
        if (count($l) > 100) throw new InvalidArgumentException('Ya hay 100 conversiones: sacá alguna.');
        return ['eventos' => $l, 'quien' => $quien, 'cuando' => date('c')];
    });
}

/** La vista de cada persona (columnas, tarjetas, gráfico). Es JSON del navegador: solo se controla el tamaño. */
function cms_est_vista(string $usuario): ?array
{
    $v = cms_read_json(cms_est_vistas_archivo(), [])[$usuario] ?? null;
    return is_array($v) ? $v : null;
}

function cms_est_vista_guardar(string $usuario, array $vista): void
{
    if (strlen((string) json_encode($vista)) > 20000) throw new InvalidArgumentException('Demasiadas columnas.');
    cms_est_guardar_json(cms_est_vistas_archivo(), fn(array $t) => [$usuario => $vista] + $t);
}

/** Suma a cada visita 'ev' (eventos distintos que hizo) y 'conv' (los que son conversión): cada uno, una vez por visita. */
function cms_est_con_eventos(array $visitas): array
{
    $regla = cms_est_conv_regla();
    foreach ($visitas as &$s) {
        $ev = $conv = $enPag = [];
        foreach ($s['eventos'] as $e) {
            $ev[cms_est_ev_id($e['k'], (string) ($e['h'] ?? ''))] = 1;
            $c = $regla($e['k'], (string) ($e['h'] ?? ''), $e['p']);
            if ($c !== '' && !isset($conv[$c])) {
                $conv[$c] = 1;
                $enPag[$e['p']] = ($enPag[$e['p']] ?? 0) + 1;
            }
        }
        foreach ($s['paginas'] as $pg) {
            $ev['pv|' . mb_strtolower($pg['p'])] = 1;
            $c = $regla('pv', $pg['p'], $pg['p']);
            if ($c !== '' && !isset($conv[$c])) {
                $conv[$c] = 1;
                $enPag[$pg['p']] = ($enPag[$pg['p']] ?? 0) + 1;
            }
        }
        $s['convPag'] = $enPag;
        $s['ev'] = $ev;
        $s['conv'] = $conv;
    }
    unset($s);
    return $visitas;
}

/** Números crudos de un grupo. $pedidos = ids de eventos que se están mostrando como columna. */
function cms_est_crudo(array $visitas, array $ventas, array $pedidos): array
{
    $r = ['v' => count($visitas), 'per' => 0, 'nue' => 0, 'pag' => 0, 'seg' => 0, 'reb' => 0, 'cel' => 0, 'cv' => 0, 'cn' => 0,
          'ven' => count($ventas), 'ing' => 0.0, 'pagar' => 0, 'ev' => [], 'cu' => 0, 'vol' => 0, 'nada' => 0, 'nu' => 0];
    $personas = $conv = $hizo = $nuevas = [];
    foreach ($visitas as $s) {
        $personas[$s['v']] = ($personas[$s['v']] ?? 0) + 1;
        if ($s['conv']) $conv[$s['v']] = 1;
        if ($s['nuevo']) $nuevas[$s['v']] = 1;
        if ($s['eventos'] || count($s['paginas']) > 1) $hizo[$s['v']] = 1;
        $r['nue'] += $s['nuevo'];
        $r['pag'] += count($s['paginas']);
        $r['seg'] += $s['dur'];
        $r['reb'] += $s['rebote'] ? 1 : 0;
        $r['cel'] += $s['disp'] === 'Mobile' ? 1 : 0;
        $r['cv'] += $s['conv'] ? 1 : 0;
        $r['cn'] += count($s['conv']);
        $r['pagar'] += isset($s['tipos']['booking']) ? 1 : 0;
        foreach ($pedidos as $id) {
            if (isset($s['ev'][$id])) $r['ev'][$id] = ($r['ev'][$id] ?? 0) + 1;
        }
    }
    foreach ($ventas as $u) $r['ing'] += $u['venta']['total'];
    $r['per'] = count($personas);
    /* por usuario: cuántos convirtieron, cuántos volvieron, cuántos se fueron sin tocar nada ni ver otra página, cuántos son nuevos */
    $r['cu'] = count($conv);
    $r['vol'] = count(array_filter($personas, fn($n) => $n > 1));
    $r['nada'] = $r['per'] - count($hizo);
    $r['nu'] = count($nuevas);
    $r['ing'] = round($r['ing'], 2);
    $r['ev'] = (object) $r['ev'];
    return $r;
}

/** Primera visita de la persona, la última del período, o las del medio. */
function cms_est_sesiones(array $visitas, string $cual): array
{
    if ($cual === 'primera') return array_values(array_filter($visitas, fn($s) => (bool) $s['nuevo']));
    if ($cual !== 'ultima' && $cual !== 'medio') return $visitas;
    $ult = [];
    foreach ($visitas as $s) $ult[$s['v']] ??= $s['id'];   // vienen de la más nueva a la más vieja
    return array_values(array_filter($visitas, fn($s) => $cual === 'ultima' ? $ult[$s['v']] === $s['id'] : !$s['nuevo'] && $ult[$s['v']] !== $s['id']));
}

/** Los puntos del gráfico: [clave => primer día]. $agrupar = hora | dia | semana | mes. */
function cms_est_puntos(string $desde, string $hasta, string $agrupar): array
{
    if ($agrupar === 'hora') return array_combine(array_map(fn($h) => sprintf('%02d', $h), range(0, 23)), array_fill(0, 24, $desde));
    $o = [];
    for ($d = strtotime($desde), $i = 0; $d <= strtotime($hasta) && $i < 400; $d = strtotime('+1 day', $d), $i++) {
        $o[cms_est_punto_de(date('Y-m-d', $d), 0, $agrupar)] ??= date('Y-m-d', $d);
    }
    return $o;
}

function cms_est_punto_de(string $dia, int $hora, string $agrupar): string
{
    return match ($agrupar) {
        'hora' => sprintf('%02d', $hora),
        'semana' => date('o-W', strtotime($dia)),
        'mes' => substr($dia, 0, 7),
        default => $dia,
    };
}

function cms_est_serie_cruda(array $visitas, array $unidas, array $puntos, string $agrupar, array $pedidos): array
{
    $g = array_fill_keys(array_keys($puntos), [[], []]);
    foreach ($visitas as $s) {
        $k = cms_est_punto_de($s['dia'], $s['hora'], $agrupar);
        if (isset($g[$k])) $g[$k][0][] = $s;
    }
    foreach ($unidas as $u) {
        $k = cms_est_punto_de(date('Y-m-d', $u['venta']['ts']), (int) date('G', $u['venta']['ts']), $agrupar);
        if (isset($g[$k])) $g[$k][1][] = $u;
    }
    return array_values(array_map(fn($x) => cms_est_crudo($x[0], $x[1], $pedidos), $g));
}

/** Los valores de una visita para "Ver por" (la página vista puede dar varios). */
function cms_est_valores(array $s, string $dim): array
{
    if ($dim === 'pagina') return array_values(array_unique(array_column($s['paginas'], 'p')));
    return [(string) ($s[$dim] ?? '')];
}

/** Reparte visitas y ventas por valor de $dim: [valor => [visitas, ventas]]. */
function cms_est_repartir(array $visitas, array $unidas, string $dim): array
{
    $g = [];
    foreach ($visitas as $s) foreach (cms_est_valores($s, $dim) as $x) $g["\0" . $x][0][] = $s;
    foreach ($unidas as $u) foreach ($u['visita'] ? cms_est_valores($u['visita'], $dim) : ["\0?"] as $x) $g["\0" . $x][1][] = $u;
    return $g;
}

/** Todos los eventos del período, del más usado al menos usado. */
function cms_est_eventos_lista(array $visitas, int $max = 400): array
{
    $regla = cms_est_conv_regla();
    $g = [];
    $sumar = function (string $k, string $h, string $p, array $s, array $x = []) use (&$g, $regla) {
        $id = cms_est_ev_id($k, $h);
        $g[$id] ??= ['id' => $id, 'k' => $k, 'h' => cms_est_ev_detalle($k, $h), 'n' => 0, 's' => [], 'v' => [], 'pag' => [], 'conv' => $regla($k, $h, $p) !== ''];
        $g[$id]['n']++;
        $g[$id]['s'][$s['id']] = 1;
        $g[$id]['v'][$s['v']] = ($g[$id]['v'][$s['v']] ?? 0) + 1;
        foreach ($x as $c => $val) $g[$id]['det'][$c][$val] = ($g[$id]['det'][$c][$val] ?? 0) + 1;
        $g[$id]['pag'][$p] = ($g[$id]['pag'][$p] ?? 0) + 1;
    };
    foreach ($visitas as $s) {
        foreach ($s['eventos'] as $e) $sumar($e['k'], (string) ($e['h'] ?? ''), $e['p'], $s, (array) ($e['x'] ?? []));
        foreach ($s['paginas'] as $pg) $sumar('pv', $pg['p'], $pg['p'], $s);
    }
    /* las que ya son conversión aparecen siempre, aunque en este período no haya pasado ninguna */
    if (!cms_est_conv_integraciones()) {
        foreach (cms_est_conv_lista() as $c) {
            $g[cms_est_ev_id($c['k'], $c['h'])] ??= ['id' => cms_est_ev_id($c['k'], $c['h']), 'k' => $c['k'], 'h' => $c['h'], 'n' => 0, 's' => [], 'v' => [], 'pag' => [], 'conv' => true];
        }
    }
    uasort($g, fn($a, $b) => [$b['conv'], $b['n']] <=> [$a['conv'], $a['n']]);
    return array_map(function ($r) {
        arsort($r['pag']);
        /* cuántos usuarios lo hicieron 1 vez, 2, de 3 a 5, 6 o más; y con qué datos (barrio, tipo…) */
        $f = [0, 0, 0, 0];
        foreach ($r['v'] as $n) $f[$n < 3 ? $n - 1 : ($n < 6 ? 2 : 3)]++;
        $det = [];
        foreach ($r['det'] ?? [] as $c => $vals) {
            arsort($vals);
            $det[] = ['c' => (string) $c, 'n' => count($vals), 'v' => array_map(null, array_map('strval', array_keys(array_slice($vals, 0, 20, true))), array_slice(array_values($vals), 0, 20))];
        }
        unset($r['det']);
        return ['frec' => $f, 'det' => $det, 's' => count($r['s']), 'v' => count($r['v']), 'pag' => array_slice(array_map(null, array_map('strval', array_keys($r['pag'])), $r['pag']), 0, 5), 'npag' => count($r['pag'])] + $r;
    }, array_slice(array_values($g), 0, $max));
}

/** Todo lo que pide explorar.js, de una vez. */
function cms_est_explorar(array $q, string $desde, string $hasta, string $antDesde, string $antHasta, array $f, callable $unirVentas): array
{
    $dim = isset(cms_est_filtros()[$q['dim'] ?? '']) ? (string) $q['dim'] : 'canal';
    $agrupar = in_array($q['por'] ?? '', ['dia', 'semana', 'mes'], true) ? (string) $q['por'] : 'dia';
    if ($desde === $hasta) $agrupar = 'hora';
    $ses = (string) ($q['ses'] ?? '');
    $pedidos = array_slice(array_values(array_filter((array) ($q['ev'] ?? []), fn($x) => is_string($x) && strlen($x) <= 300)), 0, 20);

    /* la tabla no se filtra por su propio dato: así se pueden tildar varias filas */
    $fSin = array_diff_key($f, [$dim => 1]);
    $prep = function (string $a, string $b, array $filtro) use ($ses, $unirVentas): array {
        static $leidas = [];
        $leidas["$a $b"] ??= cms_est_con_eventos(cms_est_sesiones(cms_est_visitas($a, $b), $ses));
        $vis = cms_est_filtrar($leidas["$a $b"], $filtro);
        $ven = $unirVentas($a, $b, $filtro);
        if (in_array($ses, ['primera', 'ultima', 'medio'], true)) {
            $ids = array_flip(array_column($vis, 'id'));
            $ven = array_values(array_filter($ven, fn($u) => $u['visita'] && isset($ids[$u['visita']['id']])));
        }
        return [$vis, $ven];
    };
    [$vis, $ven] = $prep($desde, $hasta, $f);
    [$ant, $venAnt] = $prep($antDesde, $antHasta, $f);
    [$visT, $venT] = isset($f[$dim]) ? $prep($desde, $hasta, $fSin) : [$vis, $ven];
    [$antT, $venAntT] = isset($f[$dim]) ? $prep($antDesde, $antHasta, $fSin) : [$ant, $venAnt];

    $puntos = cms_est_puntos($desde, $hasta, $agrupar);
    $grupos = cms_est_repartir($visT, $venT, $dim);
    $gAnt = cms_est_repartir($antT, $venAntT, $dim);
    uasort($grupos, fn($a, $b) => count($b[0] ?? []) <=> count($a[0] ?? []));
    $filas = [];
    foreach ($grupos as $k => $g) {
        $filas[] = ['k' => $k === "\0\0?" ? null : substr((string) $k, 1), 'r' => cms_est_crudo($g[0] ?? [], $g[1] ?? [], $pedidos),
                    'a' => cms_est_crudo($gAnt[$k][0] ?? [], $gAnt[$k][1] ?? [], $pedidos)];
        if (count($filas) >= 2000) break;
    }
    $partes = [];
    if (!empty($q['separar'])) {
        $van = [];
        foreach ($grupos as $k => $g) {
            $x = substr((string) $k, 1);
            if ($x === '' || $x === "\0?" || (isset($f[$dim]) && !in_array($x, (array) $f[$dim], true))) continue;
            $van[] = [$x, $g[0] ?? [], $g[1] ?? []];
        }
        /* más de seis colores no se distinguen: las cinco más grandes y el resto junto (una visita por varias páginas no se puede juntar) */
        if (count($van) > 6 && $dim !== 'pagina') {
            $resto = array_splice($van, 5);
            $van[] = [null, array_merge(...array_column($resto, 1)), array_merge(...array_column($resto, 2))];
        }
        foreach (array_slice($van, 0, 6) as [$x, $gv, $gu]) {
            $partes[] = ['k' => $x, 's' => cms_est_serie_cruda($gv, $gu, $puntos, $agrupar, $pedidos)];
        }
    }
    /* embudo: usuarios que hicieron cada paso (en cualquier orden) */
    $embudo = [];
    foreach (array_slice(array_values(array_filter((array) ($q['emb'] ?? []), fn($x) => is_string($x) && strlen($x) <= 300)), 0, 10) as $id) {
        $quien = [];
        foreach ($vis as $s) if (isset($s['ev'][$id])) $quien[$s['v']] = 1;
        $embudo[] = [$id, count($quien)];
    }
    return [
        'embudo' => $embudo, 'dim' => $dim, 'agrupar' => $agrupar, 'desde' => $desde, 'hasta' => $hasta, 'antDesde' => $antDesde, 'antHasta' => $antHasta,
        'todas' => count($visT), 'total' => cms_est_crudo($vis, $ven, $pedidos), 'totalAnt' => cms_est_crudo($ant, $venAnt, $pedidos),
        'puntos' => array_values(array_map(fn($k, $d) => ['k' => (string) $k, 'd' => $d], array_keys($puntos), $puntos)),
        'serie' => cms_est_serie_cruda($vis, $ven, $puntos, $agrupar, $pedidos),
        'serieAnt' => cms_est_serie_cruda($ant, $venAnt, cms_est_puntos($antDesde, $antHasta, $agrupar), $agrupar, $pedidos),
        'partes' => $partes, 'filas' => $filas, 'masFilas' => max(0, count($grupos) - count($filas)),
        'eventos' => cms_est_eventos_lista($vis),
        'deFabrica' => cms_est_conv_de_fabrica(), 'conversiones' => cms_est_conv_mostrar(),
        'integraciones' => cms_est_conv_integraciones(),
    ];
}
