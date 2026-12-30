<?php
declare(strict_types=1);
/**
 * Módulos del CMS liviano (sitios simples). Son la versión para sitios en HTML de los módulos de la base (habi-core):
 * mismo nombre y misma idea. El código de todos viene con el CMS (cms/modulos/<id>/) y se actualiza con él; cada
 * sitio elige cuáles tiene instalados (cms/data/modulos.json, que la actualización nunca toca).
 *
 *  - Instalar: queda prendido (aparece en el panel y su receptor responde).
 *  - Desinstalar: copia de sus datos en data/backups/modulo-<id>-<fecha>/ y se borran (como en la base).
 *  - Se hace desde el panel (Módulos, admin principal) o desde Site Control (central.php).
 */

if (!function_exists('cms_config')) require __DIR__ . '/lib.php';

function cms_modulos_archivo(): string { return cms_data() . '/modulos.json'; }

/** Todos los módulos que trae esta versión del CMS: id => modulo.json. */
function cms_modulos_disponibles(): array
{
    $o = [];
    foreach (glob(__DIR__ . '/modulos/*/modulo.json') ?: [] as $f) {
        $m = cms_read_json($f, []);
        $id = (string) ($m['id'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9]{2,40}$/', $id) || basename(dirname($f)) !== $id) continue;
        $o[$id] = [
            'id' => $id,
            'nombre' => (string) ($m['nombre'] ?? $id),
            'descripcion' => (string) ($m['descripcion'] ?? ''),
            'version' => (string) ($m['version'] ?? ''),
            'datos' => array_values(array_filter(array_map('strval', (array) ($m['datos'] ?? [])), fn($x) => preg_match('/^[a-zA-Z0-9_.\-]+$/', $x))),
        ];
    }
    ksort($o);
    return $o;
}

/** ids instalados en este sitio. */
function cms_modulos_instalados(): array
{
    $disp = cms_modulos_disponibles();
    if (!is_file(cms_modulos_archivo())) {
        /* Primera vez (sitio que venía de antes de los módulos, ej. Brandgger con su formulario): se dan por
           instalados los módulos que ya tienen datos guardados, así nada deja de andar al actualizar. */
        $ya = [];
        foreach ($disp as $id => $m) foreach ($m['datos'] as $f) if (file_exists(cms_data() . '/' . $f)) { $ya[] = $id; break; }
        cms_write_json(cms_modulos_archivo(), ['instalados' => $ya, 'historial' => $ya ? [['fecha' => date('c'), 'quien' => 'automático', 'accion' => 'ya tenía datos: ' . implode(', ', $ya)]] : []]);
    }
    $d = cms_read_json(cms_modulos_archivo(), ['instalados' => []]);
    /* El editor visual pasó a ser un módulo (CMS 0.25.0): los sitios que ya lo usaban lo tienen instalado. Una sola vez. */
    if (empty($d['editor_visto']) && isset($disp['editorVisual'])) {
        $d['editor_visto'] = 1;
        if ((cms_config()['editor'] ?? true) !== false && !in_array('editorVisual', (array) ($d['instalados'] ?? []), true)) $d['instalados'][] = 'editorVisual';
        cms_write_json(cms_modulos_archivo(), $d);
    }
    return array_values(array_filter(array_map('strval', (array) ($d['instalados'] ?? [])), fn($id) => isset($disp[$id])));
}

function cms_modulo_instalado(string $id): bool
{
    return in_array($id, cms_modulos_instalados(), true);
}

/**
 * Módulos propios del sitio (como la carpeta tienda/ de la base): viven en <sitio>/cms-propio/<id>/modulo.json, fuera de
 * cms/, así las actualizaciones del CMS nunca los tocan. Son pantallas del sitio que son una sección más del panel único:
 *   { "id": "reservas", "nombre": "Reservas", "icono": "📅", "pantalla": "/admin/calendar/", "descripcion": "…",
 *     "grupo": "Clientes", "icono_trazo": "M4 6h16v12H4z" }   (grupo e icono_trazo opcionales)
 * La pantalla acepta la sesión del CMS y llama a cms_marco_envolver() (cms/marco.php): sale con el mismo encabezado y menú.
 */
function cms_modulos_propios(): array
{
    $o = [];
    foreach (glob(cms_site_dir() . '/cms-propio/*/modulo.json') ?: [] as $f) {
        $m = cms_read_json($f, []);
        $id = (string) ($m['id'] ?? '');
        $pant = (string) ($m['pantalla'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9]{2,40}$/', $id) || basename(dirname($f)) !== $id || !preg_match('#^/[^\s"\'<>]*$#', $pant)) continue;
        $o[] = ['id' => $id, 'nombre' => (string) ($m['nombre'] ?? $id), 'icono' => mb_substr((string) ($m['icono'] ?? '🧩'), 0, 2),
            'descripcion' => (string) ($m['descripcion'] ?? ''), 'version' => (string) ($m['version'] ?? ''), 'pantalla' => $pant, 'propio' => true,
            'grupo' => mb_substr(trim((string) ($m['grupo'] ?? '')), 0, 40),
            'icono_trazo' => preg_match('/^[MmLlHhVvCcSsQqTtAaZz0-9.,\s-]{1,400}$/', (string) ($m['icono_trazo'] ?? '')) ? (string) $m['icono_trazo'] : ''];
    }
    usort($o, fn($a, $b) => strcmp($a['nombre'], $b['nombre']));
    return $o;
}

/** ¿Se puede usar el editor visual? Tiene que estar instalado y el sitio tiene que tener páginas editables. */
function cms_editor_prendido(): bool
{
    return (cms_config()['editor'] ?? true) !== false && cms_modulo_instalado('editorVisual');
}

/** Lo que ven el panel y Site Control: cada módulo con si está instalado. */
function cms_modulos_estado(): array
{
    $inst = cms_modulos_instalados();
    $o = [];
    foreach (cms_modulos_disponibles() as $id => $m) {
        unset($m['datos']);
        $o[] = $m + ['instalado' => in_array($id, $inst, true)];
    }
    return $o;
}

/** Instala o desinstala. Devuelve el estado nuevo. Desinstalar guarda una copia de sus datos y los borra. */
function cms_modulo_cambiar(string $id, bool $instalar, string $quien): array
{
    $disp = cms_modulos_disponibles();
    if (!isset($disp[$id])) throw new InvalidArgumentException('Ese módulo no existe en esta versión del CMS');
    $inst = cms_modulos_instalados();
    $ya = in_array($id, $inst, true);
    $copia = '';
    $aviso = '';
    if ($instalar && !$ya) {
        $inst[] = $id;
        $aviso = cms_modulo_gancho($id, 'instalar');
    }
    if (!$instalar && $ya) {
        $inst = array_values(array_diff($inst, [$id]));
        $aviso = cms_modulo_gancho($id, 'desinstalar');
        $bk = cms_data('backups') . '/modulo-' . $id . '-' . date('Ymd-His');
        foreach ($disp[$id]['datos'] as $archivo) {
            $f = cms_data() . '/' . $archivo;
            if (!file_exists($f)) continue;
            if (!is_dir($bk)) mkdir($bk, 0755, true);
            rename($f, $bk . '/' . $archivo);   // archivo o carpeta: queda en la copia y deja de estar en data/
        }
        if (is_dir($bk)) $copia = basename($bk);
    }
    $hist = cms_read_json(cms_modulos_archivo(), [])['historial'] ?? [];
    $hist[] = ['fecha' => date('c'), 'quien' => $quien, 'modulo' => $id, 'accion' => $instalar ? 'instalar' : 'desinstalar'] + ($copia ? ['copia' => $copia] : []);
    cms_write_json(cms_modulos_archivo(), ['instalados' => array_values(array_unique($inst)), 'historial' => array_slice($hist, -50), 'editor_visto' => 1]);
    return ['modulos' => cms_modulos_estado(), 'copia' => $copia] + ($aviso !== '' ? ['aviso' => $aviso] : []);
}

/** Sitio que se publica desde GitHub (update_repo vacío): el CMS no toca sus archivos; lo que haga falta va en el repo. */
function cms_sitio_desde_repo(): bool
{
    return (string) (cms_config()['update_repo'] ?? '') === '';
}

/** Corre cms_modulo_<id>_<que>() de modulos/<id>/instalar.php si existe. Devuelve un aviso para la persona ('' = nada). */
function cms_modulo_gancho(string $id, string $que): string
{
    $f = __DIR__ . '/modulos/' . $id . '/instalar.php';
    if (!is_file($f)) return '';
    require_once $f;
    $fn = 'cms_modulo_' . $id . '_' . $que;
    return function_exists($fn) ? (string) $fn() : '';
}

/** Variables que ofrece un módulo a los textos del sitio: cms_modulo_<id>_variables() en su instalar.php. */
function cms_modulo_variables_de(string $id): array
{
    $f = __DIR__ . '/modulos/' . $id . '/instalar.php';
    if (!is_file($f)) return [];
    require_once $f;
    $fn = 'cms_modulo_' . $id . '_variables';
    return function_exists($fn) ? (array) $fn() : [];
}

/** Resumen de un módulo instalado (Estadísticas, Robots…) para el panel y Site Control; null si no tiene. */
function cms_modulo_resumen(string $id, int $dias = 30): ?array
{
    if (!cms_modulo_instalado($id)) return null;
    $f = __DIR__ . '/modulos/' . $id . '/instalar.php';
    if (!is_file($f)) return null;
    require_once $f;
    $fn = 'cms_modulo_' . $id . '_resumen';
    return function_exists($fn) ? $fn(max(1, min(400, $dias))) : null;
}

/** Versión del CMS (archivo VERSION que viene con el código). */
function cms_version_base(): string
{
    $f = __DIR__ . '/VERSION';
    return is_file($f) ? trim((string) file_get_contents($f)) : '';
}
