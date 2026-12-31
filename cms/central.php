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
 *   copia      → devuelve un zip con lo cargado en el sitio (cms/data, cms/uploads y config copia_extra). Ver copia.php.
 *   numeros    → guarda la publicidad y los buscadores de ESTE sitio, ya filtrados y listos para mostrar (campo "datos" del
 *                POST, un JSON en texto; el pase lleva h = sha256 de ese texto, así la firma cubre también los datos).
 *                Se ven en Estadísticas → Publicidad y buscadores. Sin cuentas, se borra lo guardado.
 *   marca      → módulo Marca: leer, probar, publicar o quitar la marca (campo "datos" y h, igual que numeros).
 *   notas      → notas sobre el sistema: verlas o contestarlas (campo "datos" y h, igual que numeros). Ver notas-sistema.php.
 *   entrar     → (GET ?pase=…, desde el navegador) abre el panel del CMS sin clave. El pase lleva e (mail) y p
 *                ("dueno" = Admin principal, si no Admin de contenidos). Si la persona no está en users.json se la
 *                suma (sin clave propia: solo entra desde Site Control). Redirige a /cms/.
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
    if (!in_array($p['a'] ?? '', ['estado', 'actualizar', 'modulo', 'entrar', 'copia', 'desactivar', 'numeros', 'marca', 'notas', 'visitas'], true)) return [false, 'acción desconocida'];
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

$conf = cms_config();
$secreto = (string) ($conf['central_secreto'] ?? '');
$miSitio = (string) ($conf['central_id'] ?? '');
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

/* Entrar al panel desde Site Control: GET ?pase=… en el navegador de la persona. */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['pase'])) {
    $error = function (string $motivo): void {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>No se pudo entrar</title><body style="font-family:sans-serif;max-width:32rem;margin:4rem auto">'
            . '<h1>No se pudo entrar</h1><p>' . htmlspecialchars($motivo) . '.</p><p>Volvé a Site Control y tocá otra vez <b>Entrar al Panel</b>.</p>';
        exit;
    };
    if (strlen($secreto) < 32 || $miSitio === '') $error('Este sitio todavía no está conectado a Site Control');
    [$ok, $r] = central_verificar((string) $_GET['pase'], $secreto, $miSitio, time());
    if (!$ok) { central_log("entrar rechazado ($r) IP $ip"); $error($r === 'pase vencido' ? 'El pase venció' : 'El pase no es válido'); }
    $p = $r;
    if ($p['a'] !== 'entrar') $error('El pase no es para entrar');
    $mail = strtolower(trim((string) ($p['e'] ?? '')));
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) $error('El pase no trae un mail válido');
    if (!central_usar($p['n'], (int) $p['x'])) $error('Ese pase ya se usó');
    $rol = ($p['p'] ?? '') === 'dueno' ? 'super' : 'editor';
    $users = cms_users();
    if (!isset($users[$mail])) {
        // Sin clave propia: una al azar que nadie conoce (solo se entra desde Site Control).
        $users[$mail] = ['role' => $rol, 'hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), 'central' => true];
        cms_save_users($users);
    } elseif (!empty($users[$mail]['central']) && ($users[$mail]['role'] ?? '') !== $rol) {
        $users[$mail]['role'] = $rol;
        cms_save_users($users);
    }
    cms_session();
    session_regenerate_id(true);
    $_SESSION['user'] = $mail;
    $_SESSION['desde_central'] = true; /* el Panel muestra "Volver a Site Control" */
    central_log("entró $mail desde Site Control (IP $ip)");
    header('Cache-Control: no-store');
    header('Location: ./');
    http_response_code(303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') central_out(405, ['ok' => false, 'error' => 'Solo POST']);
if (strlen($secreto) < 32 || $miSitio === '') central_out(503, ['ok' => false, 'error' => 'acceso central apagado en este sitio']);

$in = json_decode((string) file_get_contents('php://input'), true);
[$ok, $r] = central_verificar(is_array($in) ? (string) ($in['pase'] ?? '') : '', $secreto, $miSitio, time());
if (!$ok) { central_log("rechazado ($r) IP $ip"); central_out(403, ['ok' => false, 'error' => $r]); }
$p = $r;
if ($p['a'] === 'entrar') central_out(400, ['ok' => false, 'error' => 'entrar se hace desde el navegador (GET ?pase=)']);
if (!central_usar($p['n'], (int) $p['x'])) central_out(403, ['ok' => false, 'error' => 'pase ya usado']);

require_once __DIR__ . '/updater.php';
try {
    switch ($p['a']) {
        case 'estado':
            $nueva = null;
            if ((string) ($conf['update_repo'] ?? '') === '') $nueva = ['available' => false, 'modo' => 'repo'];  // se actualiza desde el repo del sitio
            else try { $nueva = cms_update_check_guardado(); } catch (Throwable $e) { $nueva = ['error' => $e->getMessage()]; }
            central_out(200, ['ok' => true, 'sitio' => $miSitio, 'nombre' => (string) ($conf['site_name'] ?? ''), 'version' => cms_version_base(),
                'commit' => cms_version(), 'actualizacion' => $nueva, 'modulos' => cms_modulos_estado(), 'propios' => cms_modulos_propios(),
                'resumenes' => array_filter(['estadisticas' => cms_modulo_resumen('estadisticas', 7), 'robots' => cms_modulo_resumen('robots', 7)])]);
        case 'actualizar':
            @set_time_limit(180);
            $res = cms_update_apply(null);
            central_log('actualizado a ' . ($res['version']['sha'] ?? '?') . " desde Site Control (IP $ip)");
            central_out(200, ['ok' => true, 'resultado' => $res, 'version' => cms_version_base()]);
        case 'copia':
            @set_time_limit(180);
            require_once __DIR__ . '/copia.php';
            $tmp = (string) tempnam(sys_get_temp_dir(), 'cmscopia');
            register_shutdown_function(static function () use ($tmp): void { @unlink($tmp); });
            $res = cms_copia_armar($tmp, $conf);
            clearstatcache();
            central_log("copia de {$res['archivos']} archivos para Site Control (IP $ip)");
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/zip');
            header('Content-Length: ' . filesize($tmp));
            header('X-Copia-Archivos: ' . $res['archivos']);
            header('X-Copia-Sha256: ' . hash_file('sha256', $tmp));
            readfile($tmp);
            exit;
        case 'desactivar':
            // Site Control sacó a esta persona del sitio (o la desactivó): se borra su usuario si lo creó Site Control.
            // Su sesión deja de valer al instante (cms_user() lee la lista en cada pedido). Los usuarios propios del sitio no se tocan.
            $mail = strtolower(trim((string) ($p['e'] ?? '')));
            if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) central_out(400, ['ok' => false, 'error' => 'falta un mail válido']);
            $users = cms_users();
            $borrado = false;
            if (isset($users[$mail]) && !empty($users[$mail]['central'])) {
                unset($users[$mail]);
                cms_save_users($users);
                $borrado = true;
            }
            central_log(($borrado ? "desactivado $mail" : "desactivar $mail: no tenía usuario de Site Control") . " (IP $ip)");
            central_out(200, ['ok' => true, 'borrado' => $borrado, 'propio' => isset($users[$mail])]);
        case 'numeros':
            require_once __DIR__ . '/modulos/estadisticas/numeros.php';
            $texto = is_string($in['datos'] ?? null) ? $in['datos'] : '';
            if ($texto === '' || strlen($texto) > 1000000) central_out(400, ['ok' => false, 'error' => 'faltan los números o son demasiados']);
            if (!hash_equals(hash('sha256', $texto), (string) ($p['h'] ?? ''))) central_out(403, ['ok' => false, 'error' => 'los números no son los que se firmaron']);
            $res = cms_numeros_guardar($texto);
            central_log("números: $res (IP $ip)");
            central_out(200, ['ok' => true, 'resultado' => $res]);
        case 'visitas':
            // Solo totales por día, para la tabla de Números de Site Control. No escribe nada ni manda datos de personas.
            if (!cms_modulo_instalado('estadisticas')) central_out(409, ['ok' => false, 'error' => 'falta instalar el módulo Estadísticas en este sitio']);
            require_once __DIR__ . '/modulos/comun.php';
            require_once __DIR__ . '/modulos/estadisticas/motor.php';
            central_out(200, ['ok' => true] + cms_est_por_dia());
        case 'marca':
            if (!cms_modulo_instalado('marca')) central_out(409, ['ok' => false, 'error' => 'falta instalar el módulo Marca en este sitio']);
            require_once __DIR__ . '/modulos/marca/marca.php';
            $texto = is_string($in['datos'] ?? null) ? $in['datos'] : '';
            if ($texto === '' || strlen($texto) > 1300000) central_out(400, ['ok' => false, 'error' => 'falta la marca o es demasiado pesada']);
            if (!hash_equals(hash('sha256', $texto), (string) ($p['h'] ?? ''))) central_out(403, ['ok' => false, 'error' => 'la marca no es la que se firmó']);
            $res = cms_marca_central($texto);
            if (!isset($res['pares'])) central_log('marca: ' . (isset($res['llave']) ? 'prueba' : ($res['publicada'] !== '' ? "publicada {$res['publicada']}" : 'quitada')) . " (IP $ip)");
            central_out(200, ['ok' => true] + $res);
        case 'notas':
            require_once __DIR__ . '/notas-sistema.php';
            $texto = is_string($in['datos'] ?? null) ? $in['datos'] : '';
            if ($texto === '' || strlen($texto) > 20000) central_out(400, ['ok' => false, 'error' => 'falta el pedido']);
            if (!hash_equals(hash('sha256', $texto), (string) ($p['h'] ?? ''))) central_out(403, ['ok' => false, 'error' => 'el pedido no es el que se firmó']);
            try { central_out(200, ['ok' => true] + cms_notas_central($texto)); }
            catch (InvalidArgumentException $e) { central_out(422, ['ok' => false, 'error' => $e->getMessage()]); }
        case 'modulo':
            $id = (string) ($p['m'] ?? '');
            $res = cms_modulo_cambiar($id, ($p['i'] ?? false) === true, 'Site Control');
            central_log(($p['i'] ?? false) === true ? "instalado $id" : "desinstalado $id" . " desde Site Control (IP $ip)");
            central_out(200, ['ok' => true] + $res);
    }
} catch (Throwable $e) {
    central_out(500, ['ok' => false, 'error' => $e->getMessage()]);
}
