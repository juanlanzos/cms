<?php
declare(strict_types=1);
/**
 * Módulo Marca. La marca se carga en Site Control (una sola fuente) y llega por central.php (acción "marca") firmada con
 * la clave de este sitio. Acá queda una copia en cms/data/marca.json: la página nunca le pregunta nada a Site Control, así
 * que si Site Control no contesta el sitio se ve igual.
 *
 * Cómo cambia el sitio: no toca ningún archivo. Al salir la página agrega antes de </head> una hoja mínima
 *     <style id="marca">:root{--primary:#123456}</style>
 * que solo pisa las variables de color que se cambiaron. Sin cambios publicados la página sale igual, byte por byte.
 *
 * Qué variable de cada sitio es "el color principal" lo dice su cms/config.php:
 *   'marca' => [
 *     'css'       => 'css/styles.css',                    // de acá se leen los colores de hoy
 *     'variables' => ['--primary' => 'principal', '--primary-dark' => 'principal:-15', '--primary-rgb' => 'principal:rgb'],
 *     'logos'     => ['claro' => ['/assets/img/logo-color.svg'], 'oscuro' => ['/assets/img/logo-blanco.svg']],
 *     'pares'     => [['#FFFFFF', 'principal'], ['texto', 'fondo']],   // qué va arriba de qué (para revisar que se lea)
 *   ]
 * Colores: principal, secundario, texto, textoSuave, fondo. Con ":-15" va 15% hacia el negro, con ":+90" 90% hacia el
 * blanco y con ":rgb" al final sale "55, 138, 65" (para rgba(var(--x), .3)).
 */

const CMS_MARCA_COLORES = ['principal', 'secundario', 'texto', 'textoSuave', 'fondo'];
const CMS_MARCA_LOGOS = ['claro', 'oscuro'];
const CMS_MARCA_TIPOS = ['image/webp' => 'webp', 'image/png' => 'png', 'image/svg+xml' => 'svg'];

function cms_marca_archivo(bool $prueba = false): string { return cms_data() . ($prueba ? '/marca-prueba.json' : '/marca.json'); }
function cms_marca_carpeta(): string { return dirname(__DIR__, 2) . '/uploads/marca'; }

function cms_marca_hex(string $c): string
{
    return preg_match('/^#[0-9a-f]{6}$/i', $c) ? strtoupper($c) : (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $c, $m) ? strtoupper("#$m[1]$m[1]$m[2]$m[2]$m[3]$m[3]") : '');
}

/** Valor de una expresión ("principal", "principal:-15", "principal:rgb") con estos colores. '' = ese color no está. */
function cms_marca_valor(string $expr, array $colores): string
{
    [$rol, $mod] = explode(':', $expr, 2) + [1 => ''];
    $hex = cms_marca_hex((string) ($colores[$rol] ?? ''));
    if ($hex === '' || $mod === '') return $hex;
    if (str_ends_with(":$mod", ':rgb')) {
        $c = cms_marca_valor(substr($expr, 0, -4), $colores);
        return $c === '' ? '' : implode(', ', array_map('hexdec', str_split(substr($c, 1), 2)));
    }
    $rgb = array_map('hexdec', str_split(substr($hex, 1), 2));
    if (!preg_match('/^[+-]\d{1,3}$/', $mod)) return '';
    $peso = min(100, abs((int) $mod)) / 100;
    $hacia = $mod[0] === '+' ? 255 : 0;
    return vsprintf('#%02X%02X%02X', array_map(static fn($v) => (int) round($v * (1 - $peso) + $hacia * $peso), $rgb));
}

function cms_marca_config(): array
{
    $c = (array) (cms_config()['marca'] ?? []);
    $vars = [];
    foreach ((array) ($c['variables'] ?? []) as $v => $expr) {
        if (preg_match('/^--[A-Za-z0-9_-]{1,60}$/', (string) $v) && in_array(explode(':', (string) $expr)[0], CMS_MARCA_COLORES, true)) $vars[(string) $v] = (string) $expr;
    }
    $logos = [];
    foreach (CMS_MARCA_LOGOS as $l) $logos[$l] = array_values(array_filter(array_map('strval', (array) ($c['logos'][$l] ?? []))));
    return ['css' => (string) ($c['css'] ?? ''), 'variables' => $vars, 'logos' => $logos,
        'pares' => array_values((array) ($c['pares'] ?? [['#FFFFFF', 'principal'], ['texto', 'fondo'], ['textoSuave', 'fondo']]))];
}

/** Los colores que tiene hoy la hoja de estilos del sitio, sin la marca puesta. */
function cms_marca_originales(): array
{
    $conf = cms_marca_config();
    $f = realpath(cms_site_dir() . '/' . ltrim($conf['css'], '/'));
    if ($conf['css'] === '' || !$f || !str_ends_with($f, '.css') || !str_starts_with($f, (string) realpath(cms_site_dir()))) return [];
    $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($f));
    $o = [];
    foreach ($conf['variables'] as $v => $expr) {
        if (str_contains($expr, ':') || isset($o[$expr])) continue;
        if (preg_match('/(?<![\w-])' . preg_quote($v, '/') . '\s*:\s*(#[0-9a-f]{3,6})\b/i', $css, $m) && ($h = cms_marca_hex($m[1])) !== '') $o[$expr] = $h;
    }
    return $o;
}

/** Marca publicada (o la de prueba). null = no hay. Sirve también para otros módulos: ['datos'] trae tono, frase, etc. */
function cms_marca_leer(bool $prueba = false): ?array
{
    $f = cms_marca_archivo($prueba);
    if (!is_file($f)) return null;
    $m = cms_read_json($f, []);
    return is_array($m) && ($m['v'] ?? 0) === 1 ? $m : null;
}

/** Un SVG es texto: se rechaza si trae algo que se ejecute o que llame afuera. */
function cms_marca_svg_ok(string $s): bool
{
    return stripos($s, '<svg') !== false && !preg_match('/<\s*(script|foreignObject|iframe|embed|object|!ENTITY|!DOCTYPE)|\son[a-z]+\s*=|javascript:|(href|src)\s*=\s*["\']\s*(https?:)?\/\/|@import|url\(\s*["\']?\s*(https?:)?\/\//i', $s);
}

/** Guarda los logos que llegaron. El nombre lleva la huella: un logo nuevo nunca queda tapado por el viejo en el navegador. */
function cms_marca_guardar_logos(array $logos): array
{
    $o = [];
    foreach (CMS_MARCA_LOGOS as $l) {
        $x = $logos[$l] ?? null;
        if (!is_array($x)) continue;
        $ext = CMS_MARCA_TIPOS[(string) ($x['tipo'] ?? '')] ?? '';
        $bin = base64_decode((string) ($x['datos'] ?? ''), true);
        if ($ext === '' || !is_string($bin) || $bin === '' || strlen($bin) > 400000) throw new InvalidArgumentException('un logo no se entiende o es muy pesado');
        if ($ext === 'svg' ? !cms_marca_svg_ok($bin) : (@getimagesizefromstring($bin)['mime'] ?? '') !== $x['tipo']) throw new InvalidArgumentException('un logo no es una imagen válida');
        $dir = cms_marca_carpeta();
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('no se pudo crear la carpeta de logos');
        $nombre = $l . '-' . substr(hash('sha256', $bin), 0, 12) . '.' . $ext;
        if (!is_file("$dir/$nombre") && file_put_contents("$dir/$nombre", $bin) === false) throw new RuntimeException('no se pudo guardar un logo');
        $o[$l] = $nombre;
    }
    return $o;
}

/** Borra los logos que ya no usa ni la marca publicada ni la de prueba. */
function cms_marca_limpiar_logos(): void
{
    $usados = array_merge(array_values((array) (cms_marca_leer()['logos'] ?? [])), array_values((array) (cms_marca_leer(true)['logos'] ?? [])));
    foreach (glob(cms_marca_carpeta() . '/*') ?: [] as $f) {
        if (preg_match('/^(claro|oscuro)-[0-9a-f]{12}\.(webp|png|svg)$/', basename($f)) && !in_array(basename($f), $usados, true)) @unlink($f);
    }
}

/** Lo que pide Site Control (texto JSON ya verificado): leer | probar | publicar | quitar. */
function cms_marca_central(string $texto): array
{
    $d = json_decode($texto, true, 12);
    $que = is_array($d) ? (string) ($d['que'] ?? '') : '';
    if ($que === 'publicar' || $que === 'probar') {
        $prueba = $que === 'probar';
        $m = (array) ($d['marca'] ?? []);
        $conf = cms_marca_config();
        $roles = array_unique(array_map(static fn($e) => explode(':', $e)[0], array_values($conf['variables'])));
        $colores = [];
        foreach ((array) ($m['colores'] ?? []) as $rol => $c) {
            $h = cms_marca_hex((string) $c);
            if ($h === '' || !in_array($rol, $roles, true)) throw new InvalidArgumentException("este sitio no usa el color \"$rol\" o no se entiende");
            $colores[$rol] = $h;
        }
        $datos = [];
        foreach ((array) ($m['datos'] ?? []) as $k => $v) if (preg_match('/^[a-zA-Z]{2,30}$/', (string) $k) && is_string($v)) $datos[$k] = mb_substr($v, 0, 2000);
        $g = ['v' => 1, 'version' => mb_substr((string) ($m['version'] ?? ''), 0, 40), 'cuando' => date('c'), 'colores' => $colores,
            'originales' => cms_marca_originales(), 'logos' => cms_marca_guardar_logos((array) ($m['logos'] ?? [])), 'datos' => $datos];
        if ($prueba) $g += ['llave' => bin2hex(random_bytes(16)), 'vence' => time() + 86400];
        cms_write_json(cms_marca_archivo($prueba), $g);
        if (!$prueba && is_file(cms_marca_archivo(true))) @unlink(cms_marca_archivo(true));
        cms_marca_limpiar_logos();
        return $prueba ? ['llave' => $g['llave']] : ['publicada' => $g['version']];
    }
    if ($que === 'quitar') {
        foreach ([false, true] as $p) if (is_file(cms_marca_archivo($p))) @unlink(cms_marca_archivo($p));
        cms_marca_limpiar_logos();
        return ['publicada' => ''];
    }
    if ($que !== 'leer') throw new InvalidArgumentException('no se entiende qué hacer con la marca');
    $conf = cms_marca_config();
    return ['originales' => cms_marca_originales(), 'pares' => $conf['pares'], 'logos' => array_map(static fn($l) => $l[0] ?? '', $conf['logos']),
        'publicada' => (string) (cms_marca_leer()['version'] ?? '')];
}

/* ───────────── en cada visita ───────────── */

/** Pone la marca al salir la página. Llamar antes que las variables y la capa. Sin marca publicada no hace nada. */
function cms_marca_empezar(): void
{
    if (!empty($GLOBALS['cms_marca_on'])) return;
    $GLOBALS['cms_marca_on'] = true;
    if (isset($_GET['cms_molde'])) return; /* el CMS pide la página como la arma el sitio */
    $m = null;
    $llave = $_GET['marca_prueba'] ?? null;
    if (is_string($llave) && $llave !== '') {
        $p = cms_marca_leer(true);
        if ($p && (int) ($p['vence'] ?? 0) > time() && hash_equals((string) ($p['llave'] ?? ''), $llave)) {
            $m = $p + ['prueba' => true];
            header('X-Robots-Tag: noindex, nofollow');
            header('Cache-Control: no-store, private');
        }
    }
    $m ??= cms_marca_leer();
    if (!$m || (empty($m['colores']) && empty($m['logos']))) return;
    $GLOBALS['cms_marca_puesta'] = $m;
    ob_start('cms_marca_poner_actual');
}

function cms_marca_poner_actual(string $html): string
{
    try { return cms_marca_poner($html, (array) $GLOBALS['cms_marca_puesta']); } catch (Throwable $e) { error_log('CMS marca: ' . $e->getMessage()); return $html; }
}

function cms_marca_css(array $colores, array $variables): string
{
    $o = '';
    foreach ($variables as $v => $expr) if (($val = cms_marca_valor($expr, $colores)) !== '') $o .= "$v:$val;";
    return $o === '' ? '' : '<style id="marca">:root{' . rtrim($o, ';') . '}</style>';
}

/** Pone los colores y los logos en una página. Si algo no cierra, devuelve la página como vino. */
function cms_marca_poner(string $html, array $m): string
{
    if (stripos($html, '</head>') === false) return $html;
    $conf = cms_marca_config();
    $salida = $html;
    /* dibujos (SVG) metidos en la página con el color escrito a mano, y la barra del navegador del celular */
    $cambios = [];
    foreach ((array) ($m['colores'] ?? []) as $rol => $nuevo) if (!empty($m['originales'][$rol])) $cambios[strtoupper((string) $m['originales'][$rol])] = $nuevo;
    if ($cambios) {
        $salida = (string) preg_replace_callback('/(\s(?:fill|stroke|stop-color)=")(#[0-9a-f]{6})(")/i', static fn($x) => $x[1] . ($cambios[strtoupper($x[2])] ?? $x[2]) . $x[3], $salida);
        $rgb = [];
        foreach ($cambios as $antes => $nuevo) $rgb[implode(',', array_map('hexdec', str_split(substr($antes, 1), 2)))] = implode(',', array_map('hexdec', str_split(substr($nuevo, 1), 2)));
        $salida = (string) preg_replace_callback('/(\s(?:fill|stroke|stop-color)="rgba?\()\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i', static fn($x) => $x[1] . ($rgb["$x[2],$x[3],$x[4]"] ?? "$x[2],$x[3],$x[4]"), $salida);
        $salida = (string) preg_replace_callback('/(<meta\s+name="theme-color"\s+content=")(#[0-9a-f]{6})(")/i', static fn($x) => $x[1] . ($cambios[strtoupper($x[2])] ?? $x[2]) . $x[3], $salida);
    }
    foreach ((array) ($m['logos'] ?? []) as $l => $archivo) {
        $f = cms_marca_carpeta() . '/' . basename((string) $archivo);
        if (!is_file($f)) continue;
        $url = '/cms/uploads/marca/' . basename((string) $archivo);
        foreach ($conf['logos'][$l] ?? [] as $viejo) {
            $cola = ltrim((string) preg_replace('#^/+#', '', $viejo), './');
            $salida = (string) preg_replace_callback('#<img\b[^>]*\bsrc="(?:https?://[^/"]+)?(?:/|(?:\.\./)*)' . preg_quote($cola, '#') . '(?:\?[^"]*)?"[^>]*>#i', static function ($x) use ($url) {
                $t = (string) preg_replace('/\s(?:srcset|sizes)="[^"]*"/i', '', $x[0]);
                /* mismo lugar que el logo de antes, sin deformarse: así la cabecera y el pie no se mueven */
                if (preg_match('/\sheight="(\d+)"/i', $t, $alto) && preg_match('/\swidth="\d+"/i', $t) && !preg_match('/\sstyle=/i', $t)) {
                    $t = (string) preg_replace('/^<img\b/i', '<img style="height:' . $alto[1] . 'px;object-fit:contain;object-position:left center"', $t);
                } else {
                    $t = (string) preg_replace('/\s(?:width|height)="[^"]*"/i', '', $t);
                }
                return (string) preg_replace('/\bsrc="[^"]*"/i', 'src="' . $url . '"', $t, 1);
            }, $salida);
        }
    }
    $css = cms_marca_css((array) ($m['colores'] ?? []), $conf['variables']);
    if ($css !== '') {
        $pos = stripos($salida, '</head>');
        $salida = substr($salida, 0, $pos) . $css . "\n" . substr($salida, $pos);
    }
    if (!empty($m['prueba'])) {
        /* el aviso y los links: así se puede recorrer el sitio sin salir de la prueba */
        $aviso = '<div style="position:fixed;left:12px;bottom:12px;z-index:2147483647;background:#0E1726;color:#fff;font:600 13px/1.4 system-ui,sans-serif;padding:10px 14px;border-radius:10px">Prueba de marca: esto lo ves solo vos</div>'
            . '<script>document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a[href]");if(!a||a.origin!==location.origin||a.hash&&a.pathname===location.pathname)return;var u=new URL(a.href);u.searchParams.set("marca_prueba",new URL(location.href).searchParams.get("marca_prueba"));a.href=u.href},true)</script>';
        $fin = strripos($salida, '</body>');
        if ($fin !== false) $salida = substr($salida, 0, $fin) . $aviso . substr($salida, $fin);
    }
    return $salida === '' ? $html : $salida;
}
