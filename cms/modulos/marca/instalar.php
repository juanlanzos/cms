<?php
declare(strict_types=1);
/* Marca: instalar no cambia nada del sitio. Al desinstalar, marca.json va a la copia (lo hace modulos.php) y acá se
   guardan ahí también los logos; la página vuelve sola a los colores de su hoja de estilos. */
require_once __DIR__ . '/marca.php';

function cms_modulo_marca_instalar(): string
{
    return cms_marca_config()['variables']
        ? 'Listo. La marca se carga en Site Control → Marca. El sitio se ve igual hasta que publiques un cambio.'
        : 'Instalado, pero falta decir en cms/config.php qué variables de color usa este sitio (ver docs/MODULOS.md → Marca).';
}

function cms_modulo_marca_desinstalar(): string
{
    $dir = cms_marca_carpeta();
    if (is_dir($dir)) @rename($dir, cms_data('backups') . '/marca-logos-' . date('Ymd-His'));
    return 'El sitio volvió a sus colores y logos de siempre. La marca sigue guardada en Site Control.';
}
