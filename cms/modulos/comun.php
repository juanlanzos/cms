<?php
declare(strict_types=1);
/* Piezas que comparten los módulos Estadísticas y Robots: contar por día en un JSON con candado. */

if (!function_exists('cms_config')) require dirname(__DIR__) . '/lib.php';

/** Suma en el archivo del día (data/<carpeta>/AAAA-MM-DD.json) con candado. $fn recibe el array y lo devuelve cambiado. */
function cms_dia_sumar(string $carpeta, callable $fn, ?string $dia = null): void
{
    $dia = $dia ?? date('Y-m-d');
    $f = cms_data($carpeta) . '/' . $dia . '.json';
    $fh = @fopen($f, 'c+');
    if (!$fh) return;
    try {
        flock($fh, LOCK_EX);
        $txt = stream_get_contents($fh);
        $d = $txt ? json_decode($txt, true) : [];
        $d = $fn(is_array($d) ? $d : []);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        fflush($fh);
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

/** Los días que hay entre hoy y hace $n días: [dia => datos]. */
function cms_dias_leer(string $carpeta, int $n): array
{
    $o = [];
    for ($i = $n - 1; $i >= 0; $i--) {
        $dia = date('Y-m-d', strtotime("-$i days"));
        $f = cms_data($carpeta) . '/' . $dia . '.json';
        $o[$dia] = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
    }
    return $o;
}

/** Suma un mapa (clave => n) y deja solo los $max más grandes. */
function cms_mapa_sumar(array $m, string $k, int $max = 300): array
{
    if ($k === '') return $m;
    $m[$k] = ($m[$k] ?? 0) + 1;
    if (count($m) > $max * 1.5) { arsort($m); $m = array_slice($m, 0, $max, true); }
    return $m;
}

function cms_mapa_top(array $m, int $n = 10): array
{
    arsort($m);
    return array_slice($m, 0, $n, true);
}

/** Ruta limpia para contar (sin query, sin index.html, máximo 200 caracteres). */
function cms_ruta_limpia(string $r): string
{
    $r = (string) (parse_url($r, PHP_URL_PATH) ?? '/');
    $r = preg_replace('#/index\.html?$#i', '/', $r);
    $r = preg_replace('#[^\w\-./%~]#u', '', $r);
    return substr($r === '' ? '/' : $r, 0, 200);
}

/** Borra los archivos de días más viejos que $dias. */
function cms_dias_limpiar(string $carpeta, int $dias = 400): void
{
    $lim = date('Y-m-d', strtotime("-$dias days"));
    foreach (glob(cms_data($carpeta) . '/*.json') ?: [] as $f) if (basename($f, '.json') < $lim) @unlink($f);
}
