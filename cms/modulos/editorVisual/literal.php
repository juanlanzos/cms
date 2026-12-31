<?php
declare(strict_types=1);
/**
 * EDITOR LITERAL: los cambios del editor se escriben adentro del archivo .html, en el lugar justo.
 *
 *  - Se busca la etiqueta tocada en el texto del archivo y se cambia solo ese pedacito. El resto queda letra por letra
 *    igual (no se rearma la página con DOMDocument, que cambia renglones por su cuenta).
 *  - El archivo es la única verdad: no hay cambios guardados aparte en cms/data. Si se borra cms/, la página no cambia.
 *  - Los estilos van en <style id="editor-css"> dentro de la página, enganchados con el atributo data-e de cada parte. Al
 *    lado de cada regla queda anotado (en un comentario) qué se eligió, así el editor lo vuelve a leer del propio archivo.
 *
 * Se prende por sitio, en config.php:
 *   'editor_html' => true    escribe el archivo del servidor (sitios que NO se publican desde GitHub)
 *   'editor_html' => 'git'   guarda el cambio en GitHub (git_repo, git_branch, git_path y git_token) y la publicación de
 *                            siempre lo trae. Nunca escribe en el servidor: el git pull siguiente se trabaría.
 * Sin esa opción nada cambia: el CMS sigue como antes.
 */

/** '' = apagado · 'archivo' · 'git' */
function cms_literal(): string
{
    $m = cms_config()['editor_html'] ?? false;
    return $m === 'git' ? 'git' : ($m ? 'archivo' : '');
}

/** Otra persona (u otro programa) cambió justo lo mismo: no se guarda nada y se avisa. */
class CmsConflicto extends RuntimeException {}

/* ───────────────────────── leer el archivo: dónde está cada etiqueta ───────────────────────── */

const CMS_LIT_VACIAS = ['area' => 1, 'base' => 1, 'br' => 1, 'col' => 1, 'embed' => 1, 'hr' => 1, 'img' => 1, 'input' => 1,
    'link' => 1, 'meta' => 1, 'param' => 1, 'source' => 1, 'track' => 1, 'wbr' => 1];
/* una etiqueta que se abre cierra sola a estas (HTML permite no escribir </li>, </p>, …) */
const CMS_LIT_CIERRA = ['li' => ['li'], 'dt' => ['dt', 'dd'], 'dd' => ['dt', 'dd'], 'tr' => ['tr', 'td', 'th'], 'td' => ['td', 'th'], 'th' => ['td', 'th'],
    'option' => ['option'], 'tbody' => ['thead', 'tbody', 'tr', 'td', 'th'], 'tfoot' => ['thead', 'tbody', 'tr', 'td', 'th'], 'body' => ['head']];
const CMS_LIT_BLOQUES = ['address' => 1, 'article' => 1, 'aside' => 1, 'blockquote' => 1, 'div' => 1, 'dl' => 1, 'fieldset' => 1, 'figure' => 1,
    'footer' => 1, 'form' => 1, 'h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1, 'header' => 1, 'hr' => 1, 'main' => 1, 'nav' => 1,
    'ol' => 1, 'p' => 1, 'pre' => 1, 'section' => 1, 'table' => 1, 'ul' => 1];

/**
 * Todas las etiquetas en orden: t = nombre, a..b = la etiqueta que abre, b..c = lo de adentro, c..d = la que cierra,
 * p = quién la contiene (-1 = nadie), h = hijas. Los <svg>, scripts, estilos y comentarios se saltean enteros.
 */
function cms_lit_arbol(string $html): array
{
    $n = [];
    $pila = [];
    $cerrar = function (int $i, int $c, int $d) use (&$n): void { $n[$i]['c'] = $c; $n[$i]['d'] = $d; };
    $re = '#<!--.*?-->|<!doctype[^>]*>|<\?.*?\?>|<(script|style|textarea|title|svg|noscript)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?(</\1\s*>)'
        . '|</([a-z][a-z0-9:-]*)\s*>|<([a-z][a-z0-9:-]*)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#is';
    if (!preg_match_all($re, $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)) return [];
    foreach ($m as $x) {
        [$txt, $a] = $x[0];
        $fin = $a + strlen($txt);
        $cruda = strtolower((string) ($x[1][0] ?? ''));
        $cierra = strtolower((string) ($x[3][0] ?? ''));
        $abre = strtolower((string) ($x[4][0] ?? ''));
        if ($cruda === 'svg') continue;
        if ($cierra !== '') {
            for ($j = count($pila) - 1; $j >= 0 && $n[$pila[$j]]['t'] !== $cierra; $j--);
            if ($j < 0) continue;
            while (count($pila) - 1 > $j) $cerrar((int) array_pop($pila), $a, $a);
            $cerrar((int) array_pop($pila), $a, $fin);
            continue;
        }
        $t = $cruda ?: $abre;
        if ($t === '') continue;
        while ($pila) {
            $u = $n[end($pila)]['t'];
            if (!in_array($u, CMS_LIT_CIERRA[$t] ?? [], true) && !($u === 'p' && isset(CMS_LIT_BLOQUES[$t]))) break;
            $cerrar((int) array_pop($pila), $a, $a);
        }
        $i = count($n);
        $p = $pila ? (int) end($pila) : -1;
        $b = $fin;
        if ($cruda !== '') { preg_match('#^<[a-z]+(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', $txt, $y); $b = $a + strlen($y[0]); }
        $n[$i] = ['t' => $t, 'a' => $a, 'b' => $b, 'c' => $b, 'd' => $fin, 'p' => $p, 'h' => []];
        if ($p >= 0) $n[$p]['h'][] = $i;
        if ($cruda !== '') $n[$i]['c'] = (int) $x[2][1];
        elseif (!isset(CMS_LIT_VACIAS[$t])) $pila[] = $i;
    }
    while ($pila) $cerrar((int) array_pop($pila), strlen($html), strlen($html));
    return $n;
}

/**
 * Abre el HTML de una página: el árbol con las posiciones del archivo y las direcciones de siempre del CMS ("2.0.3",
 * "g-menu/0.1") apuntando a él. Si lo que entiende el navegador y lo que hay escrito no coinciden, no se arriesga.
 */
function cms_lit_abrir(string $html): array
{
    static $cache = [];
    $h = sha1($html . json_encode(array_column(cms_globals(), "sig")));
    if (isset($cache[$h])) return $cache[$h];
    $arbol = cms_lit_arbol($html);
    $dom = cms_load_html($html);
    if (!$dom || !$arbol) throw new RuntimeException('No se pudo leer esta página');
    $num = new SplObjectStorage();
    $i = 0;
    foreach ($dom['doc']->getElementsByTagName('*') as $el) {
        for ($p = $el->parentNode; $p && !($p instanceof DOMElement && strtolower($p->tagName) === 'noscript'); $p = $p->parentNode);
        if ($p) continue;
        $q = $el->parentNode instanceof DOMElement ? $num[$el->parentNode] : -1;
        if (!isset($arbol[$i]) || $arbol[$i]['t'] !== strtolower($el->tagName) || $arbol[$i]['p'] !== $q) {
            throw new RuntimeException('El HTML de esta página tiene una etiqueta mal cerrada cerca de <' . $el->tagName . '>: hay que corregirla en el archivo antes de editarla acá');
        }
        $num[$el] = $i++;
    }
    if ($i !== count($arbol)) throw new RuntimeException('El HTML de esta página tiene etiquetas que el navegador no toma: hay que corregirlo en el archivo antes de editarla acá');
    $map = [];
    foreach (cms_keymap($dom) as $k => $el) $map[(string) $k] = $num[$el];
    if (count($cache) > 3) $cache = [];
    return $cache[$h] = ['html' => $html, 'arbol' => $arbol, 'map' => $map];
}

/** El texto tal cual del archivo de una etiqueta entera. */
function cms_lit_fuente(array $d, int $i): string { $n = $d['arbol'][$i]; return substr($d['html'], $n['a'], $n['d'] - $n['a']); }

/* ───────────────────────── atributos ───────────────────────── */

function cms_lit_attr_re(string $a): string { return '#\s+' . preg_quote($a, '#') . '(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?(?=[\s/>])#i'; }

function cms_lit_attr(string $tag, string $a): ?string
{
    if (!preg_match(cms_lit_attr_re($a), $tag, $m, PREG_UNMATCHED_AS_NULL)) return null;
    return html_entity_decode((string) ($m[1] ?? $m[2] ?? $m[3] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function cms_lit_attr_poner(string $tag, string $a, string $v): string
{
    $v = htmlspecialchars($v, ENT_COMPAT, 'UTF-8');
    if (preg_match(cms_lit_attr_re($a), $tag, $m, PREG_OFFSET_CAPTURE)) {
        $esp = substr($m[0][0], 0, strspn($m[0][0], " \t\r\n"));
        return substr_replace($tag, $esp . $a . '="' . $v . '"', $m[0][1], strlen($m[0][0]));
    }
    return (string) preg_replace_callback('#\s*/?>$#', fn($m) => ' ' . $a . '="' . $v . '"' . $m[0], $tag, 1);
}

function cms_lit_attr_sacar(string $tag, string $a): string { return (string) preg_replace(cms_lit_attr_re($a), '', $tag, 1); }

/* ───────────────────────── estilos guardados en la propia página ───────────────────────── */

const CMS_LIT_CSS_RE = '#[ \t]*<style id="editor-css">.*?</style>\r?\n?#s';
const CMS_LIT_ANIM_RE = '#[ \t]*<script id="editor-anim">.*?</script>\r?\n?#s';
const CMS_LIT_DOM = ['texto' => 1, 'enlace' => 1, 'imagen' => 1, 'alt' => 1];
const CMS_LIT_ANIM = "<script id=\"editor-anim\">if('IntersectionObserver'in window){document.documentElement.classList.add('cms-anim');document.addEventListener('DOMContentLoaded',function(){"
    . "var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('cms-in');io.unobserve(e.target);}});},{threshold:0.12});"
    . "function mirar(r){if(r.matches&&r.matches('[data-cms-a]:not(.cms-in)'))io.observe(r);if(r.querySelectorAll)r.querySelectorAll('[data-cms-a]:not(.cms-in)').forEach(function(el){io.observe(el);});}"
    . "mirar(document);new MutationObserver(function(ms){ms.forEach(function(m){m.addedNodes.forEach(function(n){if(n.nodeType===1)mirar(n);});});}).observe(document.body,{childList:true,subtree:true});});}</script>";

/** id => valores, leído del comentario que acompaña a cada regla. */
function cms_lit_reglas(string $html): array
{
    $o = [];
    if (!preg_match(CMS_LIT_CSS_RE, $html, $m)) return $o;
    preg_match_all('#/\*([a-z0-9]{4,12}) (\{.*?\})\*/#s', $m[0], $x, PREG_SET_ORDER);
    foreach ($x as $r) { $v = json_decode($r[2], true); if (is_array($v)) $o[$r[1]] = $v; }
    return $o;
}

/** Las reglas de una parte: una línea por parte, así dos cambios distintos no chocan en GitHub. */
function cms_lit_regla(string $id, array $v): string
{
    $sel = '[data-e="' . $id . '"]';
    $tipo = (string) ($v['_tipo'] ?? '');
    $t = (array) ($v['@t'] ?? []);
    $m = (array) ($v['@m'] ?? []);
    $no = fn(array $x) => isset($x['visible']) && $x['visible'] === false;
    $r = [];
    if (($c = cms_css($v, false, $tipo)) !== '') $r[] = $sel . '{' . $c . '}';
    $r = array_merge($r, cms_css_fx($sel, $v));
    if (($c = cms_css($t, $no($v), $tipo)) !== '') $r[] = '@media (max-width:' . CMS_TABLET_MAX . 'px){' . $sel . '{' . $c . '}}';
    if (($c = cms_css($m, $no($v) || $no($t), $tipo)) !== '') $r[] = '@media (max-width:' . CMS_MOBILE_MAX . 'px){' . $sel . '{' . $c . '}}';
    /* json con \/ : adentro de un comentario CSS y de <style> no puede aparecer un cierre */
    return '/*' . $id . ' ' . json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '*/' . implode('', $r);
}

/** Deja en el <head> solo las reglas de las partes que están en la página. Sin reglas, no queda nada. */
function cms_lit_reglas_poner(string $html, array $reglas): string
{
    preg_match_all('#\sdata-e="([a-z0-9]{4,12})"#', $html, $m);
    $reglas = array_intersect_key($reglas, array_flip($m[1]));
    $anim = (bool) array_filter($reglas, fn($v) => ($v['animacion'] ?? '') !== '');
    $css = $reglas ? "<style id=\"editor-css\">\n" . implode("\n", array_map('cms_lit_regla', array_map('strval', array_keys($reglas)), $reglas))
        . ($anim ? "\n" . CMS_KEYFRAMES : '') . "\n</style>\n" : '';
    foreach ([[CMS_LIT_CSS_RE, $css], [CMS_LIT_ANIM_RE, $anim ? CMS_LIT_ANIM . "\n" : '']] as [$re, $nuevo]) {
        if (preg_match($re, $html, $x, PREG_OFFSET_CAPTURE)) {
            $html = substr_replace($html, $nuevo, $x[0][1], strlen($x[0][0]));
        } elseif ($nuevo !== '') {
            $p = stripos($html, '</head>');
            if ($p === false) throw new RuntimeException('Esta página no tiene </head>: no se le pueden poner estilos');
            /* antes de la línea de </head>, para no mover su sangría */
            $r = strrpos(substr($html, 0, $p), "\n");
            if ($r !== false && trim(substr($html, $r, $p - $r)) === '') $p = $r + 1;
            $html = substr_replace($html, $nuevo, $p, 0);
        }
    }
    return $html;
}

/** Lo que el editor muestra como "cambiado" de una página: los estilos escritos en ella. dirección => valores. */
function cms_lit_contenido(string $html): array
{
    $reglas = cms_lit_reglas($html);
    if (!$reglas) return [];
    $d = cms_lit_abrir($html);
    $o = [];
    foreach ($d['map'] as $k => $i) {
        $n = $d['arbol'][$i];
        $tag = substr($html, $n['a'], $n['b'] - $n['a']);
        $id = str_contains($tag, 'data-e=') ? (string) cms_lit_attr($tag, 'data-e') : '';
        if (!isset($reglas[$id])) continue;
        $v = $reglas[$id];
        unset($v['_tipo']);
        $o[(string) $k] = $v;
    }
    return $o;
}

/* ───────────────────────── escribir los cambios ───────────────────────── */

/** Separa un valor del panel: [texto/enlace/imagen/alt, estilos]. */
function cms_lit_partir(array $v): array
{
    unset($v['_items']);
    $dom = array_filter(array_intersect_key($v, CMS_LIT_DOM), fn($x) => (string) $x !== '');
    $est = array_diff_key($v, CMS_LIT_DOM);
    foreach (['@t', '@m'] as $x) if (isset($est[$x]) && !$est[$x]) unset($est[$x]);
    foreach ($est as $p => $x) if ($x === '' || $x === null) unset($est[$p]);
    return [$dom, $est];
}

/**
 * Qué cambió: lo que manda el panel contra lo que hoy dice la página. dirección => ['dom' => …, 'est' => …|null, 'items' => …]
 * (est null = sacar los estilos). Lo que está igual no aparece.
 */
function cms_lit_cambios(array $nuevo, array $antes): array
{
    $o = [];
    foreach ($nuevo as $k => $v) {
        $k = (string) $k;
        [$dom, $est] = cms_lit_partir($v);
        if ($dom) $o[$k]['dom'] = $dom;
        if (isset($v['_items']) && is_array($v['_items'])) $o[$k]['items'] = $v['_items'];
        [, $ea] = cms_lit_partir((array) ($antes[$k] ?? []));
        if ($est != $ea) $o[$k]['est'] = $est ?: null;
    }
    foreach ($antes as $k => $v) if (!isset($nuevo[$k])) $o[(string) $k]['est'] = null;
    return $o;
}

/** Cambia el texto. Si lo distinto cae dentro de un solo tramo, se cambia ese tramo y se conservan las negritas y links de al lado. */
function cms_lit_texto(string $dentro, string $nuevo): string
{
    $e = fn(string $s) => cms_lit_variables(htmlspecialchars($s, ENT_NOQUOTES, 'UTF-8'));
    $lim = fn(string $s) => (string) preg_replace('/[ \t\r\n]+/', ' ', $s);
    $nuevo = str_replace("\r", '', $nuevo);
    $ini = substr($dentro, 0, strspn($dentro, " \t\r\n"));
    $fin = trim($dentro) === '' ? '' : substr($dentro, strlen(rtrim($dentro, " \t\r\n")));
    if (str_contains($dentro, '<')) {
        $partes = preg_split('#(<!--.*?-->|<svg\b.*?</svg>|<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)#is', $dentro, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $plano = '';
        $tramos = [];
        foreach ($partes as $j => $p) {
            if ($j % 2) { if (preg_match('#^<br\b#i', $p)) $plano .= "\n"; continue; }
            $x = html_entity_decode($lim($p), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($plano === '' || str_ends_with($plano, "\n")) $x = ltrim($x, ' ');
            $tramos[$j] = [mb_strlen($plano), mb_strlen($x)];
            $plano .= $x;
        }
        $ob = mb_str_split($plano);
        while ($ob && end($ob) === ' ') array_pop($ob);
        $nw = mb_str_split(trim((string) preg_replace('/[ \t]+/', ' ', (string) preg_replace('/ *\n */', "\n", $nuevo))));
        $viejoIgual = mb_str_split((string) preg_replace('/ +\n/', "\n", implode('', $ob)));
        if (count($viejoIgual) !== count($ob)) $ob = [];   /* espacios raros antes de un <br>: no se arriesga */
        if ($ob) {
            $a = 0; $max = min(count($ob), count($nw));
            while ($a < $max && $ob[$a] === $nw[$a]) $a++;
            $z = 0;
            while ($z < $max - $a && $ob[count($ob) - 1 - $z] === $nw[count($nw) - 1 - $z]) $z++;
            $desde = $a; $hasta = count($ob) - $z;
            $medio = implode('', array_slice($nw, $a, count($nw) - $z - $a));
            foreach ($tramos as $j => [$o, $l]) {
                if ($l === 0 || $desde < $o || $hasta > $o + $l) continue;
                $x = mb_substr($plano, $o, $l);
                $crudo = $partes[$j];
                $x = mb_substr($x, 0, $desde - $o) . $medio . mb_substr($x, $hasta - $o);
                $l1 = substr($crudo, 0, strspn($crudo, " \t\r\n"));
                $l2 = trim($crudo) === '' ? '' : substr($crudo, strlen(rtrim($crudo, " \t\r\n")));
                $partes[$j] = $l1 . str_replace("\n", '<br>', $e(trim($x, ' '))) . $l2;
                return implode('', $partes);
            }
        }
    }
    return $ini . str_replace("\n", '<br>', $e($nuevo)) . $fin;
}

/**
 * Escribe los cambios en el HTML y devuelve el HTML nuevo. $marcas: además anota en cada parte su dirección anterior
 * (data-cms-antes), para saber adónde fue cada una cuando se reordena.
 */
function cms_lit_escribir(string $html, array $cambios, bool $marcas = false): string
{
    if (!$cambios && !$marcas) return $html;
    $d = cms_lit_abrir($html);
    $arbol = $d['arbol'];
    $clave = array_flip(array_unique($d['map']));
    $reglas = cms_lit_reglas($html);
    $veces = [];
    preg_match_all('#\sdata-e="([a-z0-9]+)"#', $html, $m);
    foreach ($m[1] as $id) $veces[$id] = ($veces[$id] ?? 0) + 1;
    /* <picture>: la foto va en su <img> y los formatos alternativos de la foto vieja se sacan */
    $fuera = [];
    foreach ($cambios as $k => $c) {
        $b = cms_base_key((string) $k);
        if (!isset($d['map'][$b])) throw new CmsConflicto('Una de las partes que cambiaste ya no está en la página');
        $n = $arbol[$d['map'][$b]];
        if ($n['t'] !== 'picture' || !isset($c['dom']['imagen'])) continue;
        foreach ($n['h'] as $h) {
            if ($arbol[$h]['t'] === 'source') $fuera[$h . substr((string) $k, strlen($b))] = 1;
            if ($arbol[$h]['t'] === 'img') $img[$h . substr((string) $k, strlen($b))] = $c['dom'];
        }
    }
    $img ??= [];

    $nuevoId = function () use (&$reglas): string {
        do { $id = 'e' . substr(bin2hex(random_bytes(4)), 0, 6); } while (isset($reglas[$id]));
        return $id;
    };
    $armar = function (int $i, string $suf) use (&$armar, $html, $arbol, $clave, $cambios, &$reglas, $veces, $fuera, $img, $nuevoId, $marcas): string {
        $n = $arbol[$i];
        if (isset($fuera[$i . $suf])) return '';
        $k = isset($clave[$i]) ? $clave[$i] . $suf : null;
        $c = $k !== null ? ($cambios[$k] ?? []) : [];
        if (isset($img[$i . $suf])) $c['dom'] = ($c['dom'] ?? []) + $img[$i . $suf];
        $tag = substr($html, $n['a'], $n['b'] - $n['a']);
        $dom = $c['dom'] ?? [];
        if (isset($dom['enlace']) && $n['t'] === 'a') {
            $real = cms_lit_variables_link((string) $dom['enlace']);
            $tag = cms_lit_attr_poner($tag, 'href', $real);
            $tag = $real !== $dom['enlace'] ? cms_lit_attr_poner($tag, 'data-v-href', (string) $dom['enlace']) : cms_lit_attr_sacar($tag, 'data-v-href');
        }
        if (isset($dom['imagen']) && $n['t'] === 'img') $tag = cms_lit_attr_sacar(cms_lit_attr_sacar(cms_lit_attr_poner($tag, 'src', (string) $dom['imagen']), 'srcset'), 'sizes');
        if (isset($dom['alt']) && $n['t'] === 'img') $tag = cms_lit_attr_poner($tag, 'alt', (string) $dom['alt']);
        if ($suf !== '') $tag = cms_lit_attr_sacar($tag, 'id');   /* una copia no repite el id */
        /* estilos: el enganche data-e y su regla */
        $id = str_contains($tag, 'data-e=') ? (string) cms_lit_attr($tag, 'data-e') : '';
        if (array_key_exists('est', $c) || ($suf !== '' && $id !== '')) {
            $est = $c['est'] ?? null;
            if ($est === null) {
                $tag = cms_lit_attr_sacar(cms_lit_attr_sacar($tag, 'data-e'), 'data-cms-a');
            } else {
                if ($id === '' || $suf !== '' || ($veces[$id] ?? 0) > 1) $id = $nuevoId();
                if (in_array($n['t'], ['img', 'picture'], true)) $est['_tipo'] = 'imagen';
                $reglas[$id] = $est;
                $tag = cms_lit_attr_poner($tag, 'data-e', $id);
                $tag = ($est['animacion'] ?? '') !== '' ? cms_lit_attr_poner($tag, 'data-cms-a', '1') : cms_lit_attr_sacar($tag, 'data-cms-a');
            }
        }
        if ($marcas && $k !== null) $tag = cms_lit_attr_poner($tag, 'data-cms-antes', $k);
        $cierre = substr($html, $n['c'], $n['d'] - $n['c']);
        if (isset($dom['texto']) && !isset(CMS_LIT_VACIAS[$n['t']])) {
            return $tag . cms_lit_texto(substr($html, $n['b'], $n['c'] - $n['b']), (string) $dom['texto']) . $cierre;
        }
        /* la lista de una copia es la de su original, ya ordenada */
        $items = isset($clave[$i]) ? ($cambios[$clave[$i]]['items'] ?? null) : null;
        if (is_array($items)) return $tag . cms_lit_lista($html, $arbol, $n, $items, $suf, $armar) . $cierre;
        $dentro = '';
        $p = $n['b'];
        foreach ($n['h'] as $h) { $dentro .= substr($html, $p, $arbol[$h]['a'] - $p) . $armar($h, $suf); $p = $arbol[$h]['d']; }
        return $tag . $dentro . substr($html, $p, $n['c'] - $p) . $cierre;
    };
    $out = '';
    $p = 0;
    foreach ($arbol as $i => $n) {
        if ($n['p'] !== -1) continue;
        $out .= substr($html, $p, $n['a'] - $p) . $armar($i, '');
        $p = $n['d'];
    }
    return cms_lit_reglas_poner($out . substr($html, $p), $reglas);
}

/**
 * Lo de adentro de una lista con el orden nuevo. Los espacios entre bloques quedan donde están; los comentarios viajan con
 * su bloque ("<!-- Servicios -->" con el que sigue, "<!-- x:fin -->" con el anterior), así las marcas que usan los
 * programas del sitio no quedan partidas. Un item puede ser ['html' => …] (bloque nuevo).
 */
function cms_lit_lista(string $html, array $arbol, array $n, array $items, string $suf, callable $armar): string
{
    $ciegas = cms_blind();
    $huecos = [''];
    $antes = $despues = [];
    $p = $n['b'];
    $ult = null;
    $slots = [];
    $partir = function (string $g, bool $hayAntes, bool $hayDespues): array {
        $a = $z = '';
        if ($hayAntes && preg_match('#^(?:\s*<!--\s*(?:/|end\b|fin\b|[\w -]*:(?:fin|end)\b)(?:(?!-->).)*-->)+#is', $g, $m)) { $a = $m[0]; $g = substr($g, strlen($a)); }
        if ($hayDespues && preg_match('#(?:<!--(?:(?!-->).)*-->\s*)+$#s', $g, $m)) { $z = $m[0]; $g = substr($g, 0, -strlen($z)); }
        return [$a, $g, $z];
    };
    foreach ($n['h'] as $pos => $h) {
        $g = substr($html, $p, $arbol[$h]['a'] - $p);
        $p = $arbol[$h]['d'];
        $ciega = isset($ciegas[$arbol[$h]['t']]);
        [$a, $g, $z] = $partir($g, $ult !== null, !$ciega);
        if ($ult !== null) $despues[$ult] = ($despues[$ult] ?? '') . $a; else $g = $a . $g;
        $huecos[count($slots)] .= $g;
        if ($ciega) { $huecos[count($slots)] .= $z . substr($html, $arbol[$h]['a'], $p - $arbol[$h]['a']); $ult = null; continue; }
        $antes[$pos] = $z;
        $slots[] = $ult = $pos;
        $huecos[] = '';
    }
    [$a, $g] = $partir(substr($html, $p, $n['c'] - $p), $ult !== null, false);
    if ($ult !== null) $despues[$ult] = ($despues[$ult] ?? '') . $a; else $g = $a . $g;
    $huecos[count($slots)] .= $g;

    $salen = [];
    $usado = [];
    foreach ($items as $it) {
        if (isset($it['html'])) { $salen[] = (string) $it['html']; continue; }
        $s = (int) ($it['src'] ?? -1);
        $id = (string) ($it['id'] ?? '');
        if (!in_array($s, $slots, true)) continue;
        if ($id === '') {
            if (isset($usado[$s])) continue;
            $usado[$s] = 1;
            $salen[] = $antes[$s] . $armar($n['h'][$s], $suf) . ($despues[$s] ?? '');
        } else {
            $salen[] = $armar($n['h'][$s], '@' . $id . $suf);
        }
    }
    $entre = count($slots) > 1 && trim($huecos[count($slots) - 1]) === '' && $huecos[count($slots) - 1] !== '' ? $huecos[count($slots) - 1] : "\n";
    $final = (string) array_pop($huecos);
    $o = '';
    foreach (array_values($salen) as $j => $t) $o .= ($huecos[$j] ?? $entre) . $t;
    foreach (array_slice($huecos, count($salen)) as $h) if (trim($h) !== '') $o .= $h;
    return $o . $final;
}

/* ───────────────────────── módulo Variables ─────────────────────────
   {{precio}} se escribe con su valor adentro de la página, con una marca para encontrarlo cuando el valor cambia. */

function cms_lit_variables_mapa(): array
{
    if (!cms_modulo_instalado('variables')) return [];
    require_once dirname(__DIR__) . '/variables/variables.php';
    return cms_variables_mapa();
}

function cms_lit_variables(string $html): string
{
    if (!str_contains($html, '{{')) return $html;
    $m = cms_lit_variables_mapa();
    return (string) preg_replace_callback('/\{\{\s*([a-z0-9_-]+)\s*\}\}/i', fn($x) => isset($m[$n = strtolower($x[1])]) ? '<span data-v="' . $n . '">' . $m[$n] . '</span><!--/v-->' : $x[0], $html);
}

function cms_lit_variables_link(string $u): string
{
    if (!str_contains($u, '{{') && stripos($u, '%7B%7B') === false) return $u;
    $m = cms_lit_variables_mapa();
    return (string) preg_replace_callback('/(?:\{\{|%7B%7B)\s*([a-z0-9_-]+)\s*(?:\}\}|%7D%7D)/i', fn($x) => isset($m[$n = strtolower($x[1])]) ? str_replace(' ', '%20', strip_tags($m[$n])) : $x[0], $u);
}

/** Cambió un valor: se escribe de nuevo en todas las páginas que lo usan. */
function cms_lit_variables_todas(string $quien): int
{
    $m = cms_lit_variables_mapa();
    $fn = function (string $h) use ($m): string {
        $h = (string) preg_replace_callback('#<span data-v="([a-z0-9_-]+)">.*?</span><!--/v-->#s', fn($x) => isset($m[$x[1]]) ? '<span data-v="' . $x[1] . '">' . $m[$x[1]] . '</span><!--/v-->' : $x[0], $h);
        return (string) preg_replace_callback('#<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*\sdata-v-href=(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', fn($x) => cms_lit_attr_poner($x[0], 'href', cms_lit_variables_link((string) cms_lit_attr($x[0], 'data-v-href'))), $h);
    };
    return count(cms_lit_guardar(array_fill_keys(array_map('strval', array_keys(cms_pages())), $fn), $quien));
}

/* ───────────────────────── si el archivo cambió mientras se editaba ───────────────────────── */

/**
 * Pasa los cambios hechos mirando $base al archivo $hoy (alguien publicó otra cosa en el medio). Cada parte tocada tiene que
 * seguir igual: en el mismo lugar, o en otro si es única. Si justo esa parte cambió, no se pisa: se avisa.
 */
function cms_lit_llevar(array $cambios, string $base, string $hoy): array
{
    if ($base === $hoy || !$cambios) return $cambios;
    $b = cms_lit_abrir($base);
    $h = cms_lit_abrir($hoy);
    $aviso = 'Otra persona publicó un cambio en esta misma parte mientras editabas. No se guardó nada para no pisarlo: recargá la página del panel y volvé a hacer el cambio';
    $listas = array_map('strval', array_keys(array_filter($cambios, fn($c) => isset($c['items']))));
    usort($listas, fn($x, $y) => strlen($x) <=> strlen($y));
    $ir = [];
    $buscar = function (string $k) use ($b, $h, &$ir, $aviso): string {
        if (isset($ir[$k])) return $ir[$k];
        if (!isset($b['map'][$k])) throw new CmsConflicto($aviso);
        $f = cms_lit_fuente($b, $b['map'][$k]);
        if (isset($h['map'][$k]) && cms_lit_fuente($h, $h['map'][$k]) === $f) return $ir[$k] = $k;
        $hay = [];
        foreach ($h['map'] as $x => $i) if (cms_lit_fuente($h, $i) === $f) $hay[] = (string) $x;
        $antes = 0;
        foreach ($b['map'] as $i) if (cms_lit_fuente($b, $i) === $f) $antes++;
        if (count($hay) !== 1 || $antes !== 1) throw new CmsConflicto($aviso);
        return $ir[$k] = $hay[0];
    };
    $o = [];
    foreach ($cambios as $k => $c) {
        $k = (string) $k;
        $bk = cms_base_key($k);
        $en = null;
        foreach ($listas as $L) if ($bk === $L || str_starts_with($bk, $L . '.')) { $en = $L; break; }
        $nk = $en !== null ? $buscar($en) . substr($bk, strlen($en)) : $buscar($bk);
        $o[$nk . substr($k, strlen($bk))] = $c;
    }
    return $o;
}

/* ───────────────────────── de dónde se lee y adónde se escribe ───────────────────────── */

function cms_lit_pend_dir(): string { return cms_data('pendientes'); }

/**
 * El archivo que manda para una página. Con GitHub, entre que se guarda y que la publicación llega al servidor pasan unos
 * segundos: mientras tanto vale la copia de lo recién guardado, y se descarta sola cuando el archivo del sitio cambia.
 */
function cms_lit_archivo(string $page): string
{
    $sitio = cms_site_dir() . '/' . $page;
    if (!empty(cms_pages()[$page]['draft'])) return cms_data('originals') . '/' . cms_fname($page);
    if (cms_literal() !== 'git') return $sitio;
    $f = cms_lit_pend_dir() . '/' . cms_fname($page);
    if (!is_file($f)) return $sitio;
    $antes = (string) (cms_read_json($f . '.json', [])['antes'] ?? '');
    if (cms_lit_huella($sitio) === $antes) return $f;
    @unlink($f); @unlink($f . '.json');
    return $sitio;
}

function cms_lit_huella(string $f): string { clearstatcache(true, $f); return is_file($f) ? (string) sha1_file($f) : ''; }

/** Páginas guardadas en GitHub que todavía no llegaron al sitio. */
function cms_lit_pendientes(): array
{
    if (cms_literal() !== 'git') return [];
    $o = [];
    foreach (array_keys(cms_pages()) as $p) if (str_starts_with(cms_lit_archivo((string) $p), cms_lit_pend_dir())) $o[] = (string) $p;
    return $o;
}

function cms_lit_leer(string $page): string
{
    $h = @file_get_contents(cms_lit_archivo($page));
    if ($h === false) throw new RuntimeException('No encontré el archivo de esta página');
    return $h;
}

/** Guarda por dos días cómo era la página cuando se abrió en el panel, para comparar al guardar. Devuelve su marca. */
function cms_lit_marca(string $page): string
{
    $h = (string) @file_get_contents(cms_lit_archivo($page));
    $m = sha1($h);
    $dir = cms_data('cache/abiertas');
    if (!is_file("$dir/$m.html")) {
        file_put_contents("$dir/$m.html", $h);
        foreach (glob("$dir/*.html") ?: [] as $f) if (filemtime($f) < time() - 172800) @unlink($f);
    } else {
        @touch("$dir/$m.html");
    }
    return $m;
}

function cms_lit_marcada(string $m, string $si_no): string
{
    $f = cms_data('cache/abiertas') . '/' . $m . '.html';
    return preg_match('/^[0-9a-f]{40}$/', $m) && is_file($f) ? (string) file_get_contents($f) : $si_no;
}

/** Las fotos subidas al panel (cms/uploads) pasan a una carpeta del sitio al usarse: así no dependen de cms/. */
function cms_lit_fotos($v, array &$fotos)
{
    if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = cms_lit_fotos($x, $fotos); return $v; }
    if (!is_string($v) || !str_contains($v, 'cms/')) return $v;
    $dir = trim((string) (cms_config()['fotos_carpeta'] ?? 'assets/subidas'), '/');
    return (string) preg_replace_callback('#(^|["\'(\s])(?:https?://[^/\s"\']+)?/?cms/(uploads|assets)/([\w.\-]+\.(?:jpe?g|png|gif|webp|avif|svg))#i', function ($m) use ($dir, &$fotos) {
        $abs = dirname(__DIR__, 2) . '/' . $m[2] . '/' . $m[3];
        if (!is_file($abs)) return $m[0];
        $fotos[$dir . '/' . $m[3]] = $abs;
        return $m[1] . cms_site_url() . $dir . '/' . $m[3];
    }, $v);
}

/**
 * El único lugar que escribe. $paginas: página => función (html de hoy) => html nuevo, o null para borrarla.
 * Primero calcula todo y recién después escribe: o entra todo o no entra nada. Devuelve las páginas que cambiaron.
 */
function cms_lit_guardar(array $paginas, string $quien, array $fotos = []): array
{
    $lock = fopen(cms_data() . '/editor.lock', 'c');
    if ($lock) flock($lock, LOCK_EX);
    try {
        $borr = $vivas = [];
        foreach ($paginas as $p => $fn) if (!empty(cms_pages()[$p]['draft'])) $borr[$p] = $fn; else $vivas[$p] = $fn;
        $git = cms_literal() === 'git';
        $r = $vivas ? ($git ? cms_lit_git($vivas, $quien, $fotos) : cms_lit_calcular($vivas, fn($p) => (string) @file_get_contents(cms_lit_archivo($p)))) : [];
        $rb = cms_lit_calcular($borr, fn($p) => cms_lit_leer($p));
        /* en borrador no hay nada publicado: se guarda acá y las fotos se ven desde el panel */
        foreach ($rb as $p => $h) { if ($h === null) @unlink(cms_lit_archivo($p)); else cms_lit_poner(cms_lit_archivo($p), $h); }
        if (!$git) foreach ($fotos as $rel => $abs) {
            $dest = cms_site_dir() . '/' . $rel;
            if (is_file($dest)) continue;
            if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0755, true);
            if (!copy($abs, $dest)) throw new RuntimeException('No se pudo copiar la foto a ' . dirname($rel));
            cms_touch_abs($dest);
        }
        $pages = cms_pages();
        foreach ($r as $p => $h) {
            $f = cms_lit_archivo($p);
            cms_lit_copia($p, (string) @file_get_contents($f), $quien);
            $sitio = cms_site_dir() . '/' . $p;
            if ($git) {
                $pend = cms_lit_pend_dir() . '/' . cms_fname($p);
                if ($h === null) { @unlink($pend); @unlink($pend . '.json'); }
                else { cms_lit_poner($pend, $h); cms_write_json($pend . '.json', ['antes' => cms_lit_huella($sitio), 'fecha' => gmdate('c'), 'quien' => $quien]); }
            } elseif ($h === null) {
                @unlink($sitio); cms_touch_abs($sitio);
            } else {
                cms_lit_poner($sitio, $h); cms_touch_abs($sitio);
            }
            if ($h !== null && isset($pages[$p])) {
                $pages[$p] = ['title' => cms_title($h, $p), 'published' => sha1($h), 'published_at' => gmdate('c'), 'published_by' => $quien] + $pages[$p];
            }
        }
        if ($r) cms_write_json(cms_data() . '/pages.json', $pages);
        if ($r && !$git && cms_modulo_instalado('robots')) { require_once dirname(__DIR__) . '/robots/indexnow.php'; cms_indexnow_pronto(); }
        return array_map('strval', array_keys($r + $rb));
    } finally {
        if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    }
}

/** página => html nuevo, solo las que cambian. */
function cms_lit_calcular(array $paginas, callable $leer): array
{
    $o = [];
    foreach ($paginas as $p => $fn) {
        $p = (string) $p;
        if ($fn === null) { $o[$p] = null; continue; }
        $hoy = $leer($p);
        $n = $fn($hoy);
        if ($n !== $hoy) $o[$p] = $n;
    }
    return $o;
}

/** Escribe aparte y reemplaza de una: nadie ve el archivo a medias. */
function cms_lit_poner(string $f, string $h): void
{
    if (!is_dir(dirname($f))) mkdir(dirname($f), 0755, true);
    $t = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $perm = is_file($f) ? fileperms($f) & 0777 : 0644;
    if (file_put_contents($t, $h) !== strlen($h) || !@chmod($t, $perm) || !@rename($t, $f)) { @unlink($t); throw new RuntimeException('No se pudo escribir ' . basename($f)); }
}

/* ───────────────────────── versiones anteriores ───────────────────────── */

function cms_lit_copia(string $p, string $h, string $quien): void
{
    if ($h === '') return;
    $dir = cms_data('backups/' . cms_fname($p));
    $s = gmdate('Ymd-His');
    for ($i = 1; is_file($dir . '/' . ($n = $s . sprintf('-%02d', $i)) . '.html'); $i++);
    file_put_contents("$dir/$n.html", $h);
    cms_write_json("$dir/$n.json", ['quien' => $quien]);
    $t = glob("$dir/*.html") ?: [];
    sort($t);
    while (count($t) > 30) { $v = (string) array_shift($t); @unlink($v); @unlink(substr($v, 0, -5) . '.json'); }
}

/** Cómo era la página antes de cada cambio, de lo más nuevo a lo más viejo. */
function cms_lit_versiones(string $p): array
{
    $o = [];
    foreach (glob(cms_data('backups/' . cms_fname($p)) . '/*.html') ?: [] as $f) {
        if (!preg_match('/^(\d{8})-(\d{6})/', basename($f), $m)) continue;
        $o[] = ['id' => basename($f, '.html'), 'fecha' => date('c', (int) strtotime($m[1] . 'T' . $m[2] . 'Z')), 'quien' => (string) (cms_read_json(substr($f, 0, -5) . '.json', [])['quien'] ?? '')];
    }
    return array_reverse($o);
}

/** Vuelve la página a como era antes de un cambio. Lo de ahora queda también como versión. */
function cms_lit_volver(string $p, string $id, string $quien): void
{
    $f = cms_data('backups/' . cms_fname($p)) . '/' . $id . '.html';
    if (!preg_match('/^\d{8}-\d{6}(-\d+)?$/', $id) || !is_file($f)) throw new RuntimeException('No encontré esa versión');
    $v = (string) file_get_contents($f);
    $vista = cms_lit_leer($p);
    cms_lit_guardar([$p => function (string $hoy) use ($v, $vista): string {
        if ($hoy !== $vista) throw new CmsConflicto('La página cambió en GitHub y todavía no llegó al sitio. Probá de nuevo en un minuto');
        return $v;
    }], $quien);
}

/* ───────────────────────── GitHub ───────────────────────── */

/** Guarda en GitHub en un solo commit, siempre sobre lo último que haya. Si alguien subió algo justo en el medio, reintenta. */
function cms_lit_git(array $paginas, string $quien, array $fotos): array
{
    $g = cms_git_conf();
    if (!$g) throw new RuntimeException('Este sitio todavía no puede guardar en GitHub: prendelo en Site Control o pegá una llave en Configuración. No se cambió nada');
    $ruta = fn(string $r) => ($g['path'] !== '' ? $g['path'] . '/' : '') . $r;
    for ($v = 1; ; $v++) {
        $punta = (string) cms_gh_ok(cms_gh($g, 'GET', '/git/ref/heads/' . $g['branch']), 'leer la rama ' . $g['branch'])['object']['sha'];
        $commit = cms_gh_ok(cms_gh($g, 'GET', '/git/commits/' . $punta), 'leer el último cambio');
        $arbol = cms_gh_ok(cms_gh($g, 'GET', '/git/trees/' . $commit['tree']['sha'] . '?recursive=1'), 'leer los archivos');
        if (!empty($arbol['truncated'])) throw new RuntimeException('El repositorio es demasiado grande para guardar desde acá');
        $hay = array_column((array) $arbol['tree'], 'sha', 'path');
        $r = cms_lit_calcular($paginas, function (string $p) use ($g, $hay, $ruta): string {
            $sha = $hay[$ruta($p)] ?? null;
            if ($sha === null) return '';
            $aca = (string) @file_get_contents(cms_lit_archivo($p));
            if (sha1('blob ' . strlen($aca) . "\0" . $aca) === $sha) return $aca;   /* igual a lo que ya hay acá: no se baja */
            $b = cms_gh_ok(cms_gh($g, 'GET', '/git/blobs/' . $sha), 'leer ' . $p);
            return (string) base64_decode((string) $b['content']);
        });
        $tree = [];
        $subir = function (string $rel, string $cont) use ($g, $ruta, &$tree): void {
            $b = cms_gh_ok(cms_gh($g, 'POST', '/git/blobs', ['content' => base64_encode($cont), 'encoding' => 'base64']), 'subir ' . $rel);
            $tree[] = ['path' => $ruta($rel), 'mode' => '100644', 'type' => 'blob', 'sha' => $b['sha']];
        };
        foreach ($r as $p => $h) {
            if ($h !== null) $subir((string) $p, $h);
            elseif (isset($hay[$ruta((string) $p)])) $tree[] = ['path' => $ruta((string) $p), 'mode' => '100644', 'type' => 'blob', 'sha' => null];
        }
        if (!$tree) return $r;
        foreach ($fotos as $rel => $abs) if (!isset($hay[$ruta($rel)])) $subir($rel, (string) file_get_contents($abs));
        $nt = cms_gh_ok(cms_gh($g, 'POST', '/git/trees', ['base_tree' => $commit['tree']['sha'], 'tree' => $tree]), 'armar el cambio');
        $msg = 'Editor: ' . (string) ($GLOBALS['cms_what'] ?? 'cambios') . ' (' . $quien . ')';
        $nc = cms_gh_ok(cms_gh($g, 'POST', '/git/commits', ['message' => $msg, 'tree' => $nt['sha'], 'parents' => [$punta]]), 'guardar el cambio');
        [$cod, $d] = cms_gh($g, 'PATCH', '/git/refs/heads/' . $g['branch'], ['sha' => $nc['sha'], 'force' => false]);
        if ($cod === 422 && $v < 4) continue;   /* alguien subió otra cosa recién: se vuelve a calcular sobre eso */
        cms_gh_ok([$cod, $d], 'actualizar la rama');
        $GLOBALS['cms_lit_git'] = ['ok' => true, 'msg' => 'Guardado en GitHub (' . substr((string) $nc['sha'], 0, 7) . '). Se ve en el sitio en un minuto'];
        return $r;
    }
}

/* ───────────────────────── lo que usa el panel ───────────────────────── */

/**
 * Guarda lo que se cambió en una página. $nuevo: lo que manda el panel; $marca: cómo era cuando se abrió.
 * Lo de las partes comunes (menú, pie) se escribe en todas las páginas que las tienen. Devuelve cuántas otras cambiaron.
 */
function cms_lit_guardar_contenido(string $page, array $nuevo, string $marca, string $quien): int
{
    $base = cms_lit_marcada($marca, cms_lit_leer($page));
    $fotos = [];
    $nuevo = cms_lit_fotos($nuevo, $fotos);
    $cambios = cms_lit_cambios($nuevo, cms_lit_contenido($base));
    if (!$cambios) return 0;
    $mueve = [];
    $todo = [$page => function (string $hoy) use ($cambios, $base, $page, &$mueve): string {
        $c = cms_lit_llevar($cambios, $base, $hoy);
        if (array_filter($c, fn($x) => isset($x['items']))) $mueve = cms_lit_mudanza($hoy, $c);
        return cms_lit_escribir($hoy, $c);
    }];
    $comun = array_filter($cambios, fn($k) => cms_gid((string) $k) !== '', ARRAY_FILTER_USE_KEY);
    if ($comun) {
        $ids = array_unique(array_map('cms_gid', array_map('strval', array_keys($comun))));
        foreach (array_keys(cms_pages()) as $p) {
            $p = (string) $p;
            if ($p === $page || !array_intersect($ids, cms_page_globals($p))) continue;
            $todo[$p] = function (string $hoy) use ($comun): string {
                /* solo lo que esa página tiene: un menú con un link de menos no frena a los demás */
                $d = cms_lit_abrir($hoy);
                return cms_lit_escribir($hoy, array_filter($comun, fn($k) => isset($d['map'][cms_base_key((string) $k)]), ARRAY_FILTER_USE_KEY));
            };
        }
    }
    $hechas = cms_lit_guardar($todo, $quien, $fotos);
    if ($mueve) cms_lit_mudar_schema($page, $mueve);
    return count(array_diff($hechas, [$page]));
}

/** Al reordenar, cada parte cambia de dirección: nueva => anterior. */
function cms_lit_mudanza(string $html, array $cambios): array
{
    $m = cms_lit_abrir(cms_lit_escribir($html, $cambios, true));
    $o = [];
    foreach ($m['map'] as $k => $i) {
        $n = $m['arbol'][$i];
        $a = cms_lit_attr(substr($m['html'], $n['a'], $n['b'] - $n['a']), 'data-cms-antes');
        if ($a !== null) $o[(string) $k] = cms_base_key($a);
    }
    return $o;
}

/** Lo que cada persona puede tocar sigue a su parte cuando se muda. */
function cms_lit_mudar_schema(string $page, array $mueve): void
{
    [$mp] = cms_split($mueve);
    $s = cms_schema($page);
    $o = [];
    foreach ($mp as $k => $antes) if (isset($s[$antes])) $o[(string) $k] = $s[$antes];
    if ($o != $s) cms_write_json(cms_data('schema') . '/' . cms_fname($page) . '.json', $o);
    $gl = cms_globals();
    $toco = false;
    foreach ($gl as $id => $g) {
        $o = [];
        $hay = false;
        foreach ($mueve as $k => $antes) if (cms_gid((string) $k) === (string) $id) { $hay = true; if (isset($g['schema'][$antes])) $o[(string) $k] = $g['schema'][$antes]; }
        if ($hay && $o != ($g['schema'] ?? [])) { $gl[$id]['schema'] = $o; $toco = true; }
    }
    if ($toco) cms_save_globals($gl);
}

/** Agrega un bloque de la biblioteca o una sección de otra página. Devuelve su dirección. */
function cms_lit_insertar(string $page, string $html, ?int $after, ?array $src, string $quien, ?array $afterItem, ?array $bloque = null, string $tras = ''): string
{
    $base = cms_lit_leer($page);
    $d = cms_lit_abrir($base);
    /* un bloque guardado chico entra al lado de la parte elegida; lo demás, en la lista de secciones */
    if ($bloque && $tras !== '') { [$L, $after] = cms_lit_lugar($d, $tras, (string) $bloque['etiqueta']); $afterItem = ['src' => $after]; }
    else $L = cms_enable_sections($page);
    $n = $d['arbol'][$d['map'][$L]];
    $items = [];
    foreach ($n['h'] as $j => $h) if (!isset(cms_blind()[$d['arbol'][$h]['t']])) $items[] = ['src' => $j, 'id' => ''];
    $pos = $after === null ? count($items) : max(0, min(count($items), $after + 1));
    if ($afterItem !== null && $after !== null && $after >= 0) foreach ($items as $j => $it) if ($it['src'] === (int) ($afterItem['src'] ?? -1)) { $pos = $j + 1; break; }
    $reglas = [];
    if ($src) {
        /* sección de otra página: se copia su HTML tal cual, con sus estilos y sin repetir ids */
        $de = cms_lit_leer((string) $src[0]);
        $o = cms_lit_abrir($de);
        if (!isset($o['map'][$src[1]])) throw new RuntimeException('No encontré esa sección');
        $html = cms_lit_fuente($o, $o['map'][$src[1]]);
        $viejas = cms_lit_reglas($de);
    } elseif ($bloque) {
        $html = (string) $bloque['html'];
        $viejas = (array) $bloque['reglas'];
    }
    if (isset($viejas)) {
        /* una página lleva un solo título principal: si ya lo tiene, el que llega pasa a ser de segundo nivel */
        if (preg_match('#<h1[\s>]#i', $base)) $html = (string) preg_replace('#(</?)h1(?=[\s>])#i', '$1h2', $html);
        $html = (string) preg_replace_callback('#<[a-z](?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', fn($m) => cms_lit_attr_sacar($m[0], 'id'), $html);
        $html = (string) preg_replace_callback('#(\sdata-e=")([a-z0-9]+)"#', function ($m) use ($viejas, &$reglas) {
            $id = 'e' . substr(bin2hex(random_bytes(4)), 0, 6);
            if (isset($viejas[$m[2]])) $reglas[$id] = $viejas[$m[2]];
            return $m[1] . $id . '"';
        }, $html);
    }
    $fotos = [];
    $html = cms_lit_fotos($html, $fotos);
    $reglas = cms_lit_fotos($reglas, $fotos);
    array_splice($items, $pos, 0, [['html' => $html]]);
    $cambios = [$L => ['items' => $items]];
    $donde = '';
    $mueve = [];
    cms_lit_guardar([$page => function (string $hoy) use ($cambios, $base, $reglas, $html, &$donde, &$mueve): string {
        $c = cms_lit_llevar($cambios, $base, $hoy);
        $r = cms_lit_escribir($hoy, $c);
        if ($reglas) $r = cms_lit_reglas_poner($r, cms_lit_reglas($r) + $reglas);
        $mueve = cms_lit_mudanza($hoy, $c);
        /* dónde quedó: la única parte directa de la lista que antes no estaba */
        $L = (string) array_key_first($c);
        $x = cms_lit_abrir($r);
        foreach ($x['arbol'][$x['map'][$L]]['h'] as $j => $i) if (!isset($mueve[$L . '.' . $j]) && isset($x['map'][$L . '.' . $j])) { $donde = $L . '.' . $j; break; }
        return $r;
    }], $quien, $fotos);
    cms_lit_mudar_schema($page, $mueve);
    if (!$src && !$bloque && $donde !== '') cms_enable_all($page, ['texto', 'imagen', 'enlace', 'bloque'], 'pagina', $donde);
    return $donde;
}

/** Título, descripción y foto: directo en el <head> del archivo. */
function cms_lit_meta(array $porPagina, string $quien): int
{
    $todo = [];
    foreach ($porPagina as $p => $v) $todo[(string) $p] = fn(string $h): string => cms_meta_cambiar($h, $v);
    return count(cms_lit_guardar($todo, $quien));
}

/** Código en todas las páginas (Analytics, Tag Manager): saca el anterior y pone el nuevo. */
function cms_lit_codigo(string $quien): int
{
    $c = cms_site_code();
    $fn = function (string $h) use ($c): string {
        $h = (string) preg_replace('#\n<!-- cms:codigo-(head|body) -->.*?<!-- /cms:codigo-\1 -->#s', '', $h);
        foreach (['head', 'body'] as $x) if (trim($c[$x]) !== '') {
            $h = (string) preg_replace_callback('#<' . $x . '\b[^>]*>#i', fn($m) => $m[0] . "\n<!-- cms:codigo-$x -->\n" . $c[$x] . "\n<!-- /cms:codigo-$x -->", $h, 1);
        }
        return $h;
    };
    return count(cms_lit_guardar(array_fill_keys(array_map('strval', array_keys(cms_pages())), $fn), $quien));
}

/** En la vista previa: una foto guardada que todavía no llegó al sitio se muestra desde el panel. */
function cms_lit_fotos_pendientes(DOMDocument $doc): void
{
    $dir = trim((string) (cms_config()['fotos_carpeta'] ?? 'assets/subidas'), '/') . '/';
    foreach ($doc->getElementsByTagName('img') as $img) {
        $s = (string) $img->getAttribute('src');
        $p = strpos($s, $dir);
        if ($p === false) continue;
        $n = basename($s);
        if (!is_file(cms_site_dir() . '/' . $dir . $n) && is_file(cms_site_dir() . '/cms/uploads/' . $n)) $img->setAttribute('src', cms_site_url() . 'cms/uploads/' . $n);
    }
}

/**
 * Sitio que venía del editor anterior: lo que estaba guardado en cms/data (textos, fotos, estilos, metadatos) se escribe
 * en las páginas, una sola vez. Los archivos viejos pasan a data/backups/editor-anterior. Devuelve cuántas páginas cambiaron.
 */
function cms_lit_pasar_viejo(string $quien): int
{
    $bk = cms_data('backups') . '/editor-anterior';
    $gl = cms_globals();
    $comun = [];
    foreach ($gl as $g) $comun += (array) ($g['content'] ?? []);
    $meta = cms_read_json(cms_data() . '/meta.json', []);
    $gen = (array) ($meta['*'] ?? []);
    $todo = $viejos = $fotos = [];
    foreach (array_keys(cms_pages()) as $p) {
        $p = (string) $p;
        $f = cms_data('content') . '/' . cms_fname($p) . '.json';
        $c = cms_lit_fotos(cms_read_json($f, []), $fotos);
        $com = cms_lit_fotos($comun, $fotos);
        if (is_file($f)) $viejos[] = $f;
        $m = (array) ($meta[$p] ?? []);
        $oculta = (array) (cms_pages()[$p]['hide'] ?? []);
        if (!$c && !$com && !$m && !$gen && !$oculta) continue;
        $todo[$p] = function (string $h) use ($c, $com, $m, $gen, $oculta): string {
            $d = cms_lit_abrir($h);
            foreach ($oculta as $g) $com['g-' . $g . '/0']['visible'] = false;
            /* lo guardado de una parte que ya no está en la página tampoco se veía: se saltea (queda en la copia) */
            $hay = array_filter($c + $com, fn($k) => isset($d['map'][cms_base_key((string) $k)]), ARRAY_FILTER_USE_KEY);
            $h = cms_lit_escribir($h, cms_lit_cambios($hay, []));
            return cms_meta_cambiar($h, cms_meta_resolver(cms_meta_leer($h), $gen, $m));
        };
    }
    $n = $todo ? count(cms_lit_guardar($todo, $quien, $fotos)) : 0;
    foreach ($viejos as $f) { if (!is_dir($bk)) mkdir($bk, 0755, true); rename($f, $bk . '/' . basename($f)); }
    if ($comun) {
        cms_write_json($bk . '/globals.json', $gl);
        foreach ($gl as $id => $g) $gl[$id]['content'] = [];
        cms_save_globals($gl);
    }
    if (count($meta) > ($gen ? 1 : 0)) { cms_write_json($bk . '/meta.json', $meta); cms_write_json(cms_data() . '/meta.json', $gen ? ['*' => $gen] : []); }
    return $n;
}
