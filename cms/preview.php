<?php
declare(strict_types=1);
/**
 * La pagina tal cual, pero marcada para editar. Se muestra dentro del panel.
 * Por POST recibe cambios todavia sin guardar, para verlos antes de publicar.
 */
require __DIR__ . '/lib.php';

$user = cms_user();
if (!$user) { http_response_code(401); exit('Tenés que iniciar sesión'); }

$page = (string) ($_REQUEST['page'] ?? '');
if (!cms_page_ok($page) || ($user['role'] !== 'super' && !cms_page_open($page))) { http_response_code(404); exit('Página desconocida'); }

/* el admin principal puede elegir cualquier parte; el de contenidos, solo lo habilitado */
$todo = $user['role'] === 'super' ? cms_schema_todo($page) : null;

$content = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals(cms_csrf(), (string) ($_POST['csrf'] ?? ''))) { http_response_code(403); exit('La sesión venció, recargá la página'); }
    $raw = json_decode((string) ($_POST['content'] ?? ''), true);
    if (is_array($raw)) {
        /* un valor que no es valido se saltea; el resto de los cambios se ve igual */
        if ($todo !== null) {
            $todo += cms_schema_nuevas($page, json_decode((string) ($_POST['schema'] ?? ''), true));
            $todo = cms_schema_ordenar($page, $todo, $raw);
            [$content] = cms_clean_content($raw, $todo, true);
        } else {
            $limitado = cms_schema_limitado(cms_schema_all($page));
            [$content] = cms_clean_content($raw, $limitado, true);
            foreach (cms_content_all($page) as $k => $v) if (!isset($limitado[cms_base_key((string) $k)])) $content[$k] = $v;
        }
    }
}

header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store');
echo cms_render($page, 'editor', $content, $todo);
