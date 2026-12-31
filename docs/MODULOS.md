# Módulos del CMS liviano

Los sitios simples (HTML + este CMS) tienen los **mismos módulos que las tiendas** (habi-core), con el mismo nombre
y la misma idea, en una versión chica en PHP. El código de todos viene con el CMS (`cms/modulos/<id>/`) y se
actualiza con el botón ⟳ Actualizar o desde Site Control. Cada sitio elige cuáles tiene instalados.

## Instalar y desinstalar
- Panel → Configuración → **🧩 Módulos** (solo el admin principal), o desde **Site Control**.
- Instalar: el módulo aparece en el panel y su receptor responde.
- Desinstalar: se guarda una copia de sus datos en `cms/data/backups/modulo-<id>-<fecha>/` y se borran.
- La lista de instalados vive en `cms/data/modulos.json` (la actualización nunca la toca).
- Sitios que venían de antes: la primera vez se dan por instalados los módulos que ya tienen datos
  (ej. Brandgger con su `form.json`), así nada deja de andar.

## Módulos que hay
| Módulo | Qué hace | Datos |
|---|---|---|
| `formularios` | Formulario de contacto con anti-spam sin captcha (trampa oculta, tiempo mínimo, links, frases, origen, topes por hora y día). A quién llega (para, CC, CCO), remitente, SMTP o `mail()` del hosting, mail de prueba y últimos mensajes. Cada mensaje queda guardado aunque el mail falle. | `form.json`, `leads.jsonl` |

| `estadisticas` | Usuarios, sesiones, vistas, de dónde vienen, celular o compu. Sin cookies y sin Google; los robots no cuentan. | carpeta `estadisticas/` (un archivo por día) |
| `robots` | Robots de Google, Bing y las IA que leen el sitio, qué páginas y qué errores; y personas que llegan desde una IA o un buscador. | carpeta `robots/` (un archivo por día) |
| `variables` | `{{nombre}}` en cualquier texto se cambia por su valor al publicar (también dentro de links, ej. `tel:{{telefono}}`). Un valor puede usar otra variable; lo que no existe queda a la vista. Guardar vuelve a publicar todas las páginas. Cualquier usuario del panel las puede cambiar. | `variables.json` |
| `integraciones` | Panel → Sistema → **Integraciones y conversiones**: qué está conectado y qué cuenta como conversión. | `integraciones.json`, `integraciones-claves.json` (secretas), `integraciones-topes.json` |

### Integraciones y conversiones
- **Agregar integración** abre la lista (WhatsApp, Analytics, Clarity, Hotjar, Tag Manager, Meta, Google Ads, ChatGPT Ads, Reddit Ads): lo conectado
  en verde. Se puede pegar el código entero: se guarda solo el identificador, nunca se guarda ni se corre código pegado.
- **Conversiones**: "cuando pase esto" (tocan WhatsApp, teléfono, mail, un botón; envían un formulario; llegan a una página) "avisale a" las
  plataformas elegidas, cada una con su código. "Envían un formulario" cuenta el envío, no si el mensaje llegó: si el sitio tiene
  página de gracias, conviene "Llegan a una página".
- **Una sola lista de conversiones**: vive acá y Estadísticas la lee (`cms_int_conversiones()` y `cms_int_conversion_de($tipo, $dato, $pagina)` en `datos.php`).
  Con Estadísticas instalado, una conversión puede no avisar a ninguna plataforma. Estadísticas la marca con `cms_int_conversion_marcar()`, y
  `panel.php?nueva=boton&dato=Pedir turno` abre el formulario ya completo. Al instalar se importa `cms/data/estadisticas-conversiones.json`.
  Descargas, videos, scroll, reservas y salidas los reconoce `contar.js` y los anuncia con el evento `cms:evento` (`{k, h}`); `avisar.js` lo escucha.
- **No contar dos veces**: lee la portada y el contenedor de Tag Manager. Lo que Tag Manager ya carga no se vuelve a cargar, y lo que ya
  mide no se puede sumar. Ante la duda frena. Es una lectura por palabras: antes de prender un sitio, mirar el contenedor a mano.
- **Claves**: aparte, permiso 600, `cms/data` cerrada a la web, fuera de la copia de GitHub y de la IA (MCP). El panel ve los últimos 4
  caracteres. Entran en la copia cifrada de Site Control. Solo las ve y cambia el Admin principal.
- **Velocidad**: un archivo de unos 8 KB, y las plataformas recién 2 segundos después de cargar la página o al primer toque.
- **Cookies**: si el sitio usa el modo de consentimiento de Google (o `{event:'consent_update', consent:'all'}`) espera el permiso.
- Con la clave de Meta, `servidor.php` avisa también desde el servidor con el mismo `event_id` (Meta cuenta uno). Tope: 20 por hora por persona.
- `{{whatsapp}}` toma el número cargado (hace falta el módulo Variables). Los links escritos a mano no cambian solos.
- Sitios en PHP o publicados desde GitHub: sumar `CMS_INTEGRACIONES_TAG` (`instalar.php`) antes de `</body>`.

| `editorVisual` | Editar las páginas viéndolas. Desde el CMS 0.25.0 es un módulo: se saca y las páginas quedan como están. Los sitios que ya lo usaban lo tienen instalado. | `bloques.json`, `borradores/` |

### Editor visual que escribe el HTML (`modulos/editorVisual/literal.php`)
Se prende por sitio en `config.php`. Sin la opción, el sitio sigue como antes (molde + `cms/data`, o capa).
- `'editor_html' => true`: escribe el `.html` del servidor. Para sitios que NO se publican desde GitHub.
- `'editor_html' => 'git'`: guarda cada cambio como un commit en `git_repo` / `git_branch` (`git_path` si el sitio vive en una
  subcarpeta) y la publicación de siempre lo trae. Nunca escribe en el servidor: el `git pull` siguiente se trabaría. La
  llave la tiene **Site Control** (CMS 0.28.0): el sitio le pide guardar, firmado con su `central_secreto`, y Site Control decide
  en qué repositorios puede (site-control `docs/GUARDAR-EN-GITHUB.md`). No hay que cargar nada en el sitio. Si le permite más de
  uno, se elige en Configuración → Copia en GitHub. Ahí también se puede pegar una llave propia para un repositorio puntual
  (fine-grained token, Contents: Read and write; queda en `cms/data/git.llave`, o como `git_token` en `config.local.php`): la
  propia manda sobre la de Site Control. Sin ninguna de las dos avisa y no cambia nada.
- Cambia solo el pedacito tocado; el resto del archivo queda letra por letra igual. El archivo es la única verdad: no hay
  contenido guardado aparte. Los estilos van en `<style id="editor-css">` y se enganchan con `data-e`.
- Las fotos usadas pasan de `cms/uploads` a `assets/subidas` (config `fotos_carpeta`): nada de la página depende de `cms/`.
- Si alguien publicó otra cosa mientras se editaba, el cambio se aplica sobre lo último. Si tocaron la misma parte, avisa y no pisa.
- Versiones anteriores: 30 por página, en `cms/data/backups/`. Con GitHub, además, el historial del repo.
- Variables: `{{precio}}` se escribe con su valor y una marca (`data-v`); al cambiar el valor se actualiza en todas las páginas.
- Pasar un sitio que usaba el editor anterior: prender la opción, sacar `capa_html` y su regla del `.htaccess`, y Configuración →
  Buscar páginas: lo guardado en `cms/data` se escribe en las páginas una sola vez (copia en `data/backups/editor-anterior`).
- Si un programa vuelve a armar las páginas del sitio, tiene que respetar lo editado (ejemplo: `tools/respetar.py` de habi_site).
- No sirve para páginas PHP (`paginas_php`): esas siguen en capa.
- **Modo diseño** (botón Diseño de la barra, desde el CMS 0.34.0; `assets/diseno.js` y la parte "modo diseño" de `assets/frame.js`):
  computadora, tablet y celular a la vez y sincronizadas, y con el mouse: agrandar (asas azules), dar espacio (naranja = por fuera,
  verde = por dentro), alinear y cambiar de lugar entre las partes que comparten contenedor. Alt suelta el imán, Shift cambia los
  dos lados. Lo que se toca en tablet o celular vale solo ahí. Nada queda con posición fija: anchos en % de lo que contiene a la
  parte (px si no hay de dónde medir), alto mínimo (`alto_min`) en lo que tiene texto para que nunca se corte. Cambiar de lugar
  algo que no estaba anotado como lista anda solo con el editor que escribe el HTML (`cms_schema_ordenar`). En pantallas de
  menos de 900 px el botón no aparece.
- **Bloques guardados** (0.37.0, `borradores.php`): botón derecho → Guardar como bloque. Guarda la parte con su diseño y con lo que
  falte publicar, en `data/bloques.json`; no toca ninguna página. Se ponen desde Agregar → Guardados (secciones) o botón derecho →
  Poner un bloque guardado acá (también botones, cajas y renglones de lista). Es una copia: cambiarla no toca el guardado. Ponerlo
  publica enseguida, como los demás bloques, y el panel lo pregunta antes. Un bloque chico no entra en el menú ni en el pie. Si la
  página de origen tiene estilos propios en un `<style>` suelto, esos no viajan.
- **Guardar sin publicar** (0.37.0): deja los cambios en `data/borradores/<página>.json` (uno por página, con la página de base) y
  da un link `cms/borrador.php?t=…` que muestra cómo quedaría, sin usuario, por 14 días. El link no se puede adivinar, no lo toman
  los buscadores, no cuenta visitas ni envía formularios. Guardar de nuevo mantiene el link. Se borra al publicarlo. Si la página
  cambió mientras tanto, los cambios se pasan a la de hoy; si tocaron la misma parte, avisa.
- **Dejar una nota acá** (botón derecho): aparece solo si está cargado `window.CMSNotasSistema` (`assets/notas-sistema.js`), el único
  sistema de notas; el editor solo le dice sobre qué parte.
- Pruebas: `php herramientas/prueba-editor/probar.php` y `php herramientas/prueba-editor/probar.php git`.

### Estadísticas
- **Nombres (0.33.0, regla de Juan, iguales en Site Control y en todos los paneles)**: *Usuarios* = personas distintas del
  período; *Sesiones* = veces que alguien entra (se corta tras 30 minutos sin actividad); *Vistas* = páginas que se cargaron;
  *Contactos* = lo mismo que leads; *Ventas* = cantidad; *Facturación* = plata. Por dentro los campos siguen llamándose
  `visitas`, `personas`, `paginas` e `ingresos`, para no romper vistas ni columnas guardadas.
- `cms_modulo_estadisticas_resumen()` manda `usuarios` (distintos en todo el período: es el que se muestra) y `personas`
  (la suma de cada día, donde quien vuelve cuenta otra vez).
- Al instalar pone `<script src="/cms/modulos/estadisticas/contar.js" defer>` antes de `</body>` en las páginas `.html`
  (y el CMS lo suma al publicar). Desinstalar lo saca. Sitios en PHP o publicados desde GitHub: la etiqueta va en su repo.
- Desde 1.1 (CMS 0.10, traído de San Blas): cada página vista, el tiempo mirando, los clics de contacto (WhatsApp,
  Instagram, teléfono, mail, formulario, reservar) y de dónde vino (utm, gclid, buscador, red social) se anotan en
  `cms/data/estadisticas/AAAA-MM-DD.jsonl` (`motor.php`). La persona se reconoce con un número al azar en su navegador
  (localStorage, sin cookies); no se guarda la IP.
- Informe completo: `cms/modulos/estadisticas/panel.php` (botón "Informe completo" en 📊 Estadísticas): explorador,
  eventos y conversiones, páginas, recorridos, ventas y visita por visita. Pide estar logueado en el CMS.
- **Explorador** (1.3, CMS 0.32.0; `explorar.js`, `explorar.css`, `explorar.php`): tarjetas a elección (hasta 4 van al gráfico), gráfico de línea,
  barras, torta o ranking por día, semana o mes, separado por el dato elegido y comparado con el período anterior; cuadro "Ver por" (canal,
  fuente, campaña, anuncio, página, país, dispositivo, día, hora…) con columnas a elección y **columnas calculadas**, y descarga en CSV. Tildar
  filas filtra todo el informe. Cada usuario guarda su vista en `cms/data/estadisticas-vistas.json`. El servidor manda números crudos por
  grupo y las cuentas se hacen en el navegador; las fórmulas son una lista de piezas, nunca se ejecuta código.
- **Solapas** (1.5, CMS 0.39.0): `panel.php?tab=` resumen, paginas, recorridos, usuarios, sesiones, acciones. Los filtros y el período valen
  para todas. El **embudo** cuenta usuarios que hicieron cada paso en el período (en cualquier orden); los pasos se eligen en pantalla.
- **Orden y buscador en las tablas** (`cms/assets/tablas.js`, en Estadísticas y Robots): se ocupa de toda tabla con títulos. Tocar el título
  ordena, tocarlo otra vez lo da vuelta. Con más de 8 filas hay buscador (sin importar tildes), que mira también las filas detrás de "Ver las …".
  `data-ver="25"` = filas a la vista; `data-valor` en una celda = con qué se ordena; `data-fija` = no tocar (el explorador trae el suyo).
- **Acciones propias de un sitio**: `cmsEstadistica('accion', 'nombre_corto', { dato: 'valor' })` (hasta 4 datos). En `config.php`, todas opcionales:
  `estadisticas_acciones` (nombre corto => cómo se muestra), `estadisticas_embudo` (pasos de fábrica, ej. `accion|tasacion_resultado`),
  `estadisticas_conversiones` (las que cuentan hasta que alguien elige) y `estadisticas_contactos` (acciones que son un contacto).
  Límite: Integraciones todavía no manda estas acciones a las plataformas.
- **Si el sitio ya numeraba a sus visitantes**: `window.cmsPersona = { v: número, n: veces que entró }` antes de `contar.js` hace que se use ese.
  Lo que midió otro contador va en `cms/data/estadisticas/AAAA-MM-DD.sumado.jsonl` (mismo formato) y `personas.json` (número de acá => número
  del otro); se leen junto con lo propio y borrarlos vuelve atrás. Lo usa Tasador (`herramientas/sumar-estadisticas.php` de su repo).
- **`panel_ocultar`** en `config.php`: ids de menú que no se muestran (la dirección sigue andando). Antes estaba solo en Tasador.
- **Eventos** (`CMS_EST_EVENTOS` en `motor.php`): además de los contactos, `contar.js` anota botones y links (por su texto, o `data-evento="Nombre"`),
  descargas, videos, búsquedas y si leyeron el 75 % de la página. Se anotan desde que el sitio recibe esta versión; antes no hay. Cada
  evento sale también como `cms:evento` en la página, para Integraciones. El rebote sigue contándose igual que antes.
- **Conversiones**: el Admin principal prende en el informe qué eventos cuentan (cada uno, una vez por visita) y se recalcula también para atrás.
  Una sola lista: la de Integraciones si está instalado; si no, `cms/data/estadisticas-conversiones.json`. Hasta que alguien elige, cuentan
  WhatsApp, Instagram, teléfono, mail y formulario. "Contactos" del Inicio y de Site Control sigue siendo eso, no cambia.
- Ventas (opcional): el sistema de cobro o reservas llama a `venta.php?o=<orden>&t=<total>&d=<pagado>&p=<personas>`
  como imagen; el informe muestra el código para pegar (Rezdy) y une cada venta con la visita que la trajo.
- Lo viejo sigue: los días con el contador anterior (`.json`) se suman igual en el resumen, y si llega un aviso del
  `contar.js` viejo (página en caché) se cuenta como antes (`viejo.php`).
- **Publicidad y buscadores** (segunda pestaña del informe, solo Admin principal, CMS 0.24.0): inversión, facturación, ventas, contactos, campañas, sesiones de
  Analytics, clics y búsquedas de Google. Lo manda Site Control (`central.php`, acción `numeros`) ya filtrado para este sitio; acá no hay claves.
  Se guarda en `cms/data/numeros.json` (no se sube a GitHub). Sin cuentas asignadas en Site Control, la pestaña no aparece.
- San Blas: `config.php` → `'estadisticas_traer' => 'stats/data'` hace que al instalar se copien una vez sus datos (mismo formato) y el navegador pasa sus
  `sba_v/sba_s` a `cms_v/cms_s`, así nadie cuenta como persona nueva.

### Módulos propios de un sitio
- Pantallas que solo tiene ese sitio (ej. Reservas de San Blas) van en `<sitio>/cms-propio/<id>/modulo.json` con
  `id`, `nombre`, `icono`, `pantalla` (dirección de su pantalla, ej. `/admin/calendar/`) y `descripcion`. Opcionales:
  `grupo` (en qué grupo del menú va; si no, "Propios de este sitio") e `icono_trazo` (ícono de trazo, un `d` de SVG).
  Son una sección más del panel único (ver "Panel único", 0.15.0). El CMS nunca toca esa carpeta al actualizarse.
  La pantalla tiene que aceptar la sesión del CMS (cookie `cmshtml`, usuario en `cms_users()`).

### Robots
- Sitios en HTML: al instalar suma al `.htaccess` un bloque marcado que manda solo a robots y a quienes llegan desde
  una IA o un buscador a `registro.php`, que entrega la misma página y anota. Desinstalar saca el bloque (con copia).
- Sitios en PHP: `@include $_SERVER['DOCUMENT_ROOT'] . '/cms/modulos/robots/anotar.php';` al principio del encabezado.
- Resumen en el panel (🤖 Robots) y en Site Control (`estado` trae `resumenes` de los últimos 7 días).
- Desde 1.1 (traído del seo/ de San Blas): arma **robots.txt, sitemap.xml, llms.txt y llms-full.txt** con las páginas del
  sitio (.html y carpetas con index.php; las que dicen noindex no van). Los módulos suman direcciones con
  `cms_modulo_<id>_urls()` (el Blog sus notas). Ajustes en 🤖 Robots → "Archivos para buscadores e IA": nombre,
  presentación y datos clave del llms.txt (aceptan {{variables}}), carpetas que no se leen, páginas fuera del sitemap y
  si las IA pueden aprender del sitio. Un archivo propio del sitio siempre gana (el `.htaccess` solo manda a
  `sirve.php` si no existe). Al instalar se prende solo si el `.htaccess` no menciona ya robots/sitemap/llms; en sitios
  que ya lo tenían instalado queda apagado hasta tocar "Prender". Sitios desde GitHub: el bloque
  (`cms_robots_bloque_archivos()`) va en el `.htaccess` del repo.
- **IndexNow** (aviso a Bing y compañía, `indexnow.php`): compara el sitio con lo último avisado y manda solo las páginas
  nuevas, cambiadas o sacadas, sin importar si el cambio vino del panel, de GitHub o a mano. Lo despierta la visita de un
  robot, como mucho una vez por hora y con la página ya entregada; mira 25 páginas del `sitemap.xml` por vuelta. La misma
  página se avisa como mucho una vez cada 20 horas. Si no lo reciben, reintenta en la vuelta siguiente.
  - **Prenderlo**: hace falta que la clave se lea en la raíz. Sitio desde GitHub: `'indexnow_clave' => '<clave>'` en
    `config.php` y un archivo `<clave>.txt` (con la clave adentro) en la raíz del repo. Sitio sin repo: la clave en
    `cms/data/robots/indexnow.key` y su `<clave>.txt` en la raíz. Con los archivos del módulo prendidos no hace falta nada.
    La clave no es secreta. El dominio sale de `sitio_url` (o tiene que estar en `site_domains`).
  - **Apagarlo**: panel → 🤖 Robots → Avisar a Bing, o sacar el archivo `<clave>.txt`.
  - **Ver qué mandó**: `cms/data/robots/indexnow.log`. Los sitios que ya avisan por su cuenta (Habi, Tasador) no llevan clave acá.

### Blog
- Notas sin base de datos (un JSON por nota + `index.json`, mismo formato que el blog de San Blas). Se escriben en
  📝 Blog (título, texto con negrita/subtítulos/listas/enlaces/fotos, resumen, foto, fecha, borrador, etiquetas,
  dirección y título para Google). Guardar hace copia de la versión anterior; borrar deja la nota en
  `cms/data/backups/blog`.
- Sitios en HTML: al instalar suma al `.htaccess` un bloque que manda `/blog/` y `/blog/<nota>/` a `vista.php`, que usa
  una página del sitio como molde (encabezado, menú y pie; `config.php` → `blog.plantilla`). Si el sitio ya tiene una
  carpeta `blog/`, sus páginas siguen mandando y pueden usar las funciones de `blog.php` (así San Blas mantiene su diseño).
- `config.php` → `'blog' => ['datos' => 'blog/data', 'ruta' => '/blog/']` para usar notas que ya existen en el sitio.
- Las notas publicadas van solas al sitemap y al llms.txt (módulo Robots) y se avisan por IndexNow (si está prendido).
- Editor (`assets/notas.js`): Visual (HugeRTE, MIT) y, con **Modo experto**, HTML (CodeMirror 5, MIT) y Texto. Se cargan
  recién al abrir una nota; están en `cms/assets/notas/` con sus licencias. Textos en castellano propios (`langs/es.js`).
- Las piezas de una nota usan clases `nota-*` y sus estilos (`modulos/blog/notas.css`) salen solos desde
  `cms_blog_contenido()` cuando la nota las usa. Un sitio que muestre las notas sin esa función tiene que agregar
  `cms_blog_estilos($html)` antes del texto (San Blas, por ejemplo). El color se cambia con la variable CSS `--nota-color`.
- `cms_blog_limpiar()` saca scripts, eventos y marcos que no sean de YouTube, Vimeo, Spotify o Google Maps, al guardar y al mostrar.

### Biblioteca de fotos (parte del panel, no se instala)
- `medios.php` + `assets/medios.js`. Muestra `cms/uploads` ("Subidas") y las carpetas de imágenes del sitio ("Del sitio", solo
  para usar: no se borran). Otras carpetas: `config.php` → `'biblioteca' => ['fotos', 'img']`.
- Descripciones en `data/medios.json`; miniaturas en `data/cache/minis` (se rehacen solas, no van a la copia).
- Recortar o achicar crea una foto nueva: la original queda. Borrar la manda a `data/backups` y se puede deshacer.
- Para elegir una foto desde otra pantalla del panel: `CMSMedios.elegir({varias: true}).then(function (fotos) { … })`.

### Formularios
- El formulario del sitio manda POST a `/cms/modulos/formularios/enviar.php` con `name`, `email`, `message`
  (obligatorios), `phone`, `brand`, `page`, `ts` (milisegundos desde que se cargó la página) y `website`
  (campo oculto que debe ir vacío). Con `fetch` y `Accept: application/json` responde `{ ok, message }`;
  si no, vuelve a la página con `?sent=1` o `?error=1`.
- Sitios que ya tenían su propio receptor con `require '.../cms/form.php'` siguen andando (queda un puente).
- Dominios propios: el del pedido, más `site_domains` en `cms/config.php` si el sitio tiene varios.

## Site Control (`cms/central.php`)
Site Control manda `POST { "pase": "…" }`, con el mismo pase firmado que usan las tiendas
(HMAC-SHA256 con el secreto, vence en 60 s, sirve una sola vez). Acciones:
- `estado`: versión del CMS, si hay una nueva y los módulos.
- `numeros`: guarda la publicidad y los buscadores del sitio (campo `datos`; el pase lleva `h`, su sha256).
- `visitas` (CMS 0.40.0): sesiones, vistas y sesiones con contacto de cada día, según Estadísticas. Solo lee y no lleva datos de personas. Lo usa la
  tabla Números de Site Control donde falta Analytics. Prueba: `php cms/tests/visitas-central.php`.
- `actualizar`: baja la última versión (igual que el botón ⟳ Actualizar).
- `modulo`: instala (`i: true`) o desinstala (`i: false`) el módulo `m`.

**Entrar al panel** (botón "Entrar al Panel" de Site Control): el navegador va a `GET cms/central.php?pase=…` con un pase
`a: "entrar"`, `e` (mail) y `p` (`"dueno"` = Admin principal; si no, Admin de contenidos). Si la persona no está en
`cms/data/users.json` se la suma sin clave propia (`central: true`, solo entra desde Site Control). Abre la sesión del
panel (la misma que lee `cms/sesion-comun.php`, así las pantallas propias del sitio también la reconocen) y lleva a `/cms/`.

**Sacar del panel** (`a: "desactivar"`, `e` = mail, POST): Site Control lo manda cuando a una persona se le saca el sitio,
se la desactiva o se la borra. Borra su usuario solo si tiene `central: true` y su sesión deja de valer al instante.

Para prenderlo, en `cms/config.php` **del servidor**: `central_id` (el id del sitio en Site Control) y
`central_secreto` (el mismo `CENTRAL_SECRETO` de Site Control). Nunca va en el repositorio ni por chat.
Sin secreto queda apagado.

**Sitios que se publican desde GitHub** (Matde, Tasador, Quicklift…): `cms/config.php` va en el repo sin claves y el
secreto va en `cms/config.local.php`, que existe solo en el servidor (pisa a `config.php`; el repo lo ignora). En esos
sitios `update_repo` queda vacío: el CMS se actualiza con un PR en el repo del sitio, no con el botón ⟳, porque si
no la próxima publicación pisaría lo actualizado. Lo que llega queda anotado en `cms/data/central.log`.

## Agregar un módulo nuevo
1. Carpeta `cms/modulos/<id>/` (id: solo letras y números) con `modulo.json`:
   `{ "id", "nombre", "descripcion", "version", "datos": ["archivos en cms/data que son suyos"] }`.
2. Su receptor público chequea `cms_modulo_instalado('<id>')` y responde 404 si no está.
3. Sus acciones de `api.php` y su pantalla del panel se muestran solo si está instalado.
4. Subir `cms/VERSION` y anotar la novedad en el README.

## Poner el CMS en otro sitio
`herramientas/instalar-en-repo.sh <carpeta-web> <central_id> "<Nombre>" <dominio> [git]` copia el código (sin datos
ni claves) y arma `cms/config.php`. Con `git` (sitios que se publican desde GitHub) el botón ⟳ queda apagado y para
actualizar se vuelve a correr el script en el repo del sitio. Después, en el servidor: `cms/config.local.php` con
`central_secreto` (y `setup_code` si se va a usar el panel).

## Notas sobre el sistema (0.38.0)

Clic derecho sobre cualquier parte del panel, o el botón Dejar nota: un mensaje y, si se quiere, me gusta o no me gusta.
- Anda en el panel y en toda pantalla con marco (`cms_marco_envolver`). Adentro de la página del editor manda su menú, que tiene "Dejar una nota acá".
- El menú del navegador sigue con Mayúsculas, con un segundo clic derecho, y siempre en links, campos, fotos y texto elegido.
- `cms/assets/notas-sistema.js` (pantalla; `CMSNotasSistema.abrir({x, y, donde})` y `.lista(donde)`) y `cms/notas-sistema.php` (guarda en
  `cms/data/notas-sistema.json`, que no va a GitHub). Cada persona ve las suyas; el Admin principal, todas.
- En Mensajes, Usuarios y parecidas (`PRIVADAS`) se guarda solo el nombre del botón, la columna o el título marcado. En todas se sacan los mails.
- Site Control las lee y contesta con `central.php`, acción firmada `notas`. Prueba: `php cms/tests/notas-sistema.php`.

## Qué mirar primero (0.35.0)

Arriba del tablero del Inicio, en los sitios con Estadísticas. Primero lo que anda mal, con el dato que lo explica y qué hacer.
- Reglas en `cms/avisos.php` (`cms_avisos_de()`, sin leer nada): nadie contado en dos días, bajan contactos, baja la gente (y de dónde),
  suben contactos, página por la que entran y nadie escribe, sesiones que llegan desde una IA. Compara los últimos 7 días completos con el
  promedio de las 4 semanas anteriores, y solo avisa si la diferencia es mayor que el vaivén de siempre. Regla nueva = su caso en
  `php cms/tests/avisos.php`.
- Se calcula una vez por día y queda en `cms/data/avisos.json`. "Ya lo vi" lo esconde 7 días en ese navegador.
- Las tarjetas Usuarios, Contactos y Vistas (7 y 30 días) dicen cuánto cambiaron contra el período anterior, cortado a la misma hora
  (`cms_modulo_estadisticas_antes()`). El color sale solo si el cambio se nota. Sin datos de todo el período anterior no dicen nada.

## Inicio del panel (0.10.2)

El panel arranca en **🏠 Inicio**: una tarjeta por cada cosa que tiene el sitio (Editar páginas, Páginas, Estadísticas,
Blog, Formulario, Variables, Robots, los módulos propios, Módulos, Usuarios y Configuración). Solo aparece lo instalado.
`/cms/#editar` abre directo el editor. En los sitios con `'editor' => false` (páginas armadas por un programa) no se ven
las herramientas del editor y el Inicio queda de fondo; Estadísticas abre el informe completo en el lugar grande.

El informe de Estadísticas se ve en castellano (`modulos/estadisticas/es.php`), salvo `'idioma_panel' => 'en'` en la
ficha del sitio. Las partes de ventas de Rezdy solo aparecen si el sitio tiene `'ventas_rezdy' => true` o si ya llegó una venta.

## Informe de Robots (0.11.0)
- Robots trae el informe completo que nació en habi.ar (`cms/modulos/robots/informe/`): Resumen, Comparar, Página por
  página, Registro (robot por robot, si es real o falso), Línea de tiempo, Recorrido, Bitácora, Ajustes (Search Console y
  Bing) y Ayuda. Se entra con la sesión del CMS (sin clave aparte), desde la tarjeta 🤖 Robots del Inicio.
- Cada visita de robot (o de una persona que llega desde una IA o un buscador) se anota también en una base SQLite en
  `cms/data/robots-informe/` (config `robots_datos` para usar otra carpeta: Habi apunta a sus datos de antes).
- Grupos de páginas propios del sitio: config `robots_grupos` => ['Nombre' => ['/ruta/', ...]].
- No toca robots.txt, sitemap ni llms.txt del sitio: eso sigue igual que antes (apagado hasta "Prender").

## Panel con la estética de Exxit (0.12.0)
- El panel se ve como el Panel de Exxit (habi-core: components/Panel/Marco y Sidebar): fondo crema, cabecera blanca con
  borde ámbar, menú a la izquierda por grupos (General, Sitio, Clientes, Buscadores, Propios de este sitio, Sistema),
  íconos de trazo de un color y sin emojis en los títulos.
- El editor visual (tipo Elementor) es una sección más del menú: solo ahí se ven su barra y la página.
- Estadísticas, Robots y los módulos propios ocupan toda la sección. La sección abierta queda en la dirección
  (#estadisticas, #robots, #editor…), así se puede recargar o pasar el link.
- Menú y tarjetas del Inicio salen de una sola lista: `secciones()` en assets/admin.js.

## Editar páginas HTML sin tocar los archivos: "capa HTML" (0.13.0)

Para sitios cuyas páginas las arma un programa (Quicklift, Tasador IA) o que se publican desde git
(Matde, Habi). Con `'capa_html' => true` en la configuración:

- El escaneo marca cada `.html` como página "de capa": el CMS **nunca escribe** el archivo.
- Lo que se cambia en el editor se guarda en `cms/data` y se aplica al vuelo cuando alguien pide la página,
  por medio de `cms/capa-html.php`. Así los cambios sobreviven al próximo armado o deploy.
- `capa-html.php` resuelve la dirección igual que el servidor (`/x/` → `x/index.html`, `/x` → 301 a `/x/`,
  `.html` directo, si no existe → la página 404 del sitio) y también anota robots (Robots común).
- El sitio necesita esta regla en su `.htaccess`, antes del bloque de Robots:

```
RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$
RewriteCond %{REQUEST_URI} !^/(cms|api|panel)/
RewriteCond %{REQUEST_URI} (/|\.html)$
RewriteRule ^ /cms/capa-html.php [L]
```

Si falta la regla, el sitio se ve como siempre (sin los cambios del panel): nunca se rompe.
Si el programa vuelve a armar la página y en el lugar de un cambio ahora hay otra etiqueta (ej. un título pasó
a ser un párrafo), ese cambio no se pone: sale la página como vino (0.13.1).
Los robots que pasan por Robots (registro.php) también ven la página con los cambios (0.13.2).

## Volver a Site Control (0.13.3)

Quien entra al Panel desde Site Control ("Entrar al Panel") ve arriba el botón **← Site Control**, que lo lleva de vuelta
a sites-control.habi.ar. Quien entra con usuario y clave propios del sitio (empleados, clientes) no lo ve. Otra dirección:
config `'central_url'`.

## Panel único (0.15.0)

Pedido de Juan: "un panel único con una lógica modular". Ya no hay pantallas metidas en un cuadro (iframe):
Estadísticas, Robots y las pantallas propias de cada sitio (ej. Tasaciones de Tasador IA) salen con **el mismo
encabezado y el mismo menú** que el resto del panel, como una sección más.

- `cms/marco.php` arma ese marco desde el servidor. Una pantalla lo usa con una línea, después de comprobar la sesión:
  `require_once '<ruta>/cms/marco.php'; cms_marco_envolver('Título', 'id-de-la-sección');`
  (opcional `['ocultar' => '.su-barra-vieja']` para esconder lo que repetía el encabezado).
- La pantalla no cambia nada más: el marco toma lo que imprime, pone sus estilos solo adentro de la sección (así no
  pisa el resto del panel) y le pone el encabezado y el menú alrededor. Si algo falla, sale la pantalla como siempre.
- Si la persona no entró al panel común (ej. usa la clave vieja de una pantalla propia), la pantalla se ve igual que antes.
- El menú, las tarjetas del Inicio y el marco salen de **una sola lista**: `cms_panel_secciones()` en `cms/marco.php`
  (el panel la recibe por `api.php`). Sumar una sección = sumarla ahí, o un módulo propio con su `modulo.json`.
- Módulos propios con `grupo` van en ese grupo del menú (ej. Tasador: Tasaciones y Contactos en "Clientes").


## Panel en el celular (0.23.0)
Igual que el Panel de las tiendas. Lo arma `cms/assets/movil.js` (hasta 900 px) leyendo el menú y el encabezado que ya
existen, así una sección nueva aparece sola. Sin ese archivo queda el menú de antes.
- Arriba, fijo: logo (al bajar, el nombre de la sección), **lupa** y el círculo de **Tu cuenta** (ver sitio, otros paneles, salir).
- Abajo, fijo: hasta 4 atajos y **Menú**, una hoja con buscador, "Últimas que usaste" y la lista por grupos.
- "Atrás" del teléfono cierra la hoja o vuelve a la sección anterior.
- Palabras del buscador: `PALABRAS` en `movil.js`. Nombres cortos de la barra: `CORTO`.
- En el Editor visual, **Publicar** flota arriba de la barra cuando hay cambios.
- Las pantallas con marco ocupan el ancho del celular (no quedan cortadas a la derecha).
- El panel pide sus archivos con la fecha del archivo (`?v=`), así nadie se queda con una versión vieja guardada en el
  navegador después de una actualización (eso hacía que Estadísticas se viera "panel adentro del panel").

## Selector de paneles (0.16.0)
El botón "← Site Control" del encabezado pasa a ser **Site Control** con ícono de cuadritos y una lista que se
despliega: primero Site Control (todos los sitios) y después los paneles de los otros sitios y tiendas. El sitio
actual aparece marcado "Estás acá". Tocar otro lleva a `https://sites-control.habi.ar/ir/<id>`, que entra a ese
panel con los permisos de la persona.
- La lista la da Site Control (`POST /api/paneles`), pedida por el servidor del sitio con un pase firmado con su
  `central_secreto` sobre `"paneles." + contenido`. Se guarda 6 horas en `cms/data/central-paneles.json`; si Site
  Control no contesta se usa la última y no se reintenta por 10 minutos (el panel nunca espera más de 3 segundos).
- Sin `central_secreto`/`central_id`, o si Site Control no contesta nunca, la lista trae solo "Site Control".
- Lo ve quien entró desde Site Control (igual que antes). Código: `cms_marco_selector()` en `cms/marco.php`.

## Logo del sitio en el panel (0.17.1)

El encabezado del panel muestra el logo del sitio (en vez del ícono genérico); tocarlo abre el sitio.
Se elige en `cms/config.php` con `'logo' => '/ruta/al/logo.svg'` (desde la raíz del sitio, versión para fondo claro).
Si no está, el panel busca `logo.svg|png|webp` en la raíz, `assets/`, `assets/img/`, `img/` e `images/`; si no encuentra nada, queda el ícono de siempre.

## Marca (0.26.0)

Los logos, los colores y la forma de hablar de cada sitio. **Se carga en un solo lugar: Site Control → Marca.** En el Panel del
sitio se ve, y el botón lleva a Site Control: así nunca hay dos versiones que se pisen.

- **Instalarlo no cambia nada.** Sin una marca publicada la página sale igual, byte por byte.
- Site Control manda la marca firmada (`central.php`, acción `marca`: leer, probar, publicar, quitar). El sitio guarda su copia en
  `cms/data/marca.json` y los logos en `cms/uploads/marca/`. En las visitas no se le pregunta nada a Site Control.
- Al salir la página se agrega una hoja mínima, `<style id="marca">:root{…}</style>`, solo con los colores cambiados. No es un
  archivo más para bajar. No toca títulos, textos ni datos para Google. Si algo falla, sale la página como siempre.
- **Probar**: deja una versión que ve solo quien tiene el link (`?marca_prueba=…`, 24 horas, los buscadores no la guardan).
- **Desinstalar**: la marca y los logos van a la copia y el sitio vuelve a su hoja de estilos.
- Otros módulos leen la marca con `cms_marca_leer()` (`colores`, `logos`, `datos`: frase, tono, trato, palabras…).

Para sumarlo a un sitio, en su `cms/config.php` se dice qué variable de su hoja de estilos es cada color:

```php
'marca' => [
    'css'       => 'css/styles.css',
    'variables' => ['--primary' => 'principal', '--primary-dark' => 'principal:-15', '--primary-rgb' => 'principal:rgb', '--ink' => 'texto'],
    'logos'     => ['claro' => ['/assets/img/logo-color.svg'], 'oscuro' => ['/assets/img/logo-blanco.svg']],
    'pares'     => [['#FFFFFF', 'principal'], ['texto', 'fondo']],
],
```

`pares` dice qué color va arriba de cuál: Site Control avisa si no se lee. Un sitio con los colores escritos a mano en su hoja
primero los pasa a variables con el mismo valor (se tiene que ver igual). El sitio tiene que usar la capa (`capa-html.php`) o el puente (`puente.php`).

Si las páginas salen directo del archivo (config `'editor_html'`, como Habi), al final del `.htaccess` va esta regla. Sin una
marca publicada no hace nada y la página sale del archivo; al quitar la marca o desinstalar el módulo se apaga sola:

```apache
RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$
RewriteCond %{REQUEST_URI} !^/(cms|panel)/
RewriteCond %{REQUEST_URI} (/|\.html)$
RewriteCond %{DOCUMENT_ROOT}/cms/data/marca.json -f [OR]
RewriteCond %{QUERY_STRING} (^|&)marca_prueba=
RewriteRule ^ /cms/capa-html.php [L]
```
