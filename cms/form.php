<?php
/* Compatibilidad: el formulario ahora es el módulo "formularios" (cms/modulos/formularios). Los sitios que ya
   tenían su propio receptor con require '.../cms/form.php' (ej. Brandgger) siguen andando igual. */
require_once __DIR__ . '/modulos/formularios/form.php';
