<?php
/**
 * Configuracion del CMS.
 *
 * setup_code: la clave para crear el PRIMER admin principal.
 *   - Mientras este vacia, nadie puede crear el primer usuario (proteccion).
 *   - Poné una palabra cualquiera, entrá a /cms/, creá tu usuario y listo.
 *   - Una vez creado el primer admin, esta clave ya no se usa.
 *   (Si instalaste con instalar.php no hace falta: el usuario ya se creó.)
 *
 * Actualizaciones (botón "Actualizar" del panel):
 *   update_repo   : de qué repositorio de GitHub se baja el código.
 *   update_branch : qué rama (normalmente 'main').
 *   update_token  : solo si el repositorio es privado. Un token de GitHub de
 *                   SOLO LECTURA. Se escribe acá en el servidor, nunca por chat.
 *
 * Copia en GitHub (un commit automático cada vez que se guarda):
 *   git_repo   : repositorio donde se guarda (ej. 'usuario/mi-sitio'). Vacío = desactivado.
 *   git_branch : rama (si no existe, se crea desde la principal).
 *   git_path   : carpeta del repo donde va el sitio ('' = la raíz).
 *   git_token  : token de GitHub con permiso de ESCRITURA (Contents: read and write)
 *                solo para ese repo. Se escribe acá en el servidor, nunca por chat.
 *
 * Site Control (ver estado, actualizar y módulos desde sites-control, sin entrar al panel):
 *   central_id      : el id de este sitio en Site Control (ej. 'brandgger').
 *   central_secreto : el MISMO secreto que tiene Site Control (CENTRAL_SECRETO), 32 caracteres o más.
 *                     Se escribe acá en el servidor, nunca por chat ni en el repositorio. Vacío = apagado.
 *
 * Copias (Site Control las baja todos los días y van a Drive): entra siempre cms/data, cms/uploads y config.local.php.
 *   copia_extra : otras carpetas o archivos que no están en GitHub (ej. ['../habi_panel_datos', 'includes/smtp-config.php']).
 *
 * Formularios (módulo): site_domains = dominios propios además del que está en la barra
 *   (ej. ['misitio.com', 'misitio.com.ar']); lo que llega desde otro sitio se toma como spam.
 */
return [
    'site_name'     => 'Sitio del cliente',
    'setup_code'    => '',
    'update_repo'   => 'juanlanzos/cms',
    'update_branch' => 'main',
    'update_token'  => '',
    'git_repo'      => '',
    'git_branch'    => 'contenido',
    'git_path'      => '',
    'git_token'     => '',
    'central_id'      => '',
    'central_secreto' => '',
    'copia_extra'     => [],
    'site_domains'    => [],
];
