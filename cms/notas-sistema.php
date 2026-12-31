<?php
declare(strict_types=1);
/**
 * Notas sobre el sistema: clic derecho (o el botón Dejar nota) sobre cualquier parte del panel, un mensaje y, si se quiere,
 * me gusta o no me gusta. Igual que en Site Control (lib/opiniones.ts), que las junta en su Bitácora por central.php (acción "notas").
 * Se guardan en cms/data/notas-sistema.json (no va a GitHub). Pantalla: assets/notas-sistema.js. Doc: docs/MODULOS.md.
 */
const CMS_NOTAS_ESTADOS = ['nueva' => 'Para revisar', 'en-marcha' => 'En marcha', 'hecha' => 'Mejorado', 'no-va' => 'Queda como está'];

function cms_notas_archivo(): string { return cms_data() . '/notas-sistema.json'; }

function cms_notas_txt($v, int $max): string
{
    return is_string($v) ? mb_substr(trim((string) preg_replace('/[\s\x00-\x1f\x7f]+/u', ' ', $v)), 0, $max) : '';
}

/** Un mail que haya quedado en el texto de la parte marcada no se guarda. */
function cms_notas_sin_mails(string $s): string { return (string) preg_replace('/[^\s<>"\',;:()]+@[^\s<>"\',;:()]+/u', '…', $s); }

/** Puro: limpia lo que manda la pantalla. */
function cms_notas_validar(array $x): array
{
    $gusta = in_array($x['gusta'] ?? '', ['si', 'no'], true) ? $x['gusta'] : '';
    $mensaje = is_string($x['mensaje'] ?? null) ? mb_substr(trim($x['mensaje']), 0, 1500) : '';
    if ($mensaje === '' && $gusta === '') throw new InvalidArgumentException('Escribí la nota, o elegí Me gusta o No me gusta.');
    $pantalla = cms_notas_txt($x['pantalla'] ?? '', 200);
    if (!str_starts_with($pantalla, '/') || str_starts_with($pantalla, '//')) throw new InvalidArgumentException('No se pudo saber en qué pantalla estabas. Recargá y probá de nuevo.');
    return ($gusta !== '' ? ['gusta' => $gusta] : []) + ['mensaje' => $mensaje, 'pantalla' => $pantalla, 'titulo' => cms_notas_txt($x['titulo'] ?? '', 120),
        'bloque' => cms_notas_sin_mails(cms_notas_txt($x['bloque'] ?? '', 120)), 'parte' => cms_notas_sin_mails(cms_notas_txt($x['parte'] ?? '', 200)), 'selector' => cms_notas_txt($x['selector'] ?? '', 300),
        'equipo' => in_array($x['equipo'] ?? '', ['compu', 'tablet', 'celular'], true) ? $x['equipo'] : 'compu'];
}

/** Lee, cambia y guarda con llave: dos personas a la vez no se pisan. */
function cms_notas_cambiar(callable $f): void
{
    $llave = fopen(cms_data() . '/notas-sistema.lock', 'c');
    if (!$llave || !flock($llave, LOCK_EX)) throw new RuntimeException('No se pudo guardar la nota.');
    try {
        /* sin cms_write_json: ese anota el archivo para subirlo a GitHub */
        $json = json_encode(array_slice(array_values($f(cms_read_json(cms_notas_archivo(), []))), 0, 2000), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $tmp = cms_notas_archivo() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, cms_notas_archivo())) { @unlink($tmp); throw new RuntimeException('No se pudo guardar la nota.'); }
    } finally {
        flock($llave, LOCK_UN);
        fclose($llave);
    }
}

function cms_notas_guardar(array $x, string $quien): void
{
    $n = ['id' => bin2hex(random_bytes(5))] + cms_notas_validar($x) + ['quien' => $quien, 'cuando' => gmdate('Y-m-d\TH:i:s\Z'), 'estado' => 'nueva'];
    cms_notas_cambiar(fn(array $l) => array_merge([$n], $l));
}

/** Cada uno ve las suyas; el Admin principal (o Site Control), todas. */
function cms_notas_ver(?string $quien = null): array
{
    $l = cms_read_json(cms_notas_archivo(), []);
    return array_slice(array_values($quien === null ? $l : array_filter($l, fn($n) => ($n['quien'] ?? '') === $quien)), 0, 200);
}

function cms_notas_responder(string $id, string $estado, string $respuesta): void
{
    $respuesta = mb_substr(trim($respuesta), 0, 1000);
    if (!isset(CMS_NOTAS_ESTADOS[$estado])) throw new InvalidArgumentException('Ese estado no existe.');
    if (in_array($estado, ['hecha', 'no-va'], true) && $respuesta === '') throw new InvalidArgumentException('Contá en una línea qué se cambió, o por qué queda como está.');
    $esta = false;
    cms_notas_cambiar(function (array $l) use ($id, $estado, $respuesta, &$esta): array {
        foreach ($l as &$n) if (($n['id'] ?? '') === $id) {
            $esta = true;
            $n['estado'] = $estado;
            if ($respuesta !== '') { $n['respuesta'] = $respuesta; $n['respondida'] = gmdate('Y-m-d\TH:i:s\Z'); }
        }
        return $l;
    });
    if (!$esta) throw new InvalidArgumentException('Esa nota no existe.');
}

/** Pedido firmado de Site Control: {que:'ver'} o {que:'responder', id, estado, respuesta}. */
function cms_notas_central(string $texto): array
{
    $d = json_decode($texto, true);
    if (($d['que'] ?? '') === 'responder') { cms_notas_responder((string) ($d['id'] ?? ''), (string) ($d['estado'] ?? ''), (string) ($d['respuesta'] ?? '')); return ['guardado' => true]; }
    if (($d['que'] ?? '') !== 'ver') throw new InvalidArgumentException('No se entiende el pedido.');
    return ['notas' => cms_notas_ver()];
}
