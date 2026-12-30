<?php
declare(strict_types=1);
/* Datos del módulo. integraciones.json: lo público (códigos que igual van en la página) y las conversiones.
   integraciones-claves.json: las claves secretas, aparte, solo lectura del servidor (cms/data está cerrada a la web).
   Ninguna función devuelve una clave entera al navegador: solo sus últimos 4 caracteres. */
require_once dirname(__DIR__, 2) . '/lib.php';
require_once dirname(__DIR__, 2) . '/modulos.php';
require_once __DIR__ . '/catalogo.php';

function cms_int_archivo(): string { return cms_data() . '/integraciones.json'; }
function cms_int_archivo_claves(): string { return cms_data() . '/integraciones-claves.json'; }

function cms_int_leer(): array
{
    return cms_read_json(cms_int_archivo(), []) + ['conectadas' => [], 'conversiones' => [], 'tag_manager' => ['id' => '', 'tiene' => [], 'mide' => [], 'cuando' => '']];
}

/** Lee, cambia y guarda con candado (dos personas a la vez no se pisan). */
function cms_int_cambiar(callable $fn): array
{
    $l = fopen(cms_data() . '/integraciones.lock', 'c');
    if (!$l || !flock($l, LOCK_EX)) throw new RuntimeException('No se pudo guardar');
    try {
        $d = cms_int_leer();
        $fn($d);
        cms_write_json(cms_int_archivo(), $d);
        unset($GLOBALS['cms_int_lista']);
        return $d;
    } finally { flock($l, LOCK_UN); fclose($l); }
}

function cms_int_clave(string $id): string { return (string) (cms_read_json(cms_int_archivo_claves(), [])[$id] ?? ''); }

function cms_int_clave_guardar(string $id, string $clave): void
{
    $c = cms_read_json(cms_int_archivo_claves(), []);
    if ($clave === '') unset($c[$id]); else $c[$id] = $clave;
    cms_write_json(cms_int_archivo_claves(), $c);
    @chmod(cms_int_archivo_claves(), 0600);
}

/** Valida lo que pegaron. Devuelve el valor limpio o tira el error que ve la persona. */
function cms_int_valor(array $campo, string $v): string
{
    $v = trim($v);
    if (!empty($campo['pegado']) && preg_match($campo['pegado'], $v, $m)) $v = $m[1];
    if (!empty($campo['solo_numeros'])) $v = (string) preg_replace('/[\s+().-]/', '', $v);
    if (!empty($campo['mayusculas'])) $v = strtoupper($v);
    if ($v !== '' && !preg_match($campo['patron'], $v)) throw new InvalidArgumentException($campo['etiqueta'] . ': no tiene la forma esperada (ej. ' . $campo['ejemplo'] . ')');
    return $v;
}

function cms_int_conectar(string $id, array $in, string $quien): void
{
    $cat = cms_int_catalogo()[$id] ?? null;
    if (!$cat) throw new InvalidArgumentException('Esa integración no existe');
    $v = cms_int_valor($cat['campos']['id'], (string) ($in['id'] ?? ''));
    if ($v === '') throw new InvalidArgumentException('Falta completar: ' . $cat['campos']['id']['etiqueta']);
    $clave = isset($cat['campos']['clave']) ? cms_int_valor($cat['campos']['clave'], (string) ($in['clave'] ?? '')) : '';
    $dentro = (string) (cms_int_leer()['tag_manager']['tiene'][$id] ?? '');
    if ($dentro !== '' && $dentro !== $v && $dentro !== 'si') throw new InvalidArgumentException('Tag Manager ya carga ' . $cat['nombre'] . ' con otro código (' . $dentro . '). Sacalo de ahí antes, o se mediría en los dos.');
    if ($clave !== '') cms_int_clave_guardar($id, $clave);   /* vacía = queda la que estaba */
    cms_int_cambiar(function (array &$d) use ($id, $v, $quien) { $d['conectadas'][$id] = ['id' => $v, 'quien' => $quien, 'cuando' => date('c')]; });
}

function cms_int_quitar(string $id): void
{
    cms_int_clave_guardar($id, '');
    cms_int_cambiar(function (array &$d) use ($id) {
        unset($d['conectadas'][$id]);
        foreach ($d['conversiones'] as &$c) unset($c['avisar'][$id]);
    });
}

/** Plataformas que hoy reciben datos: las conectadas acá más las que carga Tag Manager. id => 'aca' | 'tag_manager' */
function cms_int_activas(?array $d = null): array
{
    $d ??= cms_int_leer();
    $o = [];
    foreach ($d['tag_manager']['tiene'] as $id => $v) if (isset(cms_int_catalogo()[$id])) $o[$id] = 'tag_manager';
    foreach ($d['conectadas'] as $id => $v) $o[$id] ??= 'aca';
    return $o;
}

/** ¿Tag Manager ya le avisa esto a esa plataforma? Ante la duda dice que sí: es mejor frenar que contar dos veces. */
function cms_int_doble(array $d, string $cuando, string $destino): bool
{
    return in_array($cuando, $d['tag_manager']['mide'], true) && (isset($d['tag_manager']['tiene'][$destino]) || $destino === 'gtm');
}

function cms_int_valor_texto(string $v): string { return trim(mb_substr(trim((string) preg_replace('/\s+/', ' ', strip_tags($v))), 0, 120)); }

function cms_int_conversion_guardar(array $in, string $quien): void
{
    $dis = cms_int_disparadores()[(string) ($in['cuando'] ?? '')] ?? null;
    if (!$dis) throw new InvalidArgumentException('Elegí qué tiene que pasar');
    $cuando = (string) $in['cuando'];
    if (isset($dis['k']) && !cms_modulo_instalado('estadisticas')) throw new InvalidArgumentException('Para medir eso hace falta el módulo Estadísticas');
    $valor = cms_int_valor_texto((string) ($in['valor'] ?? ''));
    if (isset($dis['valor']) && !(!empty($dis['opcional']) && $valor === '') && mb_strlen($valor) < 2) throw new InvalidArgumentException('Falta: ' . $dis['valor']);
    if (!isset($dis['valor'])) $valor = '';
    $d = cms_int_leer();
    $activas = cms_int_activas($d);
    $avisar = [];
    foreach ((array) ($in['avisar'] ?? []) as $dest => $codigo) {
        $c = cms_int_codigos()[$dest] ?? null;
        $nombre = cms_int_catalogo()[$dest]['nombre'] ?? '';
        if (!$c || !isset($activas[$dest])) throw new InvalidArgumentException('Primero conectá ' . ($nombre ?: 'esa plataforma'));
        if (cms_int_doble($d, $cuando, (string) $dest)) throw new InvalidArgumentException('Tag Manager ya le avisa eso a ' . $nombre . '. Si lo sumás acá se contaría dos veces.');
        $codigo = trim((string) $codigo);
        if ($dest === 'ads' && str_contains($codigo, '/')) $codigo = substr($codigo, (int) strrpos($codigo, '/') + 1);
        if (isset($c['opciones']) ? !isset($c['opciones'][$codigo]) : !preg_match($c['patron'], $codigo)) throw new InvalidArgumentException($nombre . ' → ' . $c['etiqueta'] . ($codigo === '' ? ': falta completar' : ': no es válido'));
        $avisar[$dest] = $codigo;
    }
    /* sin plataforma se cuenta solo en Estadísticas */
    if (!$avisar && !cms_modulo_instalado('estadisticas')) throw new InvalidArgumentException('Elegí al menos una plataforma a la que avisar');
    $id = preg_match('/^[a-f0-9]{8}$/', (string) ($in['id'] ?? '')) ? (string) $in['id'] : bin2hex(random_bytes(4));
    cms_int_cambiar(function (array &$d) use ($id, $cuando, $valor, $avisar, $quien) {
        foreach ($d['conversiones'] as $k => $c) {
            if ($k !== $id && $c['cuando'] === $cuando && mb_strtolower($c['valor']) === mb_strtolower($valor)) throw new InvalidArgumentException('Esa conversión ya existe: editala en lugar de crear otra, así no cuenta dos veces.');
        }
        if (count($d['conversiones']) >= 30) throw new InvalidArgumentException('Hasta 30 conversiones');
        $d['conversiones'][$id] = ['cuando' => $cuando, 'valor' => $valor, 'avisar' => $avisar, 'activa' => $d['conversiones'][$id]['activa'] ?? true, 'quien' => $quien, 'fecha' => date('c')];
    });
}

/** Baja una dirección pública (la portada del sitio o el contenedor de Tag Manager). */
function cms_int_bajar(string $url): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'cms-integraciones']);
    $r = curl_exec($ch);
    $ok = curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
    curl_close($ch);
    if (!$ok || !is_string($r) || $r === '') throw new RuntimeException('No se pudo leer ' . parse_url($url, PHP_URL_HOST));
    return $r;
}

/** Qué plataformas y qué clics mide un contenedor de Tag Manager. */
function cms_int_leer_contenedor(string $js): array
{
    $tiene = [];
    foreach (['ga4' => '/\bG-[A-Z0-9]{6,12}\b/', 'ads' => '/\bAW-\d{8,12}\b/'] as $k => $re) if (preg_match($re, $js, $m)) $tiene[$k] = $m[0];
    if (!isset($tiene['ads']) && preg_match('/"vtp_conversionId":"(\d{8,12})"/', $js, $m)) $tiene['ads'] = 'AW-' . $m[1];
    if (preg_match('/fbq\W{1,6}init\W{1,8}(\d{10,20})/', $js, $m)) $tiene['meta'] = $m[1];
    elseif (preg_match('/"vtp_pixelId":"?(\d{10,20})/', $js, $m)) $tiene['meta'] = $m[1];
    elseif (preg_match('/fbevents\.js|connect\.facebook\.net/', $js)) $tiene['meta'] = 'si';
    if (preg_match('/hjid\W{1,6}(\d{5,10})/', $js, $m) || preg_match('/"vtp_hotjar_site_id":"(\d+)"/', $js, $m)) $tiene['hotjar'] = $m[1];
    elseif (preg_match('/static\.hotjar\.com/', $js)) $tiene['hotjar'] = 'si';
    if (preg_match('#clarity\.ms/tag#', $js)) $tiene['clarity'] = 'si';
    /* solo la configuración del contenedor: el motor de Google que viene después nombra "email" y "form" en todos */
    $conf = preg_match('/"resource"\s*:\s*\{.*?(?="runtime"|\n\s*\/\*|\z)/s', $js, $m) ? $m[0] : $js;
    $mide = [];
    foreach (cms_int_disparadores() as $k => $x) if ($x['gtm'] !== '' && preg_match($x['gtm'], $conf)) $mide[] = $k;
    return ['tiene' => $tiene, 'mide' => $mide];
}

/** Mira la portada: qué hay puesto ya, y si usa Tag Manager, qué hay adentro. */
function cms_int_revisar(string $portada): array
{
    $html = cms_int_bajar($portada);
    $id = preg_match('/\bGTM-[A-Z0-9]{4,12}\b/', $html, $m) ? $m[0] : (string) (cms_int_leer()['conectadas']['gtm']['id'] ?? '');
    $tm = ['id' => $id, 'tiene' => [], 'mide' => [], 'cuando' => date('c')];
    if ($id !== '') {
        $base = (string) (cms_config()['integraciones_gtm_url'] ?? 'https://www.googletagmanager.com/gtm.js?id=');
        $tm = cms_int_leer_contenedor(cms_int_bajar($base . $id)) + $tm;
        $tm['tiene']['gtm'] = $id;
    }
    return cms_int_cambiar(function (array &$d) use ($tm) { $d['tag_manager'] = $tm; });
}

/** Lo que ve el panel. Sin claves: solo si hay y cómo termina. */
function cms_int_estado(): array
{
    $d = cms_int_leer();
    $cat = [];
    $activas = cms_int_activas($d);
    foreach (cms_int_catalogo() as $id => $c) {
        $campos = [];
        foreach ($c['campos'] as $k => $f) $campos[$k] = array_intersect_key($f, array_flip(['etiqueta', 'ejemplo', 'ayuda', 'secreto']));
        $clave = isset($c['campos']['clave']) ? cms_int_clave($id) : '';
        $valor = (string) ($d['conectadas'][$id]['id'] ?? $d['tag_manager']['tiene'][$id] ?? '');
        $cat[$id] = ['campos' => $campos, 'por' => $activas[$id] ?? '', 'valor' => $valor === 'si' ? '' : $valor, 'propia' => isset($d['conectadas'][$id]),
            'clave' => $clave === '' ? '' : '•••• ' . substr($clave, -4), 'destino' => !empty($c['destino'])] + array_intersect_key($c, array_flip(['nombre', 'grupo', 'color', 'letra', 'para']));
    }
    $dis = [];
    foreach (cms_int_disparadores() as $k => $x) {
        if (isset($x['k']) && !cms_modulo_instalado('estadisticas')) continue;
        unset($x['gtm'], $x['k']); $dis[$k] = $x + ['doble' => array_values(array_filter(array_keys($activas), fn($p) => cms_int_doble($d, $k, $p)))]; }
    $cod = [];
    foreach (cms_int_codigos() as $k => $x) { unset($x['patron']); $cod[$k] = $x; }
    return ['catalogo' => $cat, 'disparadores' => $dis, 'codigos' => $cod, 'conversiones' => (object) $d['conversiones'], 'estadisticas' => cms_modulo_instalado('estadisticas'), 'tag_manager' => ['id' => $d['tag_manager']['id'], 'cuando' => $d['tag_manager']['cuando']]];
}

/* ── Para Estadísticas: la lista de conversiones del sitio es una sola y vive acá ── */

/** Conversiones prendidas: [['id', 'nombre', 'cuando', 'valor'], …] */
function cms_int_conversiones(): array
{
    $o = [];
    foreach (cms_int_leer()['conversiones'] as $id => $c) {
        $x = cms_int_disparadores()[$c['cuando']] ?? null;
        if ($x && !empty($c['activa'])) $o[] = ['id' => (string) $id, 'nombre' => $x['nombre'] . ($c['valor'] !== '' ? ': ' . $c['valor'] : ''), 'cuando' => $c['cuando'], 'valor' => $c['valor']];
    }
    return $o;
}

function cms_int_llano(string $s): string
{
    return trim((string) preg_replace('/\s+/', ' ', strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'])));
}

/** Cómo se llama acá cada tipo de evento de contar.js ('pv' = página vista). Un link se reconoce igual que un botón: por su texto. */
function cms_int_tipo(string $k): string
{
    foreach (cms_int_disparadores() as $id => $x) if (($x['k'] ?? '') === $k) return $id;
    return ['pv' => 'pagina', 'phone' => 'telefono', 'email' => 'mail', 'form' => 'formulario', 'whatsapp' => 'whatsapp', 'instagram' => 'instagram', 'boton' => 'boton', 'link' => 'boton'][$k] ?? '';
}

/** Qué conversión cumple algo que anotó Estadísticas, o ''. $k: tipo de evento, $h: su dato, $p: la página. */
function cms_int_conversion_de(string $k, string $h, string $p): string
{
    $lista = $GLOBALS['cms_int_lista'] ??= array_map(fn($c) => $c + ['llano' => cms_int_llano($c['valor'])], cms_int_conversiones());
    $tipo = $lista ? cms_int_tipo($k) : '';
    if ($tipo === '') return '';
    $ruta = fn(string $x) => '/' . trim((string) preg_replace('~^https?://[^/]+|[?#].*$~i', '', $x), '/');
    foreach ($lista as $c) {
        /* un botón se elige por su texto o por parte de su link, igual que en avisar.js */
        $va = $c['cuando'] === $tipo || $c['cuando'] === 'boton' && in_array($tipo, ['whatsapp', 'instagram', 'telefono', 'mail', 'descarga', 'reserva', 'calendario', 'salida'], true);
        if (!$va) continue;
        if ($c['cuando'] === 'pagina' ? $ruta($c['valor']) !== $ruta($p) : $c['llano'] !== '' && !str_contains(cms_int_llano($h), $c['llano'])) continue;
        return $c['id'];
    }
    return '';
}

/**
 * Marcar o desmarcar un evento como conversión desde Estadísticas (quien llama ya comprobó que es el Admin principal).
 * WhatsApp, Instagram, teléfono, mail, formulario, reserva, calendario y scroll se marcan enteros: ahí $h no se usa.
 */
function cms_int_conversion_marcar(string $k, string $h, bool $si, string $quien): void
{
    $tipo = cms_int_tipo($k);
    if ($tipo === '') throw new InvalidArgumentException('Ese evento no se puede contar como conversión');
    $valor = isset(cms_int_disparadores()[$tipo]['valor']) ? cms_int_valor_texto($h) : '';
    foreach (cms_int_leer()['conversiones'] as $id => $c) {
        if ($c['cuando'] !== $tipo || cms_int_llano($c['valor']) !== cms_int_llano($valor)) continue;
        if (!$si && $c['avisar']) throw new InvalidArgumentException('Esa conversión también avisa a otras plataformas: apagala en Integraciones y conversiones.');
        cms_int_cambiar(function (array &$d) use ($id, $si) { if ($si) $d['conversiones'][$id]['activa'] = true; else unset($d['conversiones'][$id]); });
        return;
    }
    if ($si) cms_int_conversion_guardar(['cuando' => $tipo, 'valor' => $valor, 'avisar' => []], $quien);
}

/** Al instalar: lo que ya se había marcado en Estadísticas pasa a esta lista. */
function cms_int_importar_estadisticas(): void
{
    foreach ((array) (cms_read_json(cms_data() . '/estadisticas-conversiones.json', [])['eventos'] ?? []) as $e) {
        try { cms_int_conversion_marcar((string) ($e['k'] ?? ''), (string) ($e['h'] ?? ''), true, 'Estadísticas'); } catch (InvalidArgumentException $x) { }
    }
}

/** Lo que recibe el visitante: los códigos públicos y las reglas prendidas. Nunca una clave. */
function cms_int_publico(): array
{
    $d = cms_int_leer();
    $i = [];
    foreach ($d['conectadas'] as $id => $x) if ($id !== 'whatsapp') $i[$id] = $x['id'];
    foreach ($d['tag_manager']['tiene'] as $id => $x) if ($x !== 'si') $i[$id] ??= $x;
    $r = [];
    foreach ($d['conversiones'] as $id => $c) {
        /* si después de crearla la misma cosa apareció en Tag Manager, esa plataforma se saltea sola */
        $a = array_filter($c['avisar'], fn($dest) => !cms_int_doble($d, $c['cuando'], (string) $dest), ARRAY_FILTER_USE_KEY);
        if (!empty($c['activa']) && $a) $r[] = ['id' => $id, 'c' => $c['cuando'], 'v' => $c['valor'], 'a' => $a];
    }
    return ['i' => (object) $i, 'tm' => array_keys($d['tag_manager']['tiene']), 'r' => $r, 's' => isset($i['meta']) && cms_int_clave('meta') !== '' ? 1 : 0];
}
