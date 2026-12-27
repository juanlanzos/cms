<?php
declare(strict_types=1);
/**
 * Módulo Robots: aviso automático a Bing y a los que comparten IndexNow cuando una página del sitio es nueva, cambia o
 * se saca. Da igual cómo cambió: desde el panel, desde GitHub o a mano. Google no usa IndexNow (lee el sitemap).
 *
 * - Cuándo: lo despierta la visita de un robot (anotar.php), después de entregar la página, como mucho una vez por hora.
 * - Qué mira: las direcciones del sitemap.xml del sitio. En cada vuelta pide hasta 25 páginas (primero las nuevas, después
 *   las que hace más que no mira) y compara título, descripción y texto principal con la vez anterior.
 * - Qué avisa: solo lo que cambió, y la misma página como mucho una vez cada 20 horas. La primera vez avisa todas.
 * - Prendido solo si el sitio tiene su clave (ver cms_robots_indexnow_activo en archivos.php) y el ajuste "indexnow" en sí.
 * - Estado en data/robots-indexnow/estado.json; cada envío queda en data/robots/indexnow.log.
 */

require_once __DIR__ . '/archivos.php';

const CMS_INDEXNOW_CADA = 3600;          // segundos entre vueltas
const CMS_INDEXNOW_PAGINAS = 25;         // páginas que se miran por vuelta
const CMS_INDEXNOW_SEGUNDOS = 15;        // tope de tiempo por vuelta para mirar páginas
const CMS_INDEXNOW_DESCANSO = 72000;     // la misma página, como mucho una vez cada 20 horas

function cms_indexnow_marca(): string { return cms_data('robots-indexnow') . '/ultima-vuelta'; }

/** Barato: una lectura de fecha. Si toca, deja la vuelta para cuando la página ya se entregó. */
function cms_indexnow_tal_vez(): void
{
    static $puesto = false;
    if ($puesto || PHP_SAPI === 'cli') return;
    if ((int) @filemtime(cms_indexnow_marca()) > time() - CMS_INDEXNOW_CADA) return;
    if (cms_robots_indexnow_activo() === '') return;
    $puesto = true;
    register_shutdown_function(function () {
        try {
            if (function_exists('litespeed_finish_request')) litespeed_finish_request();
            elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            else { while (ob_get_level() > 0) ob_end_flush(); flush(); }
            cms_indexnow_vuelta();
        } catch (Throwable $e) {
            error_log('CMS IndexNow: ' . $e->getMessage());
        }
    });
}

/** https://dominio del sitio, solo si es uno de los suyos (config 'sitio_url' o 'site_domains'). '' si no. */
function cms_indexnow_origen(): string
{
    $c = cms_config();
    $origen = cms_robots_origen();
    if (!empty($c['sitio_url'])) return $origen;
    $sin = fn($h) => preg_replace('/^www\./', '', strtolower((string) $h));
    return in_array($sin(parse_url($origen, PHP_URL_HOST)), array_map($sin, (array) ($c['site_domains'] ?? [])), true) ? $origen : '';
}

/** Guarda sin anotarlo para GitHub (cms_write_json lo anotaría en cada vuelta). */
function cms_indexnow_guardar(string $archivo, array $datos): void
{
    $tmp = $archivo . '.' . bin2hex(random_bytes(4)) . '.tmp';
    file_put_contents($tmp, json_encode($datos, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    rename($tmp, $archivo);
}

/** Pide una dirección del propio sitio. null si no contestó 200. */
function cms_indexnow_pedir(string $url): ?string
{
    $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true, 'follow_location' => 0,
        'header' => "User-Agent: CMS-aviso\r\n"]]);
    $txt = @file_get_contents($url, false, $ctx);
    $cod = preg_match('#^HTTP/\S+\s+(\d+)#', (string) ($http_response_header[0] ?? ''), $m) ? (int) $m[1] : 0;
    return $cod === 200 && is_string($txt) ? $txt : null;
}

/** Rutas ("/…") del sitemap del sitio. [] si no se pudo leer. */
function cms_indexnow_rutas(string $origen): array
{
    $propio = cms_site_dir() . '/sitemap.xml';
    $lista = [is_file($propio) ? (string) file_get_contents($propio) : (string) cms_indexnow_pedir($origen . '/sitemap.xml')];
    $locs = function (string $xml): array {
        preg_match_all('#<loc>\s*(.*?)\s*</loc>#s', $xml, $m);
        return array_map(fn($u) => html_entity_decode((string) preg_replace('#^<!\[CDATA\[|\]\]>$#', '', $u), ENT_QUOTES | ENT_XML1, 'UTF-8'), $m[1]);
    };
    $delSitio = fn(string $u) => str_starts_with($u, $origen . '/');
    if (str_contains($lista[0], '<sitemapindex')) {
        $lista = array_map(fn($u) => (string) cms_indexnow_pedir($u), array_slice(array_filter($locs($lista[0]), $delSitio), 0, 10));
        /* si falta una parte no se sabe qué páginas siguen: mejor no hacer nada esta vez */
        if (in_array('', $lista, true)) return [];
    }
    $o = [];
    foreach ($lista as $xml) foreach (array_filter($locs($xml), $delSitio) as $u) $o[substr($u, strlen($origen))] = 1;
    return array_map('strval', array_keys($o));
}

/** Huella de lo que lee un buscador: título, descripción y texto principal. No cambia por estilos, scripts ni menús. */
function cms_indexnow_huella(string $html): string
{
    $m = cms_robots_leer($html);
    return substr(sha1($m['titulo'] . '|' . $m['descripcion'] . '|' . cms_robots_texto($html)), 0, 16);
}

/** Una vuelta: mira, compara y avisa. Devuelve un resumen. */
function cms_indexnow_vuelta(?callable $enviar = null): array
{
    if (cms_robots_indexnow_activo() === '') return ['motivo' => 'apagado'];
    $candado = @fopen(cms_data('robots-indexnow') . '/candado', 'c');
    if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) return ['motivo' => 'ya hay una vuelta en curso'];
    try {
        touch(cms_indexnow_marca());
        ignore_user_abort(true);
        @set_time_limit(90);
        $origen = cms_indexnow_origen();
        if ($origen === '') return ['motivo' => 'el dominio no es del sitio'];
        $archivo = cms_data('robots-indexnow') . '/estado.json';
        $estado = cms_read_json($archivo, []);
        /* ruta => [h: huella, t: cuándo se miró, a: cuándo se avisó, p: por avisar] */
        $urls = (array) ($estado['urls'] ?? []);
        $borradas = (array) ($estado['borradas'] ?? []);
        $rutas = cms_indexnow_rutas($origen);
        /* sitemap vacío o cortado (la mitad o menos de lo conocido): no se toma como que borraron páginas */
        if (!$rutas || count($rutas) * 2 <= count($urls)) return ['motivo' => 'sitemap sin leer o incompleto'];

        foreach ($rutas as $r) if (!isset($urls[$r])) $urls[$r] = ['h' => '', 't' => 0, 'a' => 0, 'p' => true];
        foreach (array_diff(array_map('strval', array_keys($urls)), $rutas) as $r) { unset($urls[$r]); $borradas[] = $r; }
        $borradas = array_values(array_diff(array_unique($borradas), $rutas));

        uasort($urls, fn($x, $y) => $x['t'] <=> $y['t']);
        $fin = microtime(true) + CMS_INDEXNOW_SEGUNDOS;
        $miradas = 0;
        foreach (array_slice(array_map('strval', array_keys($urls)), 0, CMS_INDEXNOW_PAGINAS) as $r) {
            if (microtime(true) > $fin) break;
            $html = cms_indexnow_pedir($origen . $r);
            $urls[$r]['t'] = time();
            $miradas++;
            if ($html === null) continue;
            $h = cms_indexnow_huella($html);
            if ($urls[$r]['h'] !== '' && $urls[$r]['h'] !== $h) $urls[$r]['p'] = true;
            $urls[$r]['h'] = $h;
        }

        $avisar = array_map('strval', array_keys(array_filter($urls, fn($u) => $u['p'] && $u['a'] < time() - CMS_INDEXNOW_DESCANSO)));
        $todas = array_merge($avisar, $borradas);
        $ok = true;
        if ($todas) {
            $ok = ($enviar ?? 'cms_robots_indexnow')($todas);
            /* si no lo recibieron, queda por avisar y se reintenta en la próxima vuelta */
            if ($ok) {
                foreach ($avisar as $r) { $urls[$r]['p'] = false; $urls[$r]['a'] = time(); }
                $borradas = [];
            }
        }
        cms_indexnow_guardar($archivo, ['urls' => $urls, 'borradas' => $borradas]);
        return ['motivo' => 'ok', 'paginas' => count($urls), 'miradas' => $miradas, 'avisadas' => $ok ? count($todas) : 0, 'recibido' => $ok];
    } finally {
        flock($candado, LOCK_UN);
        fclose($candado);
    }
}

/** El panel cambió algo: la próxima visita de un robot hace la vuelta sin esperar la hora. */
function cms_indexnow_pronto(): void
{
    @unlink(cms_indexnow_marca());
}
