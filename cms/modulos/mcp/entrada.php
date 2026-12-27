<?php
declare(strict_types=1);
/**
 * Entrada de las IA (OAuth 2.1, lo que piden Claude y ChatGPT): la IA manda a la persona a una página de este sitio, la
 * persona pega ahí su código y la IA recibe una llave que dura una hora y se renueva sola. Así el código nunca queda
 * guardado en la IA ni va en una dirección.
 *
 *  - Solo se devuelve la llave a direcciones conocidas (CMS_MCP_DESTINOS, más config 'mcp_destinos') o a programas de la
 *    propia computadora (localhost). Una página trucha no puede pedirla aunque la persona ponga el código.
 *  - Registro automático (DCR) sin guardar nada: el client_id es la propia lista de direcciones, firmada.
 *  - Client ID Metadata Documents: el client_id es una dirección https de un dominio conocido. No hace falta bajarla:
 *    la lista de destinos es más estricta que lo que diría ese archivo.
 */
require_once __DIR__ . '/conexiones.php';

/** Adónde puede volver cada IA. Lo que termina en "/" acepta cualquier cosa después. */
const CMS_MCP_DESTINOS = [
    'https://claude.ai/api/mcp/auth_callback' => 'Claude',
    'https://claude.com/api/mcp/auth_callback' => 'Claude',
    'https://chatgpt.com/connector_platform_oauth_redirect' => 'ChatGPT',
    'https://chatgpt.com/connector/oauth/' => 'ChatGPT',
    'https://platform.openai.com/apps-manage/oauth' => 'OpenAI',
];

function cms_mcp_destinos(): array
{
    $o = CMS_MCP_DESTINOS;
    foreach ((array) (cms_config()['mcp_destinos'] ?? []) as $u => $n) if (str_starts_with((string) $u, 'https://')) $o[(string) $u] = (string) $n;
    return $o;
}

/** Nombre de la IA dueña de esa dirección de vuelta, o '' si no se acepta. */
function cms_mcp_destino(string $uri): string
{
    if (strlen($uri) > 500 || preg_match('/[\s"\'<>\\\\#]|\.\.|%2e/i', $uri)) return '';
    foreach (cms_mcp_destinos() as $d => $nombre) {
        if ($uri === $d || (str_ends_with($d, '/') && str_starts_with($uri, $d))) return $nombre;
    }
    return preg_match('#^http://(localhost|127\.0\.0\.1|\[::1\])(:\d{1,5})?(/[^?]*)?$#', $uri) ? 'un programa de esta computadora' : '';
}

function cms_mcp_b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

/** client_id para una lista de direcciones, firmado. */
function cms_mcp_cliente_nuevo(array $uris): string
{
    $firma = cms_mcp_cambiar(fn(array &$d) => $d['firma']);
    $c = cms_mcp_b64((string) json_encode(array_values($uris), JSON_UNESCAPED_SLASHES));
    return 'c.' . $c . '.' . cms_mcp_b64(hash_hmac('sha256', 'cliente.' . $c, $firma, true));
}

/** ¿Ese client_id puede volver a esa dirección? */
function cms_mcp_cliente_ok(string $cliente, string $uri): bool
{
    if (cms_mcp_destino($uri) === '' || strlen($cliente) > 4000) return false;
    if (str_starts_with($cliente, 'https://')) {
        $h = strtolower((string) parse_url($cliente, PHP_URL_HOST));
        foreach (array_keys(cms_mcp_destinos()) as $d) if ($h !== '' && $h === parse_url($d, PHP_URL_HOST)) return true;
        return false;
    }
    $p = explode('.', $cliente);
    $firma = cms_mcp_leer()['firma'];
    if (count($p) !== 3 || $p[0] !== 'c' || $firma === '' || !hash_equals(cms_mcp_b64(hash_hmac('sha256', 'cliente.' . $p[1], $firma, true)), $p[2])) return false;
    $uris = json_decode((string) base64_decode(strtr($p[1], '-_', '+/')), true) ?: [];
    /* en la propia computadora el puerto cambia cada vez (RFC 8252) */
    $sinPuerto = fn(string $u) => (string) preg_replace('#^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d+#', '$1', $u);
    foreach ($uris as $u) if ($u === $uri || (str_starts_with($uri, 'http://') && $sinPuerto((string) $u) === $sinPuerto($uri))) return true;
    return false;
}

function cms_mcp_json(array $d, int $code = 200, array $cab = []): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    foreach ($cab as $c) header($c);
    echo json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function cms_mcp_oauth_error(string $error, string $texto, int $code = 400): void
{
    cms_mcp_json(['error' => $error, 'error_description' => $texto], $code);
}

function cms_mcp_doc_recurso(): array
{
    $u = cms_mcp_direccion();
    return ['resource' => $u, 'authorization_servers' => [$u], 'scopes_supported' => ['sitio', 'offline_access'], 'bearer_methods_supported' => ['header'],
        'resource_name' => (string) cms_config()['site_name']];
}

function cms_mcp_doc_servidor(): array
{
    $u = cms_mcp_direccion();
    return ['issuer' => $u, 'authorization_endpoint' => $u . '?paso=entrar', 'token_endpoint' => $u . '?paso=llave', 'registration_endpoint' => $u . '?paso=registro',
        'response_types_supported' => ['code'], 'response_modes_supported' => ['query'], 'grant_types_supported' => ['authorization_code', 'refresh_token'],
        'token_endpoint_auth_methods_supported' => ['none'], 'code_challenge_methods_supported' => ['S256'], 'scopes_supported' => ['sitio', 'offline_access'],
        'client_id_metadata_document_supported' => true, 'authorization_response_iss_parameter_supported' => true];
}

function cms_mcp_registro_cliente(): void
{
    $in = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
    $uris = array_values(array_filter(array_slice(array_map(fn($u) => is_string($u) ? $u : '', (array) ($in['redirect_uris'] ?? [])), 0, 10), fn($u) => cms_mcp_destino($u) !== ''));
    if (!$uris) cms_mcp_oauth_error('invalid_redirect_uri', 'Esa aplicación no está en la lista de las que se pueden conectar a este sitio');
    cms_mcp_json(['client_id' => cms_mcp_cliente_nuevo($uris), 'client_id_issued_at' => time(), 'client_name' => mb_substr((string) ($in['client_name'] ?? 'IA'), 0, 80),
        'redirect_uris' => $uris, 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'token_endpoint_auth_method' => 'none'], 201);
}

/** Página donde la persona pega el código. */
function cms_mcp_pagina_entrar(): void
{
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=utf-8');
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $q = [];
    foreach (['response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'resource', 'scope'] as $k) {
        $v = ($post ? $_POST : $_GET)[$k] ?? '';
        $q[$k] = is_string($v) ? $v : '';
    }
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $sitio = (string) cms_config()['site_name'];
    $marco = function (string $cuerpo, int $code = 200) use ($e, $sitio): void {
        http_response_code($code);
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Conectar una IA · ' . $e($sitio) . '</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:16px;background:#f7f3ea;color:#0e1726;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}'
            . 'main{background:#fff;border:1px solid #e6e1d5;border-radius:16px;padding:28px;max-width:440px;width:100%;box-shadow:0 8px 24px -12px rgba(14,23,38,.2)}h1{font-size:21px;line-height:1.25;margin:0 0 10px}p{margin:0 0 14px}label{display:block;font-weight:600;margin:18px 0 6px}'
            . 'input{width:100%;padding:12px;border:1px solid #8a94a3;border-radius:12px;font:inherit}input:focus,button:focus{outline:3px solid #9fd0f0;outline-offset:1px}button{margin-top:16px;width:100%;padding:13px;border:0;border-radius:12px;background:#0067a8;color:#fff;font:inherit;font-weight:700;cursor:pointer}'
            . '.chico{font-size:14px;color:#4c5666}.mal{background:#fdeeee;color:#a11d1f;padding:10px 12px;border-radius:12px}</style></head><body><main>' . $cuerpo . '</main></body></html>';
        exit;
    };
    /* si la dirección de vuelta no es de una IA conocida no se vuelve ahí: se avisa acá */
    if (!cms_mcp_cliente_ok($q['client_id'], $q['redirect_uri'])) {
        $marco('<h1>No se puede conectar</h1><p>El pedido no viene de una IA conocida por este sitio. Volvé a la IA y empezá la conexión de nuevo.</p>', 400);
    }
    $volver = function (array $p) use ($q): void {
        $p += ['iss' => cms_mcp_direccion()] + ($q['state'] !== '' ? ['state' => $q['state']] : []);
        header('Location: ' . $q['redirect_uri'] . (str_contains($q['redirect_uri'], '?') ? '&' : '?') . http_build_query($p), true, 302);
        exit;
    };
    if ($q['response_type'] !== 'code') $volver(['error' => 'unsupported_response_type']);
    if ($q['code_challenge_method'] !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $q['code_challenge'])) $volver(['error' => 'invalid_request', 'error_description' => 'Falta PKCE S256']);
    if ($q['resource'] !== '' && rtrim($q['resource'], '/') !== cms_mcp_direccion()) $volver(['error' => 'invalid_target']);

    $error = '';
    if ($post) {
        $espera = cms_login_espera('mcp');
        $con = $espera === 0 ? cms_mcp_por_codigo(is_string($_POST['codigo'] ?? null) ? $_POST['codigo'] : '') : null;
        if ($con) {
            cms_login_anotar('mcp', true);
            $pase = bin2hex(random_bytes(32));
            cms_mcp_cambiar(function (array &$d) use ($pase, $con, $q) {
                $d['llaves'][cms_mcp_huella($pase)] = ['tipo' => 'pase', 'con' => $con['id'], 'vence' => time() + 120, 'cliente' => cms_mcp_huella($q['client_id']),
                    'vuelta' => $q['redirect_uri'], 'reto' => $q['code_challenge']];
            });
            cms_mcp_anotar($con, 'conectar', cms_mcp_destino($q['redirect_uri']), 'listo');
            $volver(['code' => $pase]);
        }
        if ($espera === 0) cms_login_anotar('mcp', false);
        $error = $espera > 0 ? 'Demasiados intentos. Esperá ' . (int) ceil($espera / 60) . ' min y probá de nuevo.' : 'Ese código no sirve. Fijate que esté entero, o creá otro en el panel del sitio.';
    }
    $ia = cms_mcp_destino($q['redirect_uri']);
    $ocultos = '';
    foreach ($q as $k => $v) $ocultos .= '<input type="hidden" name="' . $k . '" value="' . $e($v) . '">';
    $marco('<h1>Conectar ' . $e($ia) . ' con ' . $e($sitio) . '</h1><p>Va a poder manejar este sitio con los permisos que elegiste al crear el código.</p>'
        . ($error !== '' ? '<p class="mal" role="alert">' . $e($error) . '</p>' : '')
        . '<form method="post" action="?paso=entrar" autocomplete="off">' . $ocultos
        . '<label for="codigo">Código de conexión</label><input id="codigo" name="codigo" type="password" required autofocus placeholder="habi_…" autocomplete="off" spellcheck="false"><button type="submit">Conectar</button></form>'
        . '<p class="chico" style="margin:16px 0 0">El código se crea en el panel del sitio, en Conectar una IA. Seguí solo si esta conexión la empezaste vos. Al terminar volvés a <b>' . $e((string) parse_url($q['redirect_uri'], PHP_URL_HOST)) . '</b>.</p>', $error !== '' ? 403 : 200);
}

/** Cambia el pase (o la renovación) por una llave de una hora. */
function cms_mcp_dar_llave(): void
{
    $p = fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    $tipo = $p('grant_type');
    if (!in_array($tipo, ['authorization_code', 'refresh_token'], true)) cms_mcp_oauth_error('unsupported_grant_type', 'Tipo de pedido no aceptado');
    if ($p('resource') !== '' && rtrim($p('resource'), '/') !== cms_mcp_direccion()) cms_mcp_oauth_error('invalid_target', 'Esa llave es para otro sitio');
    $acceso = bin2hex(random_bytes(32));
    $renovar = bin2hex(random_bytes(32));
    $ok = cms_mcp_cambiar(function (array &$d) use ($p, $tipo, $acceso, $renovar): bool {
        $h = cms_mcp_huella($p($tipo === 'authorization_code' ? 'code' : 'refresh_token'));
        $k = $d['llaves'][$h] ?? null;
        if (!$k || (int) $k['vence'] <= time() || $k['tipo'] !== ($tipo === 'authorization_code' ? 'pase' : 'renovar')) return false;
        if ($k['cliente'] !== cms_mcp_huella($p('client_id')) || !cms_mcp_vigente($d, (string) $k['con'])) return false;
        if ($tipo === 'authorization_code') {
            unset($d['llaves'][$h]);   // sirve una sola vez, también si lo demás no coincide
            if ($k['vuelta'] !== $p('redirect_uri') || !hash_equals($k['reto'], cms_mcp_b64(hash('sha256', $p('code_verifier'), true)))) return false;
        } else {
            /* la renovación usada vale un minuto más, por si la respuesta se perdió en el camino */
            $d['llaves'][$h]['vence'] = min((int) $k['vence'], time() + 60);
        }
        $base = ['con' => $k['con'], 'cliente' => $k['cliente']];
        $d['llaves'][cms_mcp_huella($acceso)] = $base + ['tipo' => 'acceso', 'vence' => time() + CMS_MCP_ACCESO_SEG];
        $d['llaves'][cms_mcp_huella($renovar)] = $base + ['tipo' => 'renovar', 'vence' => time() + CMS_MCP_RENOVAR_SEG];
        return true;
    });
    if (!$ok) cms_mcp_oauth_error('invalid_grant', 'La conexión venció o se cambió el código: hay que conectar de nuevo');
    cms_mcp_json(['access_token' => $acceso, 'token_type' => 'Bearer', 'expires_in' => CMS_MCP_ACCESO_SEG, 'refresh_token' => $renovar, 'scope' => 'sitio offline_access']);
}
