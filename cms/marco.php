<?php
declare(strict_types=1);
/**
 * Panel único: el marco común (encabezado + menú de la izquierda) para TODA pantalla del panel que no es del editor:
 * informes de los módulos (Estadísticas, Robots) y pantallas propias de cada sitio (cms-propio/<id>).
 * Así nada se abre "una página dentro de otra": cada pantalla es una sección más, con el mismo menú.
 *
 * Uso en una pantalla PHP que ya armó su HTML completo (con su <head>, estilos y scripts):
 *     require '<carpeta del sitio>/cms/marco.php';
 *     cms_marco_envolver('Título', 'id-del-menu');   // antes de imprimir nada
 * El marco toma lo que la pantalla imprime, deja sus estilos encerrados en su sección (no tocan el menú ni al revés)
 * y lo pone dentro del Panel. Si la persona no entró al panel, no hace nada: la pantalla se ve como siempre.
 *
 * El menú sale de cms_panel_secciones(), la MISMA lista que usa el panel (api.php la manda a admin.js).
 */

require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/modulos.php';

/** Dirección web de la carpeta cms/ (ej. "/cms"), para los links del menú y la hoja de estilos. */
function cms_marco_url(): string
{
    $raiz = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $aca = realpath(__DIR__);
    if ($raiz && $aca && str_starts_with($aca, $raiz)) return rtrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($aca, strlen($raiz))), '/') ?: '';
    return '/cms';
}

/**
 * Todas las secciones del panel, por grupo y en orden. Una sección tiene 'vista' (la arma el panel, admin.js) o
 * 'href' (una pantalla PHP aparte que se muestra con este marco). Misma lista en el menú, en el Inicio y en el marco.
 */
function cms_panel_secciones(?array $user = null): array
{
    $user = $user ?? cms_user();
    $sup = ($user['role'] ?? '') === 'super';
    $mods = cms_modulos_instalados();
    $editor = (cms_config()['editor'] ?? true) !== false;
    $hay = count(cms_pages());
    $t = [];
    $sum = static function (string $grupo, string $id, string $ic, string $titulo, string $desc, array $a) use (&$t): void {
        $t[] = ['grupo' => $grupo, 'id' => $id, 'ic' => $ic, 'titulo' => $titulo, 'desc' => $desc] + $a;
    };
    $sum('General', 'inicio', 'inicio', 'Inicio', 'Todo lo que tiene este sitio.', ['vista' => 'inicio']);
    if (in_array('estadisticas', $mods, true)) $sum('General', 'estadisticas', 'estadisticas', 'Estadísticas', 'Quién visita el sitio, qué mira y de dónde viene.', ['href' => 'modulos/estadisticas/panel.php']);
    $visual = $editor && in_array('editorVisual', $mods, true);
    if ($visual && $hay) $sum('Sitio', 'editor', 'editor', 'Editor visual', "Cambiá textos, fotos y links de las $hay páginas, viendo la página.", ['vista' => 'main']);
    if (in_array('marca', $mods, true)) $sum('Sitio', 'marca', 'marca', 'Marca', 'Los logos, los colores y la forma de hablar de la marca.', ['href' => 'modulos/marca/panel.php']);
    if ($visual && $hay) $sum('Sitio', 'paginas', 'paginas', 'Páginas', 'Crear, pasar a borrador o borrar páginas.', ['vista' => 'pages']);
    if (in_array('variables', $mods, true) && $editor) $sum('Sitio', 'variables', 'variables', 'Variables', 'Precios, teléfonos y datos que se repiten, en un solo lugar.', ['vista' => 'variables']);
    if (in_array('blog', $mods, true)) $sum('Sitio', 'blog', 'blog', 'Blog', 'Escribir y publicar notas.', ['vista' => 'blog']);
    if (($editor && $hay) || in_array('blog', $mods, true)) $sum('Sitio', 'medios', 'medios', 'Biblioteca de fotos', 'Todas las fotos del sitio: subir, recortar, describir y volver a usar.', ['vista' => 'medios']);
    if (in_array('formularios', $mods, true) && $sup) $sum('Clientes', 'form', 'form', 'Formulario de contacto', 'A quién llegan los mensajes y los últimos recibidos.', ['vista' => 'form']);
    if ($editor && $hay && $sup) $sum('Buscadores', 'metadatos', 'metadatos', 'Metadatos', 'Título, descripción y foto con los que cada página sale en Google y al compartir.', ['vista' => 'metadatos']);
    if (in_array('robots', $mods, true)) $sum('Buscadores', 'robots', 'robots', 'Robots y posicionamiento', 'Google, Bing y las IA que leen el sitio.', ['href' => 'modulos/robots/informe/']);
    /* Propias de cada sitio: cada una en el grupo que pide su modulo.json ('grupo'), o en "Propias de este sitio". */
    foreach (cms_modulos_propios() as $m) {
        $sum((string) ($m['grupo'] ?? '') ?: 'Propias de este sitio', 'propio-' . $m['id'], (string) ($m['icono_trazo'] ?? '') !== '' ? 'trazo:' . $m['icono_trazo'] : 'propio',
            (string) $m['nombre'], (string) ($m['descripcion'] ?: 'Propia de este sitio.'), ['href' => (string) $m['pantalla'], 'propio' => true]);
    }
    if ($sup && in_array('integraciones', $mods, true)) $sum('Sistema', 'integraciones', 'integraciones', 'Integraciones y conversiones', 'WhatsApp, Meta, Google, Clarity: qué está conectado y qué cuenta como conversión.', ['href' => 'modulos/integraciones/panel.php']);
    if ($sup) $sum('Sistema', 'modulos', 'modulos', 'Módulos', 'Instalar o desinstalar funciones.', ['vista' => 'modulos']);
    if ($sup && in_array('mcp', $mods, true)) $sum('Sistema', 'mcp', 'mcp', 'Conectar una IA', 'Manejar el sitio desde Claude, ChatGPT u otra IA, sin entrar al panel.', ['vista' => 'mcp']);
    if ($sup) $sum('Sistema', 'users', 'users', 'Usuarios', 'Quién entra al panel.', ['vista' => 'users']);
    if ($sup) $sum('Sistema', 'settings', 'settings', 'Configuración', 'Qué pueden cambiar otras personas, copias y mantenimiento.', ['vista' => 'settings']);
    /* Config 'panel_ocultar' (ids): secciones que no van en el menú porque el sitio ya tiene una propia que cumple lo mismo.
       El módulo sigue instalado y juntando datos (Inicio y Site Control los usan). */
    $ocultar = (array) (cms_config()['panel_ocultar'] ?? []);
    if ($ocultar) $t = array_values(array_filter($t, static fn($x) => !in_array($x['id'], $ocultar, true)));
    /* Los grupos quedan juntos aunque una propia pida un grupo de más arriba (ej. "Clientes"). */
    $orden = [];
    foreach ($t as $x) $orden[$x['grupo']] ??= count($orden);
    usort($t, static fn($a, $b) => $orden[$a['grupo']] <=> $orden[$b['grupo']]);
    return $t;
}

/** Link de una sección, visto desde cualquier página del sitio. */
function cms_marco_link(array $s): string
{
    $cms = cms_marco_url();
    if (!empty($s['vista'])) return $cms . '/#' . $s['id'];
    $h = (string) $s['href'];
    return preg_match('#^(/|https?:)#', $h) ? $h : $cms . '/' . $h;
}

/** Íconos de trazo de un color (los mismos de admin.js). */
function cms_marco_icono(string $id): string
{
    static $i = [
        'inicio' => 'M3 11l9-7 9 7M5 10v10h14V10M10 20v-6h4v6',
        'editor' => 'M4 20h4L19 9l-4-4L4 16v4zM14 6l4 4',
        'paginas' => 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6',
        'marca' => 'M12 3a9 9 0 1 0 0 18c1.5 0 2-1 2-2s-.7-1.3-.7-2.3c0-1 .8-1.7 1.9-1.7H17a4 4 0 0 0 4-4c0-4.4-4-8-9-8zM7.5 12h.01M9.5 7.5h.01M14.5 7.5h.01',
        'estadisticas' => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        'robots' => 'M12 4v3M7 7h10a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2zM9 12h.01M15 12h.01M9 16h6',
        'blog' => 'M5 4h14v16H5zM9 8h6M9 12h6M9 16h4',
        'medios' => 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15.5 9.5h.01',
        'form' => 'M4 6h16v12H4zM4 7l8 6 8-6',
        'variables' => 'M8 4c-2 0-3 1-3 3v2c0 1-1 2-2 2 1 0 2 1 2 2v2c0 2 1 3 3 3M16 4c2 0 3 1 3 3v2c0 1 1 2 2 2-1 0-2 1-2 2v2c0 2-1 3-3 3',
        'metadatos' => 'M20 13l-7 7a2 2 0 0 1-2.8 0L3 12.8V4h8.8l8.2 8.2zM7.5 8.5h.01',
        'propio' => 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
        'modulos' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM16.5 13v7M13 16.5h7',
        'integraciones' => 'M10 14a4 4 0 0 0 6 .4l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-6-.4l-3 3a4 4 0 0 0 5.7 5.7l1-1',
        'mcp' => 'M9 7V3M15 7V3M6 7h12v4a6 6 0 0 1-12 0zM12 17v4',
        'users' => 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM22 19v-1a4 4 0 0 0-3-3.9M16 4.1a3 3 0 0 1 0 5.8',
        'settings' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
    ];
    $d = str_starts_with($id, 'trazo:') ? substr($id, 6) : ($i[$id] ?? $i['propio']);
    return '<svg class="pic" viewBox="0 0 24 24" aria-hidden="true"><path d="' . htmlspecialchars($d, ENT_QUOTES, 'UTF-8') . '"/></svg>';
}

/** Dirección de Site Control (config 'central_url'), sin barra final. */
function cms_central_url(): string
{
    $u = trim((string) (cms_config()['central_url'] ?? ''));
    return preg_match('#^(https://[^\s"\'<>]+|http://127\.0\.0\.1:\d+)$#', $u) ? rtrim($u, '/') : 'https://sites-control.habi.ar';
}

/**
 * Lista de los otros paneles para el selector (Site Control /api/paneles, doc docs/MODULOS.md "Selector de paneles").
 * Se pide de servidor a servidor con un pase firmado con la clave del sitio sobre "paneles." + contenido, y se guarda
 * 6 horas en cms/data/central-paneles.json. Si Site Control no contesta, se usa la última lista (o ninguna) y no se
 * vuelve a probar por 10 minutos. Con una lista guardada se muestra esa y se renueva después de mandar la página;
 * solo la primera vez se espera, 3 segundos como mucho.
 */
function cms_central_paneles(): array
{
    $conf = cms_config();
    $secreto = (string) ($conf['central_secreto'] ?? '');
    $miSitio = (string) ($conf['central_id'] ?? '');
    if (strlen($secreto) < 32 || $miSitio === '') return [];
    $f = cms_data() . '/central-paneles.json';
    $c = cms_read_json($f, []);
    $lista = is_array($c['paneles'] ?? null) ? $c['paneles'] : [];
    $ahora = time();
    if (($c['sitio'] ?? '') === $miSitio && (int) ($c['t'] ?? 0) > $ahora - 6 * 3600) return $lista;
    if ((int) ($c['intento'] ?? 0) > $ahora - 600) return $lista;
    $c['intento'] = $ahora;
    cms_write_json($f, $c);
    $terminar = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : '');
    if ($lista && ($c['sitio'] ?? '') === $miSitio && $terminar !== '') {
        register_shutdown_function(static function () use ($terminar, $f, $miSitio, $secreto, $lista): void {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $terminar();
            cms_central_paneles_pedir($f, $miSitio, $secreto, $lista);
        });
        return $lista;
    }
    return cms_central_paneles_pedir($f, $miSitio, $secreto, $lista);
}

/** Pide la lista a Site Control y la guarda. Si no contesta, devuelve la anterior. */
function cms_central_paneles_pedir(string $f, string $miSitio, string $secreto, array $lista): array
{
    $ahora = time();
    $b64 = static fn(string $x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');
    $contenido = $b64(json_encode(['a' => 'paneles', 'd' => $miSitio, 'x' => $ahora + 60, 'n' => $b64(random_bytes(16))]));
    $pase = $contenido . '.' . $b64(hash_hmac('sha256', 'paneles.' . $contenido, $secreto, true));
    $cuerpo = json_encode(['pase' => $pase]);
    $dir = cms_central_url() . '/api/paneles';
    if (function_exists('curl_init')) {
        $ch = curl_init($dir);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
        $r = curl_exec($ch);
        curl_close($ch);
    } else {
        $r = @file_get_contents($dir, false, stream_context_create(['http' => ['method' => 'POST', 'timeout' => 3,
            'ignore_errors' => true, 'header' => "Content-Type: application/json\r\n", 'content' => $cuerpo]]));
    }
    $j = is_string($r) ? json_decode($r, true) : null;
    if (!is_array($j) || !is_array($j['paneles'] ?? null)) return $lista;
    $lista = [];
    foreach ($j['paneles'] as $p) {
        if (!is_array($p) || !preg_match('/^[A-Za-z0-9_-]{1,60}$/', (string) ($p['id'] ?? ''))) continue;
        $lista[] = ['id' => (string) $p['id'], 'nombre' => mb_substr((string) ($p['nombre'] ?? $p['id']), 0, 60),
            'tipo' => ($p['tipo'] ?? '') === 'tienda' ? 'tienda' : 'simple', 'actual' => ($p['id'] ?? '') === ($j['actual'] ?? null)];
    }
    cms_write_json($f, ['sitio' => $miSitio, 't' => $ahora, 'intento' => $ahora, 'paneles' => $lista]);
    return $lista;
}

/** Botón "Site Control" con la lista de paneles (Site Control primero, después los otros sitios). */
function cms_marco_selector(): string
{
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $url = cms_central_url();
    $ic = static fn(string $d) => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $d . '"/></svg>';
    $h = '<details class="pselector"><summary class="pbtn" title="Ir a Site Control o al panel de otro sitio">'
        . $ic('M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z') . '<span>Site Control</span>'
        . '<svg class="pselector-flecha" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>'
        . '<div class="pselector-lista"><a class="pselector-it principal" href="' . $e($url) . '/">'
        . $ic('M3 12h4l3-8 4 16 3-8h4') . '<span>Site Control<small>Todos los sitios</small></span></a>';
    $paneles = cms_central_paneles();
    if ($paneles) $h .= '<p class="pselector-grupo">Paneles</p>';
    foreach ($paneles as $p) {
        $tipo = $p['tipo'] === 'tienda' ? 'Tienda' : 'Sitio';
        if (!empty($p['actual'])) {
            $h .= '<span class="pselector-it actual"><span>' . $e($p['nombre']) . '<small>Estás acá</small></span></span>';
            continue;
        }
        $h .= '<a class="pselector-it" href="' . $e($url . '/ir/' . rawurlencode($p['id'])) . '"><span>' . $e($p['nombre']) . '<small>' . $tipo . '</small></span></a>';
    }
    return $h . '</div></details>'
        . '<script>document.addEventListener("click",function(e){document.querySelectorAll("details.pselector[open]").forEach(function(d){if(!d.contains(e.target))d.removeAttribute("open")})})</script>';
}

/**
 * Logo del sitio para el encabezado del panel (URL desde la raíz del sitio) o '' si no hay.
 * Sale de config 'logo' (ej. '/assets/img/logo.svg'); si no está, busca los nombres de siempre en la carpeta del sitio.
 * Va sobre fondo blanco: elegir la versión para fondo claro.
 */
function cms_marco_logo(): string
{
    $l = trim((string) (cms_config()['logo'] ?? ''));
    if ($l !== '') return $l;
    $raiz = dirname(__DIR__);
    foreach (['logo.svg', 'logo.png', 'logo.webp', 'assets/logo.svg', 'assets/logo.png', 'assets/img/logo.svg', 'assets/img/logo.png', 'img/logo.svg', 'img/logo.png', 'images/logo.svg', 'images/logo.png'] as $f) {
        if (is_file($raiz . '/' . $f)) return '/' . $f;
    }
    return '';
}

/** Encabezado del panel (el mismo arriba del editor y de toda pantalla). */
function cms_marco_cabecera(array $user, string $csrf, string $cms = '.', ?bool $central = null): string
{
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $central ??= !empty($_SESSION['desde_central']) || !empty(cms_users()[$_SESSION['user'] ?? '']['central']);
    $logo = cms_marco_logo();
    $marca = $logo !== ''
        ? '<a class="pcab-logo" href="/" target="_blank" rel="noopener" title="Ver el sitio"><img src="' . $e($logo) . '" alt="' . $e(cms_config()['site_name']) . '"></a>'
        : '<span class="pcab-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4zM4 9h16M9 9v10"/></svg></span>';
    $h = '<header class="pcab"><div class="pcab-titulo">' . $marca . '<div>'
        . '<h1 title="' . $e(cms_config()['site_name']) . '">' . $e(cms_config()['site_name']) . '</h1><p>Panel de administración · ' . $e($user['username'] ?? '')
        . (($user['role'] ?? '') === 'super' ? ' (dueño)' : '') . '</p></div></div><div class="pcab-acciones">';
    /* categorías del menú: al abrir una se cierran las otras.
       menú plegado: queda igual en todas las secciones de este navegador (el botón está arriba del menú) */
    $h = '<script>(function(d){try{if(localStorage.getItem("cmsMenu")==="plegado")d.classList.add("menu-plegado")}catch(e){}'
        . 'document.addEventListener("click",function(e){if(!e.target.closest)return;var g=e.target.closest(".pmenu .pgrupo");'
        . 'if(g){var ab=g.getAttribute("aria-expanded")==="true";g.parentNode.querySelectorAll(".pgrupo").forEach(function(x){x.setAttribute("aria-expanded",String(x===g&&!ab))});return}'
        . 'var b=e.target.closest(".pplegar");if(!b)return;'
        . 'var p=d.classList.toggle("menu-plegado");b.setAttribute("aria-expanded",String(!p));'
        . 'try{localStorage.setItem("cmsMenu",p?"plegado":"")}catch(e){}})})(document.documentElement)</script>' . $h;
    if ($central) $h .= cms_marco_selector();
    $h .= '<a class="pbtn" href="/" target="_blank" rel="noopener" title="Ver el sitio en otra pestaña">Ver sitio</a>'
        . '<form method="post" action="' . $e($cms) . '/"><input type="hidden" name="csrf" value="' . $e($csrf) . '"><button class="pbtn salir" name="action" value="logout">Cerrar sesión</button></form>'
        . '</div></header>';
    return $h;
}

/** Menú de la izquierda, ya armado (para las pantallas con marco; el panel lo arma igual en admin.js). */
function cms_marco_menu(array $user, string $activo): string
{
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $secs = cms_panel_secciones($user);
    $act = '';
    $abierto = $secs ? reset($secs)['grupo'] : ''; /* arranca abierta la categoría de la pantalla en la que se está */
    foreach ($secs as $s) if ($s['id'] === $activo) { $act = $s['titulo']; $abierto = $s['grupo']; }
    /* en el celular el menú es un botón que lo despliega (en la compu el botón no se ve) */
    $h = '<nav class="pmenu" aria-label="Secciones del panel"><button type="button" class="pmenu-boton" aria-expanded="false" onclick="var n=this.parentNode;n.classList.toggle(\'abierto\');this.setAttribute(\'aria-expanded\',n.classList.contains(\'abierto\'))">'
        . '<svg class="pic" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg><span>Menú</span><span class="pmb-act">' . $e($act) . '</span>'
        . '<svg class="pic pmb-fle" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg></button>'
        . '<button type="button" class="pplegar" title="Plegar o desplegar el menú"><svg class="pic" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 6l-6 6 6 6M19 6l-6 6 6 6"/></svg><span>Plegar menú</span></button>';
    $grupo = null;
    foreach ($secs as $s) {
        if ($s['grupo'] !== $grupo) { if ($grupo !== null) $h .= '</ul>'; $grupo = $s['grupo']; $h .= '<button type="button" class="pgrupo" aria-expanded="' . ($grupo === $abierto ? 'true' : 'false') . '"><span>' . $e($grupo) . '</span><svg class="pic" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button><ul>'; }
        $on = $s['id'] === $activo;
        $h .= '<li><a class="pnav-it' . ($on ? ' on' : '') . '"' . ($on ? ' aria-current="page"' : '') . ' data-id="' . $e($s['id']) . '" href="' . $e(cms_marco_link($s)) . '" title="' . $e($s['titulo'] . ': ' . $s['desc']) . '">'
            . cms_marco_icono($s['ic']) . '<span>' . $e($s['titulo']) . '</span></a></li>';
    }
    return $h . ($grupo !== null ? '</ul>' : '') . '</nav>';
}

/**
 * Encierra el CSS de una pantalla en su sección: cada regla vale solo adentro de ".pmarco-cont", y lo que la pantalla
 * le ponía a html/body/:root pasa a la sección. Usa CSS anidado (todos los navegadores de 2023 en adelante).
 */
function cms_marco_css_encerrado(string $css): string
{
    $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
    /* @import y @charset no pueden ir adentro de otra regla */
    $afuera = '';
    $css = (string) preg_replace_callback('#@(import|charset)[^;]+;#i', static function ($m) use (&$afuera) { $afuera .= $m[0] . "\n"; return ''; }, $css);
    /* @keyframes y @font-face tampoco valen anidados: quedan afuera, iguales */
    $css = (string) preg_replace_callback('/@(?:-webkit-)?keyframes[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}|@font-face\s*\{[^{}]*\}/i', static function ($m) use (&$afuera) { $afuera .= $m[0] . "\n"; return ''; }, $css);
    /* html, body y :root (solos o con clase) pasan a ser la sección misma */
    $nuevo = preg_replace('/(^|[\s,{}>+~(])(?::root|html|body)(?=[\s,{.:\[#>+~)]|$)/', '$1&', $css);
    if (is_string($nuevo)) $css = $nuevo;
    return $afuera . '.pmarco-cont{' . $css . '}';
}

/** Arma la página con el marco alrededor de lo que imprimió la pantalla. */
function cms_marco_armar(string $html, string $titulo, string $activo, array $user, array $o = []): string
{
    $e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    if (!preg_match('#<body\b([^>]*)>(.*)</body>#is', $html, $b)) return $html; /* no es una página completa: se deja igual */
    $head = preg_match('#<head\b[^>]*>(.*?)</head>#is', $html, $m) ? $m[1] : '';
    $clase = preg_match('#\bclass\s*=\s*"([^"]*)"#i', $b[1], $c) ? ' ' . $c[1] : '';
    $estilos = '';
    $scripts = '';
    $dir = dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    /* Estilos de la pantalla: los <style> y las hojas propias (mismo sitio) se encierran; las de afuera (fuentes) quedan. */
    preg_match_all('#<style\b[^>]*>(.*?)</style>|<link\b[^>]*rel=["\']?stylesheet[^>]*>#is', $head, $ss, PREG_SET_ORDER);
    foreach ($ss as $s) {
        if (isset($s[1]) && $s[1] !== '') { $estilos .= cms_marco_css_encerrado($s[1]) . "\n"; continue; }
        if (!preg_match('#href=["\']([^"\']+)#i', $s[0], $hr)) continue;
        $url = html_entity_decode($hr[1]);
        if (preg_match('#^(https?:)?//#i', $url)) { $estilos .= '</style>' . $s[0] . '<style>'; continue; }
        $arch = $dir . '/' . preg_replace('#[?\#].*$#', '', $url);
        if ($url[0] !== '/' && is_file($arch) && str_ends_with($arch, '.css')) $estilos .= cms_marco_css_encerrado((string) file_get_contents($arch)) . "\n";
        else $estilos .= '</style>' . $s[0] . '<style>';
    }
    /* Scripts del <head> (los del cuerpo ya vienen en su lugar) */
    preg_match_all('#<script\b.*?</script>#is', $head, $sc);
    $scripts = implode("\n", $sc[0] ?? []);
    $cms = cms_marco_url();
    $ocultar = $o['ocultar'] ?? '';
    return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . $e($titulo) . ' · ' . $e(cms_config()['site_name']) . '</title>'
        . '<link rel="stylesheet" href="' . $e($cms) . '/assets/admin.css?v=' . @filemtime(__DIR__ . '/assets/admin.css') . '">'
        . '<style>' . $estilos . ($ocultar !== '' ? '.pmarco-cont :is(' . $ocultar . '){display:none!important}' : '') . '</style>' . $scripts . '</head>'
        . '<body><div id="app" class="panel pmarco">' . cms_marco_cabecera($user, (string) ($o['csrf'] ?? ''), $cms, !empty($o['central']))
        . '<div class="pcuerpo">' . cms_marco_menu($user, $activo)
        . '<section class="psec" aria-label="' . $e($titulo) . '"><div class="pmarco-cont' . $e($clase) . '">' . $b[2] . '</div></section></div></div>'
        . '<script src="' . $e($cms) . '/assets/movil.js?v=' . @filemtime(__DIR__ . '/assets/movil.js') . '"></script>'
        . '<script src="' . $e($cms) . '/assets/notas-sistema.js?v=' . @filemtime(__DIR__ . '/assets/notas-sistema.js') . '"></script></body></html>';
}

/**
 * Quién entró al panel (usuario, csrf y si vino desde Site Control). Si la pantalla ya abrió su propia sesión
 * (ej. el panel propio de Tasador), lee la del panel sin tocar la suya.
 */
function cms_marco_quien(): ?array
{
    $leer = static function (): ?array {
        $n = (string) ($_SESSION['user'] ?? '');
        $u = $n !== '' ? (cms_users()[$n] ?? null) : null;
        if (!$u) return null;
        return ['user' => ['username' => $n, 'role' => $u['role']], 'csrf' => (string) ($_SESSION['csrf'] ?? ''),
            'central' => !empty($_SESSION['desde_central']) || !empty($u['central'])];
    };
    if (session_status() !== PHP_SESSION_ACTIVE || session_name() === 'cmshtml') { cms_session(); return $leer(); }
    $cid = (string) ($_COOKIE['cmshtml'] ?? '');
    if (!preg_match('/^[A-Za-z0-9,-]{16,128}$/', $cid)) return null;
    $nombre = session_name();
    $id = session_id();
    $guardada = $_SESSION;
    $r = null;
    try {
        session_write_close();
        session_name('cmshtml');
        session_id($cid);
        session_start(['read_and_close' => true]);
        $r = $leer();
    } catch (Throwable $e) {
        $r = null;
    } finally {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        session_name($nombre);
        session_id($id);
        session_start();
        if ($_SESSION === []) $_SESSION = $guardada;
    }
    return $r;
}

/**
 * Llamar al principio de la pantalla, antes de imprimir nada. Si la persona entró al panel, lo que se imprima sale
 * adentro del marco común; si no (o si la pantalla manda un archivo o un JSON), sale como siempre.
 * $o['ocultar']: selectores CSS de lo que sobra adentro del marco (ej. el encabezado propio de la pantalla).
 */
function cms_marco_envolver(string $titulo, string $activo, array $o = []): void
{
    if (PHP_SAPI === 'cli' || !empty($GLOBALS['cms_marco_activo'])) return;
    $q = cms_marco_quien();
    if (!$q) return;
    $user = $q['user'];
    $o += ['csrf' => $q['csrf'], 'central' => $q['central']];
    $GLOBALS['cms_marco_activo'] = true;
    ob_start(static function (string $html) use ($titulo, $activo, $user, $o): string {
        foreach (headers_list() as $hd) {
            if (stripos($hd, 'content-type:') === 0 && stripos($hd, 'text/html') === false) return $html; /* JSON, CSV, imagen… */
            if (stripos($hd, 'location:') === 0) return $html;
        }
        try { return cms_marco_armar($html, $titulo, $activo, $user, $o); } catch (Throwable $e) { return $html; }
    });
}
