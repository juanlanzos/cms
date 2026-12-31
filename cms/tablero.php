<?php
declare(strict_types=1);
/**
 * Tablero del Inicio: tarjetas que cada persona arma desde la misma pantalla (qué dato, de qué período, tamaño y orden).
 * Cada usuario tiene el suyo. Se guarda en data/tablero.json, que no se sube a GitHub (tiene nombres de usuario y notas).
 * Dato nuevo = una línea en cms_tablero_datos() y cómo se muestra en calcular() (assets/tablero.js).
 */

const CMS_TABLERO_DIAS = [7, 30, 90];
const CMS_TABLERO_MAX  = 40;

/** Los datos que se pueden poner, según los módulos instalados y quién mira. */
function cms_tablero_datos(array $user): array
{
    $mods = cms_modulos_instalados();
    $d = [];
    $sum = static function (string $grupo, string $id, string $nombre, string $ayuda, int $ancho, string $fuente, bool $dias) use (&$d): void {
        $d[] = compact('id', 'nombre', 'grupo', 'ayuda', 'ancho', 'fuente', 'dias');
    };
    if (in_array('estadisticas', $mods, true)) {
        $sum('Usuarios y sesiones', 'personas-hoy', 'Usuarios hoy', 'Personas distintas que entraron hoy', 1, 'estadisticas', false);
        $sum('Usuarios y sesiones', 'personas', 'Usuarios', 'Personas distintas que entraron', 1, 'estadisticas', true);
        $sum('Usuarios y sesiones', 'ahora', 'En el sitio ahora', 'Sesiones de los últimos minutos', 1, 'estadisticas', false);
        $sum('Usuarios y sesiones', 'contactos', 'Contactos', 'Sesiones que tocaron WhatsApp, teléfono, mail o un formulario', 1, 'estadisticas', true);
        $sum('Usuarios y sesiones', 'vistas', 'Vistas', 'Cuántas páginas se cargaron', 1, 'estadisticas', true);
        $sum('Usuarios y sesiones', 'por-dia', 'Usuarios por día', 'Un gráfico, día por día', 2, 'estadisticas', true);
        $sum('Usuarios y sesiones', 'paginas', 'Páginas más vistas', 'Las que más se abren', 2, 'estadisticas', true);
        $sum('Usuarios y sesiones', 'origenes', 'De dónde llegan', 'Google, redes, directo…', 2, 'estadisticas', true);
        $sum('Usuarios y sesiones', 'dispositivos', 'Celular o compu', 'Desde dónde entran', 2, 'estadisticas', true);
    }
    if (in_array('robots', $mods, true)) {
        $sum('Buscadores', 'robots', 'Visitas de robots', 'Google, Bing y las IA que pasaron', 1, 'robots', true);
        $sum('Buscadores', 'robots-quien', 'Qué robots vienen', 'Del que más viene al que menos', 2, 'robots', true);
    }
    if (in_array('formularios', $mods, true) && $user['role'] === 'super') {
        $sum('Clientes', 'mensajes', 'Mensajes recibidos', 'Los del formulario, sin contar spam', 1, 'mensajes', true);
    }
    $sum('Escrito por vos', 'mano', 'Un número tuyo', 'Lo escribís y lo cambiás tocándolo', 1, '', false);
    $sum('Escrito por vos', 'nota', 'Una nota', 'Un texto para acordarte de algo', 2, '', false);
    return $d;
}

/** Tablero de quien todavía no armó el suyo. */
function cms_tablero_inicial(array $user): array
{
    $hay = array_column(cms_tablero_datos($user), null, 'id');
    $o = [];
    foreach (['personas-hoy', 'personas', 'contactos', 'robots', 'por-dia', 'paginas'] as $i => $id) {
        if (isset($hay[$id])) $o[] = ['id' => 'i' . $i, 'dato' => $id, 'dias' => 7, 'ancho' => $hay[$id]['ancho']];
    }
    return $o;
}

function cms_tablero_archivo(): string { return cms_data() . '/tablero.json'; }

function cms_tablero_leer(array $user): array
{
    $t = cms_read_json(cms_tablero_archivo(), [])[$user['username']] ?? null;
    return is_array($t) && is_array($t['tarjetas'] ?? null) ? $t : ['tarjetas' => cms_tablero_inicial($user), 'version' => 'inicial'];
}

/** Limpia lo que manda la pantalla. */
function cms_tablero_validar($x, array $user): array
{
    if (!is_array($x) || !array_is_list($x)) throw new InvalidArgumentException('El tablero llegó mal armado.');
    if (count($x) > CMS_TABLERO_MAX) throw new InvalidArgumentException('El tablero lleva hasta ' . CMS_TABLERO_MAX . ' tarjetas.');
    $datos = array_column(cms_tablero_datos($user), null, 'id');
    $antes = array_column(cms_tablero_leer($user)['tarjetas'], 'dato');
    $txt = static fn($v, int $max): string => is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    $o = [];
    $ids = [];
    foreach ($x as $c) {
        $dato = is_array($c) ? $txt($c['dato'] ?? '', 40) : '';
        $d = $datos[$dato] ?? null;
        /* Un dato de un módulo que se desinstaló no traba el tablero: la tarjeta queda y avisa. */
        if (!$d && !in_array($dato, $antes, true)) throw new InvalidArgumentException('Ese dato no existe.');
        $id = $txt($c['id'] ?? '', 40);
        if (!preg_match('/^[a-z0-9-]+$/i', $id)) $id = 't' . (count($o) + 1);
        while (isset($ids[$id])) $id .= 'x';
        $ids[$id] = true;
        $t = ['id' => $id, 'dato' => $dato,
            'dias' => in_array($c['dias'] ?? 7, CMS_TABLERO_DIAS, true) ? $c['dias'] ?? 7 : 7,
            'ancho' => in_array($c['ancho'] ?? 0, [1, 2, 4], true) ? $c['ancho'] : ($d['ancho'] ?? 1)];
        $titulo = $txt($c['titulo'] ?? '', 60);
        if ($titulo !== '') $t['titulo'] = $titulo;
        if ($dato === 'mano' || $dato === 'nota') {
            $t['valor'] = $txt($c['valor'] ?? '', $dato === 'nota' ? 1000 : 40);
            $cuando = $txt($c['cambiado'] ?? '', 30);
            if ($cuando !== '' && strtotime($cuando) !== false) $t['cambiado'] = $cuando;
        }
        $o[] = $t;
    }
    return $o;
}

/** Guarda el tablero de este usuario. Si otra pantalla lo cambió antes ($version vieja), no lo pisa: devuelve 'choque'. */
function cms_tablero_guardar($tarjetas, string $version, array $user): array
{
    $nuevas = cms_tablero_validar($tarjetas, $user);
    $llave = fopen(cms_data() . '/tablero.lock', 'c');
    if (!$llave || !flock($llave, LOCK_EX)) throw new RuntimeException('No se pudo guardar el tablero.');
    try {
        $actual = cms_tablero_leer($user);
        if ($version !== $actual['version']) return $actual + ['choque' => true];
        $todos = cms_read_json(cms_tablero_archivo(), []);
        $todos[$user['username']] = $t = ['tarjetas' => $nuevas, 'version' => bin2hex(random_bytes(6))];
        /* sin cms_write_json: ese anota el archivo para subirlo a GitHub */
        $tmp = cms_tablero_archivo() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode($todos, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, cms_tablero_archivo())) {
            @unlink($tmp);
            throw new RuntimeException('No se pudo guardar el tablero.');
        }
        return $t;
    } finally {
        flock($llave, LOCK_UN);
        fclose($llave);
    }
}

function cms_tablero_mensajes(int $dias): int
{
    $f = cms_data() . '/leads.jsonl';
    if (!is_file($f)) return 0;
    $desde = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));
    $n = 0;
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
        $j = json_decode($l, true);
        if (is_array($j) && empty($j['spam']) && substr((string) ($j['date'] ?? ''), 0, 10) >= $desde) $n++;
    }
    return $n;
}

/** Los números de los períodos que usan las tarjetas (más 7 días, para la lista de "Agregar dato"). */
function cms_tablero_fuentes(array $tarjetas, array $user): array
{
    $datos = array_column(cms_tablero_datos($user), null, 'id');
    $pedir = [];
    foreach ($datos as $d) if ($d['fuente'] !== '') $pedir[$d['fuente']][7] = true;
    foreach ($tarjetas as $t) {
        $d = $datos[$t['dato']] ?? null;
        if ($d && $d['fuente'] !== '' && $d['dias']) $pedir[$d['fuente']][(int) $t['dias']] = true;
    }
    $o = [];
    foreach ($pedir as $fuente => $dias) {
        foreach (array_keys($dias) as $n) {
            try {
                if ($fuente === 'mensajes') { $o[$fuente][$n] = ['total' => cms_tablero_mensajes($n)]; continue; }
                $r = cms_modulo_resumen($fuente, $n);
                if ($r === null) continue;
                $o[$fuente][$n] = array_intersect_key($r, array_flip(['personas', 'usuarios', 'vistas', 'contactos', 'ahora', 'hoy', 'por_dia', 'paginas', 'origenes', 'dispositivos', 'total', 'quien']));
                /* contra el período anterior; en 90 días no, para no leer medio año cada vez que se abre el Inicio */
                if ($fuente === 'estadisticas' && $n <= 30 && ($a = cms_modulo_estadisticas_antes($n))) $o[$fuente][$n]['antes'] = $a;
            } catch (Throwable $e) { /* esa tarjeta avisa que no hay datos; el resto sigue */ }
        }
    }
    return $o;
}

function cms_tablero_todo(array $tablero, array $user): array
{
    require_once __DIR__ . '/avisos.php';
    try { $avisos = cms_avisos(); } catch (Throwable $e) { $avisos = null; }
    return ['avisos' => $avisos, 'tarjetas' => $tablero['tarjetas'], 'version' => $tablero['version'], 'choque' => !empty($tablero['choque']),
        'datos' => cms_tablero_datos($user), 'fuentes' => (object) cms_tablero_fuentes($tablero['tarjetas'], $user), 'hora' => date('H:i')];
}
