<?php
declare(strict_types=1);
/**
 * Site Control → este sitio (sin pasar por el panel). POST con JSON { "pase": "<contenido>.<firma>" }.
 *
 * Mismo formato de pase que las tiendas (habi-core lib/auth/central.ts y Site Control lib/pase.ts):
 *   contenido = base64url(JSON), firma = base64url(HMAC-SHA256(secreto, "central." + contenido)).
 * El JSON lleva: a (acción), d (id del sitio: central_id de config.php), x (vence, segundos Unix, hasta 90 s),
 * n (número al azar; cada pase sirve una sola vez) y, para "modulo", m (id) e i (true = instalar, false = desinstalar).
 *
 * Acciones:
 *   estado     → versión del CMS (VERSION y commit), si hay una nueva en GitHub y los módulos.
 *   actualizar → baja la última versión del CMS (igual que el botón ⟳ Actualizar del panel).
 *   modulo     → instala o desinstala un módulo.
 *
 * El secreto va en config.php del servidor (central_secreto, 32 caracteres o más), NUNCA en el repositorio ni por
 * chat. Sin secreto, todo esto queda apagado (responde 503).
 */
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function central_out(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function central_b64url_decode(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

function central_firmar(string $contenido, string $secreto): string
{
    return rtrim(strtr(base64_encode(hash_hmac('sha256', 'central.' . $contenido, $secreto, true)), '+/', '-_'), '=');
}

/** Revisa el pase. Devuelve [ok, pase o motivo]. No revisa si ya se usó (eso lo hace central_usar). */
function central_verificar(string $valor, string $secreto, string $miSitio, int $ahora): array
{
    if ($valor === '' || strlen($valor) > 1500 || !preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $valor)) return [false, 'pase mal formado'];
    [$contenido, $firma] = explode('.', $valor, 2);
    if (!hash_equals(central_firmar($contenido, $secreto), $firma)) return [false, 'firma inválida'];
    $p = json_decode(central_b64url_decode($contenido), true);
    if (!is_array($p) || !is_string($p['n'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{16,40}$/', $p['n'])) return [false, 'pase mal formado'];
    if (!in_array($p['a'] ?? '', ['estado', 'actualizar', 'modulo'], true)) return [false, 'acción desconocida'];
    if (($p['d'] ?? '') !== $miSitio) return [false, 'el pase es para otro sitio'];
    $x = $p['x'] ?? null;
    if (!is_int($x) || $x < $ahora || $x > $ahora + 90) return [false, 'pase vencido'];
    return [true, $p];
}

/** Anota el número del pase; si ya estaba, false (cada pase sirve una sola vez). */
function central_usar(string $n, int $vence): bool
{
    $f = cms_data() . '/central-usados.json';
    $fh = fopen($f . '.lock', 'c');
    if ($fh) flock($fh, LOCK_EX);
    try {
        $usados = cms_read_json($f, []);
        $ahora = time();
        $usados = array_filter($usados, fn($v) => (int) $v >= $ahora);
        if (isset($usados[$n])) return false;
        $usados[$n] = $vence;
        cms_write_json($f, $usados);
        return true;
    } finally {
        if ($fh) { flock($fh, LOCK_UN); fclose($fh); }
    }
}

function central_log(string $texto): void
{
    @file_put_contents(cms_data() . '/central.log', date('c') . ' ' . $texto . "\n", FILE_APPEND | LOCK_EX);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') central_out(405, ['ok' => false, 'error' => 'Solo POST']);
$conf = cms_config();
$secreto = (string) ($conf['central_secreto'] ?? '');
$miSitio = (string) ($conf['central_id'] ?? '');
if (strlen($secreto) < 32 || $miSitio === '') central_out(503, ['ok' => false, 'error' => 'acceso central apagado en este sitio']);

$in = json_decode((string) file_get_contents('php://input'), true);
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
[$ok, $r] = central_verificar(is_array($in) ? (string) ($in['pase'] ?? '') : '', $secreto, $miSitio, time());
if (!$ok) { central_log("rechazado ($r) IP $ip"); central_out(403, ['ok' => false, 'error' => $r]); }
$p = $r;
if (!central_usar($p['n'], (int) $p['x'])) central_out(403, ['ok' => false, 'error' => 'pase ya usado']);

require_once __DIR__ . '/updater.php';
try {
    switch ($p['a']) {
        case 'estado':
            $nueva = null;
            if ((string) ($conf['update_repo'] ?? '') === '') $nueva = ['available' => false, 'modo' => 'repo'];  // se actualiza desde el repo del sitio
            else try { $nueva = cms_update_check(); } catch (Throwable $e) { $nueva = ['error' => $e->getMessage()]; }
            central_out(200, ['ok' => true, 'sitio' => $miSitio, 'nombre' => (string) ($conf['site_name'] ?? ''), 'version' => cms_version_base(),
                'commit' => cms_version(), 'actualizacion' => $nueva, 'modulos' => cms_modulos_estado(), 'propios' => cms_modulos_propios(),
                'resumenes' => array_filter(['estadisticas' => cms_modulo_resumen('estadisticas', 7), 'robots' => cms_modulo_resumen('robots', 7)])]);
        case 'actualizar':
            @set_time_limit(180);
            $res = cms_update_apply(null);
            central_log('actualizado a ' . ($res['version']['sha'] ?? '?') . " desde Site Control (IP $ip)");
            central_out(200, ['ok' => true, 'resultado' => $res, 'version' => cms_version_base()]);
        case 'modulo':
            $id = (string) ($p['m'] ?? '');
            $res = cms_modulo_cambiar($id, ($p['i'] ?? false) === true, 'Site Control');
            central_log(($p['i'] ?? false) === true ? "instalado $id" : "desinstalado $id" . " desde Site Control (IP $ip)");
            central_out(200, ['ok' => true] + $res);
    }
} catch (Throwable $e) {
    central_out(500, ['ok' => false, 'error' => $e->getMessage()]);
}
