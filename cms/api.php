<?php
declare(strict_types=1);
/**
 * API del panel. Todo entra por POST con JSON (o multipart para subir fotos)
 * y siempre con el token CSRF de la sesion.
 * cms/mcp.php (Conectar una IA) usa las mismas acciones: deja el pedido en $GLOBALS['cms_api_pedido'] y recibe la
 * respuesta en $GLOBALS['cms_api_salida'], con la persona ya comprobada por su código.
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/marco.php';

header('Content-Type: application/json; charset=utf-8');

/** Responde. Si algo cambio, antes hace el commit en GitHub (si esta configurado). */
function out(bool $ok, $data = null, int $code = 200): void
{
    $git = null;
    if ($ok) {
        $u = cms_user();
        $git = cms_git_flush($u ? (string) $u['username'] : '?', (string) ($GLOBALS['cms_what'] ?? 'cambios') . (string) ($u['por'] ?? ''));
    }
    if (isset($GLOBALS['cms_api_salida'])) { $GLOBALS['cms_api_salida']($ok, $data); exit; }
    http_response_code($code);
    echo json_encode($ok ? ['ok' => true, 'data' => $data, 'git' => $git] : ['ok' => false, 'error' => $data],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$user = cms_user();
if (!$user) out(false, 'Tenés que iniciar sesión', 401);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(false, 'Solo POST', 405);

$interno = isset($GLOBALS['cms_api_pedido']);
$multipart = str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
$in = $interno ? $GLOBALS['cms_api_pedido'] : ($multipart ? $_POST : json_decode((string) file_get_contents('php://input'), true));
if (!is_array($in)) $in = [];
if (!$interno && !hash_equals(cms_csrf(), (string) ($in['csrf'] ?? ''))) out(false, 'La sesión venció, recargá la página', 403);

$action  = (string) ($in['action'] ?? '');
$page    = (string) ($in['page'] ?? '');
$isSuper = $user['role'] === 'super';
$who     = $user['username'] . ($user['por'] ?? '');

function solo_super(bool $isSuper): void { if (!$isSuper) out(false, 'Solo el admin principal puede hacer esto', 403); }
function pagina_ok(string $page): void
{
    global $isSuper;
    if (!cms_page_ok($page) || (!$isSuper && !cms_page_open($page))) out(false, 'Página desconocida', 404);
}
function titulo(string $page): string { return (string) (cms_pages()[$page]['title'] ?? $page); }

/** Lo que el panel ve de las paginas: el admin de contenidos solo las habilitadas. */
function paginas_para(bool $isSuper): array
{
    $p = cms_pages();
    if (!$isSuper) $p = array_filter($p, fn($x) => empty($x['locked']));
    foreach ($p as $k => $x) $p[$k]['url'] = cms_page_url($k);
    return $p;
}

function globales_para_panel(): array
{
    $o = [];
    foreach (cms_globals() as $id => $g) $o[$id] = ['label' => $g['label'] ?? $id, 'sig' => $g['sig'] ?? ''];
    return $o;
}

/** Datos de una pagina para el panel: lo propio mas sus partes comunes. El admin principal puede editar todo. */
function datos_pagina(string $page): array
{
    global $isSuper;
    $ids = cms_page_globals($page);
    $guardado = cms_schema_all($page, $ids);
    $content = cms_content_all($page, $ids);
    if ($isSuper) {
        $sc = cms_schema_todo($page, $ids);
        /* contenido viejo de partes que se deshabilitaron: sigue guardado, pero no reaparece solo */
        $content = array_filter($content, fn($k) => isset($guardado[cms_base_key((string) $k)]), ARRAY_FILTER_USE_KEY);
    } else {
        $sc = cms_schema_limitado($guardado);
    }
    $marca = cms_literal() !== '' ? cms_lit_marca($page) : '';
    return ['marca' => $marca, 'borrador' => cms_literal() !== '' ? cms_borrador_info($page) : null, 'schema' => $sc, 'content' => $content, 'lists' => cms_list_defaults($page, $sc), 'globals' => $ids, 'hidden' => cms_hidden_modules($page), 'sections' => cms_sections_key($page)];
}

function solo_literal(): void { if (cms_literal() === '') out(false, 'Este sitio no usa el editor nuevo', 422); }

/** Lo que hay en el editor sin publicar, revisado igual que al publicar: [contenido, partes nuevas]. */
function contenido_sin_publicar(string $page, array $in): array
{
    global $isSuper;
    $ids = cms_page_globals($page);
    $habilitado = cms_schema_all($page, $ids);
    $nuevas = $isSuper ? cms_schema_nuevas($page, $in['schema'] ?? []) : [];
    if ($isSuper) $schema = cms_schema_ordenar($page, cms_schema_todo($page, $ids) + $nuevas, (array) ($in['content'] ?? []));
    else $schema = $habilitado = cms_schema_limitado($habilitado);
    [$limpio, $err] = cms_clean_content((array) ($in['content'] ?? []), $schema);
    if ($err !== '') out(false, $err, 422);
    foreach (cms_content_all($page, $ids) as $k => $v) if (!isset($habilitado[cms_base_key((string) $k)]) && !isset($limpio[$k])) $limpio[$k] = $v;
    return [$limpio, $nuevas];
}

/** "https://dominio.com", para que la foto al compartir lleve la direccion completa. */
function origen_del_sitio(): string
{
    $u = rtrim((string) (cms_config()['sitio_url'] ?? ''), '/');
    return $u !== '' ? $u : 'https://' . preg_replace('/[^a-z0-9.:-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
}

/** Los metadatos de una pagina: lo que dice el sitio, lo propio que se guardo, y lo que se ve hoy. */
function meta_para_panel(string $page, bool $fresco = true): array
{
    $p = cms_pages()[$page] ?? [];
    $html = '';
    /* pagina PHP: se mira lo que arma ahora, no el molde guardado (en la lista alcanza con el molde) */
    if ($fresco && !empty($p['php'])) { require_once __DIR__ . '/capa.php'; $html = cms_capa_pedir((string) ($p['url'] ?? '/'), $page); }
    if ($html === '') $html = (string) @file_get_contents(cms_original_file($page));
    $sitio = cms_meta_leer($html);
    $url = (string) ($p['url'] ?? cms_page_url($page));
    return ['sitio' => $sitio, 'propio' => (object) cms_meta($page), 'final' => cms_meta_resolver($sitio, cms_meta('*'), cms_meta($page)),
            'url' => origen_del_sitio() . '/' . ltrim($url, '/')];
}

/** Limpia los textos de metadatos que manda el panel. */
function meta_limpiar(array $in, array $campos): array
{
    $v = [];
    foreach ($campos as $campo => $max) {
        $x = trim((string) preg_replace('/\s+/u', ' ', (string) ($in[$campo] ?? '')));
        if ($x === '') continue;
        if (mb_strlen($x) > $max) out(false, 'Es demasiado largo (máximo ' . $max . ' letras)', 422);
        if ($campo === 'og_image') {
            if (str_starts_with($x, '/') && !str_starts_with($x, '//')) $x = origen_del_sitio() . $x;
            if (!preg_match('#^https?://[^\s"\'<>]+$#i', $x)) out(false, 'La dirección de la foto no es válida', 422);
        }
        $v[$campo] = $x;
    }
    return $v;
}

/** La pagina de inicio en el CMS. */
function pagina_inicio(): string
{
    $k = array_map('strval', array_keys(cms_pages()));
    return array_values(array_filter($k, fn($p) => preg_match('#^index\.(html?|php)$#i', $p)))[0] ?? ($k[0] ?? '');
}

/** La sección Metadatos: lo general y como queda cada pagina. */
function meta_todo(): array
{
    $l = [];
    foreach (array_keys(cms_pages()) as $p) $l[(string) $p] = meta_para_panel((string) $p, false);
    return ['general' => (object) cms_meta('*'), 'inicio' => $l[pagina_inicio()]['sitio'] ?? null, 'paginas' => $l];
}

/** El menú del panel, con el link de cada sección. */
function secciones_para_panel(array $user): array
{
    return array_map(static fn($x) => $x + ['link' => cms_marco_link($x)], cms_panel_secciones($user));
}

/**
 * Cuántas páginas anotadas en config.php (paginas_php) falta buscar. El panel las busca solo al abrirse; si alguna no
 * contesta, se vuelve a probar recién a la hora (o a mano, en Configuración).
 */
function paginas_faltan(): int
{
    if (empty(cms_config()['paginas_php']) || (cms_config()['editor'] ?? true) === false) return 0;
    require_once __DIR__ . '/capa.php';
    $n = count(cms_capa_faltan());
    $f = cms_data() . '/.paginas-buscadas';
    return $n && is_file($f) && time() - (int) filemtime($f) < 3600 ? 0 : $n;
}

/* módulo Editor visual sin instalar: el panel sigue con todo lo demás */
if (!cms_editor_prendido() && in_array($action, ['page', 'save_content', 'make_global', 'suggest_globals', 'module_pages', 'rename_global', 'remove_global',
    'create_page', 'set_status', 'sections_enable', 'library', 'insert_block', 'delete_page', 'enable_all', 'disable_all', 'pagina_versiones', 'pagina_volver',
    'bloque_guardar', 'bloque_renombrar', 'bloque_borrar', 'borrador_guardar', 'borrador_abrir', 'borrador_borrar'], true)) {
    out(false, 'El Editor visual no está instalado en este sitio (Módulos → Editor visual)', 404);
}

switch ($action) {

    /* lo que el panel necesita para arrancar */
    case 'state':
        if ($isSuper && !is_file(cms_data() . '/modulos-solos.json')) {
            try { cms_modulos_solos(); } catch (Throwable $e) { error_log('CMS módulos: ' . $e->getMessage()); }
        }
        $types = [];
        foreach (['texto', 'enlace', 'imagen', 'bloque'] as $t) {
            $types[$t] = ['props' => cms_props_for($t), 'defaults' => cms_default_props($t)];
        }
        out(true, [
            'user'    => $user,
            'pages'   => paginas_para($isSuper),
            'globals' => globales_para_panel(),
            'catalog' => cms_catalog(),
            'types'   => $types,
            'site'    => cms_site_url(),
            'name'    => cms_config()['site_name'],
            'git'     => cms_git_panel(),
            'version' => cms_read_json(cms_data() . '/version.json', ['sha' => '', 'date' => '', 'message' => '']),
            'base'    => cms_version_base(),
            'modulos' => cms_modulos_instalados(),
            'propios' => cms_modulos_propios(),
            'secciones' => secciones_para_panel($user),
            'editor'  => cms_editor_prendido(),
            'literal' => cms_literal(),
            'faltan'  => $isSuper ? paginas_faltan() : 0,
        ]);

    case 'scan':
        solo_super($isSuper);
        $GLOBALS['cms_what'] = 'escanear sitio';
        @set_time_limit(180);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); /* con muchas páginas tarda: que el resto del panel no espere */
        @touch(cms_data() . '/.paginas-buscadas');
        $informe = cms_scan();
        if (cms_literal() !== '') { try { $informe['pasadas'] = cms_lit_pasar_viejo($who); } catch (Throwable $e) { out(false, $e->getMessage(), 422); } }
        try { cms_modulos_solos(); } catch (Throwable $e) { error_log('CMS módulos: ' . $e->getMessage()); }
        out(true, ['report' => $informe, 'pages' => paginas_para($isSuper), 'globals' => globales_para_panel(),
            'secciones' => secciones_para_panel($user)]);

    case 'page':
        pagina_ok($page);
        out(true, datos_pagina($page));

    /* el admin de contenidos (o el principal) guarda valores */
    case 'save_content':
        pagina_ok($page);
        $GLOBALS['cms_what'] = 'contenido de ' . titulo($page);
        $ids = cms_page_globals($page);
        $habilitado = cms_schema_all($page, $ids);
        if ($isSuper) $schema = cms_schema_ordenar($page, cms_schema_todo($page, $ids) + cms_schema_nuevas($page, $in['schema'] ?? []), (array) ($in['content'] ?? []));
        else $schema = $habilitado = cms_schema_limitado($habilitado);
        [$limpio, $err] = cms_clean_content((array) ($in['content'] ?? []), $schema);
        if ($err !== '') out(false, $err, 422);
        /* lo guardado de partes que hoy no se pueden editar se conserva (si se deshabilitan
           partes, la pagina no pierde lo que ya se habia cambiado) */
        $guardado = cms_content_all($page, $ids);
        $conservar = function (array $c) use ($guardado, $habilitado): array {
            foreach ($guardado as $k => $v) if (!isset($habilitado[cms_base_key((string) $k)]) && !isset($c[$k])) $c[$k] = $v;
            return $c;
        };
        if ($isSuper) cms_schema_anotar($page, $schema, array_keys($limpio));
        $limpio = $conservar($limpio);
        /* editor literal: se escribe adentro del archivo de la pagina */
        if (cms_literal() !== '') {
            try { $otras = cms_lit_guardar_contenido($page, $limpio, (string) ($in['marca'] ?? ''), $who); }
            catch (Throwable $e) { out(false, $e->getMessage(), $e instanceof CmsConflicto ? 409 : 422); }
            if (!empty($in['borrador'])) cms_borrador_borrar($page);   /* lo que se publicó salió de ese borrador */
            out(true, datos_pagina($page) + ['others' => $otras]);
        }
        /* lo que el panel tenia al abrir: un modulo (menu, pie) que este panel no toco no pisa
           lo que otra persona guardo mientras tanto desde otra pagina */
        $porGAntes = null;
        if (isset($in['orig']) && is_array($in['orig'])) {
            [$antes] = cms_clean_content($in['orig'], $schema, true);
            [, $porGAntes] = cms_split($conservar($antes));
        }
        [$propio, $porG] = cms_split($limpio);
        cms_write_json(cms_data('content') . '/' . cms_fname($page) . '.json', $propio);
        $gl = cms_globals();
        $cambiaron = [];
        foreach ($ids as $id) {
            $nuevo = $porG[$id] ?? [];
            if ($porGAntes !== null && $nuevo == ($porGAntes[$id] ?? [])) continue;
            if (($gl[$id]['content'] ?? []) != $nuevo) { $gl[$id]['content'] = $nuevo; $cambiaron[] = $id; }
        }
        if ($cambiaron) cms_save_globals($gl);
        cms_publish($page, $who);
        $otras = $cambiaron ? cms_publish_with($cambiaron, $who, $page) : 0;
        out(true, datos_pagina($page) + ['others' => $otras]);

    /* metadatos (Google y redes): lo general y lo de cada pagina */
    case 'meta_todo':
        solo_super($isSuper);
        out(true, meta_todo());

    case 'meta':
        solo_super($isSuper);
        pagina_ok($page);
        out(true, meta_para_panel($page) + ['general' => (object) cms_meta('*')]);

    case 'save_meta':
        solo_super($isSuper);
        pagina_ok($page);
        $GLOBALS['cms_what'] = 'metadatos de ' . titulo($page);
        $m = (array) ($in['meta'] ?? []);
        $sitio = meta_para_panel($page)['sitio'];
        /* igual a lo que ya dice el sitio: no se guarda, asi sigue al sitio si despues cambia */
        $v = array_filter(meta_limpiar($m, CMS_META), fn($x, $c) => $x !== $sitio[$c], ARRAY_FILTER_USE_BOTH);
        if (cms_literal() !== '') {
            try { cms_lit_meta([$page => $v], $who); } catch (Throwable $e) { out(false, $e->getMessage(), 422); }
            out(true, meta_para_panel($page) + ['general' => (object) cms_meta('*')]);
        }
        foreach (['titulo_solo', 'descripcion_sumar'] as $o) if (!empty($m[$o])) $v[$o] = 1;
        cms_meta_guardar($page, $v);
        cms_publish($page, $who);
        if (cms_modulo_instalado('robots')) { require_once __DIR__ . '/modulos/robots/indexnow.php'; cms_indexnow_pronto(); }
        out(true, meta_para_panel($page) + ['general' => (object) cms_meta('*')]);

    case 'save_meta_general':
        solo_super($isSuper);
        $GLOBALS['cms_what'] = 'metadatos generales';
        $antes = array_map(fn($x) => $x['final'], meta_todo()['paginas']);
        $v = meta_limpiar((array) ($in['meta'] ?? []), ['title' => 80, 'description' => 500, 'og_image' => 500, 'site_name' => 80]);
        /* la foto general reemplaza a la que hoy usa el Inicio (la de siempre del sitio) */
        if (isset($v['og_image'])) $v['og_image_antes'] = meta_para_panel(pagina_inicio(), false)['sitio']['og_image'];
        @set_time_limit(180);
        if (cms_literal() !== '') {
            /* se escribe en cada pagina; lo general anterior se saca primero, asi la marca no queda dos veces */
            $viejo = cms_meta('*');
            $porPag = [];
            foreach (array_keys(cms_pages()) as $p) {
                $s = cms_meta_leer(cms_lit_leer((string) $p));
                $fin = ' | ' . (string) ($viejo['title'] ?? '');
                if (isset($viejo['title']) && str_ends_with($s['title'], $fin)) $s['title'] = substr($s['title'], 0, -strlen($fin));
                if (isset($viejo['description']) && $s['description'] === $viejo['description']) $s['description'] = '';
                $porPag[(string) $p] = cms_meta_resolver($s, $v, []);
            }
            try { $n = cms_lit_meta($porPag, $who); } catch (Throwable $e) { out(false, $e->getMessage(), 422); }
            cms_meta_guardar('*', $v);
            out(true, meta_todo() + ['cambiaron' => $n]);
        }
        cms_meta_guardar('*', $v);
        $r = meta_todo();
        $n = 0;
        foreach ($r['paginas'] as $p => $x) if ($x['final'] !== $antes[$p]) { cms_publish((string) $p, $who); $n++; }
        if ($n && cms_modulo_instalado('robots')) { require_once __DIR__ . '/modulos/robots/indexnow.php'; cms_indexnow_pronto(); }
        out(true, $r + ['cambiaron' => $n]);

    /* partes comunes (menu, pie): solo el admin principal las define */
    case 'make_global':
        solo_super($isSuper);
        pagina_ok($page);
        $GLOBALS['cms_what'] = 'nueva parte común';
        try { $id = cms_make_global($page, (string) ($in['k'] ?? ''), (string) ($in['label'] ?? '')); }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        cms_publish($page, $who);
        out(true, ['id' => $id, 'globals' => globales_para_panel()] + datos_pagina($page));

    case 'suggest_globals':
        solo_super($isSuper);
        pagina_ok($page);
        @set_time_limit(120);
        out(true, cms_suggest_globals($page));

    /* modulos (encabezado, menu, pie): en que paginas se muestran */
    case 'modules':
        out(true, cms_modules_overview());

    case 'module_pages':
        $id = (string) ($in['id'] ?? '');
        $usar = [];
        foreach ((array) ($in['pages'] ?? []) as $p => $on) {
            if (cms_page_ok((string) $p) && ($isSuper || cms_page_open((string) $p))) $usar[(string) $p] = (bool) $on;
        }
        $GLOBALS['cms_what'] = 'dónde se muestra el módulo ' . ((cms_globals()[$id]['label'] ?? $id));
        try { $n = cms_set_module_pages($id, $usar, $who); }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['changed' => $n, 'pages' => paginas_para($isSuper)]);

    case 'rename_global':
        solo_super($isSuper);
        $GLOBALS['cms_what'] = 'renombrar módulo';
        try { cms_rename_global((string) ($in['id'] ?? ''), (string) ($in['label'] ?? '')); }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['globals' => globales_para_panel()]);

    case 'remove_global':
        solo_super($isSuper);
        $id = (string) ($in['id'] ?? '');
        $gl = cms_globals();
        if (!isset($gl[$id])) out(false, 'No existe esa parte común', 404);
        $GLOBALS['cms_what'] = 'quitar parte común ' . ($gl[$id]['label'] ?? $id);
        $donde = array_keys(array_filter(cms_pages(), fn($x, $p) => in_array($id, cms_page_globals((string) $p), true), ARRAY_FILTER_USE_BOTH));
        unset($gl[$id]);
        cms_save_globals($gl);
        foreach ($donde as $p) cms_publish((string) $p, $who);
        out(true, ['globals' => globales_para_panel()]);

    /* paginas nuevas: copia de otra */
    case 'create_page':
        pagina_ok((string) ($in['from'] ?? ''));
        $GLOBALS['cms_what'] = 'nueva página ' . mb_substr((string) ($in['title'] ?? ''), 0, 60);
        try {
            $nueva = cms_create_page((string) $in['from'], (string) ($in['title'] ?? ''), (string) ($in['slug'] ?? ''), $who, !empty($in['draft']));
            if (!empty($in['draft'])) cms_set_draft($nueva, true, $who);
        }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['page' => $nueva, 'pages' => paginas_para($isSuper)]);

    /* borrador / activa */
    case 'set_status':
        pagina_ok($page);
        $draft = ($in['status'] ?? '') === 'draft';
        $GLOBALS['cms_what'] = ($draft ? 'pasar a borrador ' : 'activar ') . titulo($page);
        try { cms_set_draft($page, $draft, $who); }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['pages' => paginas_para($isSuper)]);

    /* secciones: se habilitan con un clic (cualquiera de los dos roles) */
    case 'sections_enable':
        pagina_ok($page);
        $GLOBALS['cms_what'] = 'habilitar secciones en ' . titulo($page);
        try { cms_enable_sections($page); }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        cms_publish($page, $who);
        out(true, datos_pagina($page));

    /* biblioteca de bloques: basicos y secciones de otras paginas */
    case 'library':
        require_once __DIR__ . '/widgets.php';
        $w = [];
        foreach (cms_widgets() as $id => $x) $w[] = ['id' => $id, 'name' => $x['name'], 'icon' => $x['icon'], 'desc' => $x['desc']];
        /* el admin de contenidos solo ve secciones de las paginas que tiene habilitadas */
        $site = $isSuper ? cms_site_sections() : array_values(array_filter(cms_site_sections(), fn($x) => cms_page_open((string) ($x['page'] ?? ''))));
        out(true, ['widgets' => $w, 'site' => $site, 'guardados' => cms_literal() !== '' ? cms_bloques_lista() : []]);

    case 'insert_block':
        pagina_ok($page);
        require_once __DIR__ . '/widgets.php';
        $after = isset($in['after']) && $in['after'] !== null ? (int) $in['after'] : null;
        $afterItem = isset($in['after_item']) && is_array($in['after_item']) ? $in['after_item'] : null;
        try {
            if (!empty($in['widget'])) {
                $w = cms_widgets()[(string) $in['widget']] ?? null;
                if (!$w) out(false, 'No existe ese bloque', 404);
                $GLOBALS['cms_what'] = 'agregar ' . $w['name'] . ' en ' . titulo($page);
                $k = cms_insert_block($page, $w['html'], $after, null, $who, $afterItem);
            } elseif (!empty($in['bloque']) && cms_literal() !== '') {
                $b = cms_bloque_buscar((string) $in['bloque']);
                $tras = cms_base_key((string) ($in['tras'] ?? ''));
                if (!$b['seccion'] && !preg_match(CMS_SCHEMA_KEY_RE, $tras)) out(false, 'Tocá primero la parte de la página donde lo querés poner', 422);
                $GLOBALS['cms_what'] = 'agregar el bloque guardado ' . $b['nombre'] . ' en ' . titulo($page);
                $k = cms_lit_insertar($page, '', $after, null, $who, $afterItem, $b, $b['seccion'] ? '' : $tras);
            } else {
                $sp = (string) ($in['src_page'] ?? '');
                $sk = (string) ($in['src_k'] ?? '');
                if (!cms_page_ok($sp) || (!$isSuper && !cms_page_open($sp)) || !preg_match(CMS_SCHEMA_KEY_RE, $sk)) out(false, 'Elegí la sección a copiar', 422);
                $GLOBALS['cms_what'] = 'copiar sección de ' . titulo($sp) . ' a ' . titulo($page);
                $k = cms_insert_block($page, cms_part_html($sp, $sk), $after, [$sp, $sk], $who, $afterItem);
            }
        } catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['k' => $k] + datos_pagina($page));

    /* editor literal: bloques guardados y borradores (modulos/editorVisual/borradores.php). Ninguno toca la página publicada */
    case 'bloque_guardar':
    case 'borrador_guardar':
        pagina_ok($page);
        solo_literal();
        [$limpio, $nuevas] = contenido_sin_publicar($page, $in);
        try {
            if ($action === 'bloque_guardar') {
                $k = (string) ($in['k'] ?? '');
                if (!preg_match(CMS_KEY_RE, $k)) out(false, 'Elegí qué parte guardar', 422);
                $b = cms_bloque_guardar($page, $k, (string) ($in['nombre'] ?? ''), $limpio, (string) ($in['marca'] ?? ''), $who);
                out(true, ['id' => $b['id'], 'nombre' => $b['nombre'], 'seccion' => $b['seccion']]);
            }
            out(true, cms_borrador_guardar($page, $limpio, $nuevas, (string) ($in['marca'] ?? ''), $who));
        } catch (Throwable $e) { out(false, $e->getMessage(), 422); }

    case 'bloque_renombrar':
    case 'bloque_borrar':
        solo_literal();
        $id = (string) ($in['id'] ?? '');
        $nombre = mb_substr(trim((string) ($in['nombre'] ?? '')), 0, 60);
        if ($action === 'bloque_renombrar' && $nombre === '') out(false, 'Poné un nombre', 422);
        try {
            /* el admin de contenidos solo toca los que guardó */
            if (!$isSuper && cms_bloque_buscar($id)['quien'] !== $who) out(false, 'Ese bloque lo guardó otra persona', 403);
            cms_bloques_cambiar(function (array $l) use ($id, $nombre, $action): array {
                foreach ($l as $i => $b) if ($b['id'] === $id) { if ($action === 'bloque_borrar') unset($l[$i]); else $l[$i]['nombre'] = $nombre; }
                return $l;
            });
        } catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, cms_bloques_lista());

    case 'borrador_abrir':
        pagina_ok($page);
        solo_literal();
        try { $b = cms_borrador_abrir($page); }
        catch (CmsConflicto $e) { out(false, 'Después de guardar el borrador se publicó un cambio en la misma parte, así que no se puede seguir desde acá. Podés verlo con su link y volver a hacer ese cambio', 409); }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['marca' => $b['marca'], 'content' => (object) $b['content'], 'schema' => (object) $b['schema']]);

    case 'borrador_borrar':
        pagina_ok($page);
        solo_literal();
        cms_borrador_borrar($page);
        out(true, null);

    /* editor literal: como era la pagina antes de cada cambio */
    case 'pagina_versiones':
        pagina_ok($page);
        out(true, cms_literal() !== '' ? cms_lit_versiones($page) : []);

    case 'pagina_volver':
        pagina_ok($page);
        if (cms_literal() === '') out(false, 'Este sitio no usa el editor nuevo', 422);
        $GLOBALS['cms_what'] = 'volver atrás ' . titulo($page);
        try { cms_lit_volver($page, (string) ($in['version'] ?? ''), $who); }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, datos_pagina($page));

    case 'delete_page':
        pagina_ok($page);
        /* las paginas del sitio original solo las borra el admin principal */
        if (!$isSuper && empty(cms_pages()[$page]['created'])) out(false, 'Solo el admin principal puede borrar páginas del sitio original', 403);
        $GLOBALS['cms_what'] = 'borrar página ' . titulo($page);
        try { cms_delete_page($page, $who); if (cms_literal() !== '') cms_borrador_borrar($page); }
        catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['pages' => paginas_para($isSuper)]);

    /* configuracion central (solo admin principal) */
    case 'overview':
        solo_super($isSuper);
        $o = [];
        foreach (cms_pages() as $p => $x) {
            $o[$p] = ['title' => $x['title'] ?? $p, 'url' => cms_page_url((string) $p), 'locked' => !empty($x['locked']),
                      'created' => !empty($x['created']), 'draft' => !empty($x['draft']), 'parts' => count(cms_schema((string) $p)), 'globals' => cms_page_globals((string) $p)];
        }
        $gs = [];
        foreach (cms_globals() as $id => $g) $gs[$id] = ['label' => $g['label'] ?? $id, 'sig' => $g['sig'] ?? '', 'parts' => count((array) ($g['schema'] ?? []))];
        out(true, ['pages' => $o, 'globals' => $gs]);

    /* codigo en todas las paginas (Analytics, Tag Manager…) */
    case 'git_llave':
        solo_super($isSuper);
        try { cms_git_guardar_llave(trim((string) ($in['llave'] ?? '')), trim((string) ($in['donde'] ?? ''))); } catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['git' => cms_git_panel()]);

    /* repositorio donde se guarda, entre los que permite Site Control */
    case 'git_donde':
        solo_super($isSuper);
        $x = trim((string) ($in['donde'] ?? ''));
        if (!in_array($x, cms_git_destinos(true), true)) out(false, 'Site Control no permite guardar en ese repositorio', 422);
        cms_git_elegir($x);
        out(true, ['git' => cms_git_panel()]);

    case 'site_code':
        solo_super($isSuper);
        out(true, cms_site_code());

    case 'save_site_code':
        solo_super($isSuper);
        $GLOBALS['cms_what'] = 'código del sitio (analytics / tag manager)';
        cms_save_site_code((string) ($in['head'] ?? ''), (string) ($in['body'] ?? ''));
        @set_time_limit(180);
        if (cms_literal() !== '') { try { out(true, ['pages' => cms_lit_codigo($who)]); } catch (Throwable $e) { out(false, $e->getMessage(), 422); } }
        $n = 0;
        foreach (array_keys(cms_pages()) as $p) { cms_publish((string) $p, $who); $n++; }
        out(true, ['pages' => $n]);

    case 'set_locked':
        solo_super($isSuper);
        $GLOBALS['cms_what'] = 'páginas que se pueden editar';
        cms_set_locked(array_map('boolval', (array) ($in['locked'] ?? [])));
        out(true);

    case 'enable_all':
        solo_super($isSuper);
        $lista = array_values(array_filter(array_map('strval', (array) ($in['pages'] ?? [])), 'cms_page_ok'));
        $types = array_map('strval', (array) ($in['types'] ?? []));
        $donde = in_array($in['where'] ?? '', ['pagina', 'comunes', 'todo'], true) ? (string) $in['where'] : 'pagina';
        $GLOBALS['cms_what'] = 'habilitar todo en ' . count($lista) . ' páginas';
        @set_time_limit(180);
        $n = 0;
        foreach ($lista as $p) {
            $n += cms_enable_all($p, $types, $donde);
            if ($donde !== 'comunes') { try { cms_enable_sections($p); } catch (Throwable $e) { /* pagina sin secciones */ } }
        }
        foreach (array_keys(cms_pages()) as $p) cms_publish((string) $p, $who); /* el menu/pie pudo cambiar en todas */
        out(true, ['added' => $n]);

    case 'disable_all':
        solo_super($isSuper);
        $lista = array_values(array_filter(array_map('strval', (array) ($in['pages'] ?? [])), 'cms_page_ok'));
        $GLOBALS['cms_what'] = 'deshabilitar todo en ' . count($lista) . ' páginas';
        foreach ($lista as $p) { cms_disable_all($p); cms_publish($p, $who); }
        out(true);

    /* biblioteca de fotos (cualquier usuario: es contenido). Todo lo que se sube queda en la biblioteca */
    case 'upload':
        require_once __DIR__ . '/medios.php';
        try { $m = cms_medio_subir($_FILES['file'] ?? null, $who, $in); }
        catch (InvalidArgumentException $e) { out(false, $e->getMessage(), 400); }
        catch (RuntimeException $e) { out(false, $e->getMessage(), 500); }
        $GLOBALS['cms_what'] = 'foto ' . $m['nombre'];
        out(true, $m);

    case 'medios_lista':
    case 'medio_guardar':
    case 'medio_usos':
    case 'medio_borrar':
    case 'medio_restaurar':
        require_once __DIR__ . '/medios.php';
        if ($action === 'medios_lista') out(true, cms_medios_lista());
        $ruta = (string) ($in['ruta'] ?? '');
        if ($action === 'medio_restaurar') {
            $m = cms_medio_restaurar($ruta);
            $GLOBALS['cms_what'] = 'recuperó la foto ' . basename($ruta);
            out((bool) $m, $m ?: 'No se pudo recuperar la foto', $m ? 200 : 404);
        }
        if (cms_medio_abs($ruta) === '') out(false, 'No encontré esa foto', 404);
        if ($action === 'medio_guardar') out(true, cms_medio_guardar($ruta, $in));
        if ($action === 'medio_usos') out(true, cms_medio_usos($ruta));
        if (!cms_medio_borrar($ruta)) out(false, 'Esta foto es parte del sitio: no se borra desde acá', 422);
        $GLOBALS['cms_what'] = 'borró la foto ' . basename($ruta);
        out(true);

    case 'users':
        solo_super($isSuper);
        $l = [];
        foreach (cms_users() as $n => $u) $l[] = ['username' => $n, 'role' => $u['role']];
        out(true, $l);

    case 'add_user':
        solo_super($isSuper);
        $n = strtolower(trim((string) ($in['username'] ?? '')));
        $p = (string) ($in['password'] ?? '');
        $r = (string) ($in['role'] ?? 'editor');
        if (!preg_match('/^[a-z0-9._\-]{3,30}$/', $n)) out(false, 'Usuario: 3 a 30 letras o números', 422);
        if (strlen($p) < 8) out(false, 'La contraseña tiene que tener 8 caracteres o más', 422);
        if (!isset(CMS_ROLES[$r])) out(false, 'Rol no válido', 422);
        $u = cms_users();
        /* si ya existe se le cambia la contraseña; el rol solo si no deja al sitio sin admin principal */
        if (isset($u[$n]) && $u[$n]['role'] === 'super' && $r !== 'super') {
            $supers = count(array_filter($u, fn($x) => ($x['role'] ?? '') === 'super'));
            if ($supers <= 1 || $n === $user['username']) $r = 'super';
        }
        $u[$n] = ['hash' => password_hash($p, PASSWORD_DEFAULT), 'role' => $r];
        cms_save_users($u);
        out(true);

    /* actualizar el codigo del CMS desde GitHub (solo admin principal) */
    case 'update_check':
        solo_super($isSuper);
        require_once __DIR__ . '/updater.php';
        try { out(true, cms_update_check()); }
        catch (Throwable $e) { out(false, $e->getMessage(), 502); }

    case 'update_apply':
        solo_super($isSuper);
        require_once __DIR__ . '/updater.php';
        @set_time_limit(180);
        try { out(true, cms_update_apply(isset($in['sha']) ? (string) $in['sha'] : null)); }
        catch (Throwable $e) { out(false, $e->getMessage(), 502); }

    /* tablero del Inicio: cada usuario arma el suyo (cms/tablero.php) */
    case 'tablero_ver':
        require_once __DIR__ . '/tablero.php';
        out(true, cms_tablero_todo(cms_tablero_leer($user), $user));

    case 'tablero_guardar':
        require_once __DIR__ . '/tablero.php';
        try { out(true, cms_tablero_todo(cms_tablero_guardar($in['tarjetas'] ?? null, (string) ($in['version'] ?? ''), $user), $user)); }
        catch (InvalidArgumentException $e) { out(false, $e->getMessage(), 422); }
        catch (RuntimeException | JsonException $e) { out(false, 'No se pudo guardar el tablero.', 500); }

    /* notas sobre el sistema: clic derecho sobre cualquier parte del panel (cms/notas-sistema.php) */
    case 'nota_guardar':
        require_once __DIR__ . '/notas-sistema.php';
        try { cms_notas_guardar($in, (string) $user['username']); out(true, true); }
        catch (InvalidArgumentException $e) { out(false, $e->getMessage(), 422); }
        catch (RuntimeException | JsonException $e) { out(false, 'No se pudo guardar la nota. Probá de nuevo: tu texto sigue acá.', 500); }

    case 'notas_ver':
        require_once __DIR__ . '/notas-sistema.php';
        out(true, cms_notas_ver($isSuper ? null : (string) $user['username']));

    /* módulos del CMS (formularios, …): ver, instalar y desinstalar (solo admin principal) */
    case 'modulos_lista':
        solo_super($isSuper);
        out(true, cms_modulos_estado());

    case 'modulo_resumen':
        $r = cms_modulo_resumen((string) ($in['id'] ?? ''), (int) ($in['dias'] ?? 30));
        if ($r === null) out(false, 'Ese módulo no está instalado', 404);
        out(true, $r);

    case 'modulo_cambiar':
        solo_super($isSuper);
        try { out(true, cms_modulo_cambiar((string) ($in['id'] ?? ''), !empty($in['instalar']), $who)); }
        catch (InvalidArgumentException $e) { out(false, $e->getMessage(), 422); }

    /* módulo blog: notas (cualquier usuario: es contenido) */
    case 'blog_lista':
    case 'blog_nota':
    case 'blog_guardar':
    case 'blog_borrar':
    case 'blog_versiones':
    case 'blog_version':
        if (!cms_modulo_instalado('blog')) out(false, 'El módulo Blog no está instalado', 404);
        require_once __DIR__ . '/modulos/blog/blog.php';
        if ($action === 'blog_lista') out(true, ['notas' => cms_blog_indice()['posts'], 'ruta' => cms_blog_url()]);
        if ($action === 'blog_nota') {
            $n = cms_blog_nota((string) ($in['slug'] ?? ''));
            if (!$n) out(false, 'No encontré esa nota', 404);
            out(true, $n);
        }
        if ($action === 'blog_versiones') out(true, cms_blog_versiones((string) ($in['slug'] ?? '')));
        if ($action === 'blog_version') {
            $n = cms_blog_version((string) ($in['slug'] ?? ''), (string) ($in['version'] ?? ''));
            out((bool) $n, $n ?: 'No encontré esa versión', $n ? 200 : 404);
        }
        if ($action === 'blog_borrar') {
            if (!cms_blog_borrar_nota((string) ($in['slug'] ?? ''))) out(false, 'No encontré esa nota', 404);
            $GLOBALS['cms_what'] = 'blog: borró ' . (string) $in['slug'];
            out(true, null);
        }
        $orig = cms_blog_slug((string) ($in['orig_slug'] ?? ''));
        $antes = $orig !== '' ? cms_blog_nota($orig) : null;
        /* si otra persona (u otra pestaña) la guardó después de que se abrió, no se pisa sin avisar */
        if ($antes && isset($in['visto']) && empty($in['pisar']) && (string) $in['visto'] !== (string) ($antes['modified'] ?? '')) out(false, 'CAMBIADA: esta nota se guardó desde otro lado después de que la abriste', 409);
        try { $nota = cms_blog_desde_panel($in, $antes); }
        catch (InvalidArgumentException $e) { out(false, $e->getMessage(), 422); }
        if ($nota['slug'] !== $orig && cms_blog_nota($nota['slug'])) out(false, 'Ya hay una nota con la dirección "' . $nota['slug'] . '"', 422);
        cms_blog_guardar_nota($nota);
        if ($orig !== '' && $orig !== $nota['slug']) cms_blog_borrar_nota($orig);
        $GLOBALS['cms_what'] = 'blog: ' . $nota['title'];
        if ($nota['status'] === 'publish' && cms_modulo_instalado('robots')) {
            require_once __DIR__ . '/modulos/robots/indexnow.php';
            cms_indexnow_pronto();
        }
        out(true, ['slug' => $nota['slug'], 'url' => cms_blog_url($nota['slug']), 'nota' => $nota]);

    /* módulo robots: robots.txt, sitemap, llms.txt e IndexNow (solo admin principal) */
    case 'robots_archivos':
        solo_super($isSuper);
        if (!cms_modulo_instalado('robots')) out(false, 'El módulo Robots no está instalado', 404);
        require_once __DIR__ . '/modulos/robots/archivos.php';
        $aviso = '';
        if (isset($in['ajustes'])) cms_robots_ajustes_guardar((array) $in['ajustes']);
        if (isset($in['prender'])) $aviso = cms_robots_archivos_cambiar(!empty($in['prender']));
        out(true, ['ajustes' => cms_robots_ajustes(), 'estado' => cms_robots_archivos_estado(), 'aviso' => $aviso,
            'paginas' => count(cms_robots_paginas(isset($in['ajustes'])))]);

    /* módulo variables: {{nombre}} en los textos. Cualquier usuario las puede cambiar (son contenido). */
    case 'variables_get':
        if (!cms_modulo_instalado('variables')) out(false, 'El módulo Variables no está instalado', 404);
        require_once __DIR__ . '/modulos/variables/variables.php';
        out(true, ['variables' => cms_variables_leer(), 'usos' => cms_variables_usos()]);

    case 'variables_save':
        if (!cms_modulo_instalado('variables')) out(false, 'El módulo Variables no está instalado', 404);
        require_once __DIR__ . '/modulos/variables/variables.php';
        try { $lista = cms_variables_guardar((array) ($in['variables'] ?? [])); }
        catch (InvalidArgumentException $e) { out(false, $e->getMessage(), 422); }
        @set_time_limit(120);
        $n = cms_variables_republicar($who);
        out(true, ['variables' => $lista, 'usos' => cms_variables_usos(), 'republicadas' => $n]);

    /* módulo mcp (Conectar una IA): conexiones y códigos. Solo desde el panel, nunca desde una IA. */
    case 'mcp_estado':
    case 'mcp_crear':
    case 'mcp_codigo':
    case 'mcp_editar':
    case 'mcp_quitar':
        solo_super($isSuper);
        if ($interno || !cms_modulo_instalado('mcp')) out(false, 'El módulo Conectar una IA no está instalado', 404);
        require_once __DIR__ . '/modulos/mcp/conexiones.php';
        $id = (string) ($in['id'] ?? '');
        $nuevo = [];
        try {
            if ($action === 'mcp_crear') $nuevo = array_combine(['id', 'codigo'], cms_mcp_crear((string) ($in['nombre'] ?? ''), (string) ($in['nivel'] ?? ''), !empty($in['mensajes']), $who));
            if ($action === 'mcp_codigo') $nuevo = ['id' => $id, 'codigo' => cms_mcp_renovar_codigo($id)];
            if ($action === 'mcp_editar') cms_mcp_editar($id, array_intersect_key($in, array_flip(['nombre', 'nivel', 'mensajes', 'activa'])));
            if ($action === 'mcp_quitar') cms_mcp_quitar($id);
        } catch (InvalidArgumentException $e) { out(false, $e->getMessage(), 422); }
        out(true, cms_mcp_panel() + ['nuevo' => $nuevo ?: null]);

    /* módulo formularios: a quién se manda, remitente y SMTP (solo admin principal).
       No pasa por GitHub: form.json tiene la contraseña del SMTP. */
    case 'form_get':
        solo_super($isSuper);
        if (!cms_modulo_instalado('formularios')) out(false, 'El módulo Formularios no está instalado', 404);
        require_once __DIR__ . '/modulos/formularios/form.php';
        out(true, cms_form_public());

    case 'form_save':
        solo_super($isSuper);
        if (!cms_modulo_instalado('formularios')) out(false, 'El módulo Formularios no está instalado', 404);
        require_once __DIR__ . '/modulos/formularios/form.php';
        try { cms_form_save((array) ($in['form'] ?? [])); }
        catch (InvalidArgumentException $e) { out(false, $e->getMessage(), 422); }
        out(true, cms_form_public());

    case 'form_test':
        solo_super($isSuper);
        if (!cms_modulo_instalado('formularios')) out(false, 'El módulo Formularios no está instalado', 404);
        require_once __DIR__ . '/modulos/formularios/form.php';
        @set_time_limit(60);
        $c = cms_form_conf();
        $err = cms_form_mail($c, [
            'subject' => 'Prueba del formulario de contacto',
            'body'    => "Este es un mail de prueba enviado desde el CMS por {$who} el " . date('Y-m-d H:i') . ".\n\n"
                       . 'Envío: ' . (!empty($c['smtp_on']) ? 'SMTP ' . $c['smtp_host'] . ':' . $c['smtp_port'] : 'mail() del hosting') . "\n"
                       . 'Remitente: ' . $c['from_email'] . "\nDestinatarios: " . implode(', ', array_merge($c['to'], $c['cc'], $c['bcc'])) . "\n",
        ]);
        if ($err !== '') out(false, 'No se pudo enviar: ' . $err, 502);
        out(true, ['to' => array_merge($c['to'], $c['cc'], $c['bcc'])]);

    case 'delete_user':
        solo_super($isSuper);
        $n = (string) ($in['username'] ?? '');
        if ($n === $user['username']) out(false, 'No podés borrarte a vos mismo', 422);
        $u = cms_users();
        unset($u[$n]);
        cms_save_users($u);
        out(true);
}

out(false, 'Acción desconocida', 400);
