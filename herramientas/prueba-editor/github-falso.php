<?php
/* GitHub de mentira para las pruebas: la parte de la API REST que usa cms/git.php, sobre un repo git local (GF_REPO). */
$repo = getenv('GF_REPO');
$git = function (string $args, string $in = '', array $env = []) use ($repo): string {
    $p = proc_open('git -C ' . escapeshellarg($repo) . ' ' . $args, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $io, null, $env + getenv());
    fwrite($io[0], $in); fclose($io[0]);
    $o = (string) stream_get_contents($io[1]); $e = (string) stream_get_contents($io[2]);
    if (proc_close($p) !== 0) { http_response_code(str_contains($args, 'update-ref') ? 422 : 404); exit(json_encode(['message' => $e])); }
    return $o;
};
$fuera = function ($x) { header('Content-Type: application/json'); echo json_encode($x); exit; };
$u = explode('?', $_SERVER['REQUEST_URI'])[0];
$m = $_SERVER['REQUEST_METHOD'];
$b = json_decode((string) file_get_contents('php://input'), true) ?: [];
if (!in_array($_SERVER['HTTP_AUTHORIZATION'] ?? '', ['Bearer llave-de-prueba', 'Bearer github_pat_de_mentira_para_probar_1'], true)) { http_response_code(401); $fuera(['message' => 'Bad credentials']); }
$u = preg_replace('#^/repos/[^/]+/[^/]+#', '', $u);
if ($m === 'GET' && preg_match('#^/git/ref/heads/(.+)$#', $u, $x)) $fuera(['object' => ['sha' => trim($git('rev-parse --verify refs/heads/' . escapeshellarg($x[1])))]]);
if ($m === 'GET' && preg_match('#^/git/commits/(\w+)$#', $u, $x)) $fuera(['tree' => ['sha' => trim($git('rev-parse ' . $x[1] . '^{tree}'))]]);
if ($m === 'GET' && preg_match('#^/git/trees/(\w+)$#', $u, $x)) {
    $t = [];
    foreach (explode("\0", trim($git('ls-tree -r -z ' . $x[1]), "\0")) as $l) if (preg_match('#^(\d+) blob (\w+)\t(.+)$#s', $l, $y)) $t[] = ['path' => $y[3], 'mode' => $y[1], 'type' => 'blob', 'sha' => $y[2]];
    $fuera(['tree' => $t, 'truncated' => false]);
}
if ($m === 'GET' && preg_match('#^/git/blobs/(\w+)$#', $u, $x)) $fuera(['content' => base64_encode($git('cat-file blob ' . $x[1]))]);
if ($m === 'GET' && preg_match('#^/compare/(.+)\.\.\.(\w+)$#', $u, $x)) {
    $r = 'refs/heads/' . rawurldecode($x[1]); $punta = trim($git('rev-parse ' . escapeshellarg($r))); $base = trim($git('merge-base ' . $punta . ' ' . $x[2]));
    $fuera(['status' => $base === $punta ? ($punta === $x[2] ? 'identical' : 'ahead') : 'diverged', 'files' => array_map(fn($f) => ['filename' => $f], array_filter(explode("\0", $git('diff --name-only --no-renames -z ' . $base . ' ' . $x[2]))))]);
}
if ($m === 'POST' && $u === '/git/blobs') $fuera(['sha' => trim($git('hash-object -w --stdin', base64_decode($b['content'])))]);
if ($m === 'POST' && $u === '/git/trees') {
    $env = ['GIT_INDEX_FILE' => sys_get_temp_dir() . '/gf-' . bin2hex(random_bytes(5))];
    $git('read-tree ' . $b['base_tree'], '', $env);
    foreach ($b['tree'] as $e) $git($e['sha'] === null ? 'rm --cached -q -- ' . escapeshellarg($e['path']) : 'update-index --add --cacheinfo ' . $e['mode'] . ',' . $e['sha'] . ',' . escapeshellarg($e['path']), '', $env);
    $s = trim($git('write-tree', '', $env)); @unlink($env['GIT_INDEX_FILE']);
    $fuera(['sha' => $s]);
}
if ($m === 'POST' && $u === '/git/commits') $fuera(['sha' => trim($git('commit-tree ' . $b['tree'] . ' -p ' . $b['parents'][0], $b['message'], ['GIT_AUTHOR_NAME' => 'e', 'GIT_AUTHOR_EMAIL' => 'e@e', 'GIT_COMMITTER_NAME' => 'e', 'GIT_COMMITTER_EMAIL' => 'e@e']))]);
if ($m === 'PATCH' && preg_match('#^/git/refs/heads/(.+)$#', $u, $x)) {
    /* GF_CARRERA: una vez, alguien sube algo justo antes */
    $c = getenv('GF_CARRERA');
    if ($c && is_file($c)) { shell_exec('sh ' . escapeshellarg($c)); unlink($c); }
    $punta = trim($git('rev-parse refs/heads/' . escapeshellarg($x[1])));
    if (trim($git('merge-base ' . $punta . ' ' . $b['sha'])) !== $punta) { http_response_code(422); $fuera(['message' => 'Update is not a fast forward']); }
    $git('update-ref refs/heads/' . escapeshellarg($x[1]) . ' ' . $b['sha'] . ' ' . $punta);
    $fuera(['object' => ['sha' => $b['sha']]]);
}
http_response_code(404); $fuera(['message' => 'no']);
