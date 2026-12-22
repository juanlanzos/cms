<?php
declare(strict_types=1);
/**
 * Módulo Blog: listado (/blog/) y cada nota (/blog/<slug>/) para sitios en HTML.
 * Toma una página del sitio como molde (config blog.plantilla, por defecto la portada): deja su encabezado, menú y pie,
 * y pone el blog donde iba su <main> (o entre el <header> y el <footer>). Sitios en PHP pueden usar sus propias vistas
 * llamando a las funciones de blog.php (como San Blas).
 */
require __DIR__ . '/blog.php';

if (!cms_modulo_instalado('blog')) { http_response_code(404); exit('No encontrado'); }

$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$cfg = cms_blog_config();
$origen = (function () {
    if (!empty(cms_config()['sitio_url'])) return rtrim((string) cms_config()['sitio_url'], '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https://' : 'http://') . preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
})();

$molde = (string) @file_get_contents(cms_site_dir() . '/' . ltrim($cfg['plantilla'], '/'));
if (stripos($molde, '<body') === false) $molde = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title></title></head><body><main></main></body></html>';
$idioma = preg_match('#<html[^>]*\blang=["\']([a-z]{2})#i', $molde, $m) ? strtolower($m[1]) : 'es';
$t = $idioma === 'es'
    ? ['blog' => 'Blog', 'leer' => 'Leer nota', 'ant' => '← Anteriores', 'sig' => 'Más nuevas →', 'nada' => 'Todavía no hay notas.', 'no' => 'No encontramos esa nota.', 'volver' => '← Todas las notas', 'prev' => 'Nota anterior', 'next' => 'Nota siguiente']
    : ['blog' => 'Blog', 'leer' => 'Read more', 'ant' => '← Older posts', 'sig' => 'Newer posts →', 'nada' => 'No posts yet.', 'no' => 'Post not found.', 'volver' => '← All posts', 'prev' => 'Previous post', 'next' => 'Next post'];
$sitio = (string) preg_replace('/\s*[|\-–·].*$/u', '', preg_match('#<title[^>]*>(.*?)</title>#is', $molde, $m) ? trim(strip_tags($m[1])) : '');

$slug = cms_blog_slug((string) ($_GET['nota'] ?? ''));
$head = '';
if ($slug !== '') {
    $nota = cms_blog_nota($slug);
    if (!$nota || ($nota['status'] ?? 'publish') !== 'publish') {
        http_response_code(404);
        $titulo = $t['no'];
        $cuerpo = '<p>' . $e($t['no']) . '</p><p><a href="' . $e(cms_blog_url()) . '">' . $e($t['volver']) . '</a></p>';
        $desc = '';
    } else {
        $titulo = !empty($nota['seo_title']) ? $nota['seo_title'] : $nota['title'] . ($sitio !== '' ? ' | ' . $sitio : '');
        $desc = (string) ($nota['excerpt'] ?? '');
        $url = $origen . cms_blog_url($nota['slug']);
        $img = cms_blog_imagen($nota);
        $imgAbs = $img !== '' && $img[0] === '/' && ($img[1] ?? '') !== '/' ? $origen . $img : $img;
        $head = '<link rel="canonical" href="' . $e($url) . '">' . "\n"
            . '<meta property="og:type" content="article"><meta property="og:title" content="' . $e($nota['title']) . '">'
            . '<meta property="og:description" content="' . $e($desc) . '"><meta property="og:url" content="' . $e($url) . '">'
            . ($imgAbs !== '' ? '<meta property="og:image" content="' . $e($imgAbs) . '"><meta name="twitter:card" content="summary_large_image">' : '') . "\n"
            . '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'BlogPosting',
                'headline' => $nota['title'], 'description' => $desc, 'image' => $imgAbs ?: null, 'datePublished' => $nota['date'] ?? '',
                'dateModified' => $nota['modified'] ?? ($nota['date'] ?? ''), 'mainEntityOfPage' => $url,
                'publisher' => ['@type' => 'Organization', 'name' => $sitio, 'url' => $origen . '/']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
        $lista = cms_blog_publicadas();
        $prev = $next = null;
        foreach ($lista as $i => $p) if (($p['slug'] ?? '') === $nota['slug']) { $next = $lista[$i - 1] ?? null; $prev = $lista[$i + 1] ?? null; break; }
        $cuerpo = '<article class="cms-blog-nota"><p class="cms-blog-meta"><a href="' . $e(cms_blog_url()) . '">' . $e($t['volver']) . '</a> · '
            . $e(cms_blog_fecha($nota['date'] ?? '', $idioma)) . '</p><h1>' . $e($nota['title']) . '</h1>'
            . ($img !== '' ? '<img class="cms-blog-portada" src="' . $e($img) . '" alt="' . $e($nota['image']['alt'] ?? '') . '"'
                . (!empty($nota['image']['w']) ? ' width="' . (int) $nota['image']['w'] . '" height="' . (int) $nota['image']['h'] . '"' : '') . '>' : '')
            . '<div class="cms-blog-texto">' . cms_blog_contenido((string) ($nota['content'] ?? '')) . '</div>'
            . '<nav class="cms-blog-pasar">' . ($prev ? '<a href="' . $e(cms_blog_url($prev['slug'])) . '">← ' . $e($prev['title']) . '</a>' : '<span></span>')
            . ($next ? '<a href="' . $e(cms_blog_url($next['slug'])) . '">' . $e($next['title']) . ' →</a>' : '') . '</nav></article>';
    }
} else {
    $todas = cms_blog_publicadas();
    $tag = cms_blog_slug((string) ($_GET['tag'] ?? ''));
    if ($tag !== '') $todas = array_values(array_filter($todas, fn($p) => in_array($tag, array_column((array) ($p['tags'] ?? []), 'slug'), true)));
    $pag = max(1, (int) ($_GET['pagina'] ?? $_GET['page'] ?? 1));
    $total = (int) ceil(count($todas) / $cfg['por_pagina']);
    $lista = array_slice($todas, ($pag - 1) * $cfg['por_pagina'], $cfg['por_pagina']);
    $titulo = $t['blog'] . ($sitio !== '' ? ' | ' . $sitio : '') . ($pag > 1 ? ' · ' . $pag : '');
    $desc = '';
    $head = '<link rel="canonical" href="' . $e($origen . cms_blog_url() . ($pag > 1 ? '?pagina=' . $pag : '')) . '">';
    if ($tag !== '' || ($pag > 1 && !$lista)) $head .= '<meta name="robots" content="noindex, follow">';
    $cuerpo = '<h1>' . $e($t['blog']) . '</h1>';
    if (!$lista) $cuerpo .= '<p>' . $e($t['nada']) . '</p>';
    $cuerpo .= '<div class="cms-blog-lista">';
    foreach ($lista as $p) {
        $img = cms_blog_imagen($p);
        $cuerpo .= '<article class="cms-blog-tarjeta"><a href="' . $e(cms_blog_url($p['slug'])) . '">'
            . ($img !== '' ? '<img src="' . $e($img) . '" alt="' . $e($p['image']['alt'] ?? '') . '" loading="lazy">' : '')
            . '<h2>' . $e($p['title']) . '</h2></a><p class="cms-blog-meta">' . $e(cms_blog_fecha($p['date'] ?? '', $idioma)) . '</p>'
            . '<p>' . $e(mb_substr((string) ($p['excerpt'] ?? ''), 0, 220)) . '</p><a class="cms-blog-leer" href="' . $e(cms_blog_url($p['slug'])) . '">' . $e($t['leer']) . '</a></article>';
    }
    $cuerpo .= '</div>';
    if ($total > 1) {
        $cuerpo .= '<nav class="cms-blog-pasar">' . ($pag < $total ? '<a href="?pagina=' . ($pag + 1) . '">' . $e($t['ant']) . '</a>' : '<span></span>')
            . ($pag > 1 ? '<a href="' . ($pag === 2 ? $e(cms_blog_url()) : '?pagina=' . ($pag - 1)) . '">' . $e($t['sig']) . '</a>' : '') . '</nav>';
    }
}

$estilo = '<style>.cms-blog{max-width:1100px;margin:0 auto;padding:32px 20px 60px}.cms-blog-lista{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:24px}'
    . '.cms-blog-tarjeta img,.cms-blog-portada{width:100%;height:auto;border-radius:10px;display:block}.cms-blog-tarjeta img{aspect-ratio:16/9;object-fit:cover}'
    . '.cms-blog-tarjeta h2{font-size:1.2em;margin:12px 0 4px}.cms-blog-tarjeta a{color:inherit;text-decoration:none}.cms-blog-leer{text-decoration:underline!important}'
    . '.cms-blog-meta{opacity:.7;font-size:.9em}.cms-blog-nota{max-width:760px;margin:0 auto}.cms-blog-texto img{max-width:100%;height:auto}'
    . '.cms-blog-texto{line-height:1.7}.cms-blog-pasar{display:flex;justify-content:space-between;gap:16px;margin-top:40px}</style>';

$html = $molde;
$html = preg_match('#<title[^>]*>.*?</title>#is', $html)
    ? (string) preg_replace('#<title[^>]*>.*?</title>#is', '<title>' . $e($titulo) . '</title>', $html, 1)
    : (string) preg_replace('#</head>#i', '<title>' . $e($titulo) . '</title></head>', $html, 1);
/* fuera lo que era de la página molde: descripción, canónica, og y datos estructurados */
$html = (string) preg_replace('#<meta\s+[^>]*(name=["\'](description|twitter:[a-z:]+)["\']|property=["\'](og|article):[a-z:_]+["\'])[^>]*>\s*#i', '', $html);
$html = (string) preg_replace('#<link\s+[^>]*rel=["\'](canonical|alternate)["\'][^>]*>\s*#i', '', $html);
$html = (string) preg_replace('#<script\s+type=["\']application/ld\+json["\'][^>]*>.*?</script>\s*#is', '', $html);
$head = ($desc !== '' ? '<meta name="description" content="' . $e($desc) . '">' . "\n" : '') . $head . "\n" . $estilo;
$html = (string) preg_replace('#</head>#i', $head . "\n</head>", $html, 1);
$bloque = '<main class="cms-blog">' . $cuerpo . '</main>';
if (preg_match('#<main\b[^>]*>.*</main>#is', $html)) {
    $html = (string) preg_replace_callback('#<main\b[^>]*>.*</main>#is', fn() => $bloque, $html, 1);
} elseif (preg_match('#(</header>)(.*)(<footer\b)#is', $html)) {
    $html = (string) preg_replace_callback('#(</header>)(.*)(<footer\b)#is', fn($m) => $m[1] . $bloque . $m[3], $html, 1);
} else {
    $html = (string) preg_replace_callback('#(<body\b[^>]*>)(.*)(</body>)#is', fn($m) => $m[1] . $bloque . $m[3], $html, 1);
}
header('Content-Type: text/html; charset=utf-8');
echo $html;
