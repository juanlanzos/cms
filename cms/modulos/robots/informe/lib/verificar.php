<?php
/*
 * Comprobar que un robot es real y no alguien que se hace pasar por él.
 *  - Google, Bing, Apple, Amazon…: se pregunta el nombre del servidor de esa IP
 *    y se confirma que pertenezca a la empresa (y que ese nombre vuelva a la misma IP).
 *  - OpenAI, Anthropic, Perplexity: se compara la IP con la lista oficial que publican.
 */

require_once __DIR__ . '/base.php';
require_once __DIR__ . '/red.php';

function ip_en_rango(string $ip, string $cidr): bool
{
    [$red, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
    $a = @inet_pton($ip);
    $b = @inet_pton($red);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
    $bits = $bits === null ? strlen($a) * 8 : (int)$bits;
    $bytes = intdiv($bits, 8);
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) return false;
    $resto = $bits % 8;
    if ($resto === 0) return true;
    $mascara = chr((0xFF << (8 - $resto)) & 0xFF);
    return ($a[$bytes] & $mascara) === ($b[$bytes] & $mascara);
}

/** Lista oficial de IPs de un robot (se guarda un día para no pedirla cada vez). */
function rangos_oficiales(string $url): ?array
{
    $clave = 'rangos:' . md5($url);
    $guardado = json_decode((string)ajuste($clave, ''), true);
    if ($guardado && time() - $guardado['ts'] < 86400) return $guardado['rangos'];
    $r = pedir_url('GET', $url);
    if ($r['codigo'] === 200 && preg_match_all('#"((?:\d{1,3}\.){3}\d{1,3}(?:/\d{1,2})?|[0-9a-f:]*:[0-9a-f:]+(?:/\d{1,3})?)"#i', $r['cuerpo'], $m)) {
        $rangos = array_values(array_unique($m[1]));
        guardar_ajuste($clave, json_encode(['ts' => time(), 'rangos' => $rangos]));
        return $rangos;
    }
    return $guardado['rangos'] ?? null; // si no se pudo bajar, usamos la última que tengamos
}

function comprobar_ip(string $ip, string $quien): array
{
    $robot = null;
    foreach (robots_conocidos() as $r) {
        if ($r[0] === $quien) { $robot = $r; break; }
    }
    $metodo = $robot[4] ?? null;
    if (!$metodo) return ['sin_metodo', 'La empresa no publica cómo comprobar sus robots'];

    if (isset($metodo['ips'])) {
        $alguna = false;
        foreach ($metodo['ips'] as $url) {
            $rangos = rangos_oficiales($url);
            if ($rangos === null) continue;
            $alguna = true;
            foreach ($rangos as $cidr) {
                if (ip_en_rango($ip, $cidr)) return ['real', "IP dentro de la lista oficial ($cidr)"];
            }
        }
        return $alguna ? ['falso', 'La IP no está en la lista oficial de la empresa'] : ['pendiente', 'No se pudo bajar la lista oficial; se reintenta'];
    }

    if (isset($metodo['dns'])) {
        $host = @gethostbyaddr($ip);
        if (!$host || $host === $ip) return ['falso', 'La IP no tiene nombre de servidor de la empresa'];
        $ok = false;
        foreach ($metodo['dns'] as $dom) {
            if (str_ends_with(strtolower($host), '.' . $dom) || strtolower($host) === $dom) { $ok = true; break; }
        }
        if (!$ok) return ['falso', "Servidor $host no es de la empresa"];
        $ips = [];
        if (str_contains($ip, ':')) {
            foreach ((array)@dns_get_record($host, DNS_AAAA) as $rec) $ips[] = $rec['ipv6'] ?? '';
            $ips = array_map(fn($x) => @inet_ntop(@inet_pton($x)), $ips);
            $ip_n = @inet_ntop(@inet_pton($ip));
        } else {
            $ips = (array)@gethostbynamel($host);
            $ip_n = $ip;
        }
        return in_array($ip_n, $ips, true)
            ? ['real', "Servidor $host confirmado"]
            : ['falso', "El servidor $host no apunta de vuelta a esta IP"];
    }
    return ['sin_metodo', ''];
}

/** Revisa las visitas que todavía no se comprobaron (unas pocas por vez). */
function verificar_pendientes(int $limite = 40, float $segundos = 6): int
{
    $inicio = microtime(true);
    // Si en una semana no se pudo comprobar (por ejemplo, la lista oficial no estuvo disponible), se deja como "no se puede comprobar".
    db()->prepare("UPDATE visitas SET verif = 'sin_metodo' WHERE verif = 'pendiente' AND ts < ?")->execute([time() - 7 * 86400]);
    $pend = db()->query("SELECT DISTINCT ip, quien FROM visitas WHERE verif = 'pendiente' AND tipo = 'robot' LIMIT " . (int)$limite)->fetchAll();
    $hechas = 0;
    foreach ($pend as $p) {
        if (microtime(true) - $inicio > $segundos) break;
        [$res, $detalle] = comprobar_ip((string)$p['ip'], $p['quien']);
        if ($res === 'pendiente') continue;
        db()->prepare('INSERT INTO verif_ip (ip, quien, resultado, detalle, ts) VALUES (?,?,?,?,?)
                       ON CONFLICT(ip, quien) DO UPDATE SET resultado = excluded.resultado, detalle = excluded.detalle, ts = excluded.ts')
            ->execute([$p['ip'], $p['quien'], $res, $detalle, time()]);
        db()->prepare("UPDATE visitas SET verif = ? WHERE ip = ? AND quien = ? AND verif = 'pendiente'")
            ->execute([$res, $p['ip'], $p['quien']]);
        $hechas++;
    }
    return $hechas;
}
