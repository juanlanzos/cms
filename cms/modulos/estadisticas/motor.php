<?php
/**
 * Módulo Estadísticas del CMS (nació en San Blas Adventures): contador propio, sin cookies ni Google.
 *
 * - contar.js (etiqueta en cada página) manda los avisos.
 * - contar.php los recibe y los anota con cms_est_anotar().
 * - panel.php los lee y arma las tablas (y el resumen para Site Control).
 *
 * Cada renglon de cms/data/estadisticas/AAAA-MM-DD.jsonl es un aviso:
 *   t=pv  pagina vista (con fuente, utm, pais, dispositivo...)
 *   t=end tiempo que la pagina estuvo visible (ms)
 *   t=ev  algo que hizo la persona (CMS_EST_EVENTOS): k = qué, h = detalle (texto del botón, link, archivo…)
 *         k=accion: algo propio del sitio (tasar, calcular, reservar…); h = nombre corto, x = hasta 4 datos (barrio, tipo…).
 *         La manda el sitio con window.cmsEstadistica('accion', 'nombre', { dato: valor }).
 * AAAA-MM-DD.sumado.jsonl: avisos del mismo día traídos de otro contador del sitio (ver cms_est_visitas).
 * v = visitante (numero al azar del navegador), s = visita, n = numero de pagina en la visita.
 */
declare(strict_types=1);

/* Datos en cms/data/estadisticas/ (fuera del repo). Zona horaria: 'zona_horaria' de config.php del CMS. */
define('CMS_EST_DIR', dirname(__DIR__, 2) . '/data/estadisticas');
(function () {
    $tz = 'America/Argentina/Buenos_Aires';
    foreach ([dirname(__DIR__, 2) . '/config.php', dirname(__DIR__, 2) . '/config.local.php'] as $f) {
        if (!is_file($f)) continue;
        $c = (array) (static function ($f) { return require $f; })($f);
        if (!empty($c['zona_horaria'])) $tz = (string) $c['zona_horaria'];
    }
    define('CMS_EST_TZ', @timezone_open($tz) ? $tz : 'America/Argentina/Buenos_Aires');
})();
const CMS_EST_MAX_DIA  = 50 * 1024 * 1024;   // tope por dia, por si alguien abusa del contador
const CMS_EST_GUARDAR  = 400;                 // dias que se guardan los archivos
/* Lo que contar.js puede avisar. Los primeros ocho existen desde siempre; el resto, desde la versión 1.3. */
const CMS_EST_EVENTOS = ['whatsapp', 'instagram', 'phone', 'email', 'form', 'booking', 'calendar', 'outbound',
                         'boton', 'link', 'descarga', 'video', 'scroll', 'busqueda', 'accion'];
/* Los de antes: solo estos hacen que una visita de una página no sea rebote, para que el número siga siendo comparable. */
const CMS_EST_EVENTOS_CLASICOS = ['whatsapp', 'instagram', 'phone', 'email', 'form', 'booking', 'calendar', 'outbound'];

date_default_timezone_set(CMS_EST_TZ);
if (!is_dir(CMS_EST_DIR)) @mkdir(CMS_EST_DIR, 0755, true);

/* ---------------------------------------------------------------------------
 * Anotar
 * ------------------------------------------------------------------------- */

function cms_est_es_robot(string $ua): bool
{
    if ($ua === '' || strlen($ua) < 20) {
        return true;
    }
    return (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|headless|lighthouse|pagespeed|gtmetrix|preview|monitor|uptime|curl|wget|python|java\/|go-http|axios|node-fetch|phantom|selenium|puppeteer|playwright/i', $ua);
}

function cms_est_str($x, int $max): string
{
    $s = is_scalar($x) ? (string) $x : '';
    $s = preg_replace('/[\x00-\x1F\x7F]/u', '', $s) ?? '';
    return mb_substr(trim($s), 0, $max);
}

/** Valida lo que manda el navegador y agrega dispositivo, navegador, sistema y pais. */
function cms_est_limpiar(array $in, string $ua, string $paisCf): ?array
{
    $t = $in['t'] ?? '';
    if (!in_array($t, ['pv', 'end', 'ev'], true)) {
        return null;
    }
    $v = cms_est_str($in['v'] ?? '', 24);
    $s = cms_est_str($in['s'] ?? '', 24);
    $p = cms_est_str($in['p'] ?? '', 200);
    if (!preg_match('/^[a-z0-9]{6,24}$/', $v) || !preg_match('/^[a-z0-9]{6,24}$/', $s) || $p === '' || $p[0] !== '/') {
        return null;
    }
    if (preg_match('#^/(admin|calendar/api|stats|cms)(/|$)#', $p)) {
        return null;   // el panel no cuenta como visita
    }
    $h = ['ts' => time(), 't' => $t, 'v' => $v, 's' => $s, 'n' => max(1, min(999, (int) ($in['n'] ?? 1))), 'p' => $p];

    if ($t === 'pv') {
        $h['nv'] = !empty($in['nv']) ? 1 : 0;
        if (!empty($in['ns'])) {
            $h['ns'] = max(1, min(9999, (int) $in['ns']));   // cuántas veces entró, contando esta
        }
        $h['ti'] = cms_est_str($in['ti'] ?? '', 120);
        $h['r']  = cms_est_str($in['r'] ?? '', 300);
        $u = [];
        foreach ((array) ($in['u'] ?? []) as $k => $x) {
            if (in_array($k, ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'ttclid'], true)) {
                $u[$k] = cms_est_str($x, 120);
            }
        }
        if ($u) {
            $h['u'] = $u;
        }
        $h['w']  = max(0, min(10000, (int) ($in['w'] ?? 0)));
        $h['l']  = cms_est_str($in['l'] ?? '', 10);
        $h['tz'] = cms_est_str($in['tz'] ?? '', 40);
        $h['dv'] = cms_est_dispositivo($ua, $h['w']);
        $h['br'] = cms_est_navegador($ua);
        $h['os'] = cms_est_sistema($ua);
        $cc = strtoupper(substr($paisCf, 0, 2));
        $h['c'] = (preg_match('/^[A-Z]{2}$/', $cc) && $cc !== 'XX' && $cc !== 'T1') ? $cc : cms_est_pais_por_zona($h['tz']);
        $g = cms_est_ga_id($in['g'] ?? '');
        if ($g !== '') {
            $h['g'] = $g;
        }
    } elseif ($t === 'end') {
        $h['d'] = max(0, min(3600000, (int) ($in['d'] ?? 0)));
        if (isset($in['sc'])) {
            $h['sc'] = max(0, min(100, (int) $in['sc']));   // hasta dónde bajó, en % de la página
        }
    } else {
        $k = (string) ($in['k'] ?? '');
        if (!in_array($k, CMS_EST_EVENTOS, true)) {
            return null;
        }
        $h['k'] = $k;
        $h['h'] = cms_est_str($in['h'] ?? '', 200);
        if ($k === 'accion') {
            if (!preg_match('/^[\w.\-]{2,60}$/', $h['h'])) {
                return null;
            }
            foreach (array_slice((array) ($in['x'] ?? []), 0, 4, true) as $c => $x) {
                if (preg_match('/^[a-z0-9_]{1,20}$/i', (string) $c) && ($x = cms_est_str($x, 60)) !== '') {
                    $h['x'][(string) $c] = $x;
                }
            }
        }
        $g = cms_est_ga_id($in['g'] ?? '');
        if ($g !== '') {
            $h['g'] = $g;
        }
    }
    return $h;
}

function cms_est_anotar(array $hit): bool
{
    if (!is_dir(CMS_EST_DIR) && !@mkdir(CMS_EST_DIR, 0755, true)) {
        return false;
    }
    $f = CMS_EST_DIR . '/' . date('Y-m-d', $hit['ts']) . '.jsonl';
    if (is_file($f) && filesize($f) > CMS_EST_MAX_DIA) {
        return false;
    }
    $ok = file_put_contents($f, json_encode($hit, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX) !== false;
    if (mt_rand(1, 500) === 1) {
        cms_est_limpiar_viejos();
    }
    return $ok;
}

function cms_est_limpiar_viejos(): void
{
    $limite = date('Y-m-d', strtotime('-' . CMS_EST_GUARDAR . ' days'));
    foreach ((array) glob(CMS_EST_DIR . '/*.jsonl') as $f) {
        if (basename((string) $f, '.jsonl') < $limite) {
            @unlink((string) $f);
        }
    }
}

/** Id de Google Analytics ("123456.789012"), el mismo en el sitio y en Rezdy. */
function cms_est_ga_id($x): string
{
    $x = is_scalar($x) ? (string) $x : '';
    if (preg_match('/(\d{5,12}\.\d{9,11})$/', $x, $m)) {
        return $m[1];
    }
    return '';
}

/* ---------------------------------------------------------------------------
 * Ventas (ej. Rezdy u otro sistema de reservas o cobro: llama a venta.php)
 *
 * Rezdy (Integraciones > Custom Conversion Tracking) corre en su pagina de
 * "gracias" un codigo que llama a stats/sale.php con el numero de orden, el total
 * y el id de Google Analytics del comprador. Cada venta queda en
 * cms/data/estadisticas/ventas.jsonl (una sola vez por numero de orden).
 * ------------------------------------------------------------------------- */

const CMS_EST_VENTAS = CMS_EST_DIR . '/ventas.jsonl';

function cms_est_venta_limpiar(array $in): ?array
{
    $orden = cms_est_str($in['o'] ?? '', 40);
    if (!preg_match('/^[A-Za-z0-9-]{3,40}$/', $orden)) {
        return null;
    }
    $num = function ($x) {
        $x = preg_replace('/[^0-9.,-]/', '', (string) (is_scalar($x) ? $x : ''));
        if (preg_match('/,\d{1,2}$/', $x)) {
            $x = str_replace(['.', ','], ['', '.'], $x);   // 1.234,50
        } else {
            $x = str_replace(',', '', $x);                  // 1,234.50
        }
        return is_numeric($x) ? round((float) $x, 2) : 0.0;
    };
    $total = $num($in['t'] ?? '');
    if ($total < 0 || $total > 1000000) {
        return null;
    }
    return [
        'ts' => time(), 'o' => $orden, 'total' => $total, 'pagado' => $num($in['d'] ?? ''),
        'pax' => max(0, min(999, (int) ($in['p'] ?? 0))), 'g' => cms_est_ga_id($in['g'] ?? ''),
        'v' => preg_match('/^[a-z0-9]{6,24}$/', (string) ($in['v'] ?? '')) ? (string) $in['v'] : '',
    ];
}

function cms_est_venta_anotar(array $venta): bool
{
    if (!is_dir(CMS_EST_DIR) && !@mkdir(CMS_EST_DIR, 0755, true)) {
        return false;
    }
    $fh = fopen(CMS_EST_VENTAS, 'c+b');
    if (!$fh) {
        return false;
    }
    flock($fh, LOCK_EX);
    while (($ln = fgets($fh)) !== false) {
        $x = json_decode($ln, true);
        if (is_array($x) && ($x['o'] ?? '') === $venta['o']) {
            flock($fh, LOCK_UN);
            fclose($fh);
            return true;   // ya estaba (recargo la pagina de gracias)
        }
    }
    fseek($fh, 0, SEEK_END);
    $ok = fwrite($fh, json_encode($venta, JSON_UNESCAPED_SLASHES) . "\n") !== false;
    flock($fh, LOCK_UN);
    fclose($fh);
    return $ok;
}

/** Ventas entre dos fechas (AAAA-MM-DD, inclusive), hora de Panama. */
function cms_est_ventas(string $desde, string $hasta): array
{
    $out = [];
    if (!is_file(CMS_EST_VENTAS)) {
        return $out;
    }
    $a = strtotime($desde);
    $b = strtotime($hasta . ' 23:59:59');
    foreach ((array) file(CMS_EST_VENTAS, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $ln) {
        $x = json_decode((string) $ln, true);
        if (is_array($x) && ($x['ts'] ?? 0) >= $a && $x['ts'] <= $b) {
            $out[] = $x;
        }
    }
    usort($out, fn($p, $q) => $q['ts'] <=> $p['ts']);
    return $out;
}

/**
 * Une cada venta con la visita que la origino. $visitas tiene que cubrir hasta 30 dias
 * antes de la primera venta. Orden de preferencia:
 *  1. misma persona (id de Google Analytics o id del contador): su ultima visita que fue a Rezdy,
 *     o si no, su ultima visita antes de la compra;
 *  2. sin id: la visita que fue a Rezdy mas cerca antes de la compra (hasta 3 horas) y que
 *     todavia no tenga venta asignada.
 * Devuelve [ ['venta' => ..., 'visita' => ...|null, 'como' => 'ga'|'tiempo'|''], ... ].
 */
function cms_est_unir_ventas(array $ventas, array $visitas): array
{
    $porGa = [];
    $porV = [];
    $reservas = [];
    foreach ($visitas as $i => $s) {
        foreach ($s['ga'] as $g) {
            $porGa[$g][] = $i;
        }
        $porV[$s['v']][] = $i;
        foreach ($s['eventos'] as $e) {
            if ($e['k'] === 'booking') {
                $reservas[] = [$e['ts'], $i];
            }
        }
    }
    usort($reservas, fn($a, $b) => $b[0] <=> $a[0]);
    $usadas = [];
    $res = [];
    $orden = $ventas;
    usort($orden, fn($a, $b) => $a['ts'] <=> $b['ts']);
    foreach ($orden as $venta) {
        $elegida = null;
        $como = '';
        $cands = [];
        if ($venta['g'] !== '' && isset($porGa[$venta['g']])) {
            $cands = $porGa[$venta['g']];
        } elseif (($venta['v'] ?? '') !== '' && isset($porV[$venta['v']])) {
            $cands = $porV[$venta['v']];
        }
        if ($cands) {
            $mejor = null;
            foreach ($cands as $i) {
                $s = $visitas[$i];
                if ($s['ts'] > $venta['ts'] || $s['ts'] < $venta['ts'] - 30 * 86400) {
                    continue;
                }
                $fueRezdy = isset($s['tipos']['booking']);
                $clave = [$fueRezdy ? 1 : 0, $s['ts']];
                if ($mejor === null || $clave > $mejor[0]) {
                    $mejor = [$clave, $i];
                }
            }
            if ($mejor) {
                $elegida = $mejor[1];
                $como = 'ga';
            }
        }
        if ($elegida === null) {
            foreach ($reservas as [$t, $i]) {
                if ($t <= $venta['ts'] && $t >= $venta['ts'] - 3 * 3600 && !isset($usadas[$i])) {
                    $elegida = $i;
                    $como = 'tiempo';
                    break;
                }
            }
        }
        if ($elegida !== null) {
            $usadas[$elegida] = 1;
        }
        $res[] = ['venta' => $venta, 'visita' => $elegida === null ? null : $visitas[$elegida], 'como' => $como];
    }
    usort($res, fn($a, $b) => $b['venta']['ts'] <=> $a['venta']['ts']);
    return $res;
}

/* ---------------------------------------------------------------------------
 * Dispositivo, navegador, sistema, pais
 * ------------------------------------------------------------------------- */

function cms_est_dispositivo(string $ua, int $w): string
{
    if (preg_match('/iPad|Tablet|PlayBook|Silk|Android(?!.*Mobile)/i', $ua)) {
        return 'Tablet';
    }
    if (preg_match('/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone/i', $ua)) {
        return 'Mobile';
    }
    return 'Desktop';
}

function cms_est_navegador(string $ua): string
{
    $m = [
        'Instagram app' => '/Instagram/i', 'Facebook app' => '/FBAN|FBAV|FB_IAB/i', 'TikTok app' => '/musical_ly|TikTok|Bytedance/i',
        'Edge' => '/Edg\//', 'Opera' => '/OPR\/|Opera/', 'Samsung Internet' => '/SamsungBrowser/',
        'Firefox' => '/Firefox|FxiOS/', 'Chrome' => '/Chrome|CriOS/', 'Safari' => '/Safari/',
    ];
    foreach ($m as $n => $re) {
        if (preg_match($re, $ua)) {
            return $n;
        }
    }
    return 'Other';
}

function cms_est_sistema(string $ua): string
{
    $m = [
        'iOS' => '/iPhone|iPad|iPod/', 'Android' => '/Android/', 'Windows' => '/Windows/',
        'macOS' => '/Mac OS X|Macintosh/', 'ChromeOS' => '/CrOS/', 'Linux' => '/Linux/',
    ];
    foreach ($m as $n => $re) {
        if (preg_match($re, $ua)) {
            return $n;
        }
    }
    return 'Other';
}

/** Si Cloudflare no manda el pais, se adivina por la zona horaria del navegador. */
function cms_est_pais_por_zona(string $tz): string
{
    static $z = [
        'America/Panama' => 'PA', 'America/Bogota' => 'CO', 'America/Mexico_City' => 'MX', 'America/Cancun' => 'MX',
        'America/Monterrey' => 'MX', 'America/Tijuana' => 'MX', 'America/Lima' => 'PE', 'America/Santiago' => 'CL',
        'America/Argentina/Buenos_Aires' => 'AR', 'America/Buenos_Aires' => 'AR', 'America/Argentina/Cordoba' => 'AR',
        'America/Sao_Paulo' => 'BR', 'America/Caracas' => 'VE', 'America/Guayaquil' => 'EC', 'America/Costa_Rica' => 'CR',
        'America/Montevideo' => 'UY', 'America/La_Paz' => 'BO', 'America/Asuncion' => 'PY', 'America/Guatemala' => 'GT',
        'America/El_Salvador' => 'SV', 'America/Tegucigalpa' => 'HN', 'America/Managua' => 'NI', 'America/Santo_Domingo' => 'DO',
        'America/Puerto_Rico' => 'PR', 'America/Havana' => 'CU', 'America/Toronto' => 'CA', 'America/Vancouver' => 'CA',
        'America/Montreal' => 'CA', 'America/Edmonton' => 'CA', 'America/Halifax' => 'CA',
        'America/New_York' => 'US', 'America/Chicago' => 'US', 'America/Denver' => 'US', 'America/Los_Angeles' => 'US',
        'America/Phoenix' => 'US', 'America/Detroit' => 'US', 'America/Anchorage' => 'US', 'Pacific/Honolulu' => 'US',
        'Europe/London' => 'GB', 'Europe/Dublin' => 'IE', 'Europe/Madrid' => 'ES', 'Europe/Paris' => 'FR', 'Europe/Berlin' => 'DE',
        'Europe/Amsterdam' => 'NL', 'Europe/Brussels' => 'BE', 'Europe/Zurich' => 'CH', 'Europe/Vienna' => 'AT', 'Europe/Rome' => 'IT',
        'Europe/Lisbon' => 'PT', 'Europe/Stockholm' => 'SE', 'Europe/Oslo' => 'NO', 'Europe/Copenhagen' => 'DK', 'Europe/Helsinki' => 'FI',
        'Europe/Warsaw' => 'PL', 'Europe/Prague' => 'CZ', 'Europe/Budapest' => 'HU', 'Europe/Athens' => 'GR', 'Europe/Istanbul' => 'TR',
        'Europe/Moscow' => 'RU', 'Europe/Kiev' => 'UA', 'Europe/Kyiv' => 'UA', 'Asia/Jerusalem' => 'IL', 'Asia/Tel_Aviv' => 'IL',
        'Asia/Tokyo' => 'JP', 'Asia/Seoul' => 'KR', 'Asia/Shanghai' => 'CN', 'Asia/Singapore' => 'SG', 'Asia/Kolkata' => 'IN',
        'Asia/Dubai' => 'AE', 'Asia/Bangkok' => 'TH', 'Asia/Manila' => 'PH', 'Asia/Jakarta' => 'ID', 'Asia/Hong_Kong' => 'HK',
        'Australia/Sydney' => 'AU', 'Australia/Melbourne' => 'AU', 'Australia/Brisbane' => 'AU', 'Australia/Perth' => 'AU',
        'Pacific/Auckland' => 'NZ', 'Africa/Johannesburg' => 'ZA',
    ];
    return isset($z[$tz]) ? strtoupper($z[$tz]) : '';
}

function cms_est_nombre_pais(string $cc): string
{
    static $n = [
        'PA' => 'Panama', 'CO' => 'Colombia', 'MX' => 'Mexico', 'PE' => 'Peru', 'CL' => 'Chile', 'AR' => 'Argentina', 'BR' => 'Brazil',
        'VE' => 'Venezuela', 'EC' => 'Ecuador', 'CR' => 'Costa Rica', 'UY' => 'Uruguay', 'BO' => 'Bolivia', 'PY' => 'Paraguay',
        'GT' => 'Guatemala', 'SV' => 'El Salvador', 'HN' => 'Honduras', 'NI' => 'Nicaragua', 'DO' => 'Dominican Rep.', 'PR' => 'Puerto Rico',
        'CU' => 'Cuba', 'CA' => 'Canada', 'US' => 'United States', 'GB' => 'United Kingdom', 'IE' => 'Ireland', 'ES' => 'Spain',
        'FR' => 'France', 'DE' => 'Germany', 'NL' => 'Netherlands', 'BE' => 'Belgium', 'CH' => 'Switzerland', 'AT' => 'Austria',
        'IT' => 'Italy', 'PT' => 'Portugal', 'SE' => 'Sweden', 'NO' => 'Norway', 'DK' => 'Denmark', 'FI' => 'Finland', 'PL' => 'Poland',
        'CZ' => 'Czechia', 'HU' => 'Hungary', 'GR' => 'Greece', 'TR' => 'Turkey', 'RU' => 'Russia', 'UA' => 'Ukraine', 'IL' => 'Israel',
        'JP' => 'Japan', 'KR' => 'South Korea', 'CN' => 'China', 'SG' => 'Singapore', 'IN' => 'India', 'AE' => 'UAE', 'TH' => 'Thailand',
        'PH' => 'Philippines', 'ID' => 'Indonesia', 'HK' => 'Hong Kong', 'AU' => 'Australia', 'NZ' => 'New Zealand', 'ZA' => 'South Africa',
    ];
    if ($cc === '') {
        return 'Unknown';
    }
    return $n[$cc] ?? $cc;
}

/* ---------------------------------------------------------------------------
 * Fuente de trafico
 * ------------------------------------------------------------------------- */

/** Devuelve [canal, fuente, medio] de la primera pagina de una visita. */
function cms_est_fuente(array $pv): array
{
    $u   = (array) ($pv['u'] ?? []);
    $ref = (string) ($pv['r'] ?? '');
    $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
    $host = preg_replace('/^(www|m|l|lm|mobile)\./', '', $host) ?? $host;
    $src = strtolower((string) ($u['utm_source'] ?? ''));
    $med = strtolower((string) ($u['utm_medium'] ?? ''));
    $fuente = $src !== '' ? $src : ($host !== '' ? $host : '(direct)');

    $ia     = '/chatgpt|openai|perplexity|gemini\.google|bard\.google|copilot|claude\.ai|you\.com|phind|deepseek|meta\.ai|grok/';
    $buscad = '/(^|\.)(google|bing|yahoo|duckduckgo|yandex|ecosia|baidu|brave|qwant|startpage|naver|aol)\./';
    $social = '/facebook|instagram|t\.co$|twitter|x\.com|linkedin|lnkd|youtube|youtu\.be|tiktok|pinterest|reddit|whatsapp|wa\.me|telegram|threads\.net|snapchat/';
    $socSrc = '/^(fb|ig|facebook|instagram|meta|tiktok|twitter|x|linkedin|youtube|pinterest|reddit|whatsapp|threads|social)/';

    if ($src !== '' || $med !== '') {
        if (preg_match('/^(cpc|ppc|paid|paidsearch|paid_search|sem|ads?)$/', $med) || !empty($u['gclid']) || !empty($u['msclkid'])
            || !empty($u['gbraid']) || !empty($u['wbraid'])) {
            if (preg_match($socSrc, $src) || preg_match('/paid_?social|social_?paid/', $med)) {
                return ['Paid social', $fuente, $med ?: 'paid'];
            }
            return ['Paid search', $fuente, $med ?: 'cpc'];
        }
        if (preg_match('/paid_?social|social_?paid|^(paid|display|banner|cpm)$/', $med)) {
            return [preg_match($socSrc, $src) ? 'Paid social' : 'Display', $fuente, $med];
        }
        if (preg_match('/e-?mail|newsletter/', $med . ' ' . $src)) {
            return ['Email', $fuente, $med ?: 'email'];
        }
        if (preg_match($ia, $src)) {
            return ['AI assistants', $fuente, $med ?: 'referral'];
        }
        if (preg_match($socSrc, $src) || $med === 'social' || $med === 'bio') {
            return ['Organic social', $fuente, $med ?: 'social'];
        }
        if ($med === 'organic') {
            return ['Organic search', $fuente, 'organic'];
        }
        return ['Other campaigns', $fuente, $med ?: '(not set)'];
    }
    if (!empty($u['gclid']) || !empty($u['msclkid']) || !empty($u['gbraid']) || !empty($u['wbraid'])) {
        return ['Paid search', !empty($u['msclkid']) ? 'bing' : 'google', 'cpc'];
    }
    if ($host === '') {
        return [!empty($u['fbclid']) ? 'Organic social' : 'Direct', !empty($u['fbclid']) ? 'facebook / instagram' : '(direct)', '(none)'];
    }
    if (preg_match($ia, $host)) {
        return ['AI assistants', $host, 'referral'];
    }
    if (preg_match($buscad, $host . '.') || preg_match('/^(google|bing|yahoo|duckduckgo|yandex|ecosia|baidu)\./', $host)) {
        return ['Organic search', preg_replace('/\..*$/', '', $host) ?: $host, 'organic'];
    }
    if (preg_match($social, $host)) {
        return ['Organic social', $host, 'social'];
    }
    if (preg_match('/mail\.|outlook|gmail/', $host)) {
        return ['Email', $host, 'email'];
    }
    return ['Referral', $host, 'referral'];
}

/* ---------------------------------------------------------------------------
 * Leer e informar
 * ------------------------------------------------------------------------- */

/** Lo que cuenta como contacto: los de siempre y las acciones propias que diga la ficha ('estadisticas_contactos' => ['contacto_paso1']). */
function cms_est_contactos(): array
{
    $propias = function_exists('cms_config') ? (array) (cms_config()['estadisticas_contactos'] ?? []) : [];
    return array_merge(['whatsapp', 'instagram', 'phone', 'email', 'form'], array_map(fn($x) => 'accion|' . $x, $propias));
}

/**
 * Lee los avisos entre dos fechas (AAAA-MM-DD, inclusive) y los agrupa por visita.
 * Si el sitio tuvo otro contador, lo que se trajo de ahí está en AAAA-MM-DD.sumado.jsonl, y personas.json dice qué número de
 * persona de este contador es la misma que en el otro ({"de acá": "del otro"}), para que nadie cuente dos veces.
 */
function cms_est_visitas(string $desde, string $hasta): array
{
    $ses = [];
    $alias = is_file(CMS_EST_DIR . '/personas.json') ? (array) json_decode((string) file_get_contents(CMS_EST_DIR . '/personas.json'), true) : [];
    $d = strtotime($desde);
    $fin = strtotime($hasta);
    for ($i = 0; $d <= $fin && $i < 400; $i++, $d = strtotime('+1 day', $d)) {
        foreach (['.jsonl', '.sumado.jsonl'] as $fin2) {
            $f = CMS_EST_DIR . '/' . date('Y-m-d', $d) . $fin2;
            if (!is_file($f) || !($fh = fopen($f, 'rb'))) {
                continue;
            }
            while (($ln = fgets($fh)) !== false) {
                $h = json_decode($ln, true);
                if (!is_array($h) || !isset($h['s'], $h['t'])) {
                    continue;
                }
                $h['v'] = $alias[$h['v'] ?? ''] ?? $h['v'] ?? '';
                $ses[$h['s']][] = $h;
            }
            fclose($fh);
        }
    }
    $deContacto = cms_est_contactos();

    $out = [];
    foreach ($ses as $sid => $hits) {
        usort($hits, fn($a, $b) => [$a['ts'], $a['n']] <=> [$b['ts'], $b['n']]);
        $pvs = [];
        $ends = [];
        $bajo = [];
        $evs = [];
        foreach ($hits as $h) {
            if ($h['t'] === 'pv') {
                $pvs[] = $h;
            } elseif ($h['t'] === 'end') {
                $k = $h['n'] . '|' . $h['p'];
                $ends[$k] = max($ends[$k] ?? 0, (int) $h['d']);
                if (isset($h['sc'])) {
                    $bajo[$k] = max($bajo[$k] ?? 0, (int) $h['sc']);
                }
            } else {
                $evs[] = $h;
            }
        }
        if (!$pvs) {
            continue;   // visita que empezo el dia anterior al periodo: se ignora
        }
        // tiempo en cada pagina: hasta la siguiente, o lo que estuvo visible si es la ultima
        $pages = [];
        foreach ($pvs as $i => $pv) {
            $seg = null;
            if (isset($pvs[$i + 1])) {
                $seg = min(1800, max(0, $pvs[$i + 1]['ts'] - $pv['ts']));
            }
            $vis = $ends[$pv['n'] . '|' . $pv['p']] ?? null;
            if ($vis) {
                $seg = $seg === null ? (int) round($vis / 1000) : min($seg, max(1, (int) round($vis / 1000)));
            }
            $pages[] = ['p' => $pv['p'], 'ti' => $pv['ti'] ?? '', 'ts' => $pv['ts'], 'seg' => $seg, 'sc' => $bajo[$pv['n'] . '|' . $pv['p']] ?? null];
        }
        $p0 = $pvs[0];
        [$canal, $fuente, $medio] = cms_est_fuente($p0);
        $dur = 0;
        foreach ($pages as $pg) {
            $dur += (int) ($pg['seg'] ?? 0);
        }
        $ga = [];
        foreach ($hits as $h) {
            if (!empty($h['g'])) {
                $ga[$h['g']] = 1;
            }
        }
        $tipos = [];
        foreach ($evs as $e) {
            $tipos[$e['k']] = ($tipos[$e['k']] ?? 0) + 1;
        }
        $hizo = array_map(fn($e) => $e['k'] === 'accion' ? 'accion|' . $e['h'] : $e['k'], $evs);
        $contacto = (bool) array_intersect($hizo, $deContacto);
        $ns = (int) ($p0['ns'] ?? (empty($p0['nv']) ? 0 : 1));
        $ancho = (int) ($p0['w'] ?? 0);
        $out[] = [
            'id' => $sid, 'v' => $p0['v'], 'ts' => $p0['ts'], 'dia' => date('Y-m-d', $p0['ts']), 'hora' => (int) date('G', $p0['ts']),
            'nuevo' => (int) ($p0['nv'] ?? 0), 'canal' => $canal, 'fuente' => $fuente, 'medio' => $medio,
            'campana' => (string) ($p0['u']['utm_campaign'] ?? ''), 'anuncio' => (string) ($p0['u']['utm_content'] ?? ''),
            'palabra' => (string) ($p0['u']['utm_term'] ?? ''), 'fm' => $fuente . ' / ' . $medio, 'refpag' => cms_est_ref_pagina((string) ($p0['r'] ?? '')), 'dsem' => date('N', $p0['ts']), 'ref' => (string) ($p0['r'] ?? ''),
            'pais' => (string) ($p0['c'] ?? ''), 'disp' => (string) ($p0['dv'] ?? ''), 'nav' => (string) ($p0['br'] ?? ''),
            'so' => (string) ($p0['os'] ?? ''), 'idioma' => strtolower(substr((string) ($p0['l'] ?? ''), 0, 2)),
            'zona' => (string) ($p0['tz'] ?? ''), 'nses' => !$ns ? '' : ($ns < 3 ? (string) $ns : ($ns < 6 ? '3' : '6')),
            'pant' => !$ancho ? '' : ($ancho < 400 ? '1' : ($ancho < 768 ? '2' : ($ancho < 1200 ? '3' : ($ancho < 1600 ? '4' : '5')))),
            'entrada' => $p0['p'], 'salida' => $pvs[count($pvs) - 1]['p'], 'paginas' => $pages, 'dur' => $dur,
            'eventos' => $evs, 'tipos' => $tipos, 'contacto' => $contacto, 'ga' => array_keys($ga),
            'rebote' => count($pvs) === 1 && $dur < 10 && !array_intersect(array_keys($tipos), CMS_EST_EVENTOS_CLASICOS),
        ];
    }
    usort($out, fn($a, $b) => $b['ts'] <=> $a['ts']);
    return $out;
}

/** Primer día con datos. */
function cms_est_primer_dia(): string
{
    $d = array_map(fn($f) => substr(basename($f), 0, 10), glob(CMS_EST_DIR . '/2*.jsonl') ?: []);
    return $d ? min($d) : date('Y-m-d');
}

/** Sesiones, vistas y sesiones con contacto de cada día con este contador, hasta un año para atrás. Sin datos de personas. */
function cms_est_por_dia(): array
{
    $hoy = date('Y-m-d');
    $desde = max(cms_est_primer_dia(), date('Y-m-d', strtotime('-380 days')));
    $dias = [];
    foreach (cms_est_visitas($desde, $hoy) as $s) {
        $d = &$dias[$s['dia']];
        $d ??= ['dia' => $s['dia'], 'sesiones' => 0, 'vistas' => 0, 'contactos' => 0];
        $d['sesiones']++;
        $d['vistas'] += count($s['paginas']);
        $d['contactos'] += $s['contacto'] ? 1 : 0;
        unset($d);
    }
    ksort($dias);
    return ['desde' => $desde, 'dias' => array_values($dias)];
}

/** Página que tenía el link (sin www ni parámetros), o vacío. */
function cms_est_ref_pagina(string $ref): string
{
    if ($ref === '') return '';
    $u = parse_url($ref);
    return preg_replace('/^www\./', '', (string) ($u['host'] ?? '')) . rtrim((string) ($u['path'] ?? ''), '/');
}

/** Datos por los que se puede ver y filtrar el informe (Ver por…). 'pagina' = pasó por esa página. */
function cms_est_filtros(): array
{
    return ['canal' => 'Channel', 'fm' => 'Source / medium', 'fuente' => 'Source', 'medio' => 'Medium', 'campana' => 'Campaign',
            'anuncio' => 'Ad', 'palabra' => 'Keyword', 'refpag' => 'Page with the link', 'entrada' => 'Landing page', 'salida' => 'Last page',
            'pagina' => 'Visited page', 'pais' => 'Country', 'disp' => 'Device', 'nav' => 'Browser', 'so' => 'System', 'idioma' => 'Language',
            'nuevo' => 'Visitor type', 'nses' => 'Times they came', 'zona' => 'Area', 'pant' => 'Screen', 'v' => 'User', 'dsem' => 'Day of the week', 'hora' => 'Hour'];
}

/** $f = [campo => valor o lista de valores]. Dentro de un campo alcanza con uno; entre campos tienen que cumplirse todos. */
function cms_est_filtrar(array $visitas, array $f): array
{
    if (!$f) {
        return $visitas;
    }
    return array_values(array_filter($visitas, function ($s) use ($f) {
        foreach ($f as $k => $val) {
            $quiero = array_map('strval', (array) $val);
            $tiene = $k === 'pagina' ? array_column($s['paginas'], 'p') : [(string) ($s[$k] ?? '')];
            if (!array_intersect($tiene, $quiero)) {
                return false;
            }
        }
        return true;
    }));
}

/** Numeros generales de un grupo de visitas. */
function cms_est_resumen(array $visitas): array
{
    $n = count($visitas);
    $pv = 0;
    $dur = 0;
    $reb = 0;
    $nuevos = 0;
    $cont = 0;
    $vis = [];
    $ventas = 0;
    $ingresos = 0.0;
    $reservar = 0;
    foreach ($visitas as $s) {
        $reservar += isset($s['tipos']['booking']) ? 1 : 0;
        $pv += count($s['paginas']);
        $dur += $s['dur'];
        $reb += $s['rebote'] ? 1 : 0;
        $nuevos += $s['nuevo'];
        $cont += $s['contacto'] ? 1 : 0;
        $vis[$s['v']] = 1;
    }
    return [
        'visitas' => $n, 'visitantes' => count($vis), 'nuevos' => $n ? round($nuevos * 100 / $n, 1) : 0,
        'paginas' => $pv, 'ppv' => $n ? round($pv / $n, 2) : 0, 'dur' => $n ? (int) round($dur / $n) : 0,
        'rebote' => $n ? round($reb * 100 / $n, 1) : 0, 'contactos' => $cont, 'tasa' => $n ? round($cont * 100 / $n, 2) : 0,
        'reservar' => $reservar, 'ventas' => $ventas, 'ingresos' => $ingresos, 'conversion' => 0,
    ];
}

/** Paginas: vistas, visitas que la vieron, tiempo promedio, entradas, salidas conversiones hechas ahi y usuarios que la vieron (y cuantos de ellos convirtieron) (las visitas tienen que venir de cms_est_con_eventos). */
function cms_est_paginas(array $visitas, int $max = 150): array
{
    $g = [];
    $conv = [];
    foreach ($visitas as $s) {
        if (!empty($s['conv'])) {
            $conv[$s['v']] = 1;
        }
    }
    foreach ($visitas as $s) {
        $vistas = [];
        foreach ($s['paginas'] as $pg) {
            $p = $pg['p'];
            $g[$p] ??= ['nombre' => $p, 'titulo' => $pg['ti'], 'vistas' => 0, 'unicas' => 0, 'seg' => 0, 'segN' => 0, 'entradas' => 0, 'salidas' => 0, 'conv' => 0, 'sc' => 0, 'scN' => 0, 'v' => []];
            $g[$p]['v'][$s['v']] = 1;
            if (($pg['sc'] ?? null) !== null) {
                $g[$p]['sc'] += $pg['sc'];
                $g[$p]['scN']++;
            }
            $g[$p]['vistas']++;
            if ($pg['seg'] !== null) {
                $g[$p]['seg'] += $pg['seg'];
                $g[$p]['segN']++;
            }
            $vistas[$p] = 1;
        }
        foreach (array_keys($vistas) as $p) {
            $g[$p]['unicas']++;
        }
        $g[$s['entrada']]['entradas']++;
        $g[$s['salida']]['salidas']++;
        foreach ($s['convPag'] ?? [] as $p => $n) {
            if (isset($g[$p])) {
                $g[$p]['conv'] += $n;
            }
        }
    }
    foreach ($g as &$r) {
        $r['tiempo'] = $r['segN'] ? (int) round($r['seg'] / $r['segN']) : 0;
        $r['usuarios'] = count($r['v']);
        $r['usuariosConv'] = count(array_intersect_key($r['v'], $conv));
        $r['bajo'] = $r['scN'] ? (int) round($r['sc'] / $r['scN']) : null;
        unset($r['v']);
        $r['salidaPct'] = $r['unicas'] ? round($r['salidas'] * 100 / $r['unicas'], 1) : 0;
    }
    unset($r);
    usort($g, fn($a, $b) => $b['vistas'] <=> $a['vistas']);
    return array_slice(array_values($g), 0, $max);
}

/** Recorridos mas comunes: las primeras 4 paginas de cada visita, en orden. */
function cms_est_recorridos(array $visitas, int $max = 25): array
{
    $g = [];
    foreach ($visitas as $s) {
        $camino = [];
        foreach ($s['paginas'] as $pg) {
            if (end($camino) !== $pg['p']) {
                $camino[] = $pg['p'];   // recargar la misma pagina no cuenta como paso
            }
        }
        if (count($camino) < 2) {
            continue;
        }
        $corto = array_slice($camino, 0, 4);
        $k = implode(' > ', $corto) . (count($camino) > 4 ? ' > ...' : '');
        $g[$k] ??= ['pasos' => $corto, 'mas' => count($camino) > 4, 'visitas' => 0, 'conv' => 0, 'v' => []];
        $g[$k]['v'][$s['v']] = 1;
        $g[$k]['visitas']++;
        $g[$k]['conv'] += empty($s['conv']) ? 0 : 1;
    }
    usort($g, fn($a, $b) => $b['visitas'] <=> $a['visitas']);
    return array_slice(array_values($g), 0, $max);
}

/** De dónde llegan a una página y a dónde van después: [antes => [página o canal => veces], despues => […]]. */
function cms_est_alrededor(array $visitas, string $pagina): array
{
    $antes = $despues = [];
    foreach ($visitas as $s) {
        $ps = array_column($s['paginas'], 'p');
        foreach ($ps as $i => $p) {
            if ($p !== $pagina) {
                continue;
            }
            $a = $i ? $ps[$i - 1] : '@' . $s['canal'];
            $d = $ps[$i + 1] ?? '(left the site)';
            $antes[$a] = ($antes[$a] ?? 0) + 1;
            $despues[$d] = ($despues[$d] ?? 0) + 1;
        }
    }
    arsort($antes);
    arsort($despues);
    return ['antes' => array_slice($antes, 0, 300, true), 'despues' => array_slice($despues, 0, 300, true)];
}

/** Hacia donde va la gente despues de cada pagina (las 3 siguientes mas comunes). */
function cms_est_siguientes(array $visitas, int $max = 20): array
{
    $g = [];
    foreach ($visitas as $s) {
        $ps = array_column($s['paginas'], 'p');
        foreach ($ps as $i => $p) {
            $sig = $ps[$i + 1] ?? '(left the site)';
            if ($sig === $p) {
                continue;
            }
            $g[$p][$sig] = ($g[$p][$sig] ?? 0) + 1;
        }
    }
    $filas = [];
    foreach ($g as $p => $sigs) {
        arsort($sigs);
        $filas[] = ['nombre' => $p, 'total' => array_sum($sigs), 'sig' => array_slice($sigs, 0, 3, true)];
    }
    usort($filas, fn($a, $b) => $b['total'] <=> $a['total']);
    return array_slice($filas, 0, $max);
}

/** Cuantas visitas hay ahora (ultimos 5 minutos). */
function cms_est_ahora(): array
{
    $f = CMS_EST_DIR . '/' . date('Y-m-d') . '.jsonl';
    $ses = [];
    $pags = [];
    if (is_file($f)) {
        $desde = time() - 300;
        $tam = filesize($f);
        $fh = fopen($f, 'rb');
        if ($fh) {
            fseek($fh, max(0, $tam - 400000));   // solo el final del archivo
            while (($ln = fgets($fh)) !== false) {
                $h = json_decode($ln, true);
                if (is_array($h) && ($h['ts'] ?? 0) >= $desde && isset($h['s'])) {
                    $ses[$h['s']] = 1;
                    if (($h['t'] ?? '') === 'pv') {
                        $pags[$h['p']] = ($pags[$h['p']] ?? 0) + 1;
                    }
                }
            }
            fclose($fh);
        }
    }
    arsort($pags);
    return ['visitas' => count($ses), 'paginas' => array_slice($pags, 0, 5, true)];
}

/**
 * Trae los datos del contador de San Blas (mismo formato: stats/data/AAAA-MM-DD.jsonl y ventas.jsonl).
 * Una sola vez (deja la marca .traido). Si un día ya existe acá, junta los renglones sin repetir. Nunca borra lo viejo.
 * Devuelve cuántos archivos trajo.
 */
function cms_est_traer(string $carpeta): int
{
    $marca = CMS_EST_DIR . '/.traido';
    if (is_file($marca) || !is_dir($carpeta)) return 0;
    $n = 0;
    foreach (glob(rtrim($carpeta, '/') . '/*.jsonl') ?: [] as $f) {
        $dest = CMS_EST_DIR . '/' . basename($f);
        if (!preg_match('/^(\d{4}-\d{2}-\d{2}|ventas)\.jsonl$/', basename($f))) continue;
        if (!is_file($dest)) {
            copy($f, $dest);
        } else {
            $ya = array_flip(file($dest, FILE_IGNORE_NEW_LINES) ?: []);
            $nuevos = array_filter(file($f, FILE_IGNORE_NEW_LINES) ?: [], fn($l) => $l !== '' && !isset($ya[$l]));
            if ($nuevos) file_put_contents($dest, implode("\n", $nuevos) . "\n", FILE_APPEND | LOCK_EX);
        }
        $n++;
    }
    file_put_contents($marca, date('c') . ' desde ' . $carpeta . ' (' . $n . ' archivos)');
    return $n;
}
