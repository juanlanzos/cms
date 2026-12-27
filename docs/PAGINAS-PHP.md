# Páginas PHP (el CMS edita sitios hechos en PHP)

El CMS nació para páginas `.html`. Desde la 0.10 también edita páginas que arma PHP (San Blas, Packland, Tasador…),
sin tocar el código PHP.

## Cómo se prende
1. En `cms/config.php` del sitio, la lista de páginas editables (dirección => nombre):
   ```php
   'paginas_php' => ['/' => 'Home', '/faq/' => 'FAQ', '/es/' => 'Home (ES)'],
   ```
2. En la cabecera común del sitio (lo primero que corre en cada página), una línea:
   ```php
   require $_SERVER['DOCUMENT_ROOT'] . '/cms/capa.php'; cms_capa_empezar();
   ```
3. En el panel, **Buscar páginas nuevas o cambiadas**: el CMS se pide a sí mismo cada página (con un permiso firmado
   que dura 2 minutos) y guarda lo que arma PHP como molde. Si el sitio no se puede pedir a sí mismo por su dominio,
   poner `'capa_base' => 'https://otra-direccion'` en `config.local.php`.

## Cómo funciona
- Se edita igual que una página HTML (habilitar partes, textos, fotos, enlaces).
- Guardar no escribe archivos: en cada visita, `cms_capa_empezar()` toma lo que arma PHP y le pone los cambios
  guardados. Lo que PHP cambia solo (fechas, listas) sigue cambiando.
- Una página PHP sin cambios guardados ni se toca. Si solo tiene metadatos (Google y redes), se cambian esas etiquetas y nada más.
- **Nunca rompe la página**: ante cualquier error, sale tal cual la arma PHP (y queda anotado en el error_log).
- Las partes se ubican por posición, como en las páginas HTML: si se cambia la estructura del PHP, volver a
  "Buscar páginas" y revisar la página en el panel.
- El CMS no borra ni pasa a borrador páginas PHP (se sacan de la lista en config.php).
- Variables: en páginas PHP, `cms_variables_empezar()` (módulo Variables) cambia `{{nombre}}` en toda la página.
