<?php
/* Entrada: la misma sesión del CMS (el que entra al panel ve el informe). */
require_once __DIR__ . '/base.php';

function iniciar_sesion(): void
{
    cms_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function esta_adentro(): bool
{
    iniciar_sesion();
    return cms_user() !== null && cms_modulo_instalado('robots');
}
