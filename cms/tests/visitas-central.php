<?php
/* Prueba de central.php, acción "visitas". Correr: php cms/tests/visitas-central.php (copia el CMS a una carpeta descartable y lo prende ahí). */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$tmp = sys_get_temp_dir() . '/visitas-' . bin2hex(random_bytes(4)); mkdir($tmp);
exec('cp -r ' . escapeshellarg(dirname(__DIR__)) . ' ' . escapeshellarg("$tmp/cms") . ' && rm -rf ' . escapeshellarg("$tmp/cms/data") . ' && mkdir -p ' . escapeshellarg("$tmp/cms/data/estadisticas"));
$secreto = str_repeat('s', 40);
file_put_contents("$tmp/cms/config.php", '<?php return ' . var_export(['central_secreto' => $secreto, 'central_id' => 'prueba', 'update_repo' => ''], true) . ';');
$poner = fn(array $m) => file_put_contents("$tmp/cms/data/modulos.json", json_encode(['instalados' => $m, 'editor_visto' => 1]));
$ayer = strtotime('yesterday 12:00');
$hoja = "$tmp/cms/data/estadisticas/" . date('Y-m-d', $ayer) . '.jsonl';
foreach ([['s' => 'a', 'v' => 'uno', 't' => 'pv', 'p' => '/', 'n' => 1], ['s' => 'a', 'v' => 'uno', 't' => 'pv', 'p' => '/contacto', 'n' => 2], ['s' => 'a', 'v' => 'uno', 't' => 'ev', 'k' => 'whatsapp', 'p' => '/contacto', 'h' => '', 'n' => 3], ['s' => 'b', 'v' => 'dos', 't' => 'pv', 'p' => '/', 'n' => 1]] as $i => $h)
    file_put_contents($hoja, json_encode($h + ['ts' => $ayer + $i]) . "\n", FILE_APPEND);
$puerto = random_int(20000, 40000);
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$puerto", '-t', $tmp], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $puerto); $i++) usleep(100000);
$b64 = fn(string $t) => rtrim(strtr(base64_encode($t), '+/', '-_'), '=');
$pedir = function (string $clave) use ($puerto, $b64): array {
    $c = $b64(json_encode(['a' => 'visitas', 'd' => 'prueba', 'x' => time() + 60, 'n' => bin2hex(random_bytes(10))]));
    $pase = $c . '.' . $b64(hash_hmac('sha256', "central.$c", $clave, true));
    $t = file_get_contents("http://127.0.0.1:$puerto/cms/central.php", false, stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode(['pase' => $pase]), 'ignore_errors' => true]]));
    return [(int) explode(' ', $http_response_header[0])[1], json_decode((string) $t, true), (string) $t];
};
$mal = 0;
$es = function (string $que, bool $ok) use (&$mal): void { $mal += $ok ? 0 : 1; echo ($ok ? 'OK    ' : 'FALLA ') . $que . "\n"; };
$poner(['estadisticas']);
[$cod, $j, $t] = $pedir($secreto);
$es('da los totales del día', $cod === 200 && $j['ok'] === true && $j['desde'] === date('Y-m-d', $ayer) && $j['dias'] === [['dia' => date('Y-m-d', $ayer), 'sesiones' => 2, 'vistas' => 3, 'contactos' => 1]]);
$es('no manda datos de personas', !str_contains($t, 'uno') && !str_contains($t, '/contacto'));
$es('con otra clave no contesta', $pedir(str_repeat('x', 40))[0] === 403);
$poner([]);
$es('sin el módulo avisa', $pedir($secreto)[0] === 409);
proc_terminate($srv);
exec('rm -rf ' . escapeshellarg($tmp));
echo $mal ? "$mal mal\n" : "Todo bien\n";
exit($mal ? 1 : 0);
