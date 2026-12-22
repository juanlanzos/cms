<?php
declare(strict_types=1);
/* Instalar Robots: en sitios en HTML suma al .htaccess de la raíz un bloque marcado que manda a registro.php solo a los
   robots y a quienes llegan desde una IA o un buscador. Desinstalar lo saca. Sitios en PHP: ver anotar.php. */

const CMS_ROBOTS_MARCA_INI = '# >>> CMS módulo robots (no editar: lo pone y lo saca el CMS)';
const CMS_ROBOTS_MARCA_FIN = '# <<< CMS módulo robots';

function cms_robots_bloque(): string
{
    return CMS_ROBOTS_MARCA_INI . "\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n"
        . "    RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$\n"
        . "    RewriteCond %{REQUEST_URI} !^/cms/\n"
        . "    RewriteCond %{REQUEST_URI} !\\.(php|css|js|png|jpe?g|svg|webp|avif|gif|ico|woff2?|ttf|mp4|webm|zip)$ [NC]\n"
        . "    RewriteCond %{HTTP_USER_AGENT} (bot|crawl|spider|slurp|fetch|gpt|claude|anthropic|perplexity|google-|googleother|applebot|meta-external|facebookexternal|duckassist|mistral|cohere|bytespider|amazon|copilot) [NC,OR]\n"
        . "    RewriteCond %{HTTP_REFERER} (chatgpt\\.com|openai\\.com|perplexity|copilot\\.microsoft|gemini\\.google|claude\\.ai|meta\\.ai|deepseek|grok\\.com|google\\.|bing\\.com|duckduckgo) [NC,OR]\n"
        . "    RewriteCond %{QUERY_STRING} utm_source=(chatgpt|perplexity|copilot|gemini|claude) [NC]\n"
        . "    RewriteRule ^ /cms/modulos/robots/registro.php [L]\n</IfModule>\n" . CMS_ROBOTS_MARCA_FIN . "\n";
}

/** Sitios en PHP (sus páginas son .php): el bloque no sirve, se usa anotar.php desde el encabezado. */
function cms_robots_sitio_php(): bool
{
    return is_file(cms_site_dir() . '/index.php') && !is_file(cms_site_dir() . '/index.html');
}

function cms_modulo_robots_instalar(): string
{
    if (cms_sitio_desde_repo()) return 'Este sitio se publica desde GitHub: el bloque del .htaccess (o anotar.php en sitios PHP) va en su repo.';
    if (cms_robots_sitio_php()) return 'Sitio en PHP: sumar anotar.php al encabezado común (ver cms/modulos/robots/anotar.php).';
    $f = cms_site_dir() . '/.htaccess';
    $txt = is_file($f) ? (string) file_get_contents($f) : '';
    if (str_contains($txt, CMS_ROBOTS_MARCA_INI)) return '';
    if (is_file($f)) copy($f, cms_data('backups') . '/htaccess-' . date('Ymd-His'));
    file_put_contents($f, rtrim($txt) . "\n\n" . cms_robots_bloque(), LOCK_EX);
    /* robots.txt, sitemap y llms.txt: se prenden solos si el sitio no los arma de otra forma */
    require_once __DIR__ . '/archivos.php';
    if (!preg_match('/robots\\?\.txt|sitemap|llms/i', $txt)) cms_robots_archivos_cambiar(true);
    return '';
}

function cms_modulo_robots_desinstalar(): string
{
    if (cms_sitio_desde_repo()) return '';
    require_once __DIR__ . '/archivos.php';
    cms_robots_archivos_cambiar(false);
    $f = cms_site_dir() . '/.htaccess';
    if (!is_file($f)) return '';
    $txt = (string) file_get_contents($f);
    $i = strpos($txt, CMS_ROBOTS_MARCA_INI);
    $j = strpos($txt, CMS_ROBOTS_MARCA_FIN);
    if ($i === false || $j === false) return '';
    copy($f, cms_data('backups') . '/htaccess-' . date('Ymd-His'));
    $nuevo = rtrim(substr($txt, 0, $i)) . "\n" . ltrim(substr($txt, $j + strlen(CMS_ROBOTS_MARCA_FIN)));
    file_put_contents($f, $nuevo, LOCK_EX);
    return '';
}

/** Resumen para el panel y Site Control: últimos $n días. */
function cms_modulo_robots_resumen(int $n = 30): array
{
    require_once dirname(__DIR__) . '/comun.php';
    $dias = cms_dias_leer('robots', $n);
    $tot = 0; $tipos = []; $quien = []; $fam = []; $pag = []; $err = []; $porDia = []; $ultimas = [];
    foreach ($dias as $dia => $d) {
        $porDia[$dia] = (int) ($d['total'] ?? 0);
        $tot += $porDia[$dia];
        foreach (['tipos' => &$tipos, 'quien' => &$quien, 'familia' => &$fam, 'paginas' => &$pag, 'errores' => &$err] as $k => &$acc) {
            foreach (($d[$k] ?? []) as $x => $v) $acc[$x] = ($acc[$x] ?? 0) + $v;
        }
        unset($acc);
        foreach (($d['ultimas'] ?? []) as $u) $ultimas[] = [$dia . ' ' . $u[0], $u[1], $u[2], $u[3]];
    }
    return ['dias' => $n, 'total' => $tot, 'tipos' => $tipos, 'por_dia' => $porDia, 'quien' => cms_mapa_top($quien, 15),
        'familias' => cms_mapa_top($fam, 15), 'paginas' => cms_mapa_top($pag, 15), 'errores' => cms_mapa_top($err, 10),
        'ultimas' => array_slice(array_reverse($ultimas), 0, 30), 'sitio_php' => cms_robots_sitio_php()];
}
