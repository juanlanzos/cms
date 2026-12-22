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
- `actualizar`: baja la última versión (igual que el botón ⟳ Actualizar).
- `modulo`: instala (`i: true`) o desinstala (`i: false`) el módulo `m`.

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
