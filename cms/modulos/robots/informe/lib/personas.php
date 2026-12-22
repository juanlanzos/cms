<?php
/*
 * Estadísticas de visitas de personas (pestaña "Visitas" del panel).
 * Las manda el sitio desde js/scripts.js a /registro-robots/visita.php.
 * Anónimo: un número al azar por navegador, sin nombre, sin contacto y sin IP.
 *
 * Tablas:
 *   p_sesiones: una fila por visita (de dónde llegó, dispositivo, país, cuántas páginas, tiempo, si contactó)
 *   p_vistas:   una fila por página vista (tiempo en la página y hasta dónde bajó)
 *   p_acciones: lo que tocó (mail, WhatsApp, links a otros sitios…)
 */

require_once __DIR__ . '/datos.php';

// Acciones que cuentan como "contacto" (conversión)
const ACCIONES_CONTACTO = ['escribio_mail', 'whatsapp', 'llamo', 'envio_formulario', 'copio_mail'];

const NOMBRES_ACCIONES = [
    'escribio_mail' => 'Tocó para escribir un mail',
    'whatsapp' => 'Tocó WhatsApp',
    'llamo' => 'Tocó para llamar',
    'envio_formulario' => 'Envió un formulario',
    'copio_mail' => 'Copió la dirección de mail',
    'salio_a_otro_sitio' => 'Fue a otro sitio desde un link',
    'boton_servicio' => 'Tocó un botón hacia un servicio',
];

function crear_tablas_personas(PDO $pdo): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS p_sesiones (
        s TEXT PRIMARY KEY, v TEXT NOT NULL, n INTEGER,
        ts INTEGER NOT NULL, ts_fin INTEGER NOT NULL, fecha TEXT NOT NULL, hora INTEGER, dow INTEGER,
        canal TEXT, det TEXT, fm TEXT, ref TEXT, camp TEXT, ent TEXT, sal TEXT,
        disp TEXT, so TEXT, nav TEXT, w INTEGER, pais TEXT, prov TEXT, idioma TEXT,
        paginas INTEGER DEFAULT 0, dur INTEGER DEFAULT 0, acciones INTEGER DEFAULT 0, contacto INTEGER DEFAULT 0
    );
    CREATE INDEX IF NOT EXISTS p_sesiones_fecha ON p_sesiones(fecha);
    CREATE TABLE IF NOT EXISTS p_vistas (
        pv TEXT PRIMARY KEY, s TEXT NOT NULL, ts INTEGER NOT NULL, fecha TEXT NOT NULL,
        ruta TEXT NOT NULL, titulo TEXT, ant TEXT, dur INTEGER DEFAULT 0, scroll INTEGER DEFAULT 0
    );
    CREATE INDEX IF NOT EXISTS p_vistas_s ON p_vistas(s, ts);
    CREATE INDEX IF NOT EXISTS p_vistas_fecha ON p_vistas(fecha);
    CREATE TABLE IF NOT EXISTS p_acciones (
        id INTEGER PRIMARY KEY, s TEXT NOT NULL, ts INTEGER NOT NULL, fecha TEXT NOT NULL,
        ruta TEXT, accion TEXT NOT NULL, detalle TEXT
    );
    CREATE INDEX IF NOT EXISTS p_acciones_s ON p_acciones(s);
    CREATE INDEX IF NOT EXISTS p_acciones_fecha ON p_acciones(fecha);
    ");
}

function dbp(): PDO
{
    $pdo = db();
    crear_tablas_personas($pdo);
    return $pdo;
}

/* ------------------------------------------------------------ cómo se leen los datos del navegador */

function p_limpio($v, int $max = 120): string
{
    return mb_substr(trim(preg_replace('/[\r\n\t\x00-\x1f]+/', ' ', (string)$v)), 0, $max);
}

function p_dispositivo(string $ua): string
{
    if (preg_match('/bot|crawl|spider|slurp|GPT|Claude|Perplexity|python|curl|wget|httpx|axios|node-fetch|Go-http|HeadlessChrome|Lighthouse|PageSpeed/i', $ua)) return 'programa / bot';
    if (preg_match('/iPad|Tablet/i', $ua)) return 'Tablet';
    if (preg_match('/Mobi|Android|iPhone/i', $ua)) return 'Celular';
    return 'Computadora';
}

function p_navegador(string $ua): string
{
    if (preg_match('/Edg\//', $ua)) return 'Edge';
    if (preg_match('/OPR\/|Opera/', $ua)) return 'Opera';
    if (preg_match('/SamsungBrowser/', $ua)) return 'Samsung Internet';
    if (preg_match('/FBAN|FBAV|FB_IAB/', $ua)) return 'Facebook (app)';
    if (preg_match('/Instagram/', $ua)) return 'Instagram (app)';
    if (preg_match('/LinkedInApp/', $ua)) return 'LinkedIn (app)';
    if (preg_match('/Firefox|FxiOS/', $ua)) return 'Firefox';
    if (preg_match('/Chrome|CriOS/', $ua)) return 'Chrome';
    if (preg_match('/Safari/', $ua)) return 'Safari';
    return 'Otro';
}

function p_sistema(string $ua): string
{
    if (preg_match('/iPhone|iPad|iPod/', $ua)) return 'iPhone / iPad';
    if (preg_match('/Android/', $ua)) return 'Android';
    if (preg_match('/Windows/', $ua)) return 'Windows';
    if (preg_match('/Mac OS X|Macintosh/', $ua)) return 'Mac';
    if (preg_match('/CrOS/', $ua)) return 'Chromebook';
    if (preg_match('/Linux/', $ua)) return 'Linux';
    return 'Otro';
}

/** País aproximado según la zona horaria del navegador (no se usa la IP). */
function p_pais(string $z): string
{
    if ($z === '') return '(sin dato)';
    if (str_starts_with($z, 'America/Argentina/') || in_array($z, ['America/Buenos_Aires', 'America/Cordoba', 'America/Mendoza', 'America/Catamarca', 'America/Jujuy'])) return 'Argentina';
    if (preg_match('#^America/(New_York|Chicago|Denver|Los_Angeles|Phoenix|Detroit|Anchorage|Boise|Indiana|Kentucky|North_Dakota|Menominee|Juneau|Sitka|Nome|Adak)|^Pacific/Honolulu$#', $z)) return 'Estados Unidos';
    if (preg_match('#^America/(Mexico_City|Cancun|Merida|Monterrey|Tijuana|Chihuahua|Mazatlan|Hermosillo|Matamoros|Ojinaga|Bahia_Banderas|Ciudad_Juarez)#', $z)) return 'México';
    if (preg_match('#^America/(Sao_Paulo|Fortaleza|Recife|Bahia|Belem|Manaus|Cuiaba|Campo_Grande|Porto_Velho|Boa_Vista|Rio_Branco|Maceio|Araguaina|Santarem|Noronha|Eirunepe)#', $z)) return 'Brasil';
    $m = [
        'America/Montevideo' => 'Uruguay', 'America/Santiago' => 'Chile', 'America/Punta_Arenas' => 'Chile', 'Pacific/Easter' => 'Chile',
        'America/Asuncion' => 'Paraguay', 'America/La_Paz' => 'Bolivia', 'America/Lima' => 'Perú', 'America/Bogota' => 'Colombia',
        'America/Caracas' => 'Venezuela', 'America/Guayaquil' => 'Ecuador', 'Pacific/Galapagos' => 'Ecuador',
        'America/Panama' => 'Panamá', 'America/Costa_Rica' => 'Costa Rica', 'America/Guatemala' => 'Guatemala', 'America/El_Salvador' => 'El Salvador',
        'America/Tegucigalpa' => 'Honduras', 'America/Managua' => 'Nicaragua', 'America/Santo_Domingo' => 'República Dominicana',
        'America/Puerto_Rico' => 'Puerto Rico', 'America/Havana' => 'Cuba', 'America/Toronto' => 'Canadá', 'America/Vancouver' => 'Canadá',
        'Europe/Madrid' => 'España', 'Atlantic/Canary' => 'España', 'Africa/Ceuta' => 'España', 'Europe/Lisbon' => 'Portugal',
        'Europe/Rome' => 'Italia', 'Europe/Paris' => 'Francia', 'Europe/Berlin' => 'Alemania', 'Europe/London' => 'Reino Unido',
        'Europe/Amsterdam' => 'Países Bajos', 'Europe/Zurich' => 'Suiza', 'Europe/Dublin' => 'Irlanda', 'Europe/Brussels' => 'Bélgica',
        'Australia/Sydney' => 'Australia', 'Asia/Tokyo' => 'Japón', 'Asia/Kolkata' => 'India', 'Asia/Calcutta' => 'India',
    ];
    if (isset($m[$z])) return $m[$z];
    return 'Otro (' . $z . ')';
}

/** Provincia aproximada (solo Argentina: la zona horaria la dice). */
function p_provincia(string $z): string
{
    if (!str_starts_with($z, 'America/Argentina/')) return '';
    $c = str_replace('_', ' ', substr($z, 18));
    return ['Buenos Aires' => 'Buenos Aires (CABA y provincia)', 'Cordoba' => 'Córdoba y centro / norte', 'Mendoza' => 'Mendoza', 'Salta' => 'Salta',
        'Jujuy' => 'Jujuy', 'Tucuman' => 'Tucumán', 'Catamarca' => 'Catamarca', 'La Rioja' => 'La Rioja', 'San Juan' => 'San Juan',
        'San Luis' => 'San Luis', 'Rio Gallegos' => 'Santa Cruz', 'Ushuaia' => 'Tierra del Fuego'][$c] ?? $c;
}

/** Fuente / medio, al estilo de Google Analytics. */
function p_fuente_medio(array $o): string
{
    $src = strtolower(trim((string)($o['utm_source'] ?? '')));
    $med = strtolower(trim((string)($o['utm_medium'] ?? '')));
    if ($src !== '') return $src . ' / ' . ($med ?: '(sin medio)');
    if (!empty($o['gclid'])) return 'google / cpc';
    $host = !empty($o['ref']) ? preg_replace('/^www\./', '', strtolower((string)parse_url($o['ref'], PHP_URL_HOST))) : '';
    if ($host === '') return '(directo) / (ninguno)';
    if (preg_match('/(^|\.)(google|bing|duckduckgo|yahoo|ecosia|brave)\./', $host, $mm)) return $mm[2] . ' / organic';
    return $host . ' / referral';
}

/** Traduce "de dónde vino" a un canal fácil de leer: [canal, detalle]. */
function p_canal(array $o): array
{
    $ref = strtolower((string)($o['ref'] ?? ''));
    $src = strtolower((string)($o['utm_source'] ?? ''));
    $med = strtolower((string)($o['utm_medium'] ?? ''));
    $camp = (string)($o['utm_campaign'] ?? '');
    $host = $ref ? preg_replace('/^www\./', '', (string)parse_url($ref, PHP_URL_HOST)) : '';
    $ias = ['chatgpt' => 'ChatGPT', 'openai' => 'ChatGPT', 'perplexity' => 'Perplexity', 'gemini' => 'Gemini', 'bard.google' => 'Gemini',
        'claude' => 'Claude', 'copilot' => 'Copilot', 'deepseek' => 'DeepSeek', 'grok' => 'Grok', 'meta.ai' => 'Meta AI',
        'you.com' => 'You.com', 'mistral' => 'Mistral', 'phind' => 'Phind', 'poe.com' => 'Poe'];
    foreach ($ias as $k => $n) if (str_contains($src, $k) || str_contains($host, $k)) return ['IA: ' . $n, $host ?: $src];
    if (!empty($o['gclid']) || ($src === 'google' && in_array($med, ['cpc', 'ppc', 'paid', 'sem']))) return ['Google Ads', $camp];
    if ($src !== '') {
        if (preg_match('/facebook|instagram|^fb|^ig|meta/', $src)) return ['Redes: ' . ucfirst($src), $camp];
        if (preg_match('/linkedin/', $src)) return ['Redes: LinkedIn', $camp];
        if (str_contains($src, 'whatsapp')) return ['WhatsApp', $camp];
        if (str_contains($med, 'email') || str_contains($src, 'mail') || str_contains($src, 'brevo') || str_contains($src, 'listmonk') || str_contains($src, 'newsletter')) return ['Email', trim($src . ' ' . $camp)];
        return ['Campaña: ' . $src, trim($med . ' ' . $camp)];
    }
    if (!empty($o['fbclid'])) return ['Redes: Facebook / Instagram', $host];
    if ($host !== '') {
        if (preg_match('/(^|\.)google\./', $host)) return ['Google (búsqueda)', $host];
        if (preg_match('/bing\.com|duckduckgo|yahoo\.|ecosia|brave\.com|yandex|baidu/', $host)) return ['Otros buscadores', $host];
        if (preg_match('/facebook|instagram|fb\.|lnkd|linkedin|t\.co$|twitter|x\.com|tiktok|youtube|reddit|threads/', $host)) return ['Redes: ' . $host, $host];
        if (preg_match('/whatsapp|wa\.me/', $host)) return ['WhatsApp', $host];
        if (preg_match('/mail\.|outlook|gmail/', $host)) return ['Email', $host];
        return ['Otro sitio', $host];
    }
    return ['Directo', 'escribió la dirección, usó un favorito o una app que no dice de dónde viene'];
}

function p_ruta($p): string
{
    $p = (string)$p;
    return preg_match('#^/[^\s<>"\'\\\\]{0,149}$#', $p) ? $p : '';
}

function p_id($v): string
{
    $v = (string)$v;
    return preg_match('/^[a-z0-9]{4,14}$/', $v) ? $v : '';
}

/* ------------------------------------------------------------ guardar lo que manda el sitio */

/** Guarda un aviso del sitio. Devuelve true si lo guardó. */
function p_guardar(array $d, string $ua): bool
{
    $t = $d['t'] ?? '';
    $s = p_id($d['s'] ?? '');
    $pv = p_id($d['pv'] ?? '');
    $ruta = p_ruta($d['p'] ?? '');
    if (!in_array($t, ['pv', 'fin', 'ev'], true) || !$s || !$pv || $ruta === '') return false;
    $ruta = normalizar_ruta($ruta);
    $pdo = dbp();
    $ahora = time();
    $fecha = date('Y-m-d', $ahora);

    if ($t === 'pv') {
        $v = p_id($d['v'] ?? '') ?: $s;
        $existe = $pdo->prepare('SELECT 1 FROM p_sesiones WHERE s = ?');
        $existe->execute([$s]);
        if (!$existe->fetchColumn()) {
            $o = is_array($d['o'] ?? null) ? $d['o'] : [];
            [$canal, $det] = $o ? p_canal($o) : ['Directo', ''];
            $z = preg_replace('#[^A-Za-z_/\-+0-9]#', '', (string)($d['z'] ?? ''));
            $pdo->prepare('INSERT OR IGNORE INTO p_sesiones (s, v, n, ts, ts_fin, fecha, hora, dow, canal, det, fm, ref, camp, ent, sal, disp, so, nav, w, pais, prov, idioma)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
                $s, $v, max(1, min(9999, (int)($d['n'] ?? 1))), $ahora, $ahora, $fecha, (int)date('G', $ahora), (int)date('N', $ahora),
                p_limpio($canal, 60), p_limpio($det, 150), p_limpio($o ? p_fuente_medio($o) : '(directo) / (ninguno)', 80),
                p_limpio($o['ref'] ?? '', 200), p_limpio($o['utm_campaign'] ?? '', 80), $ruta, $ruta,
                p_dispositivo($ua), p_sistema($ua), p_navegador($ua), max(0, min(9999, (int)($d['w'] ?? 0))),
                p_pais($z), p_provincia($z), p_limpio(preg_replace('/[^A-Za-z\-]/', '', (string)($d['l'] ?? '')), 12),
            ]);
        }
        $ins = $pdo->prepare('INSERT OR IGNORE INTO p_vistas (pv, s, ts, fecha, ruta, titulo, ant) VALUES (?,?,?,?,?,?,?)');
        $ins->execute([$pv, $s, $ahora, $fecha, $ruta, p_limpio($d['ti'] ?? '', 120), normalizar_ruta(p_ruta($d['ant'] ?? '')) ?: null]);
        if ($ins->rowCount()) {
            $pdo->prepare('UPDATE p_sesiones SET paginas = paginas + 1, ts_fin = ?, sal = ? WHERE s = ?')->execute([$ahora, $ruta, $s]);
        }
    } elseif ($t === 'fin') {
        $dur = max(0, min(36000, (int)($d['d'] ?? 0)));
        $sc = max(0, min(100, (int)($d['sc'] ?? 0)));
        $pdo->prepare('UPDATE p_vistas SET dur = MAX(dur, ?), scroll = MAX(scroll, ?) WHERE pv = ? AND s = ?')->execute([$dur, $sc, $pv, $s]);
        $pdo->prepare('UPDATE p_sesiones SET dur = (SELECT COALESCE(SUM(dur), 0) FROM p_vistas WHERE s = ?), ts_fin = MAX(ts_fin, ?) WHERE s = ?')->execute([$s, $ahora, $s]);
    } else {
        $n = 0;
        $contacto = 0;
        $ins = $pdo->prepare('INSERT INTO p_acciones (s, ts, fecha, ruta, accion, detalle) VALUES (?,?,?,?,?,?)');
        foreach (array_slice((array)($d['a'] ?? []), 0, 20) as $x) {
            if (!is_array($x) || !preg_match('/^[a-z0-9_]{2,40}$/i', (string)($x['e'] ?? ''))) continue;
            $det = [];
            foreach (array_slice((array)($x['d'] ?? []), 0, 4, true) as $k => $v) {
                if (preg_match('/^[a-z0-9_]{1,20}$/i', (string)$k) && is_scalar($v)) $det[$k] = p_limpio($v, 60);
            }
            $ins->execute([$s, $ahora, $fecha, $ruta, strtolower($x['e']), $det ? json_encode($det, JSON_UNESCAPED_UNICODE) : null]);
            $n++;
            if (in_array(strtolower($x['e']), ACCIONES_CONTACTO, true)) $contacto = 1;
        }
        if ($n) $pdo->prepare('UPDATE p_sesiones SET acciones = acciones + ?, contacto = MAX(contacto, ?), ts_fin = MAX(ts_fin, ?) WHERE s = ?')->execute([$n, $contacto, $ahora, $s]);
    }

    // Limpieza de vez en cuando: se guardan 13 meses
    if (mt_rand(1, 500) === 1) {
        $corte = date('Y-m-d', strtotime('-400 days'));
        foreach (['p_sesiones', 'p_vistas', 'p_acciones'] as $tabla) $pdo->prepare("DELETE FROM $tabla WHERE fecha < ?")->execute([$corte]);
    }
    return true;
}

/* ------------------------------------------------------------ números para el panel */

// Filtros que se pueden tocar en las tablas (campo de p_sesiones => texto)
const FILTROS_PERSONAS = [
    'canal' => 'Canal', 'fm' => 'Fuente / medio', 'camp' => 'Campaña', 'disp' => 'Dispositivo', 'pais' => 'País',
    'prov' => 'Provincia', 'so' => 'Sistema', 'nav' => 'Navegador', 'idioma' => 'Idioma', 'ent' => 'Entró por',
    'nueva' => 'Nueva o vuelve', 'pag' => 'Vio la página', 'contacto' => 'Contactó',
];

function p_filtro_sql(array $q, string $desde, string $hasta): array
{
    $w = ['fecha BETWEEN ? AND ?'];
    $p = [$desde, $hasta];
    foreach (FILTROS_PERSONAS as $k => $_) {
        $v = trim((string)($q["f_$k"] ?? ''));
        if ($v === '') continue;
        if ($k === 'nueva') { $w[] = $v === 'Nueva' ? 'n = 1' : 'n > 1'; continue; }
        if ($k === 'contacto') { $w[] = $v === 'Sí' ? 'contacto = 1' : 'contacto = 0'; continue; }
        if ($k === 'pag') { $w[] = 's IN (SELECT s FROM p_vistas WHERE ruta = ? AND fecha BETWEEN ? AND ?)'; array_push($p, $v, $desde, $hasta); continue; }
        $w[] = "$k = ?";
        $p[] = $v;
    }
    return ['sql' => implode(' AND ', $w), 'p' => $p];
}

function p_kpis(array $q, string $desde, string $hasta): array
{
    $f = p_filtro_sql($q, $desde, $hasta);
    $r = consulta("SELECT COUNT(*) visitas, COUNT(DISTINCT v) personas, SUM(n = 1) nuevas, SUM(paginas) paginas,
                          SUM(paginas <= 1 AND acciones = 0) rebote, AVG(dur) dur, SUM(contacto) contactos,
                          SUM(canal LIKE 'IA:%') desde_ia, SUM(canal IN ('Google (búsqueda)', 'Otros buscadores')) desde_buscador
                   FROM p_sesiones WHERE {$f['sql']}", $f['p'])[0];
    $v = (int)$r['visitas'];
    return [
        'visitas' => $v, 'personas' => (int)$r['personas'],
        'nuevas_pct' => $v ? 100 * $r['nuevas'] / $v : null,
        'paginas' => (int)$r['paginas'], 'paginas_visita' => $v ? $r['paginas'] / $v : null,
        'rebote_pct' => $v ? 100 * $r['rebote'] / $v : null, 'dur' => $v ? (float)$r['dur'] : null,
        'contactos' => (int)$r['contactos'], 'conversion_pct' => $v ? 100 * $r['contactos'] / $v : null,
        'desde_ia' => (int)$r['desde_ia'], 'desde_buscador' => (int)$r['desde_buscador'],
    ];
}

/** Agrupa las visitas por un campo y calcula lo de siempre. */
function p_agrupar(string $campo, array $f, int $limite = 50): array
{
    return consulta("SELECT $campo valor, COUNT(*) visitas, COUNT(DISTINCT v) personas, ROUND(AVG(paginas), 2) paginas_visita,
                            ROUND(AVG(dur)) dur, ROUND(100.0 * SUM(paginas <= 1 AND acciones = 0) / COUNT(*)) rebote,
                            SUM(contacto) contactos, ROUND(100.0 * SUM(contacto) / COUNT(*), 1) conversion
                     FROM p_sesiones WHERE {$f['sql']} GROUP BY $campo ORDER BY visitas DESC LIMIT $limite", $f['p']);
}

function datos_personas(array $q): array
{
    dbp();
    $ff = filtros($q); // solo para leer desde / hasta con las mismas reglas que el resto del panel
    $desde = $ff['desde'];
    $hasta = $ff['hasta'];
    $largo = (int)round((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
    $desdeAnt = date('Y-m-d', strtotime("$desde -$largo days"));
    $hastaAnt = date('Y-m-d', strtotime("$desde -1 day"));
    $f = p_filtro_sql($q, $desde, $hasta);
    $sesSub = "SELECT s FROM p_sesiones WHERE {$f['sql']}";

    // Día por día (o por hora si son 3 días o menos)
    $porHora = $largo <= 3;
    $dias = lista_dias($desde, $hasta);
    $serie = [];
    if ($porHora) {
        $ejes = [];
        foreach ($dias as $d) for ($h = 0; $h < 24; $h++) $ejes[] = sprintf('%s %02d', $d, $h);
        $filas = consulta("SELECT fecha || ' ' || printf('%02d', hora) eje, COUNT(*) visitas, COUNT(DISTINCT v) personas, SUM(contacto) contactos, SUM(paginas) paginas FROM p_sesiones WHERE {$f['sql']} GROUP BY eje", $f['p']);
    } else {
        $ejes = $dias;
        $filas = consulta("SELECT fecha eje, COUNT(*) visitas, COUNT(DISTINCT v) personas, SUM(contacto) contactos, SUM(paginas) paginas FROM p_sesiones WHERE {$f['sql']} GROUP BY eje", $f['p']);
    }
    $idx = array_column($filas, null, 'eje');
    foreach (['visitas', 'personas', 'contactos', 'paginas'] as $m) {
        $serie[$m] = array_map(fn($e) => (int)($idx[$e][$m] ?? 0), $ejes);
    }

    // De dónde vienen
    $canales = p_agrupar('canal', $f);
    $entradaPorCanal = [];
    foreach (consulta("SELECT canal, ent, COUNT(*) n FROM p_sesiones WHERE {$f['sql']} GROUP BY canal, ent ORDER BY n DESC", $f['p']) as $r) {
        if (count($entradaPorCanal[$r['canal']] ?? []) < 3) $entradaPorCanal[$r['canal']][] = ['ruta' => $r['ent'], 'n' => (int)$r['n']];
    }
    $referidos = consulta("SELECT LOWER(REPLACE(REPLACE(REPLACE(ref, 'https://', ''), 'http://', ''), 'www.', '')) url, COUNT(*) visitas, SUM(contacto) contactos FROM p_sesiones WHERE {$f['sql']} AND ref <> '' GROUP BY url ORDER BY visitas DESC LIMIT 40", $f['p']);
    foreach ($referidos as &$r) $r['sitio'] = explode('/', $r['url'])[0];
    unset($r);
    $refSitios = [];
    foreach ($referidos as $r) {
        $x = &$refSitios[$r['sitio']];
        $x = ['valor' => $r['sitio'], 'visitas' => ($x['visitas'] ?? 0) + $r['visitas'], 'contactos' => ($x['contactos'] ?? 0) + $r['contactos']];
        unset($x);
    }
    usort($refSitios, fn($a, $b) => $b['visitas'] <=> $a['visitas']);

    // Páginas
    $paginas = consulta("
        SELECT pv.ruta, MAX(pv.titulo) titulo, COUNT(*) vistas, COUNT(DISTINCT pv.s) visitas,
               ROUND(AVG(NULLIF(pv.dur, 0))) dur, ROUND(AVG(NULLIF(pv.scroll, 0))) scroll,
               (SELECT COUNT(*) FROM p_sesiones x WHERE x.ent = pv.ruta AND x.s IN ($sesSub)) entradas,
               (SELECT COUNT(*) FROM p_sesiones x WHERE x.sal = pv.ruta AND x.s IN ($sesSub)) salidas,
               (SELECT COUNT(*) FROM p_sesiones x WHERE x.contacto = 1 AND x.s IN (SELECT s FROM p_vistas y WHERE y.ruta = pv.ruta) AND x.s IN ($sesSub)) contactos
        FROM p_vistas pv WHERE pv.s IN ($sesSub) GROUP BY pv.ruta ORDER BY vistas DESC LIMIT 200",
        array_merge($f['p'], $f['p'], $f['p'], $f['p']));
    foreach ($paginas as &$r) {
        [$r['seccion'], $r['tipo_pagina']] = clasificar_ruta($r['ruta']);
        $r['salida_pct'] = $r['visitas'] ? round(100 * $r['salidas'] / $r['visitas']) : null;
        $r['conversion'] = $r['visitas'] ? round(100 * $r['contactos'] / $r['visitas'], 1) : null;
    }
    unset($r);
    $vistas = array_column($paginas, 'ruta');
    $nunca = array_values(array_filter(paginas_sitemap(), fn($r) => !in_array($r, $vistas, true)));

    // Recorridos: el camino de cada visita (las primeras 4 páginas)
    $secuencias = [];
    foreach (consulta("SELECT s, ruta FROM p_vistas WHERE s IN ($sesSub) ORDER BY s, ts, rowid", $f['p']) as $r) $secuencias[$r['s']][] = $r['ruta'];
    $contactoSes = array_column(consulta("SELECT s, contacto FROM p_sesiones WHERE {$f['sql']}", $f['p']), 'contacto', 's');
    $caminos = $antes = $despues = [];
    foreach ($secuencias as $s => $seq) {
        $limpia = [];
        foreach ($seq as $r) if (end($limpia) !== $r) $limpia[] = $r; // recargar la misma página no cuenta como paso
        $k = implode(' → ', array_slice($limpia, 0, 4)) . (count($limpia) > 4 ? ' → …' : '');
        $caminos[$k]['n'] = ($caminos[$k]['n'] ?? 0) + 1;
        $caminos[$k]['contactos'] = ($caminos[$k]['contactos'] ?? 0) + (int)($contactoSes[$s] ?? 0);
        foreach ($limpia as $i => $r) {
            $a = $i ? $limpia[$i - 1] : '(llegó al sitio)';
            $b = $limpia[$i + 1] ?? '(se fue)';
            $antes[$r][$a] = ($antes[$r][$a] ?? 0) + 1;
            $despues[$r][$b] = ($despues[$r][$b] ?? 0) + 1;
        }
    }
    arsort($caminos);
    uasort($caminos, fn($a, $b) => $b['n'] <=> $a['n']);
    $caminos = array_slice(array_map(fn($k, $v) => ['camino' => $k] + $v, array_keys($caminos), $caminos), 0, 40);
    $explorar = [];
    foreach (array_slice($vistas, 0, 60) as $r) {
        arsort($antes[$r]);
        arsort($despues[$r]);
        $explorar[$r] = ['antes' => array_slice($antes[$r] ?? [], 0, 8, true), 'despues' => array_slice($despues[$r] ?? [], 0, 8, true)];
    }

    // Embudo
    $e = consulta("SELECT COUNT(*) a, SUM(paginas >= 2) b, SUM(paginas >= 2 AND s IN (SELECT s FROM p_vistas WHERE ruta IN ('/posicionamiento-en-ia/', '/seo/', '/publicidad-digital/', '/diseno-web/', '/auditoria-ux-ui/', '/funnels-de-venta/', '/crm/'))) c,
                          SUM(acciones > 0) d, SUM(contacto) e FROM p_sesiones WHERE {$f['sql']}", $f['p'])[0];
    $embudo = [
        ['paso' => 'Entraron al sitio', 'n' => (int)$e['a']],
        ['paso' => 'Vieron 2 páginas o más', 'n' => (int)$e['b']],
        ['paso' => 'De esas, vieron una página de servicio', 'n' => (int)$e['c']],
        ['paso' => 'Tocaron algo (link, botón, mail…)', 'n' => (int)$e['d']],
        ['paso' => 'Te contactaron', 'n' => (int)$e['e']],
    ];

    // Qué hacen
    $acciones = consulta("SELECT accion, COUNT(*) veces, COUNT(DISTINCT s) visitas FROM p_acciones WHERE s IN ($sesSub) GROUP BY accion ORDER BY veces DESC", $f['p']);
    foreach ($acciones as &$a) {
        $a['nombre'] = NOMBRES_ACCIONES[$a['accion']] ?? str_replace('_', ' ', $a['accion']);
        $a['contacto'] = in_array($a['accion'], ACCIONES_CONTACTO, true);
    }
    unset($a);
    $accionesPagina = consulta("SELECT accion, ruta, COUNT(*) veces FROM p_acciones WHERE s IN ($sesSub) GROUP BY accion, ruta ORDER BY veces DESC LIMIT 60", $f['p']);
    $accionesDetalle = consulta("SELECT accion, detalle, COUNT(*) veces FROM p_acciones WHERE s IN ($sesSub) AND detalle IS NOT NULL GROUP BY accion, detalle ORDER BY veces DESC LIMIT 60", $f['p']);
    foreach ($accionesDetalle as &$a) {
        $d = json_decode((string)$a['detalle'], true) ?: [];
        $a['texto'] = implode(' · ', array_filter([$d['texto'] ?? '', $d['sitio'] ?? '', $d['a'] ?? '', $d['form'] ?? '']));
        unset($a['detalle']);
    }
    unset($a);

    // Quién visita
    $grupo = fn($campo) => p_agrupar($campo, $f, 30);
    $pantallas = consulta("SELECT CASE WHEN w = 0 THEN '(sin dato)' WHEN w < 480 THEN 'Celular chico (menos de 480)' WHEN w < 768 THEN 'Celular grande (480 a 767)'
                                WHEN w < 1024 THEN 'Tablet (768 a 1023)' WHEN w < 1440 THEN 'Compu (1024 a 1439)' ELSE 'Pantalla grande (1440 o más)' END valor,
                                COUNT(*) visitas, SUM(contacto) contactos, ROUND(100.0 * SUM(contacto) / COUNT(*), 1) conversion
                         FROM p_sesiones WHERE {$f['sql']} GROUP BY valor ORDER BY visitas DESC", $f['p']);
    $recurrencia = consulta("SELECT CASE WHEN n = 1 THEN 'Primera vez' WHEN n = 2 THEN 'Segunda vez' WHEN n <= 5 THEN 'De 3 a 5 veces' ELSE '6 veces o más' END valor,
                                    COUNT(*) visitas, COUNT(DISTINCT v) personas, SUM(contacto) contactos, ROUND(100.0 * SUM(contacto) / COUNT(*), 1) conversion, MIN(n) orden
                             FROM p_sesiones WHERE {$f['sql']} GROUP BY valor ORDER BY orden", $f['p']);
    $horas = array_fill(0, 24, 0);
    foreach (consulta("SELECT hora, COUNT(*) n FROM p_sesiones WHERE {$f['sql']} GROUP BY hora", $f['p']) as $r) $horas[(int)$r['hora']] = (int)$r['n'];
    $dows = array_fill(1, 7, 0);
    foreach (consulta("SELECT dow, COUNT(*) n FROM p_sesiones WHERE {$f['sql']} GROUP BY dow", $f['p']) as $r) $dows[(int)$r['dow']] = (int)$r['n'];

    // Visita por visita (las últimas 150)
    $lista = consulta("SELECT s, v, n, ts, ts_fin, canal, det, fm, camp, ent, disp, so, nav, pais, prov, idioma, paginas, dur, acciones, contacto FROM p_sesiones WHERE {$f['sql']} ORDER BY ts DESC LIMIT 150", $f['p']);
    if ($lista) {
        $ids = array_column($lista, 's');
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $pags = $accs = [];
        foreach (consulta("SELECT s, ts, ruta, titulo, dur, scroll FROM p_vistas WHERE s IN ($marcas) ORDER BY ts, rowid", $ids) as $r) $pags[$r['s']][] = $r;
        foreach (consulta("SELECT s, ts, ruta, accion, detalle FROM p_acciones WHERE s IN ($marcas) ORDER BY ts, id", $ids) as $r) {
            $d = json_decode((string)$r['detalle'], true) ?: [];
            $r['nombre'] = NOMBRES_ACCIONES[$r['accion']] ?? str_replace('_', ' ', $r['accion']);
            $r['texto'] = implode(' · ', array_filter([$d['texto'] ?? '', $d['sitio'] ?? '', $d['a'] ?? '']));
            unset($r['detalle']);
            $accs[$r['s']][] = $r;
        }
        foreach ($lista as &$x) {
            $x['vistas'] = $pags[$x['s']] ?? [];
            $x['hechos'] = $accs[$x['s']] ?? [];
            unset($x['v']);
        }
        unset($x);
    }

    return [
        'desde' => $desde, 'hasta' => $hasta, 'por_hora' => $porHora, 'ejes' => $ejes, 'serie' => $serie,
        'kpis' => p_kpis($q, $desde, $hasta), 'kpis_ant' => p_kpis($q, $desdeAnt, $hastaAnt),
        'canales' => $canales, 'entrada_canal' => $entradaPorCanal,
        'fuentes' => p_agrupar('fm', $f), 'campanas' => array_values(array_filter(p_agrupar('camp', $f), fn($r) => $r['valor'] !== '')),
        'referidos' => array_slice($refSitios, 0, 30), 'referidos_url' => $referidos,
        'ias' => array_values(array_filter($canales, fn($r) => str_starts_with((string)$r['valor'], 'IA:'))),
        'paginas' => $paginas, 'nunca' => $nunca, 'caminos' => $caminos, 'explorar' => $explorar, 'embudo' => $embudo,
        'acciones' => $acciones, 'acciones_pagina' => $accionesPagina, 'acciones_detalle' => $accionesDetalle,
        'dispositivos' => $grupo('disp'), 'recurrencia' => $recurrencia, 'paises' => $grupo('pais'), 'provincias' => array_values(array_filter($grupo('prov'), fn($r) => $r['valor'] !== '')),
        'sistemas' => $grupo('so'), 'navegadores' => $grupo('nav'), 'idiomas' => $grupo('idioma'), 'pantallas' => $pantallas,
        'horas' => $horas, 'dias_semana' => array_values($dows), 'lista' => $lista,
        'bitacora' => bitacora_lista(), 'total' => (int)consulta('SELECT COUNT(*) n FROM p_sesiones')[0]['n'],
    ];
}

/** Métricas de visitas por día para la pantalla "Comparar". */
function p_metricas_comparar(string $desde, string $hasta): array
{
    dbp();
    $out = [];
    foreach (consulta("SELECT fecha, COUNT(*) visitas, COUNT(DISTINCT v) personas, SUM(paginas) paginas, SUM(contacto) contactos,
                              SUM(canal LIKE 'IA:%') ia, SUM(canal = 'Google (búsqueda)') google, SUM(canal = 'Directo') directo, SUM(canal = 'Google Ads') ads
                       FROM p_sesiones WHERE fecha BETWEEN ? AND ? GROUP BY fecha", [$desde, $hasta]) as $r) {
        foreach (['visitas', 'personas', 'paginas', 'contactos', 'ia', 'google', 'directo', 'ads'] as $m) $out[$m][$r['fecha']] = (int)$r[$m];
    }
    return $out;
}
