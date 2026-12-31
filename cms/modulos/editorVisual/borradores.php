<?php
declare(strict_types=1);
/**
 * Editor que escribe el HTML: bloques guardados para reusar y borradores con link para mostrar antes de publicar.
 * Nada de acá toca los archivos del sitio: los bloques viven en data/bloques.json y los borradores en data/borradores.
 * Poner un bloque en una página sí la cambia, y pasa por cms_lit_insertar() como los demás bloques.
 */

const CMS_BORRADOR_DIAS = 14;

/** La página con los cambios que todavía no se publicaron, sin escribir nada. Con $marcas, cada parte lleva su dirección. */
function cms_lit_con_cambios(string $page, array $nuevo, string $marca, bool $marcas = false): string
{
    $base = cms_lit_marcada($marca, cms_lit_leer($page));
    return cms_lit_escribir($base, cms_lit_cambios($nuevo, cms_lit_contenido($base)), $marcas);
}

/* ───────────────────────── bloques guardados ───────────────────────── */

function cms_bloques(): array { return cms_read_json(cms_data() . '/bloques.json', []); }

/** Cambia la lista de a uno: dos personas guardando a la vez no se pisan. */
function cms_bloques_cambiar(callable $fn): void
{
    $lock = fopen(cms_data() . '/bloques.lock', 'c');
    if ($lock) flock($lock, LOCK_EX);
    try { cms_write_json(cms_data() . '/bloques.json', array_values($fn(cms_bloques()))); }
    finally { if ($lock) { flock($lock, LOCK_UN); fclose($lock); } }
}

/** Lo que muestra el panel (sin el HTML). */
function cms_bloques_lista(): array
{
    return array_map(fn($b) => array_diff_key($b, ['html' => 1, 'reglas' => 1]), cms_bloques());
}

function cms_bloque_buscar(string $id): array
{
    foreach (cms_bloques() as $b) if ($b['id'] === $id) return $b;
    throw new RuntimeException('Ese bloque ya no está guardado');
}

/** Guarda una parte de la página tal como se ve en el editor, con lo que falte publicar incluido. */
function cms_bloque_guardar(string $page, string $k, string $nombre, array $nuevo, string $marca, string $quien): array
{
    $nombre = mb_substr(trim((string) preg_replace('/\s+/', ' ', $nombre)), 0, 60);
    if ($nombre === '') throw new RuntimeException('Poné un nombre para el bloque');
    $d = cms_lit_abrir(cms_lit_con_cambios($page, $nuevo, $marca, true));
    $i = null;
    foreach ($d['map'] as $j) {
        $n = $d['arbol'][$j];
        if (cms_lit_attr(substr($d['html'], $n['a'], $n['b'] - $n['a']), 'data-cms-antes') === $k) { $i = $j; break; }
    }
    if ($i === null) throw new RuntimeException('No encontré esa parte: publicá los cambios y probá de nuevo');
    $t = $d['arbol'][$i]['t'];
    if (in_array($t, ['body', 'main', 'tr', 'td', 'th', 'tbody', 'thead', 'source', 'option'], true)) throw new RuntimeException('Esa parte no se puede guardar sola: elegí una sección, un título, una foto, un botón o una caja');
    $html = cms_lit_etiquetas(cms_lit_fuente($d, $i), function (string $tag) use ($page): string {
        return cms_lit_rutas(cms_lit_attr_sacar(cms_lit_attr_sacar($tag, 'data-cms-antes'), 'id'), $page);
    });
    if (strlen($html) > 300000) throw new RuntimeException('Ese bloque es demasiado grande para guardarlo');
    $todas = cms_lit_reglas($d['html']);
    preg_match_all('#\sdata-e="([a-z0-9]+)"#', $html, $m);
    $L = cms_sections_key($page);
    $b = ['id' => bin2hex(random_bytes(5)), 'nombre' => $nombre, 'seccion' => $L !== '' && preg_match('#^' . preg_quote($L, '#') . '\.\d+(@|$)#', $k) === 1,
          'etiqueta' => $t, 'foto' => preg_match('#<img\b[^>]*?\ssrc="([^"]+)"#i', $html, $f) ? html_entity_decode($f[1]) : '',
          'fecha' => gmdate('c'), 'quien' => $quien, 'html' => $html, 'reglas' => array_intersect_key($todas, array_flip($m[1]))];
    cms_bloques_cambiar(function (array $l) use ($b): array {
        if (count($l) >= 200) throw new RuntimeException('Ya hay 200 bloques guardados: borrá alguno que no uses');
        array_unshift($l, $b);
        return $l;
    });
    return $b;
}

/** Aplica $fn a cada etiqueta de apertura. */
function cms_lit_etiquetas(string $html, callable $fn): string
{
    return (string) preg_replace_callback('#<[a-z](?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', fn($m) => $fn($m[0]), $html);
}

/** Direcciones relativas a la página (img/foto.jpg) pasadas a completas, para que el bloque sirva en cualquier otra. */
function cms_lit_rutas(string $tag, string $page): string
{
    $dir = trim(dirname($page), './');
    $una = function (string $u) use ($dir): string {
        if ($u === '' || preg_match('#^(?:[a-z][a-z0-9+.\-]*:|/|\#|\?|\{)#i', $u)) return $u;
        $o = [];
        foreach (explode('/', ($dir !== '' ? $dir . '/' : '') . $u) as $x) { if ($x === '..') array_pop($o); elseif ($x !== '.') $o[] = $x; }
        return cms_site_url() . implode('/', $o);
    };
    foreach (['src', 'href', 'poster'] as $a) {
        $v = cms_lit_attr($tag, $a);
        if ($v !== null && ($n = $una($v)) !== $v) $tag = cms_lit_attr_poner($tag, $a, $n);
    }
    $v = cms_lit_attr($tag, 'srcset');
    if ($v !== null && !str_contains($v, 'data:')) {
        $n = implode(', ', array_map(function ($x) use ($una) { $p = preg_split('/\s+/', trim($x), 2); return $una($p[0]) . (isset($p[1]) ? ' ' . $p[1] : ''); }, explode(',', $v)));
        if (str_replace(' ', '', $n) !== str_replace(' ', '', $v)) $tag = cms_lit_attr_poner($tag, 'srcset', $n);
    }
    return $tag;
}

/**
 * Dónde entra un bloque chico (un botón, una caja) puesto después de la parte $k: [lista, posición]. Si ahí adentro no puede
 * ir (el medio de un párrafo, un botón), sube hasta la primera caja donde sí.
 */
function cms_lit_lugar(array $d, string $k, string $etiqueta): array
{
    if (cms_gid($k) !== '') throw new RuntimeException('En el menú y el pie no se agregan bloques: se repiten en todas las páginas');
    $cajas = ['div', 'section', 'article', 'main', 'aside', 'header', 'footer', 'figure', 'form', 'nav', 'blockquote', 'td', 'li', 'ul', 'ol'];
    while (($p = strrpos($k, '.')) !== false) {
        $L = substr($k, 0, $p);
        if (!isset($d['map'][$k], $d['map'][$L])) break;
        $n = $d['arbol'][$d['map'][$L]];
        $lista = in_array($n['t'], ['ul', 'ol'], true);
        $suelto = '';
        $de = $n['b'];
        foreach ($n['h'] as $h) { $suelto .= substr($d['html'], $de, $d['arbol'][$h]['a'] - $de); $de = $d['arbol'][$h]['d']; }
        $suelto = trim((string) preg_replace('#<!--.*?-->#s', '', $suelto . substr($d['html'], $de, $n['c'] - $de)));
        if (in_array($n['t'], $cajas, true) && $lista === ($etiqueta === 'li') && $suelto === '') {
            $pos = array_search($d['map'][$k], $n['h'], true);
            if ($pos !== false) return [$L, (int) $pos];
        }
        $k = $L;
    }
    throw new RuntimeException($etiqueta === 'li' ? 'Este bloque es un renglón de una lista: tocá otro renglón y ponelo ahí' : 'Ahí no se puede poner: tocá otra parte de la página');
}

/* ───────────────────────── borradores ───────────────────────── */

function cms_borrador_archivo(string $page): string { return cms_data('borradores') . '/' . cms_fname($page) . '.json'; }

/** Lo que ve el panel: quién, cuándo y el link. null si la página no tiene borrador. */
function cms_borrador_info(string $page): ?array
{
    $b = cms_read_json(cms_borrador_archivo($page), []);
    return $b ? ['fecha' => $b['fecha'], 'quien' => $b['quien'], 'vence' => $b['vence'], 'vencido' => $b['vence'] < gmdate('c'),
                 'link' => cms_site_url() . 'cms/borrador.php?t=' . $b['token']] : null;
}

/** Guarda lo que hay en el editor sin publicarlo. Si la página ya tenía borrador, lo reemplaza y el link sigue siendo el mismo. */
function cms_borrador_guardar(string $page, array $nuevo, array $nuevas, string $marca, string $quien): array
{
    $base = cms_lit_marcada($marca, cms_lit_leer($page));
    if (!cms_lit_cambios($nuevo, cms_lit_contenido($base))) throw new RuntimeException('No hay cambios para guardar');
    cms_lit_con_cambios($page, $nuevo, $marca);   /* si no se puede armar, avisa ahora y no al abrir el link */
    $antes = cms_read_json(cms_borrador_archivo($page), []);
    cms_write_json(cms_borrador_archivo($page), ['page' => $page, 'token' => $antes['token'] ?? bin2hex(random_bytes(16)), 'fecha' => gmdate('c'), 'quien' => $quien,
        'vence' => gmdate('c', time() + CMS_BORRADOR_DIAS * 86400), 'content' => $nuevo, 'schema' => $nuevas, 'base' => $base]);
    return cms_borrador_info($page);
}

function cms_borrador_borrar(string $page): void { @unlink(cms_borrador_archivo($page)); }

/**
 * El borrador listo para seguir editándolo. Si la página cambió después, lo del borrador se pasa a la página de hoy; si tocaron
 * la misma parte, avisa (CmsConflicto) y no se pierde nada.
 */
function cms_borrador_abrir(string $page): array
{
    $b = cms_read_json(cms_borrador_archivo($page), []);
    if (!$b) throw new RuntimeException('Esta página ya no tiene un borrador guardado');
    $hoy = cms_lit_leer($page);
    $marca = cms_lit_marca($page);
    if ($hoy === $b['base']) return ['marca' => $marca, 'content' => $b['content'], 'schema' => $b['schema']];
    $cambios = cms_lit_cambios($b['content'], cms_lit_contenido($b['base']));
    foreach ($cambios as $k => $c) $cambios[$k]['de'] = (string) $k;
    $content = cms_lit_contenido($hoy);
    $schema = [];
    foreach (cms_lit_llevar($cambios, $b['base'], $hoy) as $k => $c) {
        if (isset($b['content'][$c['de']])) $content[$k] = $b['content'][$c['de']]; else unset($content[$k]);
        $s = $b['schema'][cms_base_key($c['de'])] ?? null;
        if ($s) $schema[cms_base_key((string) $k)] = $s;
    }
    return ['marca' => $marca, 'content' => $content, 'schema' => $schema];
}

/** El borrador de un link, o null si no existe o venció. */
function cms_borrador_por_token(string $t): ?array
{
    if (!preg_match('/^[0-9a-f]{32}$/', $t)) return null;
    foreach (glob(cms_data('borradores') . '/*.json') ?: [] as $f) {
        $b = cms_read_json($f, []);
        if ($b && hash_equals((string) $b['token'], $t)) return $b['vence'] >= gmdate('c') ? $b : null;
    }
    return null;
}

/** La página del borrador para mostrar: igual a como quedaría publicada, sin contar visitas y con una franja que avisa. */
function cms_borrador_html(array $b): string
{
    $page = (string) $b['page'];
    $cambios = cms_lit_cambios($b['content'], cms_lit_contenido($b['base']));
    try { $hoy = cms_lit_leer($page); $h = cms_lit_escribir($hoy, cms_lit_llevar($cambios, $b['base'], $hoy)); }
    catch (Throwable $e) { $h = cms_lit_escribir($b['base'], $cambios); }
    /* sin Analytics, píxeles ni contador: mirar un borrador no es una visita */
    $medir = '#googletagmanager|google-analytics|gtag\(|/t/p\.js|contar\.js|integraciones/sitio|connect\.facebook|fbq\(|clarity\.ms|hotjar#i';
    $h = (string) preg_replace_callback('#<(script|noscript)\b[^>]*>.*?</\1\s*>#is', fn($m) => preg_match($medir, $m[0]) ? '' : $m[0], $h);
    $h = (string) preg_replace('#<meta\b[^>]*\bname=["\']?robots\b[^>]*>|<link\b[^>]*\brel=["\']?canonical\b[^>]*>#i', '', $h);
    /* los "#seccion" siguen adentro del borrador */
    $yo = cms_site_url() . 'cms/borrador.php?t=' . $b['token'];
    $h = cms_lit_etiquetas($h, fn($t) => str_starts_with((string) cms_lit_attr($t, 'href'), '#') ? cms_lit_attr_poner($t, 'href', $yo . cms_lit_attr($t, 'href')) : $t);
    $dir = trim(dirname($page), './');
    $cab = '<base href="' . htmlspecialchars(cms_site_url() . ($dir !== '' ? $dir . '/' : ''), ENT_QUOTES) . '"><meta name="robots" content="noindex,nofollow">';
    $h = (string) preg_replace_callback('#<head\b[^>]*>#i', fn($m) => $m[0] . $cab, $h, 1);
    $fin = '<div style="position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:2147483647;background:#111827;color:#fff;font:500 14px/1.4 system-ui,sans-serif;padding:10px 18px;border-radius:999px;box-shadow:0 6px 24px rgba(0,0,0,.3);max-width:92vw;text-align:center">Borrador: todavía no está publicado</div>'
         . '<script>document.addEventListener("submit",function(e){e.preventDefault();e.stopImmediatePropagation();alert("Es un borrador: el formulario no se envía.")},true)</script>';
    $p = strripos($h, '</body>');
    return $p === false ? $h . $fin : substr($h, 0, $p) . $fin . substr($h, $p);
}
