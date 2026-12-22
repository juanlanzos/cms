<?php
declare(strict_types=1);
/* Módulo Variables: {{nombre}} en cualquier texto se cambia por su valor al publicar.
   En el editor se ve {{nombre}} (así se puede seguir editando); en el sitio publicado, el valor.
   Un valor puede usar otra variable ({{whatsapp}} dentro de {{contacto}}). Lo que no existe queda a la vista. */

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
        $o[] = ['nombre' => $n, 'valor' => mb_substr((string) ($v['valor'] ?? ''), 0, 2000), 'nota' => mb_substr((string) ($v['nota'] ?? ''), 0, 200)];
    }
    if (count($o) > 300) throw new InvalidArgumentException('Hasta 300 variables');
    cms_write_json(cms_variables_archivo(), ['variables' => $o, 'actualizado' => date('c')]);
    return $o;
}

/** Mapa nombre => valor ya resuelto (las variables dentro de otras, hasta 3 niveles). */
function cms_variables_mapa(): array
{
    $m = [];
    foreach (cms_variables_leer() as $v) $m[$v['nombre']] = $v['valor'];
    for ($i = 0; $i < 3; $i++) {
        foreach ($m as $k => $val) {
            $m[$k] = (string) preg_replace_callback('/\{\{\s*([a-z0-9_-]+)\s*\}\}/i', function ($x) use ($m, $k) {
                $n = strtolower($x[1]);
                return ($n !== $k && isset($m[$n])) ? $m[$n] : $x[0];
            }, $val);
        }
    }
    return $m;
}

/** Cambia {{nombre}} por su valor en el HTML publicado. Texto: se escapa; dentro de atributos (href="tel:{{tel}}") también. */
function cms_variables_poner(string $html): string
{
    if (!str_contains($html, '{{') && stripos($html, '%7B%7B') === false) return $html;
    $m = cms_variables_mapa();
    if (!$m) return $html;
    $html = (string) preg_replace_callback('/\{\{\s*([a-z0-9_-]+)\s*\}\}/i', function ($x) use ($m) {
        $n = strtolower($x[1]);
        return isset($m[$n]) ? htmlspecialchars($m[$n], ENT_QUOTES, 'UTF-8') : $x[0];
    }, $html);
    /* en links (href="tel:{{tel}}") el editor guarda las llaves codificadas: %7B%7Btel%7D%7D */
    return (string) preg_replace_callback('/%7B%7B([a-z0-9_-]+)%7D%7D/i', function ($x) use ($m) {
        $n = strtolower($x[1]);
        return isset($m[$n]) ? str_replace(' ', '%20', htmlspecialchars($m[$n], ENT_QUOTES, 'UTF-8')) : $x[0];
    }, $html);
}

/** Dónde se usa cada variable (páginas del CMS), para el panel. */
function cms_variables_usos(): array
{
    $usos = [];
    foreach (array_keys(cms_pages()) as $p) {
        $c = json_encode(cms_content_all($p, null), JSON_UNESCAPED_UNICODE) . (string) @file_get_contents(cms_original_file($p));
        if (preg_match_all('/\{\{\s*([a-z0-9_-]+)\s*\}\}/i', (string) $c, $mm)) {
            foreach (array_unique(array_map('strtolower', $mm[1])) as $n) $usos[$n][] = $p;
        }
    }
    return $usos;
}

/** Vuelve a publicar todas las páginas del CMS (después de cambiar un valor). */
function cms_variables_republicar(string $quien): int
{
    $n = 0;
    foreach (array_keys(cms_pages()) as $p) { cms_publish($p, $quien); $n++; }
    return $n;
}
