<?php
/**
 * PUENTE para sitios hechos en PHP. Una sola línea al principio de la cabecera común del sitio
 * (antes de mandar cualquier HTML):
 *
 *     @include $_SERVER['DOCUMENT_ROOT'] . '/cms/puente.php';
 *
 * Prende, solo si el módulo está instalado en el servidor:
 * - Marca: los colores y logos cargados en Site Control.
 * - Variables: {{nombre}} en cualquier texto que arme PHP.
 * - Capa: los cambios del editor del CMS sobre las páginas de config.php → paginas_php.
 * - Robots: anota cuándo vienen Google, Bing y las IA.
 *
 * Mientras no haya nada instalado la página sale exactamente igual. Ante cualquier error, también.
 */
declare(strict_types=1);

if (empty($GLOBALS['cms_puente_on']) && PHP_SAPI !== 'cli') {
    $GLOBALS['cms_puente_on'] = true;
    try {
        require_once __DIR__ . '/lib.php';
        require_once __DIR__ . '/modulos.php';
        if (cms_modulo_instalado('marca')) {
            require_once __DIR__ . '/modulos/marca/marca.php';
            cms_marca_empezar();
        }
        if (cms_modulo_instalado('variables')) {
            require_once __DIR__ . '/modulos/variables/variables.php';
            cms_variables_empezar();
        }
        require_once __DIR__ . '/capa.php';
        cms_capa_empezar();
        if (cms_modulo_instalado('robots')) @include __DIR__ . '/modulos/robots/anotar.php';
    } catch (Throwable $e) {
        error_log('CMS puente: ' . $e->getMessage());
    }
}
