<?php
/*
 * Informe de Robots del CMS (nació como el panel de robots y posicionamiento de habi.ar).
 * Piezas comunes: dónde se guardan los datos, la lista de robots conocidos
 * y cómo se clasifica cada página del sitio.
 */

if (!function_exists('cms_config')) require_once dirname(__DIR__, 4) . '/lib.php';

// Si pasan más de 30 minutos sin que un robot pida nada, la próxima vez cuenta como visita nueva.
const PAUSA_VISITA = 1800;

/* ------------------------------------------------------------ datos */

/** Carpeta donde se guarda la base de datos: fuera de la web si se puede. */
function carpeta_datos(): string
{
    static $carpeta = null;
    if ($carpeta !== null) return $carpeta;
    $opciones = [];
    /* 'robots_datos' en la ficha del sitio: carpeta propia (Habi sigue usando la suya, fuera de la web) */
    if (!empty(cms_config()['robots_datos'])) $opciones[] = (string) cms_config()['robots_datos'];
    $opciones[] = cms_data() . '/robots-informe';
    foreach ($opciones as $c) {
        if ((is_dir($c) || @mkdir($c, 0750, true)) && is_writable($c)) {
            /* si quedó dentro de la web, cerrada */
            if (str_starts_with(realpath($c) ?: $c, cms_site_dir()) && !file_exists("$c/.htaccess")) {
                @file_put_contents("$c/.htaccess", "Require all denied\n");
            }
            return $carpeta = $c;
        }
    }
    throw new RuntimeException('No hay una carpeta con permiso de escritura para guardar los datos.');
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . carpeta_datos() . '/panel.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA busy_timeout = 4000');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    crear_tablas($pdo);
    return $pdo;
}

function crear_tablas(PDO $pdo): void
{
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS visitas (
        id INTEGER PRIMARY KEY,
        ts INTEGER NOT NULL,
        fecha TEXT NOT NULL,
        hora INTEGER NOT NULL,
        tipo TEXT NOT NULL,          -- robot | ia | buscador
        quien TEXT NOT NULL,         -- nombre del robot o de la IA / buscador de donde vino la persona
        familia TEXT NOT NULL,
        ip TEXT, ua TEXT, metodo TEXT,
        ruta TEXT NOT NULL, seccion TEXT, tipo_pagina TEXT,
        estado INTEGER, ms REAL, bytes INTEGER, referer TEXT,
        verif TEXT NOT NULL DEFAULT 'pendiente'
    );
    CREATE INDEX IF NOT EXISTS visitas_ts ON visitas(ts);
    CREATE INDEX IF NOT EXISTS visitas_quien ON visitas(quien, ts);
    CREATE INDEX IF NOT EXISTS visitas_verif ON visitas(verif);
    CREATE TABLE IF NOT EXISTS verif_ip (
        ip TEXT NOT NULL, quien TEXT NOT NULL, resultado TEXT NOT NULL, detalle TEXT, ts INTEGER,
        PRIMARY KEY (ip, quien)
    );
    CREATE TABLE IF NOT EXISTS metricas (
        fecha TEXT NOT NULL, fuente TEXT NOT NULL, metrica TEXT NOT NULL, valor REAL,
        PRIMARY KEY (fecha, fuente, metrica)
    );
    CREATE TABLE IF NOT EXISTS metricas_pagina (
        fecha TEXT NOT NULL, fuente TEXT NOT NULL, ruta TEXT NOT NULL,
        clics REAL, impresiones REAL, posicion REAL,
        PRIMARY KEY (fecha, fuente, ruta)
    );
    CREATE TABLE IF NOT EXISTS bitacora (
        id INTEGER PRIMARY KEY, fecha TEXT NOT NULL, titulo TEXT NOT NULL,
        categoria TEXT, detalle TEXT, creado INTEGER
    );
    CREATE TABLE IF NOT EXISTS ajustes (clave TEXT PRIMARY KEY, valor TEXT);
    ");
    // Columna nueva: la página a la que se refiere un cambio de la bitácora (vacío = todo el sitio)
    $cols = array_column($pdo->query('PRAGMA table_info(bitacora)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('pagina', $cols, true)) $pdo->exec('ALTER TABLE bitacora ADD COLUMN pagina TEXT');
}

function ajuste(string $clave, $defecto = null)
{
    $st = db()->prepare('SELECT valor FROM ajustes WHERE clave = ?');
    $st->execute([$clave]);
    $v = $st->fetchColumn();
    return $v === false ? $defecto : $v;
}

function guardar_ajuste(string $clave, ?string $valor): void
{
    if ($valor === null) {
        db()->prepare('DELETE FROM ajustes WHERE clave = ?')->execute([$clave]);
        return;
    }
    db()->prepare('INSERT INTO ajustes (clave, valor) VALUES (?, ?)
                   ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor')->execute([$clave, $valor]);
}

/* ------------------------------------------------------------ robots conocidos */

/*
 * Cada robot: nombre, empresa, para qué viene (familia), cómo reconocerlo por su
 * "documento" (user agent) y cómo comprobar que es real:
 *   dns  => el nombre del servidor que lo manda tiene que terminar en estos dominios
 *   ips  => la IP tiene que estar en la lista oficial que publica la empresa
 *   null => la empresa no publica cómo comprobarlo
 * El orden importa: se usa el primero que coincide.
 */
function robots_conocidos(): array
{
    $google = ['googlebot.com', 'google.com', 'googleusercontent.com'];
    return [
        ['ChatGPT-User', 'OpenAI', 'ia_usuario', '/ChatGPT-User/i', ['ips' => ['https://openai.com/chatgpt-user.json']]],
        ['OAI-SearchBot', 'OpenAI', 'ia_busqueda', '/OAI-SearchBot/i', ['ips' => ['https://openai.com/searchbot.json']]],
        ['GPTBot', 'OpenAI', 'ia_aprende', '/GPTBot/i', ['ips' => ['https://openai.com/gptbot.json']]],
        ['Claude-User', 'Anthropic', 'ia_usuario', '/Claude-User/i', ['ips' => ['https://claude.com/crawling/bots.json']]],
        ['Claude-SearchBot', 'Anthropic', 'ia_busqueda', '/Claude-SearchBot/i', ['ips' => ['https://claude.com/crawling/bots.json']]],
        ['ClaudeBot', 'Anthropic', 'ia_aprende', '/ClaudeBot|anthropic-ai/i', ['ips' => ['https://claude.com/crawling/bots.json']]],
        ['Perplexity-User', 'Perplexity', 'ia_usuario', '/Perplexity-User/i', ['ips' => ['https://www.perplexity.com/perplexity-user.json']]],
        ['PerplexityBot', 'Perplexity', 'ia_busqueda', '/PerplexityBot/i', ['ips' => ['https://www.perplexity.com/perplexitybot.json']]],
        ['Google-Extended', 'Google', 'ia_aprende', '/Google-Extended/i', ['dns' => $google]],
        ['Gemini (Google)', 'Google', 'ia_usuario', '/Google-NotebookLM|Gemini-Deep-Research|Google-Gemini/i', ['dns' => $google]],
        ['Google-InspectionTool', 'Google', 'buscador', '/Google-InspectionTool/i', ['dns' => $google]],
        ['GoogleOther', 'Google', 'buscador', '/GoogleOther/i', ['dns' => $google]],
        ['Googlebot', 'Google', 'buscador', '/Googlebot|Storebot-Google|AdsBot-Google|Mediapartners-Google|Google-Site-Verification|FeedFetcher-Google/i', ['dns' => $google]],
        ['Bingbot', 'Microsoft', 'buscador', '/bingbot|BingPreview|msnbot|adidxbot/i', ['dns' => ['search.msn.com']]],
        ['Copilot (Microsoft)', 'Microsoft', 'ia_usuario', '/Copilot|Bing-?Chat/i', null],
        ['Applebot-Extended', 'Apple', 'ia_aprende', '/Applebot-Extended/i', ['dns' => ['applebot.apple.com']]],
        ['Applebot', 'Apple', 'buscador', '/Applebot/i', ['dns' => ['applebot.apple.com']]],
        ['Meta AI', 'Meta', 'ia_aprende', '/meta-externalagent|meta-externalfetcher|FacebookBot/i', null],
        ['Facebook (vista previa)', 'Meta', 'otro', '/facebookexternalhit|facebookcatalog/i', null],
        ['DuckAssistBot', 'DuckDuckGo', 'ia_usuario', '/DuckAssistBot/i', null],
        ['DuckDuckBot', 'DuckDuckGo', 'buscador', '/DuckDuckBot/i', null],
        ['MistralAI-User', 'Mistral', 'ia_usuario', '/MistralAI-User/i', null],
        ['Amazonbot', 'Amazon', 'ia_aprende', '/Amazonbot/i', ['dns' => ['crawl.amazonbot.amazon']]],
        ['YouBot', 'You.com', 'ia_busqueda', '/YouBot/i', null],
        ['CCBot', 'Common Crawl', 'ia_aprende', '/CCBot/i', null],
        ['Bytespider', 'ByteDance', 'ia_aprende', '/Bytespider/i', null],
        ['cohere-ai', 'Cohere', 'ia_aprende', '/cohere-ai|cohere-training/i', null],
        ['YandexBot', 'Yandex', 'buscador', '/YandexBot|YandexMobileBot/i', ['dns' => ['yandex.ru', 'yandex.net', 'yandex.com']]],
        ['Baiduspider', 'Baidu', 'buscador', '/Baiduspider/i', ['dns' => ['baidu.com', 'baidu.jp']]],
        ['PetalBot', 'Huawei', 'buscador', '/PetalBot/i', ['dns' => ['petalsearch.com']]],
        ['Herramienta SEO', 'Varias', 'seo', '/AhrefsBot|SemrushBot|MJ12bot|DotBot|rogerbot|Screaming Frog|SiteAuditBot|DataForSeoBot|serpstatbot|BLEXBot/i', null],
        ['Otro robot', 'Desconocida', 'otro', '/bot\b|bot\/|crawl|spider|slurp|fetcher|scrapy|python-requests|curl\/|wget|headless/i', null],
    ];
}

/** Familias en palabras simples. */
function nombres_familias(): array
{
    return [
        'buscador' => 'Buscador (Google, Bing…)',
        'ia_aprende' => 'IA que lee para aprender',
        'ia_busqueda' => 'IA que busca para responder',
        'ia_usuario' => 'IA leyendo porque alguien le preguntó',
        'seo' => 'Herramienta de SEO',
        'otro' => 'Otro robot',
        'ia' => 'Persona que llegó desde una IA',
        'busq' => 'Persona que llegó desde un buscador',
    ];
}

function identificar_robot(string $ua): ?array
{
    if ($ua === '') return null;
    foreach (robots_conocidos() as [$nombre, $empresa, $familia, $patron, $verif]) {
        if (preg_match($patron, $ua)) {
            return ['nombre' => $nombre, 'empresa' => $empresa, 'familia' => $familia, 'verif' => $verif];
        }
    }
    return null;
}

/** Si una persona llegó desde una IA o un buscador, de cuál. */
function origen_persona(string $referer, string $query): ?array
{
    $ia = [
        'ChatGPT' => '/chatgpt\.com|chat\.openai\.com|utm_source=chatgpt/i',
        'Perplexity' => '/perplexity\.ai|perplexity\.com|utm_source=perplexity/i',
        'Copilot' => '/copilot\.microsoft\.com|bing\.com\/chat|edgeservices\.bing\.com|utm_source=copilot/i',
        'Gemini' => '/gemini\.google\.com|bard\.google\.com|utm_source=gemini/i',
        'Claude' => '/claude\.ai|utm_source=claude/i',
        'Otras IA' => '/meta\.ai|deepseek\.com|grok\.com|x\.ai\/|you\.com|poe\.com|chat\.mistral\.ai|phind\.com|kagi\.com\/assistant/i',
    ];
    $texto = $referer . ' ' . $query;
    foreach ($ia as $nombre => $patron) {
        if (preg_match($patron, $texto)) return ['nombre' => $nombre, 'tipo' => 'ia', 'familia' => 'ia'];
    }
    $busq = [
        'Google' => '/\/\/(www\.)?google\.[a-z.]+/i',
        'Bing' => '/\/\/(www\.)?bing\.com/i',
        'DuckDuckGo' => '/duckduckgo\.com/i',
        'Yahoo' => '/search\.yahoo\./i',
        'Ecosia' => '/ecosia\.org/i',
    ];
    foreach ($busq as $nombre => $patron) {
        if (preg_match($patron, $referer)) return ['nombre' => $nombre, 'tipo' => 'buscador', 'familia' => 'busq'];
    }
    return null;
}

/* ------------------------------------------------------------ páginas */

/** Grupos de páginas propios del sitio, para clasificar: 'robots_grupos' => ['Página de servicio' => ['seo', 'crm'], …]. */
function grupos_sitio(): array
{
    $g = cms_config()['robots_grupos'] ?? [];
    return is_array($g) ? $g : [];
}

/** Devuelve [sección, tipo de página] para una ruta como /blog/que-es-aeo-y-geo/ */
function clasificar_ruta(string $ruta, int $estado = 200): array
{
    $ruta = '/' . ltrim($ruta, '/');
    $partes = array_values(array_filter(explode('/', $ruta), 'strlen'));
    $primero = $partes[0] ?? '';
    $seccion = $primero === '' ? 'Portada' : $primero;
    if (preg_match('/\.(txt|xml|md)$/i', $ruta)) {
        $tipo = 'Archivo para robots (robots, sitemap, llms, .md)';
        if (count($partes) === 1) $seccion = 'Archivos para robots';
    } elseif ($primero === '') {
        $tipo = 'Portada';
    } elseif ($primero === 'blog') {
        $tipo = count($partes) > 1 ? 'Artículo del blog' : 'Índice del blog';
    } elseif (($grupo = array_key_first(array_filter(grupos_sitio(), fn($l) => in_array($primero, (array) $l, true)))) !== null) {
        $tipo = (string) $grupo;
    } elseif (str_starts_with($primero, 'politica')) {
        $tipo = 'Legal';
    } elseif (preg_match('/\.(css|js|png|jpe?g|svg|webp|gif|ico|woff2?)$/i', $ruta)) {
        $tipo = 'Imagen, estilo o fuente';
        $seccion = 'Recursos';
    } else {
        $tipo = 'Otra';
    }
    if ($estado >= 400) $tipo = 'Página que no existe o con error';
    return [$seccion, $tipo];
}

/** Rutas de las páginas que figuran en el sitemap (las que queremos que vean). */
function paginas_sitemap(): array
{
    $raiz = $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__, 2);
    $xml = @file_get_contents(rtrim($raiz, '/') . '/sitemap.xml');
    if (!$xml) $xml = @file_get_contents(dirname(__DIR__, 2) . '/sitemap.xml');
    if (!$xml) return [];
    preg_match_all('#<loc>\s*https?://[^/<]+(/[^<]*)\s*</loc>#i', $xml, $m);
    return array_values(array_unique($m[1]));
}

function normalizar_ruta(string $ruta): string
{
    $ruta = parse_url($ruta, PHP_URL_PATH) ?? '/';
    $ruta = '/' . ltrim($ruta, '/');
    return preg_replace('#/index\.html$#', '/', $ruta);
}

/** IP real del visitante (si algún día se activa el proxy de Cloudflare, se usa la que Cloudflare informa). */
function ip_visitante(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $cf = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
        $cloudflare = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
            '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
            '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];
        require_once __DIR__ . '/verificar.php';
        foreach ($cloudflare as $r) if (ip_en_rango($ip, $r)) return $cf;
    }
    return $ip;
}

function esc($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Dominio del sitio (sin www), para Search Console, Bing y los textos. */
function sitio_dominio(): string
{
    $h = (string) (parse_url((string) (cms_config()['sitio_url'] ?? ''), PHP_URL_HOST) ?: preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    return preg_replace('/^www\./', '', $h);
}

/** Anota una visita de robot (o de una persona que llega desde una IA o un buscador) para el informe. Nunca falla. */
function anotar_en_informe(string $ua, string $referer, string $query, string $ruta, string $metodo, int $estado, float $ms = 0, int $bytes = 0): void
{
    try {
        $quien = null;
        $verif = '';
        $robot = identificar_robot($ua);
        if ($robot) {
            $quien = ['tipo' => 'robot', 'nombre' => $robot['nombre'], 'familia' => $robot['familia']];
            $verif = $robot['verif'] ? 'pendiente' : 'sin_metodo';
        } else {
            $origen = origen_persona($referer, $query);
            if ($origen && preg_match('/^(html?|php|)$/', strtolower(pathinfo($ruta, PATHINFO_EXTENSION)))) {
                $quien = ['tipo' => $origen['tipo'], 'nombre' => $origen['nombre'], 'familia' => $origen['familia']];
                $verif = 'persona';
            }
        }
        if (!$quien) return;
        $ip = ip_visitante();
        $rn = normalizar_ruta($ruta);
        [$seccion, $tipo_pagina] = clasificar_ruta($rn, $estado);
        if ($quien['tipo'] === 'robot') {
            $st = db()->prepare('SELECT resultado FROM verif_ip WHERE ip = ? AND quien = ?');
            $st->execute([$ip, $quien['nombre']]);
            $prev = $st->fetchColumn();
            if ($prev) $verif = $prev;
        }
        $ahora = time();
        db()->prepare('INSERT INTO visitas (ts, fecha, hora, tipo, quien, familia, ip, ua, metodo, ruta, seccion, tipo_pagina, estado, ms, bytes, referer, verif)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$ahora, date('Y-m-d', $ahora), (int) date('G', $ahora), $quien['tipo'], $quien['nombre'], $quien['familia'],
                       $ip, $ua, $metodo, $rn, $seccion, $tipo_pagina, $estado, $ms, $bytes, $referer, $verif]);
    } catch (Throwable $e) {
        // la página ya se entregó: si anotar falla, no pasa nada
    }
}
