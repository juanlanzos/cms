<?php
/*
 * Datos de afuera: Google Search Console, Bing Webmaster y archivos CSV.
 * Todo termina en la tabla "metricas" (un número por día, fuente y métrica).
 */

require_once __DIR__ . '/base.php';
require_once __DIR__ . '/red.php';
require_once __DIR__ . '/verificar.php';

function guardar_metrica(string $fecha, string $fuente, string $metrica, $valor): void
{
    if ($valor === null || $valor === '' || !is_numeric($valor)) return;
    db()->prepare('INSERT INTO metricas (fecha, fuente, metrica, valor) VALUES (?,?,?,?)
                   ON CONFLICT(fecha, fuente, metrica) DO UPDATE SET valor = excluded.valor')
        ->execute([$fecha, $fuente, $metrica, (float)$valor]);
}

/* ------------------------------------------------------------ Google Search Console */

function b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function gsc_token(): string
{
    $cred = json_decode((string)ajuste('gsc_json', ''), true);
    if (!$cred || empty($cred['client_email']) || empty($cred['private_key'])) {
        throw new RuntimeException('Falta la llave de Google (archivo JSON) en Ajustes.');
    }
    $ahora = time();
    $cab = b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $datos = b64url(json_encode([
        'iss' => $cred['client_email'],
        'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $ahora, 'exp' => $ahora + 3600,
    ]));
    if (!openssl_sign("$cab.$datos", $firma, $cred['private_key'], 'sha256WithRSAEncryption')) {
        throw new RuntimeException('La llave de Google no es válida.');
    }
    $r = pedir_url('POST', 'https://oauth2.googleapis.com/token', http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion' => "$cab.$datos." . b64url($firma),
    ]), ['Content-Type: application/x-www-form-urlencoded']);
    $j = json_decode($r['cuerpo'], true);
    if (empty($j['access_token'])) throw new RuntimeException('Google no aceptó la llave: ' . ($j['error_description'] ?? $r['error'] ?: $r['codigo']));
    return $j['access_token'];
}

function gsc_consulta(string $token, array $cuerpo): array
{
    $sitio = ajuste('gsc_sitio', 'sc-domain:' . sitio_dominio());
    $url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($sitio) . '/searchAnalytics/query';
    $r = pedir_url('POST', $url, json_encode($cuerpo), ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], 40);
    $j = json_decode($r['cuerpo'], true);
    if ($r['codigo'] !== 200) {
        $msg = $j['error']['message'] ?? ('código ' . $r['codigo']);
        if ($r['codigo'] === 403) $msg = 'Google dice que esta llave no tiene permiso sobre ' . $sitio . '. Falta agregar el correo de la llave como usuario en Search Console.';
        throw new RuntimeException($msg);
    }
    return $j['rows'] ?? [];
}

function sincronizar_gsc(): string
{
    $token = gsc_token();
    $ultima = ajuste('gsc_ultima_fecha');
    $desde = $ultima ? date('Y-m-d', strtotime("$ultima -5 days")) : date('Y-m-d', strtotime('-16 months'));
    $hasta = date('Y-m-d');
    $base = ['startDate' => $desde, 'endDate' => $hasta, 'dataState' => 'all'];

    $filas = gsc_consulta($token, $base + ['dimensions' => ['date'], 'rowLimit' => 25000]);
    foreach ($filas as $f) {
        $d = $f['keys'][0];
        guardar_metrica($d, 'google', 'clics', $f['clicks']);
        guardar_metrica($d, 'google', 'impresiones', $f['impressions']);
        guardar_metrica($d, 'google', 'posicion', round($f['position'], 2));
        guardar_metrica($d, 'google', 'ctr', round($f['ctr'] * 100, 2));
    }
    // Por página (para poder filtrar por sección o tipo de página)
    $inicio = 0;
    $n = 0;
    do {
        $pag = gsc_consulta($token, $base + ['dimensions' => ['date', 'page'], 'rowLimit' => 25000, 'startRow' => $inicio]);
        $st = db()->prepare('INSERT INTO metricas_pagina (fecha, fuente, ruta, clics, impresiones, posicion) VALUES (?,?,?,?,?,?)
                             ON CONFLICT(fecha, fuente, ruta) DO UPDATE SET clics = excluded.clics, impresiones = excluded.impresiones, posicion = excluded.posicion');
        db()->beginTransaction();
        foreach ($pag as $f) {
            $st->execute([$f['keys'][0], 'google', normalizar_ruta($f['keys'][1]), $f['clicks'], $f['impressions'], round($f['position'], 2)]);
        }
        db()->commit();
        $n += count($pag);
        $inicio += 25000;
    } while (count($pag) === 25000 && $inicio < 200000);

    if ($filas) guardar_ajuste('gsc_ultima_fecha', max(array_map(fn($f) => $f['keys'][0], $filas)));
    return 'Search Console: ' . count($filas) . ' días actualizados.';
}

/* ------------------------------------------------------------ Bing Webmaster */

function bing_fecha(string $s): ?string
{
    if (preg_match('#/Date\((-?\d+)#', $s, $m)) return gmdate('Y-m-d', intdiv((int)$m[1], 1000));
    $t = strtotime($s);
    return $t ? date('Y-m-d', $t) : null;
}

function bing_pedir(string $metodo_api): array
{
    $clave = ajuste('bing_clave', '');
    if (!$clave) throw new RuntimeException('Falta la clave de Bing en Ajustes.');
    $sitio = ajuste('bing_sitio', 'https://' . sitio_dominio() . '/');
    $url = 'https://ssl.bing.com/webmaster/api.svc/json/' . $metodo_api . '?siteUrl=' . rawurlencode($sitio) . '&apikey=' . rawurlencode($clave);
    $r = pedir_url('GET', $url, null, ['Accept: application/json'], 40);
    $j = json_decode($r['cuerpo'], true);
    if ($r['codigo'] === 0) throw new RuntimeException('No se pudo conectar con Bing (' . $r['error'] . '). Se reintenta solo.');
    if ($r['codigo'] === 401 || $r['codigo'] === 403) throw new RuntimeException('Bing no aceptó la clave de API: revisala en Ajustes.');
    if ($r['codigo'] !== 200) throw new RuntimeException('Bing respondió ' . $r['codigo'] . ': ' . ($j['Message'] ?? substr($r['cuerpo'], 0, 160)));
    return $j['d'] ?? [];
}

function sincronizar_bing(): string
{
    $filas = bing_pedir('GetRankAndTrafficStats');
    foreach ($filas as $f) {
        $d = bing_fecha((string)($f['Date'] ?? ''));
        if (!$d) continue;
        guardar_metrica($d, 'bing', 'clics', $f['Clicks'] ?? null);
        guardar_metrica($d, 'bing', 'impresiones', $f['Impressions'] ?? null);
        if (!empty($f['Impressions'])) guardar_metrica($d, 'bing', 'ctr', round(100 * ($f['Clicks'] ?? 0) / $f['Impressions'], 2));
    }
    // Posición promedio: Bing la da por búsqueda; la promediamos por día según impresiones.
    try {
        $pos = [];
        foreach (bing_pedir('GetQueryStats') as $q) {
            $d = bing_fecha((string)($q['Date'] ?? ''));
            $imp = (float)($q['Impressions'] ?? 0);
            $p = (float)($q['AvgImpressionPosition'] ?? 0);
            if (!$d || $imp <= 0 || $p <= 0) continue;
            $pos[$d][0] = ($pos[$d][0] ?? 0) + $p * $imp;
            $pos[$d][1] = ($pos[$d][1] ?? 0) + $imp;
        }
        foreach ($pos as $d => [$suma, $imp]) guardar_metrica($d, 'bing', 'posicion', round($suma / $imp, 2));
    } catch (Throwable $e) { /* sin posición no es grave */ }
    // Por página (Bing lo da agrupado por semana: se guarda en la fecha que informa)
    try {
        $st = db()->prepare('INSERT INTO metricas_pagina (fecha, fuente, ruta, clics, impresiones, posicion) VALUES (?,?,?,?,?,?)
                             ON CONFLICT(fecha, fuente, ruta) DO UPDATE SET clics = excluded.clics, impresiones = excluded.impresiones, posicion = excluded.posicion');
        foreach (bing_pedir('GetPageStats') as $pg) {
            $d = bing_fecha((string)($pg['Date'] ?? ''));
            $url = (string)($pg['Query'] ?? '');
            if (!$d || $url === '') continue;
            $st->execute([$d, 'bing', normalizar_ruta($url), (float)($pg['Clicks'] ?? 0), (float)($pg['Impressions'] ?? 0), ($pg['AvgImpressionPosition'] ?? 0) > 0 ? round((float)$pg['AvgImpressionPosition'], 2) : null]);
        }
    } catch (Throwable $e) { /* sin datos por página no es grave */ }
    return 'Bing: ' . count($filas) . ' días actualizados.';
}

/* ------------------------------------------------------------ Actualización automática */

function sincronizar(bool $forzar = false): array
{
    $mensajes = [];
    $cada = 6 * 3600;
    foreach (['gsc' => 'gsc_json', 'bing' => 'bing_clave'] as $fuente => $clave) {
        if (!ajuste($clave)) continue;
        $ultima = (int)ajuste("sinc_$fuente", 0);
        if (!$forzar && time() - $ultima < $cada) continue;
        try {
            $mensajes[] = $fuente === 'gsc' ? sincronizar_gsc() : sincronizar_bing();
            guardar_ajuste("error_$fuente", null);
        } catch (Throwable $e) {
            $mensajes[] = ($fuente === 'gsc' ? 'Search Console' : 'Bing') . ': ' . $e->getMessage();
            guardar_ajuste("error_$fuente", $e->getMessage());
        }
        guardar_ajuste("sinc_$fuente", (string)time());
    }
    $v = verificar_pendientes();
    if ($v) $mensajes[] = "Se comprobaron $v robots nuevos.";
    return $mensajes;
}

/* ------------------------------------------------------------ Importar CSV */

function slug_metrica(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
    $sinonimos = [
        'clics' => '/^(clics|clicks|clic|click)$/', 'impresiones' => '/^(impresiones|impressions)$/',
        'posicion' => '/^(posicion|position|avg\.? position|average position|posicion media|posicion promedio)$/',
        'ctr' => '/^ctr$/', 'citas' => '/citation|citas|citad|cited/',
        'sesiones' => '/^(sesiones|sessions)$/', 'usuarios' => '/^(usuarios|users|active users|usuarios activos)$/',
    ];
    foreach ($sinonimos as $k => $p) if (preg_match($p, $s)) return $k;
    return trim(preg_replace('/[^a-z0-9]+/', '_', $s), '_');
}

function leer_fecha(string $s, string $orden): ?string
{
    $s = trim($s);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{2,4})/', $s, $m)) {
        [$a, $b, $y] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        if ($y < 100) $y += 2000;
        [$d, $mes] = $orden === 'mdy' ? [$b, $a] : [$a, $b];
        return checkdate($mes, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mes, $d) : null;
    }
    if (preg_match('/^\d{8}$/', $s)) return substr($s, 0, 4) . '-' . substr($s, 4, 2) . '-' . substr($s, 6, 2);
    $t = strtotime($s);
    return $t ? date('Y-m-d', $t) : null;
}

function importar_csv(string $texto, string $fuente): array
{
    $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);
    $lineas = preg_split('/\r\n|\n|\r/', trim($texto));
    $primera = $lineas[0] ?? '';
    $sep = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : (str_contains($primera, "\t") ? "\t" : ',');
    $filas = array_map(fn($l) => str_getcsv($l, $sep), array_filter($lineas, 'strlen'));
    // Buscar la fila de títulos (la que tiene una columna de fecha)
    $titulos = null;
    while ($filas) {
        $f = array_shift($filas);
        foreach ($f as $i => $t) {
            if (preg_match('/^(fecha|date|dia|día|day|fechas)$/i', trim($t))) { $titulos = $f; $col_fecha = $i; break 2; }
        }
    }
    if (!$titulos) throw new RuntimeException('No encontré una columna "Fecha" (o "Date") en el archivo.');
    // ¿Las fechas vienen día/mes o mes/día?
    $orden = 'dmy';
    foreach ($filas as $f) {
        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-]/', $f[$col_fecha] ?? '', $m)) {
            if ((int)$m[2] > 12) { $orden = 'mdy'; break; }
            if ((int)$m[1] > 12) { $orden = 'dmy'; break; }
        }
    }
    $columnas = [];
    foreach ($titulos as $i => $t) if ($i !== $col_fecha && trim($t) !== '') $columnas[$i] = slug_metrica($t);
    $dias = 0;
    db()->beginTransaction();
    foreach ($filas as $f) {
        $d = leer_fecha($f[$col_fecha] ?? '', $orden);
        if (!$d) continue;
        $algo = false;
        foreach ($columnas as $i => $met) {
            $v = trim((string)($f[$i] ?? ''));
            $v = str_replace(['%', ' '], '', $v);
            if ($sep === ';') $v = str_replace(['.', ','], ['', '.'], $v); else $v = str_replace(',', '', $v);
            if (is_numeric($v)) { guardar_metrica($d, $fuente, $met, $v); $algo = true; }
        }
        if ($algo) $dias++;
    }
    db()->commit();
    return ['dias' => $dias, 'metricas' => array_values(array_unique($columnas))];
}
