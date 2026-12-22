<?php
declare(strict_types=1);
/* Instalar Blog: en sitios en HTML suma al .htaccess un bloque marcado que manda /blog/ y /blog/<nota>/ a vista.php
   (solo si no hay una carpeta o archivo real con ese nombre). Desinstalar lo saca; las notas quedan guardadas. */
require_once __DIR__ . '/blog.php';

const CMS_BLOG_MARCA_INI = '# >>> CMS módulo blog (no editar: lo pone y lo saca el CMS)';
const CMS_BLOG_MARCA_FIN = '# <<< CMS módulo blog';

function cms_blog_bloque(): string
{
    $r = preg_quote(trim(cms_blog_config()['ruta'], '/'), '#');
    return CMS_BLOG_MARCA_INI . "\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n"
        . "    RewriteCond %{REQUEST_FILENAME} !-f\n    RewriteCond %{REQUEST_FILENAME} !-d\n"
        . "    RewriteRule ^{$r}/?$ /cms/modulos/blog/vista.php [QSA,L]\n"
        . "    RewriteCond %{REQUEST_FILENAME} !-f\n    RewriteCond %{REQUEST_FILENAME} !-d\n"
        . "    RewriteRule ^{$r}/([a-z0-9-]+)/?$ /cms/modulos/blog/vista.php?nota=$1 [QSA,L]\n"
        . "</IfModule>\n" . CMS_BLOG_MARCA_FIN . "\n";
}

function cms_modulo_blog_instalar(): string
{
    cms_blog_dir();
    if (cms_sitio_desde_repo()) return 'Este sitio se publica desde GitHub: el bloque del .htaccess (cms_blog_bloque) va en su repo.';
    if (is_dir(cms_site_dir() . '/' . trim(cms_blog_config()['ruta'], '/'))) return 'El sitio ya tiene una carpeta ' . cms_blog_config()['ruta'] . ': sus páginas siguen mandando (pueden usar las funciones de cms/modulos/blog/blog.php).';
    $f = cms_site_dir() . '/.htaccess';
    $txt = is_file($f) ? (string) file_get_contents($f) : '';
    if (str_contains($txt, CMS_BLOG_MARCA_INI)) return '';
    if (is_file($f)) copy($f, cms_data('backups') . '/htaccess-' . date('Ymd-His'));
    file_put_contents($f, cms_blog_bloque() . "\n" . $txt, LOCK_EX);
    return '';
}

function cms_modulo_blog_desinstalar(): string
{
    if (cms_sitio_desde_repo()) return '';
    $f = cms_site_dir() . '/.htaccess';
    $txt = is_file($f) ? (string) file_get_contents($f) : '';
    $i = strpos($txt, CMS_BLOG_MARCA_INI);
    $j = strpos($txt, CMS_BLOG_MARCA_FIN);
    if ($i === false || $j === false) return '';
    copy($f, cms_data('backups') . '/htaccess-' . date('Ymd-His'));
    file_put_contents($f, substr($txt, 0, $i) . ltrim(substr($txt, $j + strlen(CMS_BLOG_MARCA_FIN))), LOCK_EX);
    return '';
}

/** Para el módulo Robots: el listado y cada nota publicada van al sitemap y al llms.txt. */
function cms_modulo_blog_urls(): array
{
    $o = [];
    $notas = cms_blog_publicadas();
    if (!$notas) return $o;
    $o[cms_blog_url()] = ['titulo' => 'Blog', 'descripcion' => '', 'fecha' => substr((string) ($notas[0]['modified'] ?? $notas[0]['date'] ?? ''), 0, 10)];
    foreach ($notas as $p) {
        $o[cms_blog_url($p['slug'])] = ['titulo' => (string) $p['title'], 'descripcion' => mb_substr((string) ($p['excerpt'] ?? ''), 0, 200),
            'fecha' => substr((string) ($p['modified'] ?? $p['date'] ?? ''), 0, 10)];
    }
    return $o;
}

function cms_modulo_blog_resumen(int $n = 30): array
{
    $todas = cms_blog_indice()['posts'];
    $pub = cms_blog_publicadas();
    $desde = gmdate('c', strtotime("-$n days"));
    return ['notas' => count($todas), 'publicadas' => count($pub), 'borradores' => count($todas) - count($pub),
        'nuevas' => count(array_filter($pub, fn($p) => (string) ($p['date'] ?? '') >= $desde)),
        'ultima' => $pub[0]['title'] ?? '', 'ultima_fecha' => substr((string) ($pub[0]['date'] ?? ''), 0, 10)];
}
