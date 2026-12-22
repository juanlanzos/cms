<?php
/* Contador viejo (hasta CMS 0.10): suma por día en data/estadisticas/AAAA-MM-DD.json. Queda para las páginas que
   todavía tienen en caché el contar.js anterior (mandaba un formulario, no JSON). Lo llama contar.php. */
function cms_est_contar_viejo(): void
{
error_reporting(0);
http_response_code(204);
header('Cache-Control: no-store');
try {
    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") return;
    require_once dirname(__DIR__, 2) . "/lib.php";
    if (!cms_modulo_instalado("estadisticas")) return;
    require_once dirname(__DIR__) . '/comun.php';
    require_once dirname(__DIR__) . '/robots/quien.php';
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300);
    if (cms_robot_quien($ua)) return;
    $ruta = cms_ruta_limpia((string) ($_POST['p'] ?? '/'));
    $ref = (string) ($_POST['r'] ?? '');
    $busq = (string) ($_POST['s'] ?? '');
    $ancho = (int) ($_POST['w'] ?? 0);
    $host = strtolower((string) (parse_url($ref, PHP_URL_HOST) ?? ''));
    $host = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $host);
    $propio = false;
    foreach ((array) (cms_config()['site_domains'] ?? []) as $d) if ($host !== '' && str_ends_with($host, preg_replace('/^www\./', '', strtolower((string) $d)))) $propio = true;
    if ($host === strtolower(preg_replace(['/^www\./', '/:\d+$/'], '', (string) ($_SERVER['HTTP_HOST'] ?? '')))) $propio = true;
    $origen = $propio ? '' : ($host !== '' ? $host : 'directo');
    if (preg_match('/utm_source=([\w.\-]{1,40})/i', $busq, $m)) $origen = 'utm:' . strtolower($m[1]);
    $disp = (preg_match('/Mobi|Android|iPhone|iPad/i', $ua) || ($ancho > 0 && $ancho < 800)) ? 'celular' : 'compu';
    $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
    $sal = cms_data('estadisticas') . '/.sal';
    if (!is_file($sal)) file_put_contents($sal, bin2hex(random_bytes(16)));
    $huella = substr(hash('sha256', date('Y-m-d') . trim((string) file_get_contents($sal)) . $ip . $ua), 0, 16);
    cms_dia_sumar('estadisticas', function (array $d) use ($ruta, $origen, $disp, $huella) {
        $d['vistas'] = ($d['vistas'] ?? 0) + 1;
        $h = $d['h'] ?? [];
        if (!isset($h[$huella])) {
            $h[$huella] = 1;
            $d['personas'] = ($d['personas'] ?? 0) + 1;
            if ($origen !== '') $d['origenes'] = cms_mapa_sumar($d['origenes'] ?? [], $origen, 100);
            $d['dispositivos'] = cms_mapa_sumar($d['dispositivos'] ?? [], $disp, 5);
        }
        $d['h'] = count($h) > 20000 ? array_slice($h, -20000, null, true) : $h;
        $d['paginas'] = cms_mapa_sumar($d['paginas'] ?? [], $ruta);
        return $d;
    });
    if (random_int(1, 500) === 1) cms_dias_limpiar('estadisticas');
} catch (Throwable $e) {
}
}
