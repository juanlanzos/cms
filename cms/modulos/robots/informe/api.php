<?php
/* Datos para las pantallas del panel (solo con la sesión abierta). */

require __DIR__ . '/lib/sesion.php';
require __DIR__ . '/lib/datos.php';
require __DIR__ . '/lib/fuentes.php';
require __DIR__ . '/lib/personas.php';
require __DIR__ . '/lib/pagina.php';

header('Content-Type: application/json; charset=utf-8');

function responder($datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

try {
    if (!esta_adentro()) responder(['error' => 'Tenés que entrar de nuevo.'], 401);
    $accion = $_GET['accion'] ?? '';
    $q = $_GET;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF'] ?? '')) responder(['error' => 'Pedido no válido. Recargá la página.'], 403);
        $cuerpo = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];

        switch ($accion) {
            case 'bitacora_guardar':
                $fecha = $cuerpo['fecha'] ?? '';
                $titulo = trim((string)($cuerpo['titulo'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $titulo === '') responder(['error' => 'Falta la fecha o el título.'], 400);
                $vals = [$fecha, mb_substr($titulo, 0, 200), mb_substr(trim((string)($cuerpo['categoria'] ?? '')), 0, 60), mb_substr(trim((string)($cuerpo['detalle'] ?? '')), 0, 4000), ($pg = trim((string)($cuerpo['pagina'] ?? ''))) === '' ? null : normalizar_ruta($pg)];
                if (!empty($cuerpo['id'])) {
                    db()->prepare('UPDATE bitacora SET fecha=?, titulo=?, categoria=?, detalle=?, pagina=? WHERE id=?')->execute([...$vals, (int)$cuerpo['id']]);
                } else {
                    db()->prepare('INSERT INTO bitacora (fecha, titulo, categoria, detalle, pagina, creado) VALUES (?,?,?,?,?,?)')->execute([...$vals, time()]);
                }
                responder(['ok' => true, 'bitacora' => bitacora_lista()]);

            case 'bitacora_borrar':
                db()->prepare('DELETE FROM bitacora WHERE id = ?')->execute([(int)($cuerpo['id'] ?? 0)]);
                responder(['ok' => true, 'bitacora' => bitacora_lista()]);

            case 'ajustes':
                foreach (['gsc_sitio', 'bing_sitio', 'bing_clave'] as $k) {
                    if (array_key_exists($k, $cuerpo)) guardar_ajuste($k, trim((string)$cuerpo[$k]) ?: null);
                }
                if (array_key_exists('gsc_json', $cuerpo)) {
                    $j = trim((string)$cuerpo['gsc_json']);
                    if ($j !== '') {
                        $d = json_decode($j, true);
                        if (empty($d['client_email']) || empty($d['private_key'])) responder(['error' => 'Ese no parece el archivo de llave de Google (le falta client_email o private_key).'], 400);
                    }
                    guardar_ajuste('gsc_json', $j ?: null);
                    guardar_ajuste('gsc_ultima_fecha', null);
                }
                responder(['ok' => true]);

            case 'sincronizar':
                responder(['ok' => true, 'mensajes' => sincronizar(true)]);

            case 'importar':
                $fuente = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($cuerpo['fuente'] ?? '')));
                if ($fuente === '' || empty($cuerpo['texto'])) responder(['error' => 'Elegí de dónde son los datos y el archivo.'], 400);
                responder(['ok' => true] + importar_csv((string)$cuerpo['texto'], $fuente));

            case 'borrar_importado':
                $fuente = (string)($cuerpo['fuente'] ?? '');
                db()->prepare('DELETE FROM metricas WHERE fuente = ?')->execute([$fuente]);
                db()->prepare('DELETE FROM metricas_pagina WHERE fuente = ?')->execute([$fuente]);
                if ($fuente === 'google') guardar_ajuste('gsc_ultima_fecha', null);
                responder(['ok' => true]);

            case 'borrar_viejos':
                $meses = max(3, (int)($cuerpo['meses'] ?? 24));
                $n = db()->prepare('DELETE FROM visitas WHERE ts < ?');
                $n->execute([strtotime("-$meses months")]);
                responder(['ok' => true, 'borrados' => $n->rowCount()]);
        }
        responder(['error' => 'Acción desconocida'], 400);
    }

    switch ($accion) {
        case 'inicio':
            $mensajes = [];
            try { $mensajes = sincronizar(false); } catch (Throwable $e) { $mensajes[] = $e->getMessage(); }
            $fuentes = consulta('SELECT fuente, COUNT(DISTINCT fecha) dias, MIN(fecha) desde, MAX(fecha) hasta FROM metricas GROUP BY fuente');
            responder([
                'opciones' => opciones_filtros(),
                'mensajes' => $mensajes,
                'csrf' => $_SESSION['csrf'],
                'ajustes' => [
                    'gsc_sitio' => ajuste('gsc_sitio', 'sc-domain:' . sitio_dominio()),
                    'gsc_conectado' => (bool)ajuste('gsc_json'),
                    'gsc_correo' => json_decode((string)ajuste('gsc_json', '{}'), true)['client_email'] ?? '',
                    'bing_sitio' => ajuste('bing_sitio', 'https://' . sitio_dominio() . '/'),
                    'bing_conectado' => (bool)ajuste('bing_clave'),
                    'error_gsc' => ajuste('error_gsc'), 'error_bing' => ajuste('error_bing'),
                    'sinc_gsc' => (int)ajuste('sinc_gsc', 0), 'sinc_bing' => (int)ajuste('sinc_bing', 0),
                ],
                'fuentes' => $fuentes,
                'total_visitas' => (int)consulta('SELECT COUNT(*) n FROM visitas')[0]['n'],
                'primera_visita' => consulta('SELECT MIN(ts) t FROM visitas')[0]['t'],
            ]);
        case 'registro':
            responder(datos_registro($q));
        case 'registro_csv':
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="robots-' . sitio_dominio() . '-' . date('Y-m-d') . '.csv"');
            $f = filtros($q);
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Fecha', 'Hora', 'Quién', 'Tipo', '¿Real?', 'Página', 'Sección', 'Tipo de página', 'Código', 'Tiempo (ms)', 'IP', 'Navegador / robot', 'Vino desde']);
            foreach (consulta("SELECT * FROM visitas WHERE {$f['sql']} ORDER BY ts DESC LIMIT 100000", $f['p']) as $r) {
                fputcsv($out, [date('Y-m-d', $r['ts']), date('H:i:s', $r['ts']), $r['quien'], $r['tipo'], $r['verif'], $r['ruta'], $r['seccion'], $r['tipo_pagina'], $r['estado'], $r['ms'], $r['ip'], $r['ua'], $r['referer']]);
            }
            exit;
        case 'tiempo':
            responder(datos_tiempo($q));
        case 'recorrido':
            responder(datos_recorrido($q));
        case 'comparar':
            responder(datos_comparar($q));
        case 'bitacora':
            responder(['bitacora' => bitacora_lista()]);
        case 'personas':
            responder(datos_personas($q));
        case 'pagina':
            responder(datos_pagina($q));
        case 'paginas':
            responder(['paginas' => lista_paginas()]);
    }
    responder(['error' => 'Acción desconocida'], 400);
} catch (Throwable $e) {
    responder(['error' => 'Algo falló: ' . $e->getMessage()], 500);
}
