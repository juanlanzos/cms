<?php
declare(strict_types=1);
/**
 * Guardar en GitHub: cada vez que se publica algo, se hace un commit con
 * las paginas publicadas y los contenidos (cms/data: moldes, partes
 * habilitadas, contenidos y partes comunes). Nunca se sube users.json.
 *
 * Se configura en cms/config.php:
 *   git_repo   => 'usuario/repositorio'
 *   git_branch => 'contenido'        (si no existe se crea desde la rama principal)
 *   git_path   => 'publicado'        (carpeta del repo donde va el sitio; '' = raiz)
 *   git_token  => ''                 (token de GitHub con permiso de ESCRITURA en ese repo.
 *                                     Se escribe en el servidor, nunca por chat)
 * Si falta el repo o el token, no se hace nada (y el panel lo avisa).
 */

if (!function_exists('cms_config')) require __DIR__ . '/lib.php';

/** Archivos (relativos a la carpeta del sitio) que cambiaron en este pedido. */
function cms_touch(string $rel): void
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if ($rel === '' || str_ends_with($rel, 'users.json') || str_ends_with($rel, 'git.llave') || str_contains($rel, 'data/mcp') || str_contains($rel, 'data/integraciones') || str_contains($rel, '/backups/')) return;
    $GLOBALS['cms_touched'][$rel] = 1;
}

/** La llave de GitHub pegada en Configuración. Vive en cms/data (no se ve desde la web) y nunca se manda al navegador. */
function cms_git_llave(): string
{
    return trim((string) @file_get_contents(cms_data() . '/git.llave'));
}

/** Prueba la llave contra GitHub y, si puede escribir en este repo, la guarda. Vacía = se saca. Sube un texto suelto que no queda en ningún lado. */
function cms_git_guardar_llave(string $llave): void
{
    $f = cms_data() . '/git.llave';
    if ($llave === '') { if (is_file($f)) unlink($f); return; }
    if (!preg_match('/^(github_pat_|gh[a-z]_)[A-Za-z0-9_]{20,300}$/', $llave)) throw new RuntimeException('Eso no parece una llave de GitHub: empieza con github_pat_. Copiala entera');
    $repo = trim((string) (cms_config()['git_repo'] ?? ''));
    if ($repo === '') throw new RuntimeException('Este sitio no tiene un repositorio configurado');
    $g = ['repo' => $repo, 'token' => $llave];
    cms_gh_ok(cms_gh($g, 'POST', '/git/blobs', ['content' => base64_encode('prueba de la llave'), 'encoding' => 'base64']), 'probar la llave');
    $t = $f . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($t, $llave) === false) throw new RuntimeException('No se pudo guardar la llave en el servidor');
    @chmod($t, 0600);
    rename($t, $f);
}

function cms_git_conf(): ?array
{
    $c = cms_config();
    $repo  = trim((string) ($c['git_repo'] ?? ''));
    $token = trim((string) ($c['git_token'] ?? '')) ?: cms_git_llave();
    if ($repo === '' || $token === '' || !preg_match('~^[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+$~', $repo)) return null;
    return [
        'repo'   => $repo,
        'token'  => $token,
        'branch' => trim((string) ($c['git_branch'] ?? '')) ?: 'contenido',
        'path'   => trim(str_replace('\\', '/', (string) ($c['git_path'] ?? '')), '/'),
    ];
}

/** Pedido a la API de GitHub. Devuelve [codigo, json]. */
function cms_gh(array $g, string $method, string $path, ?array $body = null): array
{
    $url = rtrim((string) (cms_config()['git_api'] ?? 'https://api.github.com'), '/') . '/repos/' . $g['repo'] . $path;
    $headers = ['User-Agent: cms-html', 'Accept: application/vnd.github+json', 'Authorization: Bearer ' . $g['token'],
                'X-GitHub-Api-Version: 2022-11-28'];
    if ($body !== null) $headers[] = 'Content-Type: application/json';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 90,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
    $res  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($res === false) throw new RuntimeException('No se pudo conectar con GitHub: ' . $err);
    return [$code, json_decode((string) $res, true) ?: []];
}

function cms_gh_ok(array $r, string $que): array
{
    [$code, $d] = $r;
    if ($code >= 200 && $code < 300) return $d;
    if ($code === 401) throw new RuntimeException('GitHub rechazó el token (vencido o mal copiado)');
    if ($code === 403 || $code === 404) throw new RuntimeException('El token no tiene permiso de escritura en el repositorio (' . $que . ')');
    throw new RuntimeException('GitHub respondió ' . $code . ' (' . $que . ')' . (isset($d['message']) ? ': ' . $d['message'] : ''));
}

/**
 * Hace UN commit con todo lo que cambio en este pedido.
 * Devuelve ['ok' => bool, 'msg' => texto para el panel] o null si no hay nada que hacer.
 */
function cms_git_flush(string $who, string $what): ?array
{
    /* editor literal con GitHub: el cambio ya se guardo ahi (cms_lit_git); los datos del panel no van al repo */
    if (cms_literal() === 'git') { $GLOBALS['cms_touched'] = []; return $GLOBALS['cms_lit_git'] ?? null; }
    $files = array_keys($GLOBALS['cms_touched'] ?? []);
    $GLOBALS['cms_touched'] = [];
    if (!$files) return null;
    $g = cms_git_conf();
    if (!$g) return ['ok' => false, 'msg' => 'Sin commit: falta configurar GitHub (git_repo y git_token en cms/config.php)'];
    if (!function_exists('curl_init')) return ['ok' => false, 'msg' => 'Sin commit: el servidor no tiene cURL'];

    try {
        $ref = 'heads/' . $g['branch'];
        [$code, $d] = cms_gh($g, 'GET', '/git/ref/' . $ref);
        if ($code === 404) {
            /* la rama no existe: se crea desde la principal */
            $repo = cms_gh_ok(cms_gh($g, 'GET', ''), 'leer el repositorio');
            $main = cms_gh_ok(cms_gh($g, 'GET', '/git/ref/heads/' . rawurlencode((string) $repo['default_branch'])), 'leer la rama principal');
            $d = cms_gh_ok(cms_gh($g, 'POST', '/git/refs', ['ref' => 'refs/' . $ref, 'sha' => $main['object']['sha']]), 'crear la rama');
        } else {
            $d = cms_gh_ok([$code, $d], 'leer la rama');
        }
        $parent = (string) $d['object']['sha'];
        $commit = cms_gh_ok(cms_gh($g, 'GET', '/git/commits/' . $parent), 'leer el último commit');

        $tree = [];
        foreach ($files as $rel) {
            $abs  = cms_site_dir() . '/' . $rel;
            $dest = ($g['path'] !== '' ? $g['path'] . '/' : '') . $rel;
            if (!is_file($abs)) { $tree[] = ['path' => $dest, 'mode' => '100644', 'type' => 'blob', 'sha' => null]; continue; }
            $blob = cms_gh_ok(cms_gh($g, 'POST', '/git/blobs', ['content' => base64_encode((string) file_get_contents($abs)), 'encoding' => 'base64']), 'subir ' . $rel);
            $tree[] = ['path' => $dest, 'mode' => '100644', 'type' => 'blob', 'sha' => $blob['sha']];
        }
        $nt = cms_gh_ok(cms_gh($g, 'POST', '/git/trees', ['base_tree' => $commit['tree']['sha'], 'tree' => $tree]), 'armar el commit');
        if ($nt['sha'] === $commit['tree']['sha']) return ['ok' => true, 'msg' => 'Sin cambios para GitHub'];
        $msg = 'CMS: ' . $what . ' (' . $who . ')' . "\n\n" . implode("\n", array_map(fn($f) => '- ' . $f, array_slice($files, 0, 40)));
        $nc = cms_gh_ok(cms_gh($g, 'POST', '/git/commits', ['message' => $msg, 'tree' => $nt['sha'], 'parents' => [$parent]]), 'crear el commit');
        cms_gh_ok(cms_gh($g, 'PATCH', '/git/refs/' . $ref, ['sha' => $nc['sha']]), 'actualizar la rama');
        return ['ok' => true, 'msg' => 'Commit ' . substr((string) $nc['sha'], 0, 7) . ' en ' . $g['branch']];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Se publicó, pero no se pudo hacer el commit: ' . $e->getMessage()];
    }
}
