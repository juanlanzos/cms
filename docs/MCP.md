# Conectar una IA (módulo `mcp`, 0.22.0)

Pedido de Juan (27-dic): una dirección y un código para conectar el sitio a cada IA y hacer desde ahí lo que hace el panel.

## Para usarlo
1. **Módulos → Conectar una IA → Instalar**. Aparece en el menú, en Sistema (solo admin principal).
2. Copiar la **dirección** (`https://<sitio>/cms/mcp.php`), crear un **código** y pegarlos en la IA. El código se ve una sola vez.
3. Cada IA lleva su código y su permiso: *Solo mirar*, *Mirar y cambiar* o *Todo*. Aparte se elige si puede leer los mensajes de contacto.

Qué acepta cada una (revisado el 27-dic-2026): Claude en todos los planes; ChatGPT completo en Business, Enterprise y Edu;
la app de Gemini solo en Estados Unidos y en inglés. Claude Code, Cursor, Gemini CLI y otros usan el código como
`Authorization: Bearer habi_…`.

## Qué queda solo en el panel
Usuarios y permisos, claves (SMTP, Google, Bing), el código que se inserta en el sitio, actualizar el CMS y estas conexiones.
Lo delicado (borrar, despublicar, cambiar la dirección de una nota publicada, metadatos generales, robots.txt, módulos)
pide permiso *Todo* y `confirmar: true`; sin eso contesta qué va a pasar y no hace nada.

## Por dentro
| Archivo | Qué hace |
|---|---|
| `cms/mcp.php` | La dirección. MCP por HTTP sin sesiones, versiones 2025-03-26 a 2025-11-25 y 2026-07-28 |
| `cms/modulos/mcp/herramientas.php` | Lista de lo que puede hacer una IA. Cada una arma el mismo pedido que el botón del panel |
| `cms/modulos/mcp/entrada.php` | Conexión OAuth: la página donde se pega el código, y las llaves |
| `cms/modulos/mcp/conexiones.php` | Conexiones, permisos y registro |
| `cms/assets/mcp.js` | La pantalla del panel |

- `mcp.php` deja el pedido en `$GLOBALS['cms_api_pedido']` y corre `api.php`: mismas validaciones y copias que el panel.
- La conexión actúa como quien la creó. Si esa persona deja de ser admin principal, deja de andar.
- Se guarda solo la huella de códigos y llaves (`data/mcp.json`). La llave de la IA dura 1 hora y se renueva; sin uso por 90
  días hay que volver a poner el código. Cambiar el código, pausar o quitar corta en el momento.
- La llave solo se entrega a Claude, ChatGPT o un programa de la propia computadora. Para sumar otra IA: config
  `'mcp_destinos' => ['https://…/callback' => 'Nombre']`.
- Fotos por enlace: solo https, nunca direcciones de la red interna, hasta 8 MB.

**Regla**: toda acción nueva del panel se suma a `herramientas.php` en el mismo cambio.

## Sitios que se publican desde GitHub
La regla va en el `.htaccess` del repo, apenas después de `RewriteEngine On`:
```
RewriteRule ^\.well-known/oauth-protected-resource(/.*)?$ /cms/mcp.php?paso=recurso [L]
RewriteRule ^\.well-known/(oauth-authorization-server|openid-configuration)(/.*)?$ /cms/mcp.php?paso=servidor [L]
```
En los demás la pone el módulo al instalarse.

## Probarlo
`node herramientas/probar-mcp.js http://127.0.0.1:<puerto> <usuario> <clave>`, siempre contra una copia: crea, cambia y borra.
