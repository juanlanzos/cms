<?php
declare(strict_types=1);
/**
 * Biblioteca de fotos (como la de WordPress): todo lo que se sube desde el panel (notas, editor visual o la propia
 * biblioteca) queda en cms/uploads y se puede volver a usar. También se ven, sin poder borrarlas, las fotos que el sitio
 * ya trae en sus carpetas (config 'biblioteca' => ['images', …]; si falta, se buscan las carpetas de siempre).
 *
 * Datos en cms/data/medios.json: ruta => { alt, titulo, por }. Medidas en cms/data/cache/medios.json (se rehace solo).
 * Borrar = la foto pasa a cms/data/backups/medios (se puede recuperar).
 */
require_once __DIR__ . '/lib.php';

const CMS_MEDIOS_CARPETAS = ['images', 'img', 'imagenes', 'fotos', 'assets/img', 'assets/images', 'assets/imagenes', 'assets/fotos'];
const CMS_MEDIOS_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'];
const CMS_MEDIOS_TOPE = 4000;

/** Carpetas del sitio que se muestran además de lo subido. */
function cms_medios_carpetas(): array
{
    $c = cms_config()['biblioteca'] ?? null;
    $lista = is_array($c) ? $c : CMS_MEDIOS_CARPETAS;
    $o = [];
    foreach ($lista as $x) {
        $x = trim((string) $x, '/');
        if ($x !== '' && !str_contains($x, '..') && !preg_match('#^cms(/|$)#', $x) && is_dir(cms_site_dir() . '/' . $x)) $o[] = $x;
    }
    return array_values(array_unique($o));
}

/** Ruta completa de una foto de la biblioteca, o '' si no es una (nunca sale de las carpetas permitidas). */
function cms_medio_abs(string $ruta): string
{
    $ruta = ltrim($ruta, '/');
    if ($ruta === '' || str_contains($ruta, "\0") || !in_array(strtolower(pathinfo($ruta, PATHINFO_EXTENSION)), CMS_MEDIOS_EXT, true)) return '';
    $abs = realpath(cms_site_dir() . '/' . $ruta);
    if (!$abs || !is_file($abs)) return '';
    foreach (array_merge(['cms/uploads'], cms_medios_carpetas()) as $c) {
        $base = realpath(cms_site_dir() . '/' . $c);
        if ($base && str_starts_with($ruta, $c . '/') && str_starts_with($abs, $base . DIRECTORY_SEPARATOR)) return $abs;
    }
    return '';
}

/** [ancho, alto] como se ve (una foto de celular puede venir acostada con la marca "girar"). */
function cms_medio_medidas(string $abs): array
{
    $i = @getimagesize($abs);
    if (!$i) return [0, 0];
    [$w, $h] = [(int) $i[0], (int) $i[1]];
    if ($i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $x = @exif_read_data($abs);
        if ((int) ($x['Orientation'] ?? 1) >= 5) [$w, $h] = [$h, $w];
    }
    return [$w, $h];
}

/** Todas las fotos, las más nuevas primero. */
function cms_medios_lista(): array
{
    $datos = cms_read_json(cms_data() . '/medios.json', []);
    $fc = cms_data('cache') . '/medios.json';
    $cache = cms_read_json($fc, []);
    $nuevo = [];
    $o = [];
    foreach (array_merge(['cms/uploads'], cms_medios_carpetas()) as $c) {
        $base = cms_site_dir() . '/' . $c;
        if (!is_dir($base)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
        foreach ($it as $f) {
            if (count($o) >= CMS_MEDIOS_TOPE) break 2;
            if (!$f->isFile() || $f->isLink() || !in_array(strtolower($f->getExtension()), CMS_MEDIOS_EXT, true)) continue;
            $ruta = $c . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
            if (isset($nuevo[$ruta])) continue;
            $marca = $f->getMTime() . '-' . $f->getSize();
            $m = isset($cache[$ruta]) && ($cache[$ruta][0] ?? '') === $marca ? $cache[$ruta] : array_merge([$marca], cms_medio_medidas($f->getPathname()));
            $nuevo[$ruta] = $m;
            $o[] = cms_medio_ficha($ruta, $f->getMTime(), $f->getSize(), $m[1], $m[2], $datos[$ruta] ?? []);
        }
    }
    if ($nuevo !== $cache) cms_write_json($fc, $nuevo);
    usort($o, fn($a, $b) => [$b['subida'], $b['t']] <=> [$a['subida'], $a['t']]);
    return $o;
}

function cms_medio_ficha(string $ruta, int $t, int $peso, int $w, int $h, array $d): array
{
    return ['ruta' => $ruta, 'url' => cms_site_url() . str_replace('%2F', '/', rawurlencode($ruta)), 'nombre' => basename($ruta), 't' => $t, 'fecha' => date('Y-m-d', $t),
        'peso' => $peso, 'w' => $w, 'h' => $h, 'subida' => str_starts_with($ruta, 'cms/uploads/'),
        'alt' => (string) ($d['alt'] ?? ''), 'titulo' => (string) ($d['titulo'] ?? ''), 'por' => (string) ($d['por'] ?? '')];
}

function cms_medio(string $ruta): ?array
{
    $abs = cms_medio_abs($ruta);
    if ($abs === '') return null;
    $ruta = ltrim($ruta, '/');
    [$w, $h] = cms_medio_medidas($abs);
    return cms_medio_ficha($ruta, (int) filemtime($abs), (int) filesize($abs), $w, $h, cms_read_json(cms_data() . '/medios.json', [])[$ruta] ?? []);
}

/** Cambia medios.json de a uno por vez, así dos personas que suben juntas no se pisan. */
function cms_medios_datos(callable $cambio): void
{
    $l = fopen(cms_data() . '/medios.lock', 'c');
    if ($l) flock($l, LOCK_EX);
    $f = cms_data() . '/medios.json';
    cms_write_json($f, $cambio(cms_read_json($f, [])));
    if ($l) { flock($l, LOCK_UN); fclose($l); }
}

/** Guarda una foto subida ($_FILES['file']) y devuelve su ficha. */
function cms_medio_subir(?array $f, string $quien, array $d = [], bool $bajada = false): array
{
    $err = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int) ($f['size'] ?? 0) > 8 * 1024 * 1024) throw new InvalidArgumentException('La imagen pesa más de lo que acepta el sitio (8 MB)');
    if ($err !== UPLOAD_ERR_OK) throw new InvalidArgumentException('No llegó la imagen');
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) throw new InvalidArgumentException('Solo JPG, PNG, GIF o WEBP');
    $nombre = pathinfo((string) $f['name'], PATHINFO_FILENAME);
    $base = strtolower(strtr($nombre, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n']));
    $base = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', $base), 0, 40), '-') ?: 'foto';
    $name = $base . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    if (!($bajada ? copy($f['tmp_name'], $dir . '/' . $name) : move_uploaded_file($f['tmp_name'], $dir . '/' . $name))) throw new RuntimeException('No se pudo guardar');
    cms_touch_abs($dir . '/' . $name);
    $ruta = 'cms/uploads/' . $name;
    cms_medios_datos(function (array $t) use ($ruta, $quien, $d) { $t[$ruta] = cms_medio_limpio($d) + ['por' => $quien]; return $t; });
    return (array) cms_medio($ruta);
}

function cms_medio_limpio(array $d): array
{
    $l = fn(string $k, int $n) => mb_substr(trim(strip_tags((string) ($d[$k] ?? ''))), 0, $n);
    return ['alt' => $l('alt', 300), 'titulo' => $l('titulo', 200)];
}

function cms_medio_guardar(string $ruta, array $d): ?array
{
    if (cms_medio_abs($ruta) === '') return null;
    $ruta = ltrim($ruta, '/');
    cms_medios_datos(function (array $t) use ($ruta, $d) { $t[$ruta] = cms_medio_limpio($d) + (array) ($t[$ruta] ?? []); return $t; });
    return cms_medio($ruta);
}

/** Dónde se usa una foto: notas del blog y páginas editadas desde el panel. */
function cms_medio_usos(string $ruta): array
{
    $nombre = basename($ruta);
    $formas = array_unique([$nombre, rawurlencode($nombre)]);
    $esta = function (string $f) use ($formas): bool {
        $t = (string) @file_get_contents($f);
        foreach ($formas as $x) if (str_contains($t, $x)) return true;
        return false;
    };
    $o = [];
    if (cms_modulo_instalado('blog')) {
        require_once __DIR__ . '/modulos/blog/blog.php';
        foreach (glob(cms_blog_dir() . '/posts/*.json') ?: [] as $f) {
            if ($esta($f)) $o[] = ['tipo' => 'nota', 'titulo' => (string) (cms_read_json($f)['title'] ?? basename($f, '.json')), 'slug' => basename($f, '.json')];
        }
    }
    foreach (glob(cms_data('content') . '/*.json') ?: [] as $f) {
        if (!$esta($f)) continue;
        $p = str_replace('__', '/', basename($f, '.json'));
        $o[] = ['tipo' => 'página', 'titulo' => (string) (cms_pages()[$p]['title'] ?? $p)];
    }
    foreach (['globals.json' => 'Partes comunes (menú, pie)', 'variables.json' => 'Variables'] as $f => $t) {
        if (is_file(cms_data() . '/' . $f) && $esta(cms_data() . '/' . $f)) $o[] = ['tipo' => 'sitio', 'titulo' => $t];
    }
    return $o;
}

/** Pasa una foto subida a cms/data/backups/medios. Las del sitio (que no subió nadie desde el panel) no se borran. */
function cms_medio_borrar(string $ruta): bool
{
    $ruta = ltrim($ruta, '/');
    $abs = cms_medio_abs($ruta);
    if ($abs === '' || !str_starts_with($ruta, 'cms/uploads/') || dirname($ruta) !== 'cms/uploads') return false;
    if (!rename($abs, cms_data('backups/medios') . '/' . basename($ruta))) return false;
    cms_touch_abs(cms_site_dir() . '/' . $ruta);
    return true;
}

function cms_medio_restaurar(string $ruta): ?array
{
    $n = basename($ruta);
    $de = cms_data('backups/medios') . '/' . $n;
    $a = __DIR__ . '/uploads/' . $n;
    if (!in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), CMS_MEDIOS_EXT, true) || !is_file($de) || file_exists($a) || !rename($de, $a)) return null;
    cms_touch_abs($a);
    return cms_medio('cms/uploads/' . $n);
}

/** Miniatura de 360 px guardada en cms/data/cache/minis. '' si no hace falta o no se puede (se usa la foto entera). */
function cms_medio_mini(string $abs): string
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) return '';
    $i = @getimagesize($abs);
    if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return '';
    if ($i[0] <= 480 && filesize($abs) < 60000) return '';
    $dst = cms_data('cache/minis') . '/' . md5($abs . filemtime($abs) . filesize($abs)) . '.webp';
    if (is_file($dst)) return $dst;
    /* achicar pide memoria: unos 5 bytes por punto. Si no entra, se muestra la foto entera. */
    $tope = trim((string) ini_get('memory_limit'));
    $n = (int) $tope * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr($tope, -1))] ?? 1);
    if ($n > 0 && $i[0] * $i[1] * 5 + 8 * 1048576 > $n - memory_get_usage()) return '';
    $src = @imagecreatefromstring((string) file_get_contents($abs));
    if (!$src) return '';
    $giro = 0;
    if ($i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) $giro = [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($abs) ?: [])['Orientation'] ?? 1)] ?? 0;
    $k = min(1, 360 / min($i[0], $i[1]));
    [$w, $h] = [max(1, (int) round($i[0] * $k)), max(1, (int) round($i[1] * $k))];
    $m = imagecreatetruecolor($w, $h);
    imagealphablending($m, false);
    imagesavealpha($m, true);
    imagecopyresampled($m, $src, 0, 0, 0, 0, $w, $h, $i[0], $i[1]);
    if ($giro) $m = imagerotate($m, $giro, 0) ?: $m;
    $tmp = $dst . '.' . bin2hex(random_bytes(3)) . '.tmp';
    if (!@imagewebp($m, $tmp, 78) || !rename($tmp, $dst)) { @unlink($tmp); return ''; }
    return $dst;
}
