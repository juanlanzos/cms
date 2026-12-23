<?php
declare(strict_types=1);
/**
 * Pone en su lugar una copia de Site Control. Solo por consola (en la web no hace nada):
 *   php cms/restaurar.php habi.zip            muestra qué haría, sin tocar nada
 *   php cms/restaurar.php habi.zip --aplicar  lo hace
 * Antes, el código del sitio ya tiene que estar en su carpeta (desde GitHub). Lo que ya exista y sea distinto se guarda al
 * lado con el final ".antes-FECHA". Las carpetas que van fuera del sitio salen de "lugares" en copia.json.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$fallo = static function (string $m): void { fwrite(STDERR, "ERROR: $m\n"); exit(1); };
$zip = new ZipArchive();
if (!isset($argv[1]) || $zip->open($argv[1]) !== true) $fallo('decime el archivo .zip ya descifrado');
$info = json_decode((string) $zip->getFromName('copia.json'), true);
if (!is_array($info['lugares'] ?? null)) $fallo('no es una copia de Site Control (o es anterior al CMS 0.14.1)');
$aplicar = in_array('--aplicar', $argv, true);
$sitio = dirname(__DIR__);
$antes = '.antes-' . date('Ymd-His');
echo "Copia de {$info['sitio']} del {$info['fecha']}: {$info['archivos']} archivos\n";
$puestos = 0;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $nombre = (string) $zip->getNameIndex($i);
    if ($nombre === 'copia.json') continue;
    if (str_contains("/$nombre/", '/../')) $fallo("nombre raro en la copia: $nombre");
    $destino = null;
    foreach ($info['lugares'] as $adentro => $ruta) {
        if ($nombre === $adentro || str_starts_with($nombre, "$adentro/")) $destino = ($ruta[0] === '/' ? $ruta : "$sitio/$ruta") . substr($nombre, strlen($adentro));
    }
    if ($destino === null) $fallo("no sé dónde va $nombre");
    $contenido = $zip->getFromIndex($i);
    if ($contenido === false) $fallo("no se pudo leer $nombre de la copia");
    if (is_file($destino) && hash_file('sha256', $destino) === hash('sha256', $contenido)) continue;
    echo ($aplicar ? 'puesto  ' : 'pondría ') . $destino . "\n";
    $puestos++;
    if (!$aplicar) continue;
    if (!is_dir(dirname($destino)) && !mkdir(dirname($destino), 0755, true)) $fallo('no se pudo crear ' . dirname($destino));
    if (is_file($destino) && !rename($destino, $destino . $antes)) $fallo("no se pudo guardar el anterior de $destino");
    if (file_put_contents($destino, $contenido) !== strlen($contenido)) $fallo("no se pudo escribir $destino");
    /* Lo que está fuera de la carpeta pública y la configuración con claves, solo para el usuario del hosting. */
    chmod($destino, basename($destino) === 'config.local.php' || !str_starts_with($destino, "$sitio/") || str_contains($destino, '/../') ? 0600 : 0644);
}
echo $aplicar ? "LISTO: $puestos archivos puestos.\n" : "Nada cambiado. Para hacerlo, repetí con --aplicar ($puestos archivos).\n";
