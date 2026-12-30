<?php
declare(strict_types=1);
/* Integraciones: una sola etiqueta al final de cada página. Sitios publicados desde GitHub o en PHP: la etiqueta va en su repo. */
const CMS_INTEGRACIONES_TAG = '<script src="/cms/modulos/integraciones/sitio.php" defer></script><!-- cms:integraciones -->';

function cms_integraciones_poner(string $html): string
{
    if (str_contains($html, '<!-- cms:integraciones -->') || stripos($html, '</body>') === false) return $html;
    return (string) preg_replace('#</body>#i', CMS_INTEGRACIONES_TAG . "\n</body>", $html, 1);
}

function cms_integraciones_paginas(callable $fn): int
{
    $n = 0;
    foreach (cms_pages() as $p => $info) {
        $f = cms_site_dir() . '/' . $p;
        if (!empty($info['php']) || !preg_match('/\.html?$/i', (string) $p) || !is_file($f)) continue;
        $a = (string) file_get_contents($f);
        $b = $fn($a);
        if ($b !== $a) { file_put_contents($f, $b, LOCK_EX); cms_touch_abs($f); $n++; }
    }
    return $n;
}

function cms_modulo_integraciones_instalar(): string
{
    require_once __DIR__ . '/datos.php';
    cms_int_importar_estadisticas();
    if (cms_sitio_desde_repo()) return 'Este sitio se publica desde GitHub: la etiqueta de Integraciones va en las páginas de su repo.';
    return cms_integraciones_paginas('cms_integraciones_poner') ? '' : 'En un sitio en PHP, sumar ' . CMS_INTEGRACIONES_TAG . ' antes de </body> en el pie común.';
}

function cms_modulo_integraciones_desinstalar(): string
{
    /* las claves se borran de verdad: no quedan en la copia que guarda el CMS al desinstalar */
    foreach (['.lock', '-topes.lock', '-topes.json', '-claves.json'] as $x) @unlink(cms_data() . '/integraciones' . $x);
    if (!cms_sitio_desde_repo()) cms_integraciones_paginas(fn($h) => str_replace([CMS_INTEGRACIONES_TAG . "\n", CMS_INTEGRACIONES_TAG], '', $h));
    return 'Se dejó de medir lo que estaba conectado acá. Lo que carga Tag Manager sigue igual.';
}

function cms_modulo_integraciones_resumen(int $dias): array
{
    require_once __DIR__ . '/datos.php';
    return ['conectadas' => array_keys(cms_int_activas()), 'conversiones' => count(cms_int_leer()['conversiones'])];
}

function cms_modulo_integraciones_variables(): array
{
    $n = (string) (cms_read_json(cms_data() . '/integraciones.json', [])['conectadas']['whatsapp']['id'] ?? '');
    return $n === '' ? [] : ['whatsapp' => $n];
}
