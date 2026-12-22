<?php
declare(strict_types=1);
/* Instalar Estadísticas: pone la etiqueta de contar.js en las páginas .html del sitio (y el CMS la suma al publicar).
   Desinstalar la saca. Sitios en PHP: sumar la etiqueta al pie común a mano (ver CMS_ESTADISTICAS_TAG). */

const CMS_ESTADISTICAS_TAG = '<script src="/cms/modulos/estadisticas/contar.js" defer></script><!-- cms:estadisticas -->';

function cms_estadisticas_paginas(): array
{
    $o = [];
    $base = cms_site_dir();
    /* Si el CMS ya conoce las páginas del sitio, solo esas (así no toca firmas de mail, verificaciones de Google, etc.). */
    foreach (cms_pages() as $p => $info) if (empty($info['php']) && preg_match('/\.html?$/i', (string) $p) && is_file($base . '/' . $p)) $o[] = $base . '/' . $p;
    if ($o) return $o;
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        function ($f) use ($base) {
            $rel = substr($f->getPathname(), strlen($base) + 1);
            if ($f->isDir()) return !preg_match('#^(cms|wp-|work|test|node_modules|_app|\.)|firma#i', $rel) && substr_count($rel, '/') < 6;
            return preg_match('/\.html?$/i', $f->getFilename()) === 1 && !preg_match('/^(google|yandex|bing|firma)|firma/i', $f->getFilename());
        }
    ));
    foreach ($it as $f) $o[] = $f->getPathname();
    return $o;
}

function cms_estadisticas_poner(string $html): string
{
    if (str_contains($html, '<!-- cms:estadisticas -->') || stripos($html, '</body>') === false) return $html;
    return (string) preg_replace('#</body>#i', CMS_ESTADISTICAS_TAG . "\n</body>", $html, 1);
}

function cms_estadisticas_sacar(string $html): string
{
    return str_replace([CMS_ESTADISTICAS_TAG . "\n", CMS_ESTADISTICAS_TAG], '', $html);
}

function cms_estadisticas_recorrer(callable $fn): int
{
    $n = 0;
    foreach (cms_estadisticas_paginas() as $f) {
        $a = (string) file_get_contents($f);
        $b = $fn($a);
        if ($b !== $a) { file_put_contents($f, $b, LOCK_EX); cms_touch_abs($f); $n++; }
    }
    return $n;
}

function cms_modulo_estadisticas_instalar(): string
{
    if (cms_sitio_desde_repo()) return 'Este sitio se publica desde GitHub: la etiqueta de contar.js va en las páginas de su repo.';
    $n = cms_estadisticas_recorrer('cms_estadisticas_poner');
    return $n ? '' : 'No hay páginas .html: en un sitio en PHP sumar ' . CMS_ESTADISTICAS_TAG . ' antes de </body> en el pie común.';
}

function cms_modulo_estadisticas_desinstalar(): string
{
    if (cms_sitio_desde_repo()) return '';
    cms_estadisticas_recorrer('cms_estadisticas_sacar');
    return '';
}

function cms_modulo_estadisticas_resumen(int $n = 30): array
{
    require_once dirname(__DIR__) . '/comun.php';
    $dias = cms_dias_leer('estadisticas', $n);
    $porDia = []; $personas = 0; $vistas = 0; $pag = []; $org = []; $disp = [];
    foreach ($dias as $dia => $d) {
        $porDia[$dia] = ['personas' => (int) ($d['personas'] ?? 0), 'vistas' => (int) ($d['vistas'] ?? 0)];
        $personas += $porDia[$dia]['personas'];
        $vistas += $porDia[$dia]['vistas'];
        foreach (['paginas' => &$pag, 'origenes' => &$org, 'dispositivos' => &$disp] as $k => &$acc) {
            foreach (($d[$k] ?? []) as $x => $v) $acc[$x] = ($acc[$x] ?? 0) + $v;
        }
        unset($acc);
    }
    $hoy = end($porDia) ?: ['personas' => 0, 'vistas' => 0];
    return ['dias' => $n, 'personas' => $personas, 'vistas' => $vistas, 'hoy' => $hoy, 'por_dia' => $porDia,
        'paginas' => cms_mapa_top($pag, 15), 'origenes' => cms_mapa_top($org, 15), 'dispositivos' => $disp];
}
