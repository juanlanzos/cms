<?php
declare(strict_types=1);
/* Instalar / desinstalar el editor visual. No toca ninguna página: en modo literal (config 'editor_html') los cambios ya
   están escritos en los archivos del sitio; en los demás modos siguen guardados en cms/data y se siguen viendo. */

function cms_modulo_editorVisual_instalar(): string
{
    if ((cms_config()['editor'] ?? true) === false) {
        throw new InvalidArgumentException('Las páginas de este sitio se arman con un programa: el editor visual todavía no se puede usar acá');
    }
    return '';
}

function cms_modulo_editorVisual_desinstalar(): string
{
    return 'Se sacó el editor. Las páginas quedan como están, con todos los cambios que se hicieron.';
}
