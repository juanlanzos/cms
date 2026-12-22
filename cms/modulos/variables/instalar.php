<?php
declare(strict_types=1);
/* Variables: no toca archivos del sitio al instalar. Al desinstalar avisa que {{…}} vuelve a verse tal cual
   en las páginas que se publiquen después. */
require_once __DIR__ . '/variables.php';

function cms_modulo_variables_instalar(): string
{
    return 'Cargá las variables en Configuración → Variables y escribí {{nombre}} en cualquier texto.';
}

function cms_modulo_variables_desinstalar(): string
{
    return 'Las páginas ya publicadas quedan como están. Si se vuelve a publicar una que use {{…}}, se va a ver el nombre de la variable.';
}

function cms_modulo_variables_resumen(int $dias): array
{
    $v = cms_variables_leer();
    return ['cantidad' => count($v), 'nombres' => array_column($v, 'nombre')];
}
