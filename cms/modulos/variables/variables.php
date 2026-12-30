<?php
declare(strict_types=1);
/* Módulo Variables: {{nombre}} en cualquier texto se cambia por su valor.
   - Sitios HTML: al publicar (en el editor se sigue viendo {{nombre}}).
   - Sitios PHP: al mandar la página (cms_variables_empezar() en una cabecera común, ver docs/MODULOS.md).
   Un valor puede usar otra variable ({{precio}} dentro de {{barra}}) y llevar HTML simple (enlaces, negrita).
   {{algo_numero}} sale solo: los números de {{algo}} (ej. 635 de "$635"), para datos de Google.
   Lo que no existe queda a la vista. Cada guardado deja una copia en data/backups/variables/. */

function cms_variables_archivo(): string { return cms_data() . '/variables.json'; }

/** Nombre válido: letras, números, guion y guion bajo (sin acentos ni espacios). */
function cms_variables_nombre(string $n): string
{
    $n = strtolower(trim($n));
    return preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $n) ? $n : '';
}

/** Lista [{nombre, valor, nota}] en el orden en que se cargaron. */
function cms_variables_leer(): array
{
    $o = [];
    foreach ((array) (cms_read_json(cms_variables_archivo(), [])['variables'] ?? []) as $v) {
        $n = cms_variables_nombre((string) ($v['nombre'] ?? ''));
        if ($n !== '') $o[] = ['nombre' => $n, 'valor' => (string) ($v['valor'] ?? ''), 'nota' => (string) ($v['nota'] ?? '')];
    }
    return $o;
}

function cms_variables_guardar(array $lista): array
{
    $o = []; $vistos = [];
    foreach ($lista as $v) {
        $crudo = trim((string) ($v['nombre'] ?? ''));
        if ($crudo === '' && trim((string) ($v['valor'] ?? '')) === '') continue;
        $n = cms_variables_nombre(trim($crudo, '{} '));
        if ($n === '') throw new InvalidArgumentException('"' . $crudo . '" no sirve como nombre: usá letras sin acento, números, - o _ (ej. precio_clase)');
        if (isset($vistos[$n])) throw new InvalidArgumentException('La variable {{' . $n . '}} está dos veces');
        $vistos[$n] = 1;
        $o[] = ['nombre' => $n, 'valor' => cms_variables_sanear(mb_substr((string) ($v['valor'] ?? ''), 0, 5000)), 'nota' => trim(strip_tags(mb_substr((string) ($v['nota'] ?? ''), 0, 200)))];
    }
    if (count($o) > 300) throw new InvalidArgumentException('Hasta 300 variables');
    $f = cms_variables_archivo();
    if (is_file($f)) {
        $vdir = cms_data('backups/variables');
        @copy($f, $vdir . '/' . date('Ymd-His') . '.json');
        $todas = (array) glob($vdir . '/*.json'); sort($todas);
        while (count($todas) > 50) @unlink((string) array_shift($todas));
    }
    cms_write_json($f, ['variables' => $o, 'actualizado' => date('c')]);
    return $o;
}

/** Mapa nombre => valor ya resuelto (las variables dentro de otras, hasta 3 niveles). */
function cms_variables_mapa(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $m = [];
    /* las que ofrece otro módulo (ej. {{whatsapp}} de Integraciones); una cargada a mano con el mismo nombre gana */
    foreach (cms_modulos_instalados() as $mod) $m = (array) cms_modulo_variables_de($mod) + $m;
    foreach (cms_variables_leer() as $v) $m[$v['nombre']] = $v['valor'];
    for ($i = 0; $i < 3; $i++) {
        foreach ($m as $k => $val) {
            $m[$k] = (string) preg_replace_callback('/\{\{\s*([a-z0-9_-]+)\s*\}\}/i', function ($x) use ($m, $k) {
                $n = strtolower($x[1]);
                return ($n !== $k && isset($m[$n])) ? $m[$n] : $x[0];
            }, $val);
        }
    }
    foreach ($m as $k => $val) {
        if (!isset($m[$k . '_numero'])) $m[$k . '_numero'] = (string) preg_replace('/[^0-9.]/', '', strip_tags($val));
    }
    return $cache = $m;
}

/** Cambia {{nombre}} por su valor en el HTML publicado. Texto: se escapa; dentro de atributos (href="tel:{{tel}}") también. */
function cms_variables_poner(string $html): string
{
    if (!str_contains($html, '{{') && stripos($html, '%7B%7B') === false) return $html;
    $m = cms_variables_mapa();
    if (!$m) return $html;
    $html = (string) preg_replace_callback('/\{\{\s*([a-z0-9_-]+)\s*\}\}/i', function ($x) use ($m) {
        $n = strtolower($x[1]);
        return isset($m[$n]) ? $m[$n] : $x[0];
    }, $html);
    /* en links (href="tel:{{tel}}") el editor guarda las llaves codificadas: %7B%7Btel%7D%7D */
    return (string) preg_replace_callback('/%7B%7B([a-z0-9_-]+)%7D%7D/i', function ($x) use ($m) {
        $n = strtolower($x[1]);
        return isset($m[$n]) ? str_replace(' ', '%20', htmlspecialchars(strip_tags($m[$n]), ENT_QUOTES, 'UTF-8')) : $x[0];
    }, $html);
}

/** Dónde se usa cada variable (páginas del CMS), para el panel. */
function cms_variables_usos(): array
{
    $usos = [];
    foreach (array_keys(cms_pages()) as $p) {
        $c = json_encode(cms_content_all($p, null), JSON_UNESCAPED_UNICODE) . (string) @file_get_contents(cms_original_file($p));
        /* editor literal: el valor ya está escrito, con su marca */
        if (preg_match_all('/data-v="([a-z0-9_-]+)"/', (string) $c, $mv)) foreach (array_unique($mv[1]) as $n) $usos[$n][] = $p;
        if (preg_match_all('/\{\{\s*([a-z0-9_-]+)\s*\}\}/i', (string) $c, $mm)) {
            foreach (array_unique(array_map('strtolower', $mm[1])) as $n) $usos[$n][] = $p;
        }
    }
    return $usos;
}

/** Vuelve a publicar todas las páginas del CMS (después de cambiar un valor). */
function cms_variables_republicar(string $quien): int
{
    if (cms_literal() !== '') return cms_lit_variables_todas($quien);
    $n = 0;
    foreach (array_keys(cms_pages()) as $p) { cms_publish($p, $quien); $n++; }
    return $n;
}

/** Sitios PHP: cambia las variables en toda la página que se está mandando (llamar una vez, arriba de todo).
    No cambia nada si se está editando la página (?cms_edit o ?sba_edit): ahí se ve {{nombre}}. */
function cms_variables_empezar(): void
{
    if (!empty($GLOBALS['cms_variables_on'])) return;
    $GLOBALS['cms_variables_on'] = true;
    if (isset($_GET['cms_edit']) || isset($_GET['sba_edit']) || isset($_GET['cms_molde'])) return;
    if (!cms_modulo_instalado('variables')) return;
    ob_start('cms_variables_poner');
}

/** Deja solo HTML simple (enlaces, negrita, cursiva, span con clase, saltos): nada de scripts ni estilos. */
function cms_variables_sanear(string $html): string
{
    $html = trim($html);
    if ($html === '' || strpos($html, '<') === false) return $html;
    $ok = ['br' => ['class'], 'strong' => ['class'], 'b' => ['class'], 'em' => ['class'], 'i' => ['class'], 'u' => ['class'],
           'span' => ['class'], 'a' => ['class', 'href', 'target', 'rel', 'title']];
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
        . $html . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors(); libxml_use_internal_errors($prev);
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) return '';
    $limpiar = function (DOMNode $padre) use (&$limpiar, $ok) {
        foreach (iterator_to_array($padre->childNodes) as $n) {
            if ($n instanceof DOMText) continue;
            if (!($n instanceof DOMElement)) { $padre->removeChild($n); continue; }
            $tag = strtolower($n->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'svg', 'link', 'meta'], true)) { $padre->removeChild($n); continue; }
            if (!isset($ok[$tag])) { $limpiar($n); while ($n->firstChild) $padre->insertBefore($n->firstChild, $n); $padre->removeChild($n); continue; }
            foreach (iterator_to_array($n->attributes ?? []) as $at) {
                $nom = strtolower($at->nodeName);
                if (!in_array($nom, $ok[$tag], true)) { $n->removeAttribute($at->nodeName); continue; }
                if ($nom === 'href') {
                    $h = trim((string) $at->nodeValue);
                    if (!($h === '' || $h[0] === '#' || $h[0] === '/' || preg_match('#^(https?://|mailto:|tel:)#i', $h))) $n->setAttribute('href', '#');
                }
            }
            $limpiar($n);
        }
    };
    $limpiar($body);
    $out = '';
    foreach ($body->childNodes as $n) $out .= $doc->saveHTML($n);
    return trim($out);
}

/** Trae variables de un archivo viejo con forma {"vars": {nombre: {value, note}}} (ej. San Blas). Solo si todavía no hay. */
function cms_variables_traer(string $archivo): int
{
    if (is_file(cms_variables_archivo()) || !is_file($archivo)) return 0;
    $d = json_decode((string) file_get_contents($archivo), true);
    $lista = [];
    foreach ((array) ($d['vars'] ?? []) as $k => $v) $lista[] = ['nombre' => (string) $k, 'valor' => (string) ($v['value'] ?? ''), 'nota' => (string) ($v['note'] ?? '')];
    if (!$lista) return 0;
    cms_variables_guardar($lista);
    return count($lista);
}
