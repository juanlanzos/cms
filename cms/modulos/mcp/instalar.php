<?php
declare(strict_types=1);
/* Conectar una IA: las IA buscan dos archivos en /.well-known/ de la raíz. En sitios que maneja el CMS se suma la regla
   al .htaccess (arriba de todo, antes de Robots); en los que se publican desde GitHub va en su repo. */
require_once __DIR__ . '/conexiones.php';

const CMS_MCP_MARCA_INI = '# >>> CMS módulo mcp (no editar: lo pone y lo saca el CMS)';
const CMS_MCP_MARCA_FIN = '# <<< CMS módulo mcp';

function cms_mcp_bloque(): string
{
    return CMS_MCP_MARCA_INI . "\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n"
        . "    RewriteRule ^\\.well-known/oauth-protected-resource(/.*)?$ /cms/mcp.php?paso=recurso [L]\n"
        . "    RewriteRule ^\\.well-known/(oauth-authorization-server|openid-configuration)(/.*)?$ /cms/mcp.php?paso=servidor [L]\n"
        . "</IfModule>\n" . CMS_MCP_MARCA_FIN . "\n";
}

function cms_modulo_mcp_instalar(): string
{
    $listo = 'Entrá a Conectar una IA para crear el primer código.';
    if (cms_sitio_desde_repo()) return $listo;
    $f = cms_site_dir() . '/.htaccess';
    $txt = is_file($f) ? (string) file_get_contents($f) : '';
    if (str_contains($txt, CMS_MCP_MARCA_INI)) return $listo;
    if (is_file($f)) copy($f, cms_data('backups') . '/htaccess-' . date('Ymd-His'));
    file_put_contents($f, cms_mcp_bloque() . "\n" . $txt, LOCK_EX);
    return $listo;
}

function cms_modulo_mcp_desinstalar(): string
{
    if (cms_sitio_desde_repo()) return 'Las IA conectadas dejaron de tener acceso.';
    $f = cms_site_dir() . '/.htaccess';
    $txt = is_file($f) ? (string) file_get_contents($f) : '';
    $a = strpos($txt, CMS_MCP_MARCA_INI);
    $b = strpos($txt, CMS_MCP_MARCA_FIN);
    if ($a !== false && $b !== false && $b > $a) {
        copy($f, cms_data('backups') . '/htaccess-' . date('Ymd-His'));
        file_put_contents($f, substr($txt, 0, $a) . ltrim(substr($txt, $b + strlen(CMS_MCP_MARCA_FIN)), "\n"), LOCK_EX);
    }
    return 'Las IA conectadas dejaron de tener acceso.';
}
