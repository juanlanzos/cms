<?php
declare(strict_types=1);
/**
 * "Qué mirar primero" del Inicio: lo que dicen las estadísticas propias, en palabras y con qué hacer. Primero lo que anda mal.
 * Compara los últimos 7 días completos con una semana normal (el promedio de las 4 anteriores) y solo avisa si la diferencia es
 * más grande que el vaivén de siempre. Aviso nuevo = un bloque en cms_avisos_de(), con su caso en tests/avisos.php.
 * Se calcula una vez por día y queda en data/avisos.json (no se sube a GitHub). Doc: docs/MODULOS.md.
 */

const CMS_AVISOS_IA = '/chatgpt|openai|perplexity|gemini|copilot|claude\.ai|deepseek|grok/i';

function cms_avisos_se_nota(float $ahora, float $normal): bool { return abs($ahora - $normal) > 2 * sqrt(max($normal, 1)); }
function cms_avisos_pct(float $a, float $b): int { return (int) round(abs(($a - $b) / $b) * 100); }
function cms_avisos_n(float $x): string { return number_format($x, $x < 10 && floor($x) !== $x ? 1 : 0, ',', '.'); }

/** Puro: $visitas de cms_est_visitas() de los 35 días que terminan en $ayer (AAAA-MM-DD). */
function cms_avisos_de(array $visitas, string $ayer): array
{
    $desde7 = date('Y-m-d', strtotime($ayer . ' -6 days'));
    $desde35 = date('Y-m-d', strtotime($ayer . ' -34 days'));
    $dias = []; $u = [[], []]; $con = [0, 0]; $ses = [0, 0]; $canal = [[], []]; $entrada = []; $ia = [];
    foreach ($visitas as $s) {
        if ($s['dia'] < $desde35 || $s['dia'] > $ayer) continue;
        $i = $s['dia'] >= $desde7 ? 0 : 1;
        $semana = (int) floor((strtotime($ayer) - strtotime($s['dia'])) / 604800);
        $dias[$s['dia']] = ($dias[$s['dia']] ?? 0) + 1;
        $u[$i][$semana . '|' . $s['v']] = 1;
        $con[$i] += $s['contacto'] ? 1 : 0;
        $ses[$i]++;
        $c = $s['canal'] === 'Direct' ? 'directo' : $s['fuente'];
        $canal[$i][$c] = ($canal[$i][$c] ?? 0) + 1;
        $e = &$entrada[$s['entrada']];
        $e = ['n' => ($e['n'] ?? 0) + 1, 'c' => ($e['c'] ?? 0) + ($s['contacto'] ? 1 : 0)];
        unset($e);
        if (!$i && preg_match(CMS_AVISOS_IA, (string) $s['fuente'])) $ia[$s['fuente']] = ($ia[$s['fuente']] ?? 0) + 1;
    }
    if (!$dias) return [];
    ksort($dias);
    $completo = array_key_first($dias) <= date('Y-m-d', strtotime($desde35 . ' +2 days'));   // hay con qué comparar
    $o = [];
    $sumar = static function (string $id, string $tono, string $titulo, string $porque, string $hacer) use (&$o): void {
        $o[] = compact('id', 'tono', 'titulo', 'porque', 'hacer') + ['ir' => 'estadisticas'];
    };
    $antes14 = 0;
    for ($i = 2; $i < 16; $i++) $antes14 += $dias[date('Y-m-d', strtotime("$ayer -$i days"))] ?? 0;
    $mudo = $antes14 / 14 >= 8 && !isset($dias[$ayer]) && !isset($dias[date('Y-m-d', strtotime("$ayer -1 day"))]);
    if ($mudo) {
        $sumar('mudo', 'mal', 'Hace dos días que no se cuenta a nadie', 'Lo normal son unas ' . cms_avisos_n(round($antes14 / 14)) . ' sesiones por día. Puede ser el contador o puede ser el sitio.', 'Abrí el sitio desde el celular. Si anda bien, avisá que el contador dejó de funcionar.');
    }
    if ($completo && !$mudo) {
        $uN = count($u[1]) / 4; $cN = $con[1] / 4; $sN = $ses[1] / 4; $us = count($u[0]);
        $menosGente = $us < $uN * 0.8 && $uN >= 20 && cms_avisos_se_nota($us, $uN);
        if ($cN >= 4 && $con[0] < $cN * 0.7 && cms_avisos_se_nota($con[0], $cN)) {
            $sumar('bajan-contactos', 'mal', 'Los contactos bajaron ' . cms_avisos_pct($con[0], $cN) . '%', 'Hubo ' . cms_avisos_n($con[0]) . ' en 7 días y lo normal son ' . cms_avisos_n($cN) . '. ' . ($menosGente ? 'También entró menos gente.' : 'Entra casi la misma gente: el problema está adentro del sitio.'),
                $menosGente ? 'Mirá de dónde dejó de venir gente.' : 'Probá el formulario y el botón de WhatsApp desde un celular.');
        }
        if ($menosGente) {
            $peor = ''; $pierde = 0;
            foreach ($canal[1] as $k => $n) if ($n / 4 - ($canal[0][$k] ?? 0) > $pierde) { $pierde = $n / 4 - ($canal[0][$k] ?? 0); $peor = (string) $k; }
            $sumar('bajan-usuarios', 'mal', 'Entró ' . cms_avisos_pct($us, $uN) . '% menos gente', 'Fueron ' . cms_avisos_n($us) . ' usuarios en 7 días y lo normal son ' . cms_avisos_n($uN) . '.' . ($peor !== '' ? ' Lo que más bajó: ' . $peor . ' (' . cms_avisos_n($canal[0][$peor] ?? 0) . ' sesiones contra ' . cms_avisos_n(round($canal[1][$peor] / 4)) . ').' : ''),
                'Fijate si se frenó un anuncio, una publicación o si cambió algo en esas páginas.');
        }
        if ($cN >= 3 && $con[0] > $cN * 1.35 && cms_avisos_se_nota($con[0], $cN)) {
            $sumar('suben-contactos', 'bien', 'Buena semana: ' . cms_avisos_pct($con[0], $cN) . '% más contactos', 'Hubo ' . cms_avisos_n($con[0]) . ' en 7 días y lo normal son ' . cms_avisos_n($cN) . '.', 'Anotá qué se hizo distinto, así se puede repetir.');
        }
    }
    /* Página por la que entra mucha gente y nadie escribe, cuando en el resto del sitio sí escriben. */
    $total = array_sum($ses); $tasa = $total ? array_sum($con) / $total : 0; $peor = null;
    foreach ($entrada as $p => $e) if (!$e['c'] && $e['n'] >= 40 && $e['n'] * $tasa >= 4 && (!$peor || $e['n'] > $entrada[$peor]['n'])) $peor = (string) $p;
    if ($peor !== null) {
        $sumar('pagina-muda-' . substr(md5($peor), 0, 8), 'atento', 'Entran por "' . ($peor === '/' ? 'Inicio' : $peor) . '" y nadie escribe', cms_avisos_n($entrada[$peor]['n']) . ' sesiones empezaron ahí en 35 días, sin ningún contacto. Con el promedio del sitio habría unos ' . cms_avisos_n(round($entrada[$peor]['n'] * $tasa)) . '.', 'Poné ahí el WhatsApp o el formulario bien a la vista, con una frase que invite.');
    }
    if (array_sum($ia) >= 3) {
        arsort($ia);
        $sumar('llegan-ia', 'bien', cms_avisos_n(array_sum($ia)) . ' sesiones llegaron desde una inteligencia artificial', 'En los últimos 7 días: ' . implode(', ', array_map(static fn($k, $n) => $k . ' (' . $n . ')', array_keys($ia), $ia)) . '. Es tráfico gratis.', 'Mirá a qué página llegan y mantené esos datos al día: es lo que la IA está recomendando.');
    }
    return $o;
}

/** Los avisos de hoy (se calculan una vez por día). null = el sitio no tiene Estadísticas. */
function cms_avisos(): ?array
{
    if (!cms_modulo_instalado('estadisticas')) return null;
    require_once __DIR__ . '/modulos/estadisticas/motor.php';
    $f = cms_data() . '/avisos.json';
    $clave = date('Y-m-d') . ' ' . cms_version_base();
    $g = cms_read_json($f, []);
    if (($g['clave'] ?? '') === $clave && is_array($g['lista'] ?? null)) return $g['lista'];
    $ayer = date('Y-m-d', strtotime('-1 day'));
    $lista = cms_avisos_de(cms_est_visitas(date('Y-m-d', strtotime('-35 days')), $ayer), $ayer);
    /* sin cms_write_json: ese anota el archivo para subirlo a GitHub */
    $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, json_encode(['clave' => $clave, 'lista' => $lista], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false || !@rename($tmp, $f)) @unlink($tmp);
    return $lista;
}
