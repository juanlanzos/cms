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
    /* datos de un contador anterior con el mismo formato (San Blas: config 'estadisticas_traer' => 'stats/data') */
    $traer = (string) (cms_config()['estadisticas_traer'] ?? '');
    if ($traer !== '' && !str_contains($traer, '..')) {
        require_once __DIR__ . '/motor.php';
        cms_est_traer(cms_site_dir() . '/' . trim($traer, '/'));
    }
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
    require_once __DIR__ . '/motor.php';
    /* Días con el contador nuevo (.jsonl): se arman desde las visitas. Días viejos (.json): como antes. */
    $desde = date('Y-m-d', strtotime('-' . ($n - 1) . ' days'));
    $nuevas = [];
    foreach (cms_est_visitas($desde, date('Y-m-d')) as $s) $nuevas[$s['dia']][] = $s;
    $porDia = []; $personas = 0; $viejos = 0; $vistas = 0; $pag = []; $org = []; $disp = []; $contactos = 0; $quien = [];
    foreach (cms_dias_leer('estadisticas', $n) as $dia => $d) {
        if (isset($nuevas[$dia])) {
            $v = 0; $gente = [];
            foreach ($nuevas[$dia] as $s) {
                $gente[$s['v']] = 1; $quien[$s['v']] = 1;
                $v += count($s['paginas']);
                foreach ($s['paginas'] as $pg) $pag[$pg['p']] = ($pag[$pg['p']] ?? 0) + 1;
                if ($s['canal'] !== 'Direct') $org[$s['fuente']] = ($org[$s['fuente']] ?? 0) + 1;
                else $org['directo'] = ($org['directo'] ?? 0) + 1;
                $k = in_array($s['disp'], ['Mobile', 'Tablet'], true) ? 'celular' : 'compu';
                $disp[$k] = ($disp[$k] ?? 0) + 1;
                $contactos += $s['contacto'] ? 1 : 0;
            }
            /* día del cambio: lo que sumó el contador viejo antes de pasar al nuevo también cuenta */
            $porDia[$dia] = ['personas' => count($gente) + (int) ($d['personas'] ?? 0), 'vistas' => $v + (int) ($d['vistas'] ?? 0), 'visitas' => count($nuevas[$dia])];
        }
        if (!isset($nuevas[$dia]) || $d) {
            if (!isset($nuevas[$dia])) $porDia[$dia] = ['personas' => (int) ($d['personas'] ?? 0), 'vistas' => (int) ($d['vistas'] ?? 0)];
            foreach (['paginas' => &$pag, 'origenes' => &$org, 'dispositivos' => &$disp] as $k => &$acc) {
                foreach (($d[$k] ?? []) as $x => $c) $acc[$x] = ($acc[$x] ?? 0) + $c;
            }
            unset($acc);
            $viejos += (int) ($d['personas'] ?? 0);
        }
        $personas += $porDia[$dia]['personas'];
        $vistas += $porDia[$dia]['vistas'];
    }
    $hoy = end($porDia) ?: ['personas' => 0, 'vistas' => 0];
    /* 'personas' suma los de cada día (quien vuelve cuenta otra vez). 'usuarios' son personas distintas en todo el período; de los
       días con el contador viejo solo se sabe la cantidad, así que esos se suman. */
    return ['dias' => $n, 'personas' => $personas, 'usuarios' => count($quien) + $viejos, 'vistas' => $vistas, 'hoy' => $hoy, 'por_dia' => $porDia,
        'paginas' => cms_mapa_top($pag, 15), 'origenes' => cms_mapa_top($org, 15), 'dispositivos' => $disp,
        'contactos' => $contactos, 'ahora' => cms_est_ahora()['visitas'] ?? 0];
}

/** El período anterior, cortado a la misma hora de hoy para comparar parejo. null si el contador no cubre esos días. */
function cms_modulo_estadisticas_antes(int $n): ?array
{
    require_once __DIR__ . '/motor.php';
    $desde = date('Y-m-d', strtotime('-' . (2 * $n - 1) . ' days'));
    $hasta = date('Y-m-d', strtotime('-' . $n . ' days'));
    $primero = '';
    foreach (glob(CMS_EST_DIR . '/????-??-??.jsonl') ?: [] as $f) if ($primero === '' || basename($f, '.jsonl') < $primero) $primero = basename($f, '.jsonl');
    if ($primero === '' || $primero > $desde) return null;
    $corte = strtotime('-' . $n . ' days');
    $gente = []; $vistas = 0; $contactos = 0;
    foreach (cms_est_visitas($desde, $hasta) as $s) {
        if ($s['ts'] > $corte) continue;
        $gente[$s['v']] = 1;
        $contactos += $s['contacto'] ? 1 : 0;
        foreach ($s['paginas'] as $pg) $vistas += $pg['ts'] <= $corte ? 1 : 0;
    }
    return ['usuarios' => count($gente), 'vistas' => $vistas, 'contactos' => $contactos];
}
