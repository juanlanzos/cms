<?php
declare(strict_types=1);
/**
 * Copia de lo que se carga en el sitio y NO está en GitHub, para que Site Control la guarde afuera (Drive).
 * La pide central.php (acción "copia"), solo con un pase firmado. Entra: cms/data, cms/uploads, cms/config.local.php y
 * las carpetas o archivos de config `copia_extra` (rutas desde la carpeta del sitio o completas; ej.
 * '../habi_panel_datos', 'includes/smtp-config.php'). No entran las sesiones.
 * Adentro del zip, copia.json dice dónde va cada carpeta ("lugares"): alcanza para volver a armar el sitio.
 * OJO: la copia lleva las claves del sitio. Site Control la cifra apenas la recibe; nunca guardarla sin cifrar.
 * Las bases SQLite (ej. las del módulo Robots) se copian con la función de respaldo de SQLite, no el archivo a secas:
 * pueden estar escribiéndose en ese momento.
 */
const CMS_COPIA_TOPE = 400 * 1024 * 1024;

/** Lo que entra: nombre dentro del zip => ruta desde la carpeta del sitio (o completa). */
function cms_copia_lugares(array $conf): array
{
    $lugares = ['cms/data' => 'cms/data', 'cms/uploads' => 'cms/uploads', 'cms/config.local.php' => 'cms/config.local.php'];
    foreach (array_values((array) ($conf['copia_extra'] ?? [])) as $i => $ruta) {
        $ruta = rtrim(trim((string) $ruta), '/');
        if ($ruta === '') continue;
        if (!file_exists(cms_copia_ruta($ruta))) throw new RuntimeException("No existe lo que pide copia_extra: $ruta");
        $lugares['extra/' . ($i + 1) . '-' . basename($ruta)] = $ruta;
    }
    return array_filter($lugares, static fn($r) => file_exists(cms_copia_ruta($r)));
}

function cms_copia_ruta(string $ruta): string
{
    if ($ruta === 'cms/data') return cms_data();
    return $ruta[0] === '/' ? $ruta : dirname(__DIR__) . '/' . $ruta;
}

/** Archivos de una carpeta (o el archivo solo): ruta real => nombre relativo. */
function cms_copia_archivos(string $real): array
{
    if (is_file($real)) return [$real => ''];
    $lista = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS)) as $f) {
        $rel = substr($f->getPathname(), strlen(rtrim($real, '/')) + 1);
        if ($f->isLink() || !$f->isFile() || preg_match('~(\.lock|\.tmp|-wal|-shm|-journal)$|^central-usados\.json$|(^|/)(sesiones|sessions|minis)/|(^|/)sess_~', $rel)) continue;
        $lista[$f->getPathname()] = '/' . $rel;
    }
    return $lista;
}

function cms_copia_es_sqlite(string $archivo): bool
{
    return (string) @file_get_contents($archivo, false, null, 0, 16) === "SQLite format 3\0";
}

/** Copia entera de una base SQLite aunque la estén usando. Devuelve el archivo temporal. */
function cms_copia_sqlite(string $archivo): string
{
    $tmp = (string) tempnam(sys_get_temp_dir(), 'cmscopiadb');
    if (class_exists('SQLite3')) {
        $de = new SQLite3($archivo, SQLITE3_OPEN_READWRITE);
        $de->busyTimeout(10000);
        $a = new SQLite3($tmp);
        $ok = $de->backup($a);
        $a->close();
        $de->close();
        if (!$ok) throw new RuntimeException('No se pudo copiar la base ' . basename($archivo));
    } elseif (extension_loaded('pdo_sqlite')) {
        $de = new PDO('sqlite:' . $archivo, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
        $de->exec('VACUUM INTO ' . $de->quote($tmp)); /* acepta un archivo vacío que ya existe */
    } else {
        throw new RuntimeException('Este hosting no tiene SQLite para copiar ' . basename($archivo));
    }
    return $tmp;
}

/** Arma el zip en $destino y devuelve cuántos archivos y bytes entraron. Si algo no se puede leer, corta: nunca una copia a medias. */
function cms_copia_armar(string $destino, array $conf): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Este hosting no tiene la extensión zip de PHP');
    $zip = new ZipArchive();
    if ($zip->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('No se pudo crear la copia');
    $archivos = 0;
    $bytes = 0;
    $temporales = [];
    try {
        $lugares = cms_copia_lugares($conf);
        foreach ($lugares as $nombre => $ruta) {
            foreach (cms_copia_archivos(cms_copia_ruta($ruta)) as $origen => $rel) {
                if (!is_readable($origen)) throw new RuntimeException("No se puede leer $nombre$rel");
                $bytes += filesize($origen);
                if ($bytes > CMS_COPIA_TOPE) throw new RuntimeException('La copia pasa los 400 MB');
                if (cms_copia_es_sqlite($origen)) $temporales[] = $origen = cms_copia_sqlite($origen);
                if (!$zip->addFile($origen, $nombre . $rel)) throw new RuntimeException("No se pudo sumar $nombre$rel");
                $archivos++;
            }
        }
        $zip->addFromString('copia.json', (string) json_encode(['sitio' => (string) ($conf['central_id'] ?? ''), 'fecha' => date('c'),
            'cms' => cms_version_base(), 'archivos' => $archivos, 'bytes' => $bytes, 'php' => PHP_VERSION,
            'lugares' => $lugares], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        if (!$zip->close()) throw new RuntimeException('No se pudo terminar la copia');
    } finally {
        array_map('unlink', $temporales);
    }
    return ['archivos' => $archivos, 'bytes' => $bytes];
}
