<?php
declare(strict_types=1);
/**
 * Lo que una IA puede hacer en el sitio. Cada herramienta usa la MISMA acción de api.php que el botón del panel (mismas
 * validaciones, mismas copias de seguridad), o una función propia ('directo') si el panel no la tiene.
 *
 *   tipo: lectura (solo mira) · cambio (modifica, se puede volver atrás) · delicada (borra o saca del sitio: pide confirmar)
 *   armar:   fn($args) => pedido para api.php        resumir: fn($datos, $args) => lo que se le contesta a la IA
 *   cuidado: fn($args) => motivo por el que ESTE pedido es delicado, o ''
 *
 * REGLA: toda acción nueva del panel se suma acá en el mismo cambio. Quedan afuera a propósito, solo en el panel:
 * usuarios y permisos, claves (SMTP, Google, Bing), código que se inserta en el sitio, actualizar el CMS y este módulo.
 */
require_once __DIR__ . '/conexiones.php';

class CmsMcpAviso extends RuntimeException {}

function cms_mcp_txt(string $d, array $mas = []): array { return ['type' => 'string', 'description' => $d] + $mas; }
function cms_mcp_num(string $d, int $min, int $max): array { return ['type' => 'integer', 'description' => $d, 'minimum' => $min, 'maximum' => $max]; }
function cms_mcp_si(string $d): array { return ['type' => 'boolean', 'description' => $d]; }

function cms_mcp_herramientas(): array
{
    $pag = cms_mcp_txt('Id de la página, como lo da paginas_listar (ej. "index.php" o "nosotros/index.html").');
    $slug = cms_mcp_txt('Dirección de la nota (slug), como la da notas_listar.');
    $foto = cms_mcp_txt('Ruta de la foto, como la da fotos_listar (ej. "cms/uploads/foto.jpg").');
    $nueva = fn(array $d, array $a) => ['pagina' => $d['page'], 'url' => cms_mcp_url_pagina((string) $d['page'])];
    $t = [];

    $t['sitio_ver'] = ['titulo' => 'Ver el sitio', 'tipo' => 'lectura', 'desc' => 'Qué sitio es, su dirección, qué módulos tiene y cuántas páginas y notas hay. Empezá por acá.', 'directo' => 'cms_mcp_sitio'];

    /* ── páginas ── */
    $t['paginas_listar'] = ['titulo' => 'Listar páginas', 'tipo' => 'lectura', 'grupo' => 'paginas', 'desc' => 'Todas las páginas del sitio con su id, título, dirección y si están en borrador.', 'directo' => 'cms_mcp_paginas'];
    $t['pagina_ver'] = ['titulo' => 'Ver una página', 'tipo' => 'lectura', 'grupo' => 'paginas',
        'desc' => 'Las partes de una página (textos, enlaces, fotos) con su número de parte y lo que dicen hoy. Las partes que empiezan con "g-" son comunes (menú, pie): cambiarlas cambia todas las páginas.',
        'args' => ['pagina' => $pag, 'buscar' => cms_mcp_txt('Trae solo las partes que contienen este texto.'), 'bloques' => cms_mcp_si('true = suma los bloques y secciones (para cambiar fondos y espacios, u ordenar secciones).'), 'desde' => cms_mcp_num('Para seguir una lista larga: desde qué parte.', 0, 100000)],
        'req' => ['pagina'], 'directo' => 'cms_mcp_pagina_ver'];
    $t['pagina_editar'] = ['titulo' => 'Editar y publicar una página', 'tipo' => 'cambio', 'grupo' => 'paginas',
        'desc' => 'Cambia partes de una página y la publica en el momento. Mandá solo lo que cambia. Primero pagina_ver para saber los números de parte. El texto es simple: si la parte dice "con_formato", cambiar el texto borra sus negritas y enlaces de adentro.',
        'args' => ['pagina' => $pag, 'cambios' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'description' => 'Una entrada por parte.', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['parte', 'valores'], 'properties' => [
            'parte' => cms_mcp_txt('Número de parte (ej. "2.0.1").'),
            'valores' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Qué cambia. Lo más común: texto, enlace, imagen, alt (descripción de la foto), color ("#112233"), fondo, tamano_letra (número, px), alineacion (left/center/right), visible (true/false). '
                . 'null = volver a como era. Para ordenar, sacar o duplicar secciones: _items con la lista completa que da pagina_ver en "listas" (cada una {src, id}; una copia lleva el mismo src y un id nuevo de letras y números).'],
        ]]]], 'req' => ['pagina', 'cambios'], 'armar' => 'cms_mcp_pagina_editar',
        'resumir' => fn($d, $a) => ['publicado' => true, 'url' => cms_mcp_url_pagina($a['pagina']), 'otras_paginas_actualizadas' => $d['others'] ?? 0]];
    $t['pagina_crear'] = ['titulo' => 'Crear una página', 'tipo' => 'cambio', 'grupo' => 'paginas',
        'desc' => 'Página nueva copiando el diseño de otra. Queda en borrador salvo que publicar sea true. Solo en sitios en HTML: las páginas PHP no se copian.',
        'args' => ['copiar_de' => $pag, 'titulo' => cms_mcp_txt('Título de la página nueva.'), 'direccion' => cms_mcp_txt('Dirección (ej. "servicios/mudanzas"). Si falta, sale del título.'), 'publicar' => cms_mcp_si('true = sale publicada.')],
        'req' => ['copiar_de', 'titulo'], 'armar' => function (array $a): array {
            if (!empty(cms_pages()[$a['copiar_de']]['php'])) throw new InvalidArgumentException('Esa página es PHP y no se puede copiar desde el panel');
            return ['action' => 'create_page', 'from' => $a['copiar_de'], 'title' => $a['titulo'], 'slug' => $a['direccion'] ?? '', 'draft' => empty($a['publicar'])];
        }, 'resumir' => $nueva];
    $t['pagina_estado'] = ['titulo' => 'Publicar o pasar a borrador', 'tipo' => 'cambio', 'grupo' => 'paginas', 'desc' => 'Publica una página que estaba en borrador, o la saca del sitio (borrador).',
        'args' => ['pagina' => $pag, 'estado' => ['type' => 'string', 'enum' => ['publicada', 'borrador'], 'description' => 'Cómo queda.']], 'req' => ['pagina', 'estado'],
        'cuidado' => fn($a) => $a['estado'] === 'borrador' ? 'La página deja de verse en el sitio y Google la pierde.' : '',
        'armar' => fn($a) => ['action' => 'set_status', 'page' => $a['pagina'], 'status' => $a['estado'] === 'borrador' ? 'draft' : 'active'], 'resumir' => fn($d, $a) => ['pagina' => $a['pagina'], 'estado' => $a['estado']]];
    $t['pagina_borrar'] = ['titulo' => 'Borrar una página', 'tipo' => 'delicada', 'grupo' => 'paginas', 'desc' => 'Borra una página del sitio. Queda una copia de seguridad en el servidor.', 'args' => ['pagina' => $pag], 'req' => ['pagina'],
        'armar' => fn($a) => ['action' => 'delete_page', 'page' => $a['pagina']], 'resumir' => fn($d, $a) => ['borrada' => $a['pagina']]];
    $t['bloques_ver'] = ['titulo' => 'Ver bloques para agregar', 'tipo' => 'lectura', 'grupo' => 'paginas', 'desc' => 'Bloques listos (slider, galería, texto…) y secciones de otras páginas que se pueden copiar.', 'armar' => fn($a) => ['action' => 'library']];
    $t['bloque_agregar'] = ['titulo' => 'Agregar un bloque', 'tipo' => 'cambio', 'grupo' => 'paginas', 'desc' => 'Agrega a una página un bloque listo, o una copia de una sección de otra página. Después se le cambian los textos con pagina_editar.',
        'args' => ['pagina' => $pag, 'bloque' => cms_mcp_txt('Id del bloque listo, de bloques_ver (widgets).'), 'copiar_pagina' => cms_mcp_txt('O bien: página de la que se copia la sección (site → page).'), 'copiar_parte' => cms_mcp_txt('Y qué sección (site → k).'),
            'despues_de' => cms_mcp_num('Después de qué sección va, contando desde 0. Si falta, al final.', 0, 500)], 'req' => ['pagina'],
        'armar' => fn($a) => ['action' => 'insert_block', 'page' => $a['pagina'], 'widget' => $a['bloque'] ?? '', 'src_page' => $a['copiar_pagina'] ?? '', 'src_k' => $a['copiar_parte'] ?? '', 'after' => $a['despues_de'] ?? null],
        'resumir' => fn($d, $a) => ['parte_nueva' => $d['k'] ?? '', 'url' => cms_mcp_url_pagina($a['pagina'])]];
    $t['comunes_ver'] = ['titulo' => 'Ver menú, pie y partes comunes', 'tipo' => 'lectura', 'grupo' => 'paginas', 'desc' => 'Las partes que se repiten (encabezado, menú, pie) y en qué páginas se ven.', 'armar' => fn($a) => ['action' => 'modules']];
    $t['comunes_mostrar'] = ['titulo' => 'Mostrar u ocultar una parte común', 'tipo' => 'cambio', 'grupo' => 'paginas', 'desc' => 'Elige en qué páginas se ve el menú, el pie u otra parte común.',
        'args' => ['id' => cms_mcp_txt('Id de la parte común, de comunes_ver.'), 'paginas' => ['type' => 'object', 'additionalProperties' => ['type' => 'boolean'], 'description' => 'Id de página → true (se ve) o false (oculta). Solo las que cambian.']], 'req' => ['id', 'paginas'],
        'armar' => fn($a) => ['action' => 'module_pages', 'id' => $a['id'], 'pages' => $a['paginas']], 'resumir' => fn($d, $a) => ['paginas_cambiadas' => $d['changed'] ?? 0]];
    $t['paginas_buscar'] = ['titulo' => 'Buscar páginas nuevas', 'tipo' => 'cambio', 'grupo' => 'editor', 'desc' => 'Revisa el sitio y suma al panel las páginas nuevas o que cambiaron por fuera. No cambia lo que ve la gente.',
        'armar' => fn($a) => ['action' => 'scan'], 'resumir' => fn($d, $a) => $d['report'] ?? []];

    /* ── metadatos ── */
    $meta = ['title' => cms_mcp_txt('Título para Google (ideal hasta 60 letras).'), 'description' => cms_mcp_txt('Descripción para Google (ideal hasta 160 letras).'),
        'og_title' => cms_mcp_txt('Título al compartir.'), 'og_description' => cms_mcp_txt('Texto al compartir.'), 'og_image' => cms_mcp_txt('Foto al compartir (dirección https).')];
    $t['metadatos_ver'] = ['titulo' => 'Ver metadatos', 'tipo' => 'lectura', 'grupo' => 'paginas', 'desc' => 'Con qué título, descripción y foto salen las páginas en Google y al compartir. Sin página trae todas y lo general.', 'args' => ['pagina' => $pag],
        'armar' => fn($a) => ($a['pagina'] ?? '') !== '' ? ['action' => 'meta', 'page' => $a['pagina']] : ['action' => 'meta_todo']];
    $t['metadatos_guardar'] = ['titulo' => 'Cambiar metadatos de una página', 'tipo' => 'cambio', 'grupo' => 'paginas', 'desc' => 'Cambia título, descripción o foto para Google y redes. Mandá solo lo que cambia; "" = volver a lo que dice el sitio.',
        'args' => ['pagina' => $pag] + $meta, 'req' => ['pagina'], 'armar' => function (array $a): array {
            cms_mcp_pagina_ok($a['pagina']);
            return ['action' => 'save_meta', 'page' => $a['pagina'], 'meta' => array_diff_key($a, ['pagina' => 1]) + cms_meta($a['pagina'])];
        }, 'resumir' => fn($d, $a) => ['queda' => $d['final'] ?? null, 'url' => $d['url'] ?? '']];
    $t['metadatos_generales_guardar'] = ['titulo' => 'Cambiar metadatos generales', 'tipo' => 'cambio', 'grupo' => 'paginas', 'desc' => 'Lo que vale para TODAS las páginas: qué se suma al título y a la descripción, la foto al compartir y el nombre del sitio. Afecta cómo sale todo el sitio en Google. Mandá solo lo que cambia.',
        'args' => ['title' => $meta['title'], 'description' => $meta['description'], 'og_image' => $meta['og_image'], 'site_name' => cms_mcp_txt('Nombre del sitio al compartir.')],
        'cuidado' => fn($a) => 'Cambia cómo salen todas las páginas en Google y al compartir.',
        'armar' => fn($a) => ['action' => 'save_meta_general', 'meta' => $a + cms_meta('*')], 'resumir' => fn($d, $a) => ['general' => $d['general'] ?? null, 'paginas_cambiadas' => $d['cambiaron'] ?? 0]];

    /* ── blog ── */
    $t['notas_listar'] = ['titulo' => 'Listar notas del blog', 'tipo' => 'lectura', 'modulo' => 'blog', 'desc' => 'Notas del blog, la más nueva primero, sin el texto.',
        'args' => ['buscar' => cms_mcp_txt('Filtra por palabra en título, resumen o etiquetas.'), 'estado' => ['type' => 'string', 'enum' => ['publicada', 'borrador'], 'description' => 'Solo esas.']], 'armar' => fn($a) => ['action' => 'blog_lista'], 'resumir' => 'cms_mcp_notas'];
    $t['nota_ver'] = ['titulo' => 'Leer una nota', 'tipo' => 'lectura', 'modulo' => 'blog', 'desc' => 'Una nota completa, con su texto en HTML.', 'args' => ['nota' => $slug], 'req' => ['nota'], 'armar' => fn($a) => ['action' => 'blog_nota', 'slug' => $a['nota']]];
    $t['nota_guardar'] = ['titulo' => 'Escribir o cambiar una nota', 'tipo' => 'cambio', 'modulo' => 'blog',
        'desc' => 'Crea una nota (sin "nota") o cambia una que ya existe (con "nota"). Mandá solo lo que cambia. Una nota nueva queda en borrador salvo que estado sea "publicada". Para retoques chicos usá reemplazos en vez de mandar todo el texto. Cada cambio guarda la versión anterior.',
        'args' => ['nota' => $slug, 'titulo' => cms_mcp_txt('Título.'), 'contenido' => cms_mcp_txt('Texto completo en HTML simple (p, h2, h3, ul, ol, a, strong, img, blockquote, table).'),
            'reemplazos' => ['type' => 'array', 'maxItems' => 50, 'description' => 'Cambios puntuales en el texto de una nota que ya existe. "buscar" tiene que aparecer una sola vez.', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['buscar', 'poner'], 'properties' => ['buscar' => cms_mcp_txt('Texto exacto, tal como está en el HTML.'), 'poner' => cms_mcp_txt('Con qué se cambia.')]]],
            'resumen' => cms_mcp_txt('Resumen corto (sale en el listado y en Google).'), 'etiquetas' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Etiquetas (reemplazan a las que tenía).'],
            'foto' => cms_mcp_txt('Foto principal: ruta de fotos_listar. "" = sin foto.'), 'foto_descripcion' => cms_mcp_txt('Descripción de la foto.'), 'fecha' => cms_mcp_txt('Fecha AAAA-MM-DD.'), 'titulo_google' => cms_mcp_txt('Título para Google, si es distinto.'),
            'estado' => ['type' => 'string', 'enum' => ['publicada', 'borrador'], 'description' => 'Cómo queda.'], 'direccion' => cms_mcp_txt('Dirección (slug). En una nota ya publicada, cambiarla rompe los enlaces y lo ganado en Google.'),
            'modificada' => cms_mcp_txt('El dato "modified" que trajo nota_ver: si otra persona la cambió después, no se pisa.')],
        'cuidado' => 'cms_mcp_nota_cuidado', 'armar' => 'cms_mcp_nota_guardar', 'resumir' => fn($d, $a) => ['nota' => $d['slug'], 'url' => cms_mcp_origen() . $d['url'], 'estado' => $d['nota']['status'] === 'draft' ? 'borrador' : 'publicada', 'modified' => $d['nota']['modified']]];
    $t['nota_versiones'] = ['titulo' => 'Versiones anteriores de una nota', 'tipo' => 'lectura', 'modulo' => 'blog', 'desc' => 'Lista las versiones guardadas de una nota o, con "version", trae esa versión para volver atrás con nota_guardar.', 'args' => ['nota' => $slug, 'version' => cms_mcp_txt('Cuál leer.')], 'req' => ['nota'],
        'armar' => fn($a) => ($a['version'] ?? '') !== '' ? ['action' => 'blog_version', 'slug' => $a['nota'], 'version' => $a['version']] : ['action' => 'blog_versiones', 'slug' => $a['nota']]];
    $t['nota_borrar'] = ['titulo' => 'Borrar una nota', 'tipo' => 'delicada', 'modulo' => 'blog', 'desc' => 'Saca una nota del blog. Queda una copia de seguridad en el servidor.', 'args' => ['nota' => $slug], 'req' => ['nota'],
        'armar' => fn($a) => ['action' => 'blog_borrar', 'slug' => $a['nota']], 'resumir' => fn($d, $a) => ['borrada' => $a['nota']]];

    /* ── fotos ── */
    $t['fotos_listar'] = ['titulo' => 'Ver las fotos', 'tipo' => 'lectura', 'desc' => 'Fotos del sitio (hasta 60 por vez), las más nuevas primero.', 'args' => ['buscar' => cms_mcp_txt('Palabra en el nombre, título o descripción.'), 'desde' => cms_mcp_num('Para seguir la lista.', 0, 100000)],
        'armar' => fn($a) => ['action' => 'medios_lista'], 'resumir' => 'cms_mcp_fotos'];
    $t['foto_subir'] = ['titulo' => 'Subir una foto desde un enlace', 'tipo' => 'cambio', 'desc' => 'Baja una imagen JPG, PNG, GIF o WEBP (hasta 8 MB) de un enlace https público y la guarda en la biblioteca.',
        'args' => ['enlace' => cms_mcp_txt('Dirección https de la imagen.'), 'nombre' => cms_mcp_txt('Nombre del archivo, con palabras que digan qué es.'), 'descripcion' => cms_mcp_txt('Qué se ve en la foto (para Google y personas ciegas).')], 'req' => ['enlace'], 'directo' => 'cms_mcp_foto_subir'];
    $t['foto_describir'] = ['titulo' => 'Describir una foto', 'tipo' => 'cambio', 'desc' => 'Guarda la descripción y el título de una foto en la biblioteca.', 'args' => ['foto' => $foto, 'descripcion' => cms_mcp_txt('Qué se ve.'), 'titulo' => cms_mcp_txt('Título.')], 'req' => ['foto'],
        'armar' => function (array $a): array {
            require_once dirname(__DIR__, 2) . '/medios.php';
            $m = cms_medio($a['foto']) ?? [];
            return ['action' => 'medio_guardar', 'ruta' => $a['foto'], 'alt' => $a['descripcion'] ?? $m['alt'] ?? '', 'titulo' => $a['titulo'] ?? $m['titulo'] ?? ''];
        }];
    $t['foto_usos'] = ['titulo' => 'Dónde se usa una foto', 'tipo' => 'lectura', 'desc' => 'En qué notas y páginas está una foto. Miralo antes de borrarla.', 'args' => ['foto' => $foto], 'req' => ['foto'], 'armar' => fn($a) => ['action' => 'medio_usos', 'ruta' => $a['foto']]];
    $t['foto_borrar'] = ['titulo' => 'Borrar una foto', 'tipo' => 'delicada', 'desc' => 'Borra una foto subida. Se puede recuperar con foto_recuperar.', 'args' => ['foto' => $foto], 'req' => ['foto'], 'armar' => fn($a) => ['action' => 'medio_borrar', 'ruta' => $a['foto']], 'resumir' => fn($d, $a) => ['borrada' => $a['foto']]];
    $t['foto_recuperar'] = ['titulo' => 'Recuperar una foto borrada', 'tipo' => 'cambio', 'desc' => 'Vuelve a poner una foto que se había borrado.', 'args' => ['foto' => $foto], 'req' => ['foto'], 'armar' => fn($a) => ['action' => 'medio_restaurar', 'ruta' => $a['foto']]];

    /* ── variables ── */
    $t['variables_ver'] = ['titulo' => 'Ver variables', 'tipo' => 'lectura', 'modulo' => 'variables', 'desc' => 'Datos que se repiten en el sitio ({{precio}}, {{telefono}}…), su valor y dónde se usan.', 'armar' => fn($a) => ['action' => 'variables_get']];
    $t['variables_guardar'] = ['titulo' => 'Cambiar variables', 'tipo' => 'cambio', 'modulo' => 'variables', 'desc' => 'Crea o cambia variables y vuelve a publicar las páginas. Las que no se nombran quedan igual.',
        'args' => ['variables' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'description' => 'Las que cambian.', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['nombre'], 'properties' => ['nombre' => cms_mcp_txt('Nombre sin llaves.'), 'valor' => cms_mcp_txt('Valor nuevo.'), 'nota' => cms_mcp_txt('Para qué es.'), 'quitar' => cms_mcp_si('true = borrarla.')]]]], 'req' => ['variables'],
        'cuidado' => fn($a) => array_filter($a['variables'], fn($v) => !empty($v['quitar'])) ? 'Las páginas que usan esa variable van a mostrar su nombre entre llaves.' : '',
        'armar' => 'cms_mcp_variables', 'resumir' => fn($d, $a) => ['variables' => $d['variables'] ?? [], 'paginas_publicadas' => $d['republicadas'] ?? 0]];

    /* ── contacto, estadísticas, robots ── */
    $t['formulario_ver'] = ['titulo' => 'Ver el formulario de contacto', 'tipo' => 'lectura', 'modulo' => 'formularios', 'desc' => 'A quién llegan los mensajes y desde qué casilla salen. Los últimos mensajes solo se ven si la conexión tiene ese permiso.', 'armar' => fn($a) => ['action' => 'form_get'], 'resumir' => 'cms_mcp_formulario'];
    $dias = ['dias' => cms_mcp_num('Cuántos días para atrás (30 si falta).', 1, 400)];
    $t['estadisticas_ver'] = ['titulo' => 'Ver estadísticas', 'tipo' => 'lectura', 'modulo' => 'estadisticas', 'desc' => 'Personas, páginas más vistas, de dónde vienen, dispositivos y contactos.', 'args' => $dias, 'armar' => fn($a) => ['action' => 'modulo_resumen', 'id' => 'estadisticas', 'dias' => $a['dias'] ?? 30]];
    $t['robots_ver'] = ['titulo' => 'Ver robots de buscadores e IA', 'tipo' => 'lectura', 'modulo' => 'robots', 'desc' => 'Qué robots de Google, Bing y las IA leyeron el sitio, qué páginas y qué errores encontraron.', 'args' => $dias, 'armar' => fn($a) => ['action' => 'modulo_resumen', 'id' => 'robots', 'dias' => $a['dias'] ?? 30]];
    $t['robots_archivos_ver'] = ['titulo' => 'Ver robots.txt, sitemap y llms.txt', 'tipo' => 'lectura', 'modulo' => 'robots', 'desc' => 'Cómo están armados los archivos para buscadores e IA.', 'armar' => fn($a) => ['action' => 'robots_archivos']];
    $t['robots_archivos_guardar'] = ['titulo' => 'Cambiar robots.txt, sitemap y llms.txt', 'tipo' => 'delicada', 'modulo' => 'robots', 'desc' => 'Cambia los archivos para buscadores e IA. Bloquear una carpeta la puede sacar de Google. Mandá solo lo que cambia.',
        'args' => ['nombre' => cms_mcp_txt('Nombre del sitio en llms.txt.'), 'presentacion' => cms_mcp_txt('Qué es el sitio, en una o dos líneas.'), 'datos' => cms_mcp_txt('Datos clave, uno por renglón.'),
            'bloquear' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Carpetas que los robots no leen (lista completa).'], 'excluir' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Páginas fuera del sitemap (lista completa).'],
            'entrenar_ia' => cms_mcp_si('Dejar que las IA aprendan del sitio.'), 'indexnow' => cms_mcp_si('Avisar a Bing al publicar.')],
        'armar' => fn($a) => ['action' => 'robots_archivos', 'ajustes' => $a]];
    $t['bitacora_ver'] = ['titulo' => 'Ver la bitácora', 'tipo' => 'lectura', 'modulo' => 'robots', 'desc' => 'Cambios anotados del sitio, para comparar el antes y el después en buscadores.', 'directo' => fn($a, $c) => array_slice(cms_mcp_bitacora(), 0, 100)];
    $t['bitacora_anotar'] = ['titulo' => 'Anotar en la bitácora', 'tipo' => 'cambio', 'modulo' => 'robots', 'desc' => 'Anota un cambio hecho en el sitio, para medir después si mejoró.',
        'args' => ['titulo' => cms_mcp_txt('Qué se cambió.'), 'detalle' => cms_mcp_txt('Detalle.'), 'pagina' => cms_mcp_txt('Dirección de la página (ej. "/honorarios").'), 'fecha' => cms_mcp_txt('AAAA-MM-DD (hoy si falta).')], 'req' => ['titulo'], 'directo' => 'cms_mcp_bitacora_anotar'];

    /* ── módulos ── */
    $t['modulos_ver'] = ['titulo' => 'Ver módulos', 'tipo' => 'lectura', 'desc' => 'Qué funciones tiene instaladas el sitio y cuáles se pueden sumar.', 'armar' => fn($a) => ['action' => 'modulos_lista']];
    $t['modulo_cambiar'] = ['titulo' => 'Instalar o desinstalar un módulo', 'tipo' => 'delicada', 'desc' => 'Suma o saca una función del sitio. Desinstalar saca sus datos (queda una copia).', 'args' => ['modulo' => cms_mcp_txt('Id del módulo, de modulos_ver.'), 'instalar' => cms_mcp_si('true = instalar, false = desinstalar.')], 'req' => ['modulo', 'instalar'],
        'armar' => function (array $a): array {
            if ($a['modulo'] === 'mcp') throw new InvalidArgumentException('Este módulo se maneja solo desde el panel');
            return ['action' => 'modulo_cambiar', 'id' => $a['modulo'], 'instalar' => $a['instalar']];
        }];

    $editor = (cms_config()['editor'] ?? true) !== false;
    $hay = $editor && (bool) cms_pages();
    return array_filter($t, fn($x) => (!isset($x['modulo']) || cms_modulo_instalado($x['modulo'])) && (($x['grupo'] ?? '') !== 'paginas' || $hay) && (($x['grupo'] ?? '') !== 'editor' || $editor));
}

/** ¿El permiso de la conexión alcanza para ese tipo? */
function cms_mcp_alcanza(string $nivel, string $tipo): bool
{
    return $tipo === 'lectura' || $nivel === 'todo' || ($nivel === 'cambiar' && $tipo === 'cambio');
}

/** Lista para la IA: solo lo que esta conexión puede usar. */
function cms_mcp_lista(array $con): array
{
    $o = [];
    foreach (cms_mcp_herramientas() as $n => $t) {
        if (!cms_mcp_alcanza($con['nivel'], $t['tipo'])) continue;
        $props = $t['args'] ?? [];
        if ($t['tipo'] === 'delicada' || isset($t['cuidado'])) $props['confirmar'] = cms_mcp_si('Mandalo en true solo después de contarle a la persona qué va a pasar y de que diga que sí.');
        $esq = ['type' => 'object', 'properties' => $props ?: new stdClass(), 'additionalProperties' => false];
        if (!empty($t['req'])) $esq['required'] = $t['req'];
        $o[] = ['name' => $n, 'title' => $t['titulo'], 'description' => $t['desc'], 'inputSchema' => $esq,
            'annotations' => ['title' => $t['titulo'], 'readOnlyHint' => $t['tipo'] === 'lectura', 'destructiveHint' => $t['tipo'] === 'delicada', 'openWorldHint' => $n === 'foto_subir']];
    }
    return $o;
}

/** Revisa los argumentos contra lo declarado. Devuelve los limpios. */
function cms_mcp_revisar(array $t, array $a): array
{
    $sin = array_diff(array_keys($a), array_keys(($t['args'] ?? []) + ['confirmar' => 1]));
    if ($sin) throw new InvalidArgumentException('No conozco: ' . implode(', ', $sin) . '. Se puede usar: ' . (implode(', ', array_keys($t['args'] ?? [])) ?: 'nada'));
    foreach ($t['req'] ?? [] as $r) if (!isset($a[$r]) || $a[$r] === '') throw new InvalidArgumentException("Falta $r");
    foreach ($a as $k => $v) {
        $e = $t['args'][$k] ?? null;
        if (!$e) continue;
        if ($v === null) { unset($a[$k]); continue; }
        $ok = match ($e['type']) { 'string' => is_string($v), 'integer' => is_int($v), 'boolean' => is_bool($v), 'array' => is_array($v) && array_is_list($v), 'object' => is_array($v), default => true };
        if (!$ok) throw new InvalidArgumentException("$k no tiene el formato esperado");
        if (isset($e['enum']) && !in_array($v, $e['enum'], true)) throw new InvalidArgumentException("$k tiene que ser: " . implode(' o ', $e['enum']));
        if ($e['type'] === 'integer') $a[$k] = max($e['minimum'], min($e['maximum'], $v));
        if ($e['type'] === 'array') {
            if (count($v) > ($e['maxItems'] ?? 200)) throw new InvalidArgumentException("$k tiene demasiados");
            foreach ($v as $x) {
                if (($e['items']['type'] ?? '') === 'string' && !is_string($x)) throw new InvalidArgumentException("$k tiene que ser una lista de textos");
                if (($e['items']['type'] ?? '') !== 'object') continue;
                if (!is_array($x)) throw new InvalidArgumentException("$k no tiene el formato esperado");
                foreach ($e['items']['required'] as $r) if (!isset($x[$r])) throw new InvalidArgumentException("En $k falta $r");
                foreach ($x as $kk => $vv) if (($e['items']['properties'][$kk]['type'] ?? '') === 'string' && !is_string($vv)) throw new InvalidArgumentException("En $k, $kk tiene que ser texto");
            }
        }
    }
    return $a;
}

/** Sobre qué se trabajó, para el registro (sin el contenido). */
function cms_mcp_sobre(array $a): string
{
    foreach (['pagina', 'nota', 'foto', 'modulo', 'titulo', 'copiar_de', 'id', 'enlace'] as $k) if (is_string($a[$k] ?? null) && $a[$k] !== '') return $a[$k];
    if (is_array($a['variables'] ?? null)) return implode(', ', array_column($a['variables'], 'nombre'));
    return '';
}

/* ───────────── las que necesitan un poco más ───────────── */

function cms_mcp_pagina_ok(string $p): void
{
    if (!cms_page_ok($p)) throw new InvalidArgumentException('No existe la página "' . $p . '". Los ids están en paginas_listar');
}

function cms_mcp_url_pagina(string $p): string
{
    $u = (string) (cms_pages()[$p]['url'] ?? cms_page_url($p));
    return cms_mcp_origen() . '/' . ltrim($u, '/');
}

function cms_mcp_sitio(array $a, array $con): array
{
    $notas = null;
    if (cms_modulo_instalado('blog')) { require_once dirname(__DIR__) . '/blog/blog.php'; $notas = count(cms_blog_indice()['posts']); }
    return ['sitio' => cms_config()['site_name'], 'direccion' => cms_mcp_origen(), 'hoy' => date('Y-m-d'), 'paginas' => count(cms_pages()), 'notas_del_blog' => $notas,
        'modulos' => cms_modulos_instalados(), 'permiso_de_esta_conexion' => CMS_MCP_NIVELES[$con['nivel']],
        'solo_en_el_panel' => 'Usuarios, claves, código insertado en el sitio y actualizaciones.', 'version' => cms_version_base()];
}

function cms_mcp_paginas(array $a): array
{
    $o = [];
    foreach (cms_pages() as $p => $x) $o[] = ['id' => (string) $p, 'titulo' => $x['title'] ?? $p, 'url' => cms_mcp_url_pagina((string) $p), 'borrador' => !empty($x['draft'])];
    return $o;
}

/** Lo ya cambiado en una página, como lo ve el Admin principal (igual que datos_pagina de api.php). */
function cms_mcp_contenido(string $p, array $ids): array
{
    $guardado = cms_schema_all($p, $ids);
    return array_filter(cms_content_all($p, $ids), fn($k) => isset($guardado[cms_base_key((string) $k)]), ARRAY_FILTER_USE_KEY);
}

function cms_mcp_pagina_ver(array $a): array
{
    $p = $a['pagina'];
    cms_mcp_pagina_ok($p);
    $ids = cms_page_globals($p);
    $esq = cms_schema_todo($p, $ids);
    $cont = cms_mcp_contenido($p, $ids);
    $map = ($dom = cms_load($p)) ? cms_keymap($dom) : [];
    $limpio = fn(string $s) => trim((string) preg_replace('/\s+/u', ' ', $s));
    $partes = [];
    /* las copias (2.0.1@abc) aparecen recién cuando se les cambió algo: se listan con lo guardado */
    foreach (array_unique(array_merge(array_map('strval', array_keys($esq)), array_map('strval', array_keys($cont)))) as $k) {
        $s = $esq[cms_base_key($k)] ?? null;
        if (!$s || ($s['type'] === 'bloque' && empty($a['bloques']))) continue;
        $el = $map[cms_base_key($k)] ?? null;
        $x = ['parte' => $k, 'tipo' => $s['type'], 'nombre' => $s['label'] ?? ''];
        if ($el && in_array($s['type'], ['texto', 'enlace'], true)) {
            $x['texto'] = $limpio($el->textContent);
            foreach ($el->childNodes as $h) if ($h instanceof DOMElement) { $x['con_formato'] = true; break; }
        }
        if ($el && $s['type'] === 'enlace') $x['enlace'] = $el->getAttribute('href');
        if ($el && $s['type'] === 'imagen') {
            $img = strtolower($el->tagName) === 'img' ? $el : $el->getElementsByTagName('img')->item(0);
            if ($img) $x += ['imagen' => $img->getAttribute('src'), 'alt' => $img->getAttribute('alt')];
        }
        if ($s['type'] === 'bloque') $x['etiqueta'] = $s['tag'] ?? '';
        $c = $cont[$k] ?? [];
        unset($c['_items']);
        if ($c) $x = array_merge($x, $c) + ['cambiada' => true];
        if (($a['buscar'] ?? '') !== '' && mb_stripos(json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), $a['buscar']) === false) continue;
        $partes[] = $x;
    }
    /* en el orden en que se ven en la página */
    $pos = array_flip(array_map('strval', array_keys($map)));
    usort($partes, fn($x, $y) => ($pos[cms_base_key($x['parte'])] ?? PHP_INT_MAX) <=> ($pos[cms_base_key($y['parte'])] ?? PHP_INT_MAX));
    $desde = $a['desde'] ?? 0;
    $o = ['pagina' => $p, 'titulo' => cms_pages()[$p]['title'] ?? $p, 'url' => cms_mcp_url_pagina($p), 'borrador' => !empty(cms_pages()[$p]['draft']), 'partes' => array_slice($partes, $desde, 200), 'total' => count($partes)];
    if ($desde + 200 < count($partes)) $o['seguir_desde'] = $desde + 200;
    if (!empty($a['bloques'])) {
        $o['secciones'] = cms_sections_key($p);
        foreach (cms_list_defaults($p, $esq) as $k => $items) $o['listas'][$k] = $cont[$k]['_items'] ?? $items;
    }
    return $o;
}

function cms_mcp_pagina_editar(array $a): array
{
    $p = $a['pagina'];
    cms_mcp_pagina_ok($p);
    $ids = cms_page_globals($p);
    $esq = cms_schema_todo($p, $ids);
    $antes = cms_mcp_contenido($p, $ids);
    $map = ($dom = cms_load($p)) ? cms_keymap($dom) : [];
    $cont = $antes;
    $nuevas = [];
    foreach ($a['cambios'] as $c) {
        $k = $c['parte'];
        $b = cms_base_key($k);
        if (!preg_match(CMS_KEY_RE, $k) || !isset($map[$b])) throw new InvalidArgumentException("No existe la parte \"$k\" en esta página. Mirá pagina_ver");
        if (!is_array($c['valores']) || !$c['valores']) throw new InvalidArgumentException("La parte $k no trae ningún cambio");
        $s = $esq[$b] ?? null;
        if (!$s) { $nuevas[$b] = ['label' => '']; $s = ['type' => cms_type($map[$b]), 'props' => []]; }
        $puede = array_merge(cms_allowed_props($s), ['@m', '@t'], in_array('lista', (array) $s['props'], true) ? ['_items'] : []);
        $mal = array_diff(array_map('strval', array_keys($c['valores'])), $puede);
        if ($mal) throw new InvalidArgumentException("La parte $k ({$s['type']}) no acepta: " . implode(', ', $mal) . '. Acepta: ' . implode(', ', array_diff($puede, ['lista'])));
        foreach ($c['valores'] as $prop => $v) {
            if ($v === null) { unset($cont[$k][$prop]); continue; }
            $cont[$k][$prop] = $v;
        }
        if (isset($cont[$k]) && !$cont[$k]) unset($cont[$k]);
    }
    return ['action' => 'save_content', 'page' => $p, 'content' => $cont, 'orig' => $antes, 'schema' => $nuevas];
}

function cms_mcp_notas(array $d, array $a): array
{
    $b = mb_strtolower(trim((string) ($a['buscar'] ?? '')));
    $o = [];
    foreach ($d['notas'] as $n) {
        $estado = ($n['status'] ?? 'publish') === 'draft' ? 'borrador' : 'publicada';
        if (isset($a['estado']) && $a['estado'] !== $estado) continue;
        $et = array_column((array) ($n['tags'] ?? []), 'name');
        if ($b !== '' && !str_contains(mb_strtolower(($n['title'] ?? '') . ' ' . ($n['excerpt'] ?? '') . ' ' . implode(' ', $et)), $b)) continue;
        $o[] = ['nota' => $n['slug'], 'titulo' => $n['title'] ?? '', 'estado' => $estado, 'fecha' => substr((string) ($n['date'] ?? ''), 0, 10), 'etiquetas' => $et, 'url' => cms_mcp_origen() . $d['ruta'] . $n['slug'] . '/'];
    }
    return $o;
}

function cms_mcp_nota_antes(array $a): ?array
{
    require_once dirname(__DIR__) . '/blog/blog.php';
    if (($a['nota'] ?? '') === '') return null;
    $n = cms_blog_nota($a['nota']);
    if (!$n) throw new InvalidArgumentException('No existe la nota "' . $a['nota'] . '". Las direcciones están en notas_listar');
    return $n;
}

function cms_mcp_nota_cuidado(array $a): string
{
    $n = cms_mcp_nota_antes($a);
    if (!$n || ($n['status'] ?? 'publish') === 'draft') return '';
    if (($a['direccion'] ?? '') !== '' && cms_blog_slug($a['direccion']) !== $n['slug']) return 'La nota ya está publicada: cambiar su dirección rompe los enlaces y lo que ganó en Google.';
    return ($a['estado'] ?? '') === 'borrador' ? 'La nota deja de verse en el blog y Google la pierde.' : '';
}

function cms_mcp_nota_guardar(array $a): array
{
    $n = cms_mcp_nota_antes($a);
    if (!$n && !empty($a['reemplazos'])) throw new InvalidArgumentException('Los reemplazos son para una nota que ya existe: falta "nota"');
    if (!$n && trim($a['contenido'] ?? '') === '') throw new InvalidArgumentException('Falta el contenido de la nota');
    $txt = $a['contenido'] ?? (string) ($n['content'] ?? '');
    foreach ($a['reemplazos'] ?? [] as $r) {
        $v = $r['buscar'] === '' ? 0 : substr_count($txt, $r['buscar']);
        if ($v !== 1) throw new InvalidArgumentException('"' . mb_substr($r['buscar'], 0, 60) . '" aparece ' . $v . ' veces: tiene que aparecer una sola. No se cambió nada');
        $txt = str_replace($r['buscar'], $r['poner'], $txt);
    }
    if (isset($a['fecha']) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['fecha'])) throw new InvalidArgumentException('La fecha va como AAAA-MM-DD');
    $estado = $a['estado'] ?? (($n['status'] ?? 'draft') === 'publish' ? 'publicada' : 'borrador');
    $p = ['action' => 'blog_guardar', 'orig_slug' => $n['slug'] ?? '', 'slug' => ($a['direccion'] ?? '') !== '' ? $a['direccion'] : ($n['slug'] ?? ''), 'title' => $a['titulo'] ?? $n['title'] ?? '', 'content' => $txt,
        'excerpt' => $a['resumen'] ?? $n['excerpt'] ?? '', 'tags' => implode(',', $a['etiquetas'] ?? array_column((array) ($n['tags'] ?? []), 'name')), 'date' => $a['fecha'] ?? substr((string) ($n['date'] ?? ''), 0, 10),
        'image_file' => $a['foto'] ?? $n['image']['file'] ?? '', 'image_alt' => $a['foto_descripcion'] ?? $n['image']['alt'] ?? '', 'status' => $estado === 'publicada' ? 'publish' : 'draft'];
    if (isset($a['titulo_google'])) $p['seo_title'] = $a['titulo_google'];
    if (($a['modificada'] ?? '') !== '') $p['visto'] = $a['modificada'];
    return $p;
}

function cms_mcp_fotos(array $d, array $a): array
{
    $b = mb_strtolower(trim((string) ($a['buscar'] ?? '')));
    $f = array_values(array_filter($d, fn($m) => $b === '' || str_contains(mb_strtolower($m['nombre'] . ' ' . $m['alt'] . ' ' . $m['titulo']), $b)));
    $desde = $a['desde'] ?? 0;
    $o = ['total' => count($f), 'fotos' => array_map(fn($m) => ['foto' => $m['ruta'], 'url' => cms_mcp_origen() . $m['url'], 'descripcion' => $m['alt'], 'titulo' => $m['titulo'], 'medidas' => $m['w'] . 'x' . $m['h'], 'fecha' => $m['fecha'], 'se_puede_borrar' => $m['subida']], array_slice($f, $desde, 60))];
    if ($desde + 60 < count($f)) $o['seguir_desde'] = $desde + 60;
    return $o;
}

function cms_mcp_variables(array $a): array
{
    require_once dirname(__DIR__) . '/variables/variables.php';
    $l = [];
    foreach (cms_variables_leer() as $v) $l[$v['nombre']] = $v;
    foreach ($a['variables'] as $v) {
        $n = cms_variables_nombre(trim($v['nombre'], '{} '));
        if ($n === '') throw new InvalidArgumentException('"' . $v['nombre'] . '" no sirve como nombre');
        if (!empty($v['quitar'])) { unset($l[$n]); continue; }
        if (!isset($v['valor']) && !isset($l[$n])) throw new InvalidArgumentException("La variable $n es nueva: falta el valor");
        $l[$n] = ['nombre' => $n, 'valor' => $v['valor'] ?? $l[$n]['valor'], 'nota' => $v['nota'] ?? $l[$n]['nota'] ?? ''];
    }
    return ['action' => 'variables_save', 'variables' => array_values($l)];
}

/** El formulario sin los datos del servidor de correo; los mensajes, solo con permiso. */
function cms_mcp_formulario(array $d, array $a, array $con): array
{
    $o = array_intersect_key($d, array_flip(['to', 'cc', 'bcc', 'from_email', 'from_name', 'subject', 'thanks']));
    $o['ultimos_mensajes'] = !empty($con['mensajes']) ? ($d['leads'] ?? []) : 'Esta conexión no tiene permiso para ver quién escribió. Se cambia en el panel, en Conectar una IA.';
    return $o;
}

function cms_mcp_bitacora(): array
{
    require_once dirname(__DIR__) . '/robots/informe/lib/base.php';
    require_once dirname(__DIR__) . '/robots/informe/lib/datos.php';
    return bitacora_lista();
}

function cms_mcp_bitacora_anotar(array $a): array
{
    $f = $a['fecha'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) throw new InvalidArgumentException('La fecha va como AAAA-MM-DD');
    cms_mcp_bitacora();
    $pg = trim($a['pagina'] ?? '');
    db()->prepare('INSERT INTO bitacora (fecha, titulo, categoria, detalle, pagina, creado) VALUES (?,?,?,?,?,?)')
        ->execute([$f, mb_substr(trim($a['titulo']), 0, 200), 'IA', mb_substr(trim($a['detalle'] ?? ''), 0, 4000), $pg === '' ? null : normalizar_ruta($pg), time()]);
    return ['anotado' => $a['titulo'], 'fecha' => $f];
}

/* ───────────── bajar una foto de internet ───────────── */

/** Las IP públicas de un dominio; corta si alguna apunta a la red interna del servidor. */
function cms_mcp_ips_publicas(string $host): array
{
    $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : [];
    if (!$ips) foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) $ips[] = (string) ($r['ip'] ?? $r['ipv6'] ?? '');
    $ips = array_values(array_filter($ips)) ?: (@gethostbynamel($host) ?: []);
    foreach ($ips as $ip) {
        /* las IPv6 que envuelven una IPv4 (::ffff:, 64:ff9b::, 2002:) podrían esconder una interna */
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || preg_match('/^(::|64:ff9b:|2002:|100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.)/i', $ip)) return [];
    }
    return $ips;
}

function cms_mcp_foto_subir(array $a, array $con): array
{
    require_once dirname(__DIR__, 2) . '/medios.php';
    $url = $a['enlace'];
    $tmp = (string) tempnam(sys_get_temp_dir(), 'cmsfoto');
    register_shutdown_function(static function () use ($tmp): void { @unlink($tmp); });
    for ($salto = 0; ; $salto++) {
        $u = parse_url($url);
        if (!is_array($u) || strtolower($u['scheme'] ?? '') !== 'https' || empty($u['host']) || isset($u['user']) || ($u['port'] ?? 443) !== 443) throw new InvalidArgumentException('El enlace tiene que empezar con https://');
        $host = trim($u['host'], '[]');
        $ips = cms_mcp_ips_publicas($host);
        if (!$ips) throw new InvalidArgumentException('No se puede bajar de esa dirección');
        $fh = fopen($tmp, 'wb');
        $peso = 0;
        $ch = curl_init($url);
        /* se fija la IP ya revisada, así el dominio no puede cambiar a una interna entre la revisión y la bajada */
        curl_setopt_array($ch, [CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_RESOLVE => [$host . ':443:' . $ips[0]], CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40,
            CURLOPT_USERAGENT => 'CMS-fotos', CURLOPT_WRITEFUNCTION => function ($c, $x) use ($fh, &$peso) { $peso += strlen($x); return $peso > 8 * 1024 * 1024 ? 0 : fwrite($fh, $x); }]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $sigue = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        fclose($fh);
        if ($peso > 8 * 1024 * 1024) throw new InvalidArgumentException('La imagen pesa más de 8 MB');
        if ($ok && $code >= 300 && $code < 400 && $sigue !== '' && $salto < 3) { $url = $sigue; continue; }
        if (!$ok || $code !== 200) throw new InvalidArgumentException('No se pudo bajar la imagen' . ($code ? " (respondió $code)" : ''));
        break;
    }
    $nombre = trim($a['nombre'] ?? '') ?: basename((string) ($u['path'] ?? 'foto'));
    $m = cms_medio_subir(['error' => UPLOAD_ERR_OK, 'size' => $peso, 'tmp_name' => $tmp, 'name' => preg_replace('/\.(jpe?g|png|gif|webp)$/i', '', $nombre) . '.x'], $con['usuario'], ['alt' => $a['descripcion'] ?? ''], true);
    $GLOBALS['cms_what'] = 'foto ' . $m['nombre'];
    return ['foto' => $m['ruta'], 'url' => cms_mcp_origen() . $m['url'], 'medidas' => $m['w'] . 'x' . $m['h']];
}
