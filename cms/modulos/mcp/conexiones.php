<?php
declare(strict_types=1);
/**
 * Módulo "Conectar una IA" (MCP): las conexiones, sus códigos y lo que hizo cada una.
 *
 * Una conexión = una IA. Tiene nombre, permiso y un código propio. Actúa como la persona que la creó: si a esa persona
 * se la saca del panel o deja de ser Admin principal, la conexión deja de andar.
 *
 * Datos en cms/data/mcp.json (solo huellas sha256 de los códigos, nunca el código) y el registro en mcp-registro.jsonl.
 */
require_once dirname(__DIR__, 2) . '/lib.php';

/** Permisos: cada uno incluye al anterior. */
const CMS_MCP_NIVELES = ['mirar' => 'Solo mirar', 'cambiar' => 'Mirar y cambiar', 'todo' => 'Todo, también borrar (pide confirmación)'];
const CMS_MCP_ACCESO_SEG = 3600;            // la llave que usa la IA dura una hora y se renueva sola
const CMS_MCP_RENOVAR_SEG = 90 * 86400;     // si la IA no se usa en 90 días, hay que volver a poner el código
const CMS_MCP_CONEXIONES_MAX = 20;

function cms_mcp_archivo(): string { return cms_data() . '/mcp.json'; }

function cms_mcp_leer(): array
{
    return cms_read_json(cms_mcp_archivo(), []) + ['firma' => '', 'conexiones' => [], 'llaves' => []];
}

/** Lee, cambia y guarda con candado. $fn recibe los datos por referencia; se devuelve lo que devuelva. */
function cms_mcp_cambiar(callable $fn)
{
    $l = fopen(cms_data() . '/mcp.lock', 'c');
    if (!$l || !flock($l, LOCK_EX)) throw new RuntimeException('No se pudo guardar la conexión');
    try {
        $d = cms_mcp_leer();
        if ($d['firma'] === '') $d['firma'] = bin2hex(random_bytes(32));
        $r = $fn($d);
        $d['llaves'] = array_filter($d['llaves'], fn($x) => (int) $x['vence'] > time() && isset($d['conexiones'][$x['con']]));
        cms_write_json(cms_mcp_archivo(), $d);
        @chmod(cms_mcp_archivo(), 0600);
        return $r;
    } finally {
        flock($l, LOCK_UN);
        fclose($l);
    }
}

function cms_mcp_huella(string $x): string { return hash('sha256', $x); }

function cms_mcp_codigo_nuevo(): string { return 'habi_' . bin2hex(random_bytes(20)); }

/** @return array{0:string,1:string} [id, código]. El código se ve esta única vez. */
function cms_mcp_crear(string $nombre, string $nivel, bool $mensajes, string $usuario): array
{
    [$nombre, $nivel] = cms_mcp_validar($nombre, $nivel);
    $codigo = cms_mcp_codigo_nuevo();
    $id = bin2hex(random_bytes(6));
    cms_mcp_cambiar(function (array &$d) use ($id, $nombre, $nivel, $mensajes, $usuario, $codigo) {
        if (count($d['conexiones']) >= CMS_MCP_CONEXIONES_MAX) throw new InvalidArgumentException('Hay demasiadas conexiones: quitá alguna que no uses');
        $d['conexiones'][$id] = ['nombre' => $nombre, 'nivel' => $nivel, 'mensajes' => $mensajes, 'usuario' => $usuario, 'activa' => true,
            'codigo' => cms_mcp_huella($codigo), 'creada' => date('c'), 'uso' => ''];
    });
    return [$id, $codigo];
}

function cms_mcp_validar(string $nombre, string $nivel): array
{
    $nombre = mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($nombre))), 0, 40);
    if ($nombre === '') throw new InvalidArgumentException('Poné un nombre (ej. Claude)');
    if (!isset(CMS_MCP_NIVELES[$nivel])) throw new InvalidArgumentException('Elegí qué puede hacer');
    return [$nombre, $nivel];
}

/** Cambia permiso, nombre o pausa de una conexión. */
function cms_mcp_editar(string $id, array $in): void
{
    cms_mcp_cambiar(function (array &$d) use ($id, $in) {
        if (!isset($d['conexiones'][$id])) throw new InvalidArgumentException('No encontré esa conexión');
        $c = &$d['conexiones'][$id];
        [$c['nombre'], $c['nivel']] = cms_mcp_validar((string) ($in['nombre'] ?? $c['nombre']), (string) ($in['nivel'] ?? $c['nivel']));
        if (array_key_exists('mensajes', $in)) $c['mensajes'] = (bool) $in['mensajes'];
        if (array_key_exists('activa', $in)) $c['activa'] = (bool) $in['activa'];
    });
}

/** Código nuevo: el viejo y todo lo que se conectó con él dejan de servir en el momento. */
function cms_mcp_renovar_codigo(string $id): string
{
    $codigo = cms_mcp_codigo_nuevo();
    cms_mcp_cambiar(function (array &$d) use ($id, $codigo) {
        if (!isset($d['conexiones'][$id])) throw new InvalidArgumentException('No encontré esa conexión');
        $d['conexiones'][$id]['codigo'] = cms_mcp_huella($codigo);
        $d['llaves'] = array_filter($d['llaves'], fn($x) => $x['con'] !== $id);
    });
    return $codigo;
}

function cms_mcp_quitar(string $id): void
{
    cms_mcp_cambiar(function (array &$d) use ($id) { unset($d['conexiones'][$id]); });
}

/** La conexión si hoy puede trabajar (activa y con su dueño todavía Admin principal), o null. */
function cms_mcp_vigente(array $d, string $id): ?array
{
    $c = $d['conexiones'][$id] ?? null;
    if (!$c || empty($c['activa'])) return null;
    if ((cms_users()[$c['usuario']]['role'] ?? '') !== 'super') return null;
    return ['id' => $id] + $c;
}

/** Conexión a la que pertenece un código, o null. */
function cms_mcp_por_codigo(string $codigo): ?array
{
    $codigo = trim($codigo);
    if (!preg_match('/^habi_[0-9a-f]{40}$/', $codigo)) return null;
    $h = cms_mcp_huella($codigo);
    $d = cms_mcp_leer();
    foreach ($d['conexiones'] as $id => $c) if (hash_equals((string) $c['codigo'], $h)) return cms_mcp_vigente($d, (string) $id);
    return null;
}

/** Conexión de quien llama: con el código directo o con la llave que se le dio al conectar. */
function cms_mcp_por_llave(string $llave): ?array
{
    if (str_starts_with($llave, 'habi_')) return cms_mcp_por_codigo($llave);
    $d = cms_mcp_leer();
    $k = $d['llaves'][cms_mcp_huella($llave)] ?? null;
    if (!$k || $k['tipo'] !== 'acceso' || (int) $k['vence'] <= time()) return null;
    return cms_mcp_vigente($d, (string) $k['con']);
}

/** Anota que se usó (como mucho una vez por minuto). */
function cms_mcp_usada(array $con): void
{
    if ($con['uso'] !== '' && strtotime((string) $con['uso']) > time() - 60) return;
    cms_mcp_cambiar(function (array &$d) use ($con) { if (isset($d['conexiones'][$con['id']])) $d['conexiones'][$con['id']]['uso'] = date('c'); });
}

/* ───────────── registro: qué hizo cada IA ───────────── */

function cms_mcp_anotar(array $con, string $herramienta, string $sobre, string $resultado): void
{
    $f = cms_data() . '/mcp-registro.jsonl';
    if (is_file($f) && filesize($f) > 1024 * 1024) {
        $l = array_slice(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -2000);
        file_put_contents($f, implode("\n", $l) . "\n", LOCK_EX);
    }
    @file_put_contents($f, json_encode(['fecha' => date('c'), 'con' => $con['id'], 'nombre' => $con['nombre'], 'que' => $herramienta,
        'sobre' => mb_substr($sobre, 0, 160), 'resultado' => mb_substr($resultado, 0, 200)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
}

function cms_mcp_registro(int $n = 30): array
{
    $f = cms_data() . '/mcp-registro.jsonl';
    if (!is_file($f)) return [];
    $l = array_slice(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -$n);
    return array_values(array_filter(array_map(fn($x) => json_decode($x, true), array_reverse($l))));
}

/* ───────────── direcciones ───────────── */

/** "https://dominio.com" del sitio. */
function cms_mcp_origen(): string
{
    $u = rtrim((string) (cms_config()['sitio_url'] ?? ''), '/');
    if ($u !== '') return $u;
    $host = (string) preg_replace('/[^a-z0-9.:-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return (preg_match('/^(localhost|127\.0\.0\.1)(:|$)/', $host) ? 'http://' : 'https://') . $host;
}

/** La dirección que se pega en la IA. */
function cms_mcp_direccion(): string { return cms_mcp_origen() . cms_site_url() . 'cms/mcp.php'; }

/** Todo lo que muestra el panel. */
function cms_mcp_panel(): array
{
    $d = cms_mcp_leer();
    $o = [];
    foreach ($d['conexiones'] as $id => $c) {
        $o[] = ['id' => (string) $id, 'nombre' => $c['nombre'], 'nivel' => $c['nivel'], 'mensajes' => !empty($c['mensajes']), 'activa' => !empty($c['activa']),
            'usuario' => $c['usuario'], 'creada' => $c['creada'], 'uso' => $c['uso'], 'anda' => cms_mcp_vigente($d, (string) $id) !== null];
    }
    return ['direccion' => cms_mcp_direccion(), 'niveles' => CMS_MCP_NIVELES, 'conexiones' => $o, 'registro' => cms_mcp_registro(),
        'formularios' => cms_modulo_instalado('formularios')];
}
