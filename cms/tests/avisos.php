<?php
/* Prueba de "Qué mirar primero". Correr: php cms/tests/avisos.php */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/avisos.php';
$ayer = '2026-12-30'; $mal = 0;
/** $f(día 0..34 hacia atrás) = lista de [cuántas, contactos, fuente, entrada]. */
$armar = function (callable $f) use ($ayer): array {
    $o = []; $v = 0;
    for ($i = 0; $i < 35; $i++) foreach ($f($i) as [$n, $c, $fuente, $p]) for ($k = 0; $k < $n; $k++) {
        $o[] = ['dia' => date('Y-m-d', strtotime("$ayer -$i days")), 'v' => 'v' . $v++, 'contacto' => $k < $c, 'canal' => $fuente === 'directo' ? 'Direct' : 'Referral', 'fuente' => $fuente, 'entrada' => $p];
    }
    return $o;
};
$es = function (string $que, callable $f, array $espero) use ($armar, $ayer, &$mal): void {
    $da = array_map(fn($a) => preg_replace('/^(pagina-muda)-.*/', '$1', $a['id']), cms_avisos_de($armar($f), $ayer));
    $ok = $da === $espero; $mal += $ok ? 0 : 1;
    echo ($ok ? 'OK    ' : 'FALLA ') . $que . ($ok ? '' : ': dio ' . json_encode($da)) . "\n";
};
$es('sin visitas no inventa nada', fn($i) => [], []);
$es('una semana igual a las otras no avisa', fn($i) => [[20, 1, 'google', '/']], []);
$es('bajan los contactos con la misma gente', fn($i) => [[20, $i < 7 ? 0 : 2, 'google', '/']], ['bajan-contactos']);
$es('baja la gente, dice cuál y no acusa al sitio', fn($i) => [[$i < 7 ? 8 : 20, 0, 'google', '/']], ['bajan-usuarios']);
$es('pocos contactos que varían no es un aviso', fn($i) => [[10, $i % 7 === 0 && $i > 6 ? 2 : 0, 'google', '/']], []);
$es('dos días en cero es lo primero y lo único', fn($i) => $i < 2 ? [] : [[20, 1, 'google', '/']], ['mudo']);
$es('suben los contactos', fn($i) => [[20, $i < 7 ? 3 : 1, 'google', '/']], ['suben-contactos']);
$es('una página con gente y sin contactos', fn($i) => [[10, 2, 'google', '/'], [10, 0, 'google', '/precios']], ['pagina-muda']);
$es('llegan desde una IA', fn($i) => [[20, 1, 'google', '/'], [1, 0, 'chatgpt.com', '/']], ['llegan-ia']);
$es('con dos semanas de datos no compara', fn($i) => $i > 13 ? [] : [[$i < 7 ? 5 : 20, 0, 'google', '/']], []);
echo $mal ? "$mal mal\n" : "Todo bien\n";
exit($mal ? 1 : 0);
