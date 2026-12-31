# CMS para HTML plano (versión 0.8)

Un panel tipo "Elementor simple" para cualquier sitio hecho en HTML, **sin WordPress y sin base de datos**.

## La idea en 4 pasos

1. **Copiás la carpeta `cms/`** al lado de los `.html` del cliente (en el servidor).
2. **Escanear**: el sistema encuentra todas las páginas `.html` y guarda una copia intacta de cada una (el "molde").
3. **Admin principal** (vos): hacés clic en cualquier parte de la página (un título, una foto, un botón, una sección) y la cambiás: texto, link, imagen, color, tamaños, espacios, mostrar/ocultar… Siempre se puede editar todo.
   En **⚙ Configuración** elegís qué páginas y qué partes puede cambiar el admin de contenidos.
4. **Admin de contenidos** (el cliente): ve la página con las partes habilitadas marcadas en verde, hace clic, cambia lo permitido y toca **Guardar y publicar**.

Al publicar, el sistema arma el HTML final (molde + cambios) y lo escribe encima del `.html` real. Antes guarda una copia de seguridad.

## Cómo instalarlo en un cliente (forma fácil)

1. Entrá al panel de cualquier sitio que ya tenga el CMS (por ejemplo cms.habi.ar), andá a **Usuarios** y tocá **⬇ Descargar instalador**. Baja un solo archivo: `instalar.php`.
   (También se puede armar desde la terminal: `php cms/installer/build.php > instalar.php`.)
2. Subí `instalar.php` a la carpeta donde está el `index.html` del cliente (FTP o administrador de archivos del hosting).
3. Abrí `https://sitio-del-cliente.com/instalar.php`, poné el nombre del sitio, tu usuario y tu contraseña, y tocá **Instalar**.
4. Listo: se crea la carpeta `cms/`, tu usuario de admin principal, se escanean las páginas y el instalador se borra solo. Desde **Usuarios** creás el usuario del cliente como "Admin de contenidos".

Requisitos: hosting con PHP 8. Con Apache la carpeta `cms/data` queda protegida sola (`.htaccess`). Con Nginx el instalador avisa si hay que agregar el bloqueo a mano.

La forma manual (copiar la carpeta `cms/` y poner una clave en `setup_code` de `cms/config.php`) sigue funcionando.

## Actualizar el código (botón ⟳ Actualizar)

El admin principal tiene un botón **⟳ Actualizar** arriba. Busca en GitHub la última versión del CMS y, si hay una nueva, la instala:

- Reemplaza **solo el código** de `cms/`. **Nunca toca** los contenidos, usuarios, moldes (`cms/data/`), las fotos (`cms/uploads/`) ni `cms/config.php`.
- Antes guarda una copia del código viejo en `cms/data/backups/codigo-<fecha>/`.
- De dónde baja se configura en `cms/config.php`: `update_repo` (ej. `juanlanzos/cms`) y `update_branch` (normalmente `main`).
- Si el repositorio es **privado**, hace falta `update_token`: un token de GitHub de **solo lectura** para ese repo. Se escribe en el `config.php` del servidor, nunca se manda por chat.

## Dónde queda cada cosa

| Carpeta / archivo | Qué guarda |
|---|---|
| `cms/data/originals/` | El molde de cada página (nunca se toca) |
| `cms/data/schema/` | Qué partes y qué propiedades habilitó el admin principal |
| `cms/data/content/` | Los valores que cargó el admin de contenidos |
| `cms/data/backups/` | Las últimas 20 versiones publicadas de cada página |
| `cms/data/users.json` | Usuarios (contraseñas cifradas) |
| `cms/data/meta.json` | Metadatos cambiados desde el panel (general y por página) |
| `cms/data/globals.json` | Partes comunes (menú, pie): qué se edita y sus contenidos |
| `cms/uploads/` | Fotos subidas desde el panel |
| `cms/data/medios.json` | Descripción y datos de cada foto de la biblioteca |

## Si el cliente cambia su HTML

Subís el `.html` nuevo y tocás **Escanear sitio**: el sistema detecta que el archivo cambió y lo toma como molde nuevo.
Ojo: si la estructura de la página cambió mucho, conviene revisar las partes habilitadas, porque cada parte se ubica por su posición en la página.

## Carpeta de ejemplo

`index.html`, `nosotros.html`, `css/` e `img/` son un sitio de prueba ("Café La Esquina") para ver el sistema andando. En `docs/capturas/` hay fotos de cómo se ve.

## Novedades v0.39.1: sin barritas sueltas en las solapas de Estadísticas

En Windows aparecía una barra de desplazamiento vertical chiquita al lado de las solapas. Las solapas siguen deslizándose al costado en el celular.

## Novedades v0.39.0: Estadísticas en solapas, con lo mejor de las dos pantallas de Tasador
- Solapas Resumen, Páginas, Recorridos, Usuarios, Sesión por sesión y Qué hacen. Embudo con pasos a elección, cuánto bajan en
  cada página, qué hizo cada usuario paso a paso, y períodos Esta semana, Último año y Todo.
- Datos nuevos para tarjetas y columnas: usuarios nuevos, los que volvieron, los que convierten, los que se fueron sin hacer nada.
- Las tablas de Estadísticas y Robots se ordenan tocando el título de la columna y tienen buscador, que mira todas las filas.
- Un sitio puede mandar sus propias acciones y traer lo que midió otro contador. Ver `docs/MODULOS.md`.

## Novedades v0.38.0: notas sobre el panel con clic derecho

- Clic derecho sobre cualquier parte del panel (en el celular, el botón de arriba): una nota y, si se quiere, me gusta o no me gusta.
- En el Inicio se ve cada nota y qué se hizo. Site Control las junta en su Bitácora. Ver `docs/MODULOS.md`.

## Novedades v0.37.0: bloques guardados y guardar sin publicar

- Botón derecho → **Guardar como bloque**, y después se pone en cualquier página desde Agregar → Guardados.
- **Guardar sin publicar** deja los cambios guardados y da un link para mostrarlos; la página del sitio no cambia hasta Publicar.
- Solo en los sitios con el editor que escribe el HTML. Ver `docs/MODULOS.md`.

## Novedades v0.35.0: el Inicio dice qué mirar primero

- Un bloque arriba con lo que anda mal, por qué y qué hacer; si está todo bien, lo dice en una línea.
- Usuarios, Contactos y Vistas muestran cuánto cambiaron contra el período anterior. Ver `docs/MODULOS.md`.
## Novedades v0.23.5: Site Control saca a una persona del panel
- `central.php` acepta `desactivar` (pase firmado de Site Control): borra el usuario de esa persona si lo había creado
  Site Control y su sesión deja de valer al instante. Los usuarios propios del sitio (con su clave) no se tocan.
## Novedades v0.23.4: siempre se ve en qué sitio estás

- El nombre del sitio es lo más grande de la cabecera, en compu y en celular; "Panel de administración" y tu usuario quedan chicos abajo. En el celular, debajo del nombre, va la sección abierta.
- Al subir fotos se lee a qué sitio van: "Fotos de …", "Subir fotos a …" y el aviso "Foto subida a …".

## Novedades v0.23.3: páginas PHP en servidores que no llegan a su propio dominio

- Al buscar páginas PHP, si el dominio no contesta desde el mismo servidor (pasó en San Blas), se las pide directo a sí mismo. Si igual falla, dice el motivo.

## Novedades v0.23.2: las páginas PHP aparecen solas en el Editor visual

- En un sitio con `paginas_php`, el Editor visual no salía en el menú hasta que alguien tocara **Configuración → Buscar páginas** (pasó en San Blas). Ahora el panel las busca solo la primera vez que entra el admin principal, y cada vez que se suma una dirección a `config.php`.
- Si alguna página no contesta, el aviso dice cuál.
- En un sitio que llama a la capa adentro de `<head>`, una página editada salía con el `<!DOCTYPE>` y el `<html>` repetidos. Arreglado.

## Novedades v0.23.1: Estadísticas y Robots sin cortes en el celular
- Una tabla ancha se desliza dentro de su tarjeta; antes empujaba la tarjeta fuera de la pantalla. Los nombres ya no se parten al medio.
- Las barras de arriba y de abajo son de color pleno: ya no se transparenta lo que pasa por detrás.

## Novedades v0.23.0: el panel en el celular, más simple
- Arriba: logo, lupa y tu cuenta. Abajo: atajos y **Menú** en una hoja, con buscador y últimas secciones usadas.
- El "atrás" del teléfono cierra el menú o vuelve a la sección anterior; ya no saca del panel.
- **Editor visual**: el botón **Publicar** quedaba fuera de la pantalla en el celular; ahora flota abajo cuando hay cambios.
- Fechas de Estadísticas y de Robots ya no quedan cortadas. En la compu no cambia nada. Ver `docs/MODULOS.md` → "Panel en el celular".

## Novedades v0.22.1: PHP 8.0 y páginas que nombran "<svg>" en el CSS

- En hostings con PHP 8.0 no se podía guardar el tablero del Inicio (faltaba una función de PHP 8.1).
- Una página que nombraba `<svg>` dentro de su CSS o de un script no se podía editar: el panel la veía vacía.

## Novedades v0.22.0: conectar una IA

- **Conectar una IA** (módulo nuevo, sección en Sistema): el panel da una dirección y un código. Se pegan en Claude, ChatGPT u otra IA y desde ahí se le piden los cambios al sitio, sin entrar al panel.
- Un código por IA, con permiso propio: solo mirar, mirar y cambiar, o todo. Se pausa, se cambia o se quita cuando se quiera, y queda anotado qué cambió cada una.
- Borrar, despublicar, cambiar direcciones o instalar módulos pide confirmación. Usuarios, claves y código del sitio quedan solo en el panel.
- Viene apagado: hay que instalarlo en Módulos. Cómo funciona: `docs/MCP.md`.

## Novedades v0.21.1: fotos de la biblioteca siempre a la vista

- Si el hosting no deja pasar las miniaturas (pasa en Quicklift: su antivirus frena `mini.php`), la biblioteca muestra la foto entera en lugar de un cuadro vacío.

## Novedades v0.21.0: el editor visual, más ordenado

- **Barra**: íconos del mismo estilo que el resto del panel (sin emojis), botones parejos y **Publicar** a la derecha. En pantallas angostas queda el ícono solo y el nombre sale al pasar el mouse.
- **Columna**: al elegir una parte se ve solo esa parte, con su nombre, el camino hasta ella y las pestañas Contenido / Estilo / Avanzado. La ayuda y los atajos quedan plegados en **Ayuda y atajos**. La lista de partes va agrupada: Encabezado, Pie de página y En esta página.
- **Módulos, Secciones, Estructura y Agregar**: mismo encabezado con flecha para volver, textos más cortos y filas parejas.
- Las páginas PHP ya no ofrecen **Pasar a borrador**: ese botón siempre daba error en esas páginas.
- Es solo la pantalla del panel: no cambia nada de lo que ve quien visita el sitio.

## Novedades v0.20.1: menú por categorías

- **Menú de la izquierda por categorías** (General, Sitio, Clientes…): se toca una y se despliega; las otras se cierran. Al entrar queda abierta la de la pantalla en la que estás. Con el menú plegado se ven los íconos de todas.

## Novedades v0.20.0: biblioteca de fotos y editor de notas nuevo

- **Biblioteca de fotos** (sección nueva): todas las fotos del sitio en un lugar. Lo que se sube desde una nota o desde el editor visual también queda ahí. Se busca, se describe, se recorta, se gira, se achica y dice en qué notas y páginas se usa. Borrar tiene **Deshacer**.
- **Notas**: la foto se elige de la biblioteca o se sube, y se achica arrastrando la esquina o con 25 / 50 / 75 % / Entera; va al centro o al costado del texto, con epígrafe y enlace. También se agregan galerías, videos, botones, recuadros, columnas, preguntas, tablas e índice.
- **Modo experto**: la misma nota en Visual, en HTML (con colores, buscar, ordenar y aviso de etiquetas sin cerrar) o en Texto.
- Las notas nuevas empiezan como borrador, se guardan las últimas versiones de cada una, y avisa si otra persona la cambió mientras tanto.
- Las fotos grandes se achican solas antes de subir (2000 px de lado como máximo).
- Al guardar una nota se sacan los programas (script) y los videos o mapas que no sean de YouTube, Vimeo, Spotify o Google Maps.

## Novedades v0.19.0: editor siempre en Editar, menú que se pliega y Metadatos

- **Editor visual sin modos**: se fue el botón "Qué se edita / Editar". El admin principal hace clic en cualquier parte y la cambia. Que él cambie algo no le abre esa parte al admin de contenidos: eso se elige en Configuración.
- **Menú de la izquierda**: se pliega con « y quedan solo los íconos. Cada navegador recuerda cómo quedó.
- **🧩 Módulos se llena solo**: si el encabezado, el menú o el pie son iguales en todas las páginas, se detectan solos y se editan una vez. Los que dicen cosas distintas (por ejemplo, otro idioma) no se tocan: se pueden hacer módulo a mano.
- **Metadatos** (sección nueva, y botón "🔎 Google y redes" en el editor): título, descripción y foto para Google y para compartir.
  - **General**: texto que se suma al final de los títulos, descripción para las páginas que no tienen, nombre del sitio y foto.
  - **Cada página**: reemplaza lo general o le suma. Avisa si hay títulos o descripciones repetidos.
  - Nada cambia en el sitio hasta que se edita. Vale para páginas HTML y PHP, y no deja etiquetas dobles.
- En celular, las secciones del panel usan toda la pantalla.

## Novedades v0.18.1: aviso a Bing solo y arreglo al crear páginas

- **Aviso a Bing (IndexNow)**: cuando una página es nueva, cambia o se saca, el sitio le avisa solo a Bing. Antes avisaba nada más que al crear una página o guardar una nota. Se prende en cada sitio con su clave: ver docs/MODULOS.md.
- Con el módulo Robots instalado, "Nueva página" daba error y dejaba la página publicada pero fuera de la lista del panel. Ahora se crea bien.

## Novedades v0.18.0: entrada más segura y panel más rápido

- **Tope de intentos para entrar**: después de 6 claves equivocadas (o 30 desde la misma conexión) hay que esperar 15 minutos. Desde Site Control se puede entrar igual. Se anota en `cms/data/ingresos-fallidos.json`, sin guardar usuarios ni conexiones a la vista.
- **La letra del panel sale del propio sitio** (`cms/assets/plus-jakarta-sans.woff2`), sin esperar a Google.
- **Site Control no hace esperar**: la lista de los otros paneles se renueva después de mostrar la página, y la consulta de "hay versión nueva" se guarda 10 minutos.
- La versión nueva se muestra con el título del cambio, no con "Merge pull request…".

## Novedades v0.17.0: tablero en el Inicio
- El Inicio del panel arranca con un tablero: visitantes, contactos, páginas más vistas, robots, mensajes y números o notas propios.
- **Editar tablero** deja elegir el dato, el período (7, 30 o 90 días), el título y el tamaño de cada tarjeta, moverla o sacarla. Se guarda solo y tiene **Deshacer**.
- Cada usuario tiene el suyo (`data/tablero.json`, no se sube a GitHub). Código: `cms/tablero.php` y `cms/assets/tablero.js`.

## Novedades v0.10.1: entrar al panel desde Site Control
- Botón "Entrar al Panel" de Site Control: entra sin clave con un pase de un solo uso (`cms/central.php?pase=…`).
  Detalle en `docs/MODULOS.md`.

## Novedades v0.10: páginas PHP
- El CMS ahora edita también páginas que arma PHP, sin tocar el código: los cambios se ponen en cada visita y, ante
  cualquier error, la página sale como siempre. Ver `docs/PAGINAS-PHP.md`.
- Variables 1.1: HTML simple (enlaces, negrita), nota, copia de cada guardado, `{{precio_numero}}` automático y uso en
  sitios PHP (`cms_variables_empezar()`).
- Estadísticas 1.1: recorridos, tiempo, clics de contacto, fuentes (utm/gclid) y ventas unidas a la visita, con informe
  completo (`cms/modulos/estadisticas/panel.php`). Los datos y el contador viejo siguen sirviendo.
- Robots 1.1: robots.txt, sitemap.xml, llms.txt y llms-full.txt armados solos, e IndexNow al publicar.
- Módulo **Blog** (traído de San Blas): notas desde el panel, /blog/ con el diseño del sitio, sitemap e IndexNow.

## Novedades v0.9: Variables
- Módulo **Variables** (mismo nombre que en las tiendas): escribís `{{precio}}` o `{{telefono}}` en cualquier texto y
  al publicar se cambia por su valor. En el editor se sigue viendo `{{…}}`. Al guardar una variable se vuelven a
  publicar todas las páginas. Configuración → 🔤 Variables.

## Novedades v0.8: Estadísticas y Robots
- Módulo **Estadísticas**: personas, páginas, de dónde vienen y dispositivo, sin cookies ni Google.
- Módulo **Robots**: qué robots de buscadores e IA leen el sitio y quién llega desde una IA.
- Los módulos pueden traer `instalar.php` (qué hacer al instalar y desinstalar) y un resumen para el panel y Site Control.
- `config.local.php` (solo en el servidor) pisa a `config.php`; `herramientas/instalar-en-repo.sh` pone el CMS en otro sitio.

## Novedades v0.7: módulos y Site Control
- **Módulos**, igual que en las tiendas (habi-core): mismo nombre, versión para sitios simples. Vienen con el CMS
  y se actualizan con él; cada sitio elige cuáles tiene (Configuración → 🧩 Módulos, solo admin principal).
  Desinstalar guarda una copia de sus datos en `cms/data/backups/` y los borra. Detalle: `docs/MODULOS.md`.
- Primer módulo: **Formularios** (el formulario de contacto anti-spam de Brandgger, ahora para cualquier sitio).
- **Site Control** puede ver la versión, actualizar e instalar módulos sin entrar al panel (`cms/central.php`).
  También baja una copia diaria de lo cargado (`cms/data`, `cms/uploads` y las carpetas de `copia_extra`).
  Se prende poniendo `central_id` y `central_secreto` en `cms/config.php` del servidor (nunca en el repo).
- El número de versión está en `cms/VERSION`.

## Novedades v0.6

- **＋ Agregar** (como los widgets de Elementor): bloques básicos listos para usar —slider de imágenes, carrusel de logos, título/texto/botón, imagen y texto, galería— y **De este sitio**: una copia de cualquier sección de cualquier página (con su diseño, partes editables y contenidos). Se elige dónde va.
- **Todo editable**: *Habilitar todo* (con la opción Estructura) detecta los grupos repetidos (logos, tarjetas, fotos) y los deja como listas para agregar, duplicar, ordenar y sacar; cada sección queda con espacios y fondo, y los contenedores intermedios (por ejemplo, un carrusel) con padding y margin.
- Al elegir una parte, **Está adentro de:** permite subir al contenedor o a la sección para cambiar sus espacios.
- En el editor, los carruseles quedan quietos y sin los clones de la animación, para poder hacer clic en cada logo.

## Novedades v0.5

- **Publicar arriba a la derecha** (verde), con **↶ Deshacer / ↷ Rehacer** (también Ctrl+Z, Ctrl+Y y Ctrl+S para publicar).
- **☰ Estructura**: el árbol de la página (módulos, secciones, partes) para elegir cualquier cosa, como el Navigator de Elementor.
- **🧱 Secciones**: agregar (copiando una existente), duplicar, ordenar y sacar las secciones de la página. Se activan con un clic; *Habilitar todo* también las activa.
- **Vista tablet** (768 px) además de compu y celular, y **paleta con los colores del sitio** en los campos de color.

## Novedades v0.4

- **Estética tipo constructor visual (estilo Elementor)**: barra oscura arriba, panel a la izquierda, partes en grilla de íconos, controles en pestañas **Contenido / Estilo / Avanzado** con secciones plegables, y una etiqueta flotante al pasar el mouse por la página.
- **🧩 Módulos** (encabezado, menú, pie): se editan una sola vez y se publican en todas las páginas. En cada página, el bloque **Módulos en esta página** tiene interruptores para mostrarlos u ocultarlos; en la vista **🧩 Módulos** se elige en qué páginas aparece cada uno, se renombran y se abren para editar (el panel muestra solo sus partes y la página va hasta él).
- **📄 Páginas**: administrador con buscador; cada página se puede **pasar a borrador** (sale del sitio pero se sigue editando), **activar** o **borrar** (con copia de seguridad). Las páginas nuevas se pueden crear directamente en borrador. Inicio y 404 están protegidas.
- Al elegir una parte el panel muestra solo sus controles (← Todas las partes para volver).

## Novedades v0.3

- **Panel más simple**: arriba solo lo que se usa siempre (página, ＋ Nueva página, modo, celular/compu, vista limpia, ver publicada). Escanear, Usuarios y Actualizar están dentro de **⚙ Configuración**.
- **Para empezar rápido**: en una página sin nada habilitado aparecen dos botones: **🔍 Detectar menú y pie** (los encuentra solos y los hace comunes) y **✨ Habilitar todo en esta página** (todos los textos, fotos y links de una).
- **Partes comunes (menú, pie)**: se configuran y se editan una sola vez y se publican en todas las páginas. Se reconocen en cada página por su id o sus clases (`header#siteHeader`, `footer.site-footer`). Las tiras de links del menú y del pie quedan como **lista**: el cliente puede sumar, sacar y ordenar páginas.
- **Links con selector de página**: al editar un link aparece "📄 Elegir una página del sitio…".
- **＋ Nueva página**: se crea como copia de otra (mismo diseño y partes editables), con título y dirección nuevos. Las páginas creadas desde el panel se pueden borrar (queda copia de seguridad).
- **⚙ Configuración** (admin principal): qué páginas puede ver y editar el cliente (🔒), **Habilitar todo / Deshabilitar todo** en varias páginas a la vez, eligiendo textos, imágenes y/o links, y si incluye menú y pie.
- **Commit automático en GitHub**: si en `cms/config.php` están `git_repo` y `git_token` (token con permiso de escritura solo para ese repo), cada guardado hace un commit en la rama `git_branch` con las páginas publicadas y `cms/data` (moldes, partes habilitadas, contenidos, partes comunes). Nunca sube `users.json`. Si falla, la página se publica igual y el panel avisa.

## Novedades v0.2

- **Listas de bloques**: el admin principal marca un contenedor (por ejemplo, la grilla de tarjetas) como "Lista de bloques". El admin de contenidos puede **duplicar, borrar y ordenar** las tarjetas. Lo que el principal habilita dentro de una tarjeta (el título, la foto) se aplica igual a todas.
- **Celular y compu**: arriba hay un botón 🖥 Compu / 📱 Celular. En modo celular, los colores, tamaños, espacios y "mostrar/ocultar" que se cambien valen solo para celular (pantallas de hasta 767px). Los textos y fotos son los mismos en los dos.
- **Vista previa real**: los cambios se ven tal cual van a quedar antes de tocar "Guardar y publicar".

## Lo que todavía no hace (próximos pasos)

- Agregar bloques nuevos desde una biblioteca (por ahora se duplica uno que ya existe).
- Volver a una versión anterior desde el panel (las copias ya se guardan).
- Editar textos con negritas/links adentro (hoy el texto se reemplaza como texto simple).
- Tipografías, sombras, bordes y animaciones.
