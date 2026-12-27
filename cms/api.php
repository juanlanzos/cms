<?php
declare(strict_types=1);
/**
 * API del panel. Todo entra por POST con JSON (o multipart para subir fotos)
 * y siempre con el token CSRF de la sesion.
 */
require __DIR__ . '/lib.php';
require_once __DIR__ . '/marco.php';

header('Content-Type: application/json; charset=utf-8');

/** Responde. Si algo cambio, antes hace el commit en GitHub (si esta configurado). */
function out(bool $ok, $data = null, int $code = 200): void
{
    $git = null;
    if ($ok) {
        $u = cms_user();
        $git = cms_git_flush($u ? (string) $u['username'] : '?', (string) ($GLOBALS['cms_what'] ?? 'cambios'));
    }
    http_response_code($code);
    echo json_encode($ok ? ['ok' => true, 'data' => $data, 'git' => $git] : ['ok' => false, 'error' => $data],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$user = cms_user();
if (!$user) out(false, 'Tenés que iniciar sesión', 401);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(false, 'Solo POST', 405);

$multipart = str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
$in = $multipart ? $_POST : json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
if (!hash_equals(cms_csrf(), (string) ($in['csrf'] ?? ''))) out(false, 'La sesión venció, recargá la página', 403);

$action  = (string) ($in['action'] ?? '');
$page    = (string) ($in['page'] ?? '');
$isSuper = $user['role'] === 'super';
$who     = (string) $user['username'];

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

/** Limpia la configuracion que manda el admin principal. */
function limpiar_schema(array $raw, array $existen): array
{
    $limpio = [];
    foreach ($raw as $k => $s) {
        $k = (string) $k;
        if (!isset($existen[$k]) || !preg_match(CMS_SCHEMA_KEY_RE, $k) || !is_array($s)) continue; /* sin "@": se configura el molde */
        $type = (string) ($s['type'] ?? '');
        $ok   = cms_props_for($type);
        if (!$ok) continue;
        $props = array_values(array_intersect($ok, (array) ($s['props'] ?? [])));
        if (!$props) continue;
        $limpio[$k] = [
            'label' => mb_substr(trim((string) ($s['label'] ?? '')), 0, 80),
            'type'  => $type,
            'props' => $props,
            'tag'   => preg_replace('/[^a-z0-9]/', '', strtolower((string) ($s['tag'] ?? ''))),
        ];
    }
    return $limpio;
}

/** Datos de una pagina para el panel: lo propio mas sus partes comunes. */
function datos_pagina(string $page): array
{
    $ids = cms_page_globals($page);
    $sc  = cms_schema_all($page, $ids);
    return ['schema' => $sc, 'content' => cms_content_all($page, $ids), 'lists' => cms_list_defaults($page, $sc), 'globals' => $ids, 'hidden' => cms_hidden_modules($page), 'sections' => cms_sections_key($page)];
}

switch ($action) {

    /* lo que el panel necesita para arrancar */
    case 'state':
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
            'git'     => cms_git_conf() ? ['repo' => cms_git_conf()['repo'], 'branch' => cms_git_conf()['branch']] : null,
            'version' => cms_read_json(cms_data() . '/version.json', ['sha' => '', 'date' => '', 'message' => '']),
            'base'    => cms_version_base(),
            'modulos' => cms_modulos_instalados(),
            'propios' => cms_modulos_propios(),
            'secciones' => array_map(fn($x) => $x + ['link' => cms_marco_link($x)], cms_panel_secciones($user)),
            'editor'  => (cms_config()['editor'] ?? true) !== false,
        ]);

    case 'scan':
        solo_super($isSuper);
        $GLOBALS['cms_what'] = 'escanear sitio';
        out(true, ['report' => cms_scan(), 'pages' => paginas_para($isSuper)]);

    case 'page':
        pagina_ok($page);
        out(true, datos_pagina($page));

    /* el admin principal define que se edita (de la pagina y de sus partes comunes) */
    case 'save_schema':
        solo_super($isSuper);
        pagina_ok($page);
        $GLOBALS['cms_what'] = 'qué se edita en ' . titulo($page);
        $dom = cms_load($page);
        $existen = $dom ? array_fill_keys(array_map('strval', array_keys(cms_keymap($dom))), 1) : [];
        $limpio = limpiar_schema((array) ($in['schema'] ?? []), $existen);
        [$propio, $porG] = cms_split($limpio);
        cms_write_json(cms_data('schema') . '/' . cms_fname($page) . '.json', $propio);
        $ids = cms_page_globals($page);
        $gl = cms_globals();
        $cambiaron = [];
        foreach ($ids as $id) {
            $nuevo = $porG[$id] ?? [];
            if (($gl[$id]['schema'] ?? []) != $nuevo) { $gl[$id]['schema'] = $nuevo; $cambiaron[] = $id; }
        }
        if ($cambiaron) cms_save_globals($gl);
        cms_publish($page, $who);
        $otras = $cambiaron ? cms_publish_with($cambiaron, $who, $page) : 0;
        out(true, ['schema' => $limpio, 'lists' => cms_list_defaults($page, $limpio), 'others' => $otras]);

    /* el admin de contenidos (o el principal) guarda valores */
    case 'save_content':
        pagina_ok($page);
        $GLOBALS['cms_what'] = 'contenido de ' . titulo($page);
        $ids = cms_page_globals($page);
        $schema = cms_schema_all($page, $ids);
        [$limpio, $err] = cms_clean_content((array) ($in['content'] ?? []), $schema);
        if ($err !== '') out(false, $err, 422);
        /* lo guardado de partes que hoy no se pueden editar se conserva (si se deshabilitan
           partes, la pagina no pierde lo que ya se habia cambiado) */
        $guardado = cms_content_all($page, $ids);
        $conservar = function (array $c) use ($guardado, $schema): array {
            foreach ($guardado as $k => $v) if (!isset($schema[cms_base_key((string) $k)]) && !isset($c[$k])) $c[$k] = $v;
            return $c;
        };
        $limpio = $conservar($limpio);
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
        out(true, ['content' => cms_content_all($page, $ids), 'others' => $otras]);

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
            $nueva = cms_create_page((string) $in['from'], (string) ($in['title'] ?? ''), (string) ($in['slug'] ?? ''), $who);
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
        out(true, ['widgets' => $w, 'site' => $site]);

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
            } else {
                $sp = (string) ($in['src_page'] ?? '');
                $sk = (string) ($in['src_k'] ?? '');
                if (!cms_page_ok($sp) || (!$isSuper && !cms_page_open($sp)) || !preg_match(CMS_SCHEMA_KEY_RE, $sk)) out(false, 'Elegí la sección a copiar', 422);
                $GLOBALS['cms_what'] = 'copiar sección de ' . titulo($sp) . ' a ' . titulo($page);
                $k = cms_insert_block($page, cms_part_html($sp, $sk), $after, [$sp, $sk], $who, $afterItem);
            }
        } catch (Throwable $e) { out(false, $e->getMessage(), 422); }
        out(true, ['k' => $k] + datos_pagina($page));

    case 'delete_page':
        pagina_ok($page);
        /* las paginas del sitio original solo las borra el admin principal */
        if (!$isSuper && empty(cms_pages()[$page]['created'])) out(false, 'Solo el admin principal puede borrar páginas del sitio original', 403);
        $GLOBALS['cms_what'] = 'borrar página ' . titulo($page);
        try { cms_delete_page($page); }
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
    case 'site_code':
        solo_super($isSuper);
        out(true, cms_site_code());

    case 'save_site_code':
        solo_super($isSuper);
        $GLOBALS['cms_what'] = 'código del sitio (analytics / tag manager)';
        cms_save_site_code((string) ($in['head'] ?? ''), (string) ($in['body'] ?? ''));
        @set_time_limit(180);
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
