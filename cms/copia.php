<?php
declare(strict_types=1);
/**
 * Copia de lo que se carga en el sitio y NO está en GitHub, para que Site Control la guarde afuera (Drive).
 * La pide central.php (acción "copia"), solo con un pase firmado. Entra: cms/data, cms/uploads y las carpetas de
 * config `copia_extra` (rutas desde la carpeta del sitio o completas; ej. '../habi_panel_datos').
 * No entra config.local.php (tiene la clave de Site Control): se vuelve a armar al reinstalar. Tampoco las sesiones.
 * Las bases SQLite (ej. las del módulo Robots) se copian con la función de respaldo de SQLite, no el archivo a secas:
 * pueden estar escribiéndose en ese momento.
 */
const CMS_COPIA_TOPE = 400 * 1024 * 1024;

/** Carpetas que entran: nombre dentro del zip => ruta real. */
function cms_copia_carpetas(array $conf): array
{
    $lista = ['cms/data' => cms_data(), 'cms/uploads' => __DIR__ . '/uploads'];
    foreach ((array) ($conf['copia_extra'] ?? []) as $ruta) {
        $ruta = trim((string) $ruta);
        if ($ruta === '') continue;
        $real = $ruta[0] === '/' ? $ruta : dirname(__DIR__) . '/' . $ruta;
        if (!is_dir($real)) throw new RuntimeException("La carpeta de copia_extra no existe: $ruta");
        $lista['extra/' . basename((string) realpath($real))] = $real;
    }
    return array_filter($lista, 'is_dir');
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
        foreach (cms_copia_carpetas($conf) as $nombre => $carpeta) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $rel = substr($f->getPathname(), strlen(rtrim($carpeta, '/')) + 1);
                if ($f->isLink() || !$f->isFile() || preg_match('~(\.lock|\.tmp|-wal|-shm|-journal)$|^central-usados\.json$|(^|/)(sesiones|sessions)/|(^|/)sess_~', $rel)) continue;
                if (!$f->isReadable()) throw new RuntimeException("No se puede leer $nombre/$rel");
                $bytes += $f->getSize();
                if ($bytes > CMS_COPIA_TOPE) throw new RuntimeException('La copia pasa los 400 MB');
                $origen = $f->getPathname();
                if (cms_copia_es_sqlite($origen)) $temporales[] = $origen = cms_copia_sqlite($origen);
                if (!$zip->addFile($origen, "$nombre/$rel")) throw new RuntimeException("No se pudo sumar $nombre/$rel");
                $archivos++;
            }
        }
        $zip->addFromString('copia.json', (string) json_encode(['sitio' => (string) ($conf['central_id'] ?? ''), 'fecha' => date('c'),
            'cms' => cms_version_base(), 'archivos' => $archivos, 'bytes' => $bytes], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        if (!$zip->close()) throw new RuntimeException('No se pudo terminar la copia');
    } finally {
        array_map('unlink', $temporales);
    }
    return ['archivos' => $archivos, 'bytes' => $bytes];
}
