<?php
/* Prueba de las notas sobre el sistema. Correr: php cms/tests/notas-sistema.php (usa una carpeta descartable). */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$tmp = sys_get_temp_dir() . '/notas-' . bin2hex(random_bytes(4)); mkdir($tmp);
function cms_data(): string { return $GLOBALS['tmp']; }
function cms_read_json(string $f, $d = []) { return is_file($f) ? json_decode((string) file_get_contents($f), true) : $d; }
require dirname(__DIR__) . '/notas-sistema.php';
$mal = 0;
$es = function (string $que, bool $ok) use (&$mal): void { $mal += $ok ? 0 : 1; echo ($ok ? 'OK    ' : 'FALLA ') . $que . "\n"; };
$falla = function (callable $f): bool { try { $f(); return false; } catch (InvalidArgumentException $e) { return true; } };
$base = ['pantalla' => '/cms/#inicio', 'parte' => "Usuarios\n 12", 'equipo' => 'celular'];
$es('sin texto ni pulgar no se guarda', $falla(fn() => cms_notas_guardar($base + ['mensaje' => '  '], 'ana')));
$es('una dirección de afuera no se acepta', $falla(fn() => cms_notas_guardar(['pantalla' => '//otro.com', 'mensaje' => 'x'], 'ana')));
cms_notas_guardar($base + ['mensaje' => "Más grande\ny azul"], 'ana');
cms_notas_guardar($base + ['gusta' => 'si', 'estado' => 'hecha', 'quien' => 'otro'], 'beto');
$l = cms_notas_ver();
$es('la última va primero y nadie firma por otro', count($l) === 2 && $l[0]['quien'] === 'beto' && $l[0]['estado'] === 'nueva');
$es('el texto conserva los renglones y la parte va en uno', $l[1]['mensaje'] === "Más grande\ny azul" && $l[1]['parte'] === 'Usuarios 12' && !isset($l[1]['gusta']));
$es('un mail no queda guardado', cms_notas_validar(['pantalla' => '/x', 'mensaje' => 'a', 'parte' => 'De ana@correo.com hoy'])['parte'] === 'De … hoy');
$es('cada uno ve las suyas', count(cms_notas_ver('ana')) === 1);
$es('cerrar sin contar qué se hizo no se puede', $falla(fn() => cms_notas_responder($l[1]['id'], 'hecha', '')));
$es('una nota que no existe avisa', $falla(fn() => cms_notas_responder('zz', 'en-marcha', '')));
cms_notas_central(json_encode(['que' => 'responder', 'id' => $l[1]['id'], 'estado' => 'hecha', 'respuesta' => 'Listo']));
$v = cms_notas_central('{"que":"ver"}')['notas'];
$es('Site Control contesta y solo cambia esa', $v[1]['estado'] === 'hecha' && $v[1]['respuesta'] === 'Listo' && $v[0]['estado'] === 'nueva');
array_map('unlink', glob("$tmp/*")); rmdir($tmp);
echo $mal ? "$mal mal\n" : "Todo bien\n";
