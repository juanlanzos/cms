<?php
declare(strict_types=1);
/**
 * Publicidad y buscadores del sitio (Meta, Google Ads, Analytics, Search Console, Merchant). Los manda Site Control por
 * central.php (acción "numeros") ya filtrados y con el texto armado: acá no hay claves ni se le pregunta nada a nadie.
 * Se guardan en cms/data/numeros.json, que no se ve desde el navegador ni se sube a GitHub.
 */

const CMS_NUMEROS_SOLAPAS_CSS = '.st-solapas{display:flex;gap:4px;margin:0 0 18px;border-bottom:1px solid #d3dce3;overflow:auto hidden}'
    . '.st-solapas a{padding:9px 14px;color:#4b5b67;text-decoration:none;font-weight:600;font-size:14px;white-space:nowrap;border-bottom:3px solid transparent;margin-bottom:-1px}'
    . '.st-solapas a:hover{color:#0B3C5D}.st-solapas a.on{color:#0B3C5D;border-color:#12A5A5}';

function cms_numeros_archivo(): string { return cms_data() . '/numeros.json'; }

function cms_numeros_leer(): ?array
{
    $d = cms_read_json(cms_numeros_archivo(), []);
    return is_array($d) && ($d['v'] ?? 0) === 1 && !empty($d['cuentas']) && is_array($d['periodos'] ?? null) ? $d : null;
}

/** Guarda lo que mandó Site Control (texto JSON ya verificado). Sin cuentas, borra lo anterior. */
function cms_numeros_guardar(string $texto): string
{
    $d = json_decode($texto, true, 20);
    if (!is_array($d) || ($d['v'] ?? 0) !== 1 || !is_array($d['cuentas'] ?? null) || !is_array($d['periodos'] ?? null)) {
        throw new InvalidArgumentException('no se entienden los números');
    }
    $f = cms_numeros_archivo();
    if (!$d['cuentas']) {
        if (is_file($f)) unlink($f);
        return 'sin cuentas, se borró lo guardado';
    }
    /* Sin cms_write_json: eso lo anotaría para subir a GitHub, y estos datos se quedan en el servidor. */
    $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $texto) === false || !rename($tmp, $f)) {
        @unlink($tmp);
        throw new RuntimeException('no se pudo guardar');
    }
    return count($d['cuentas']) . ' cuentas';
}

function cms_numeros_solapas(string $activa): string
{
    $a = static fn(string $id, string $href, string $t) => '<a href="' . $href . '"' . ($id === $activa ? ' class="on" aria-current="page"' : '') . '>' . $t . '</a>';
    return '<nav class="st-solapas" aria-label="Estadísticas">' . $a('visitas', 'panel.php', 'Usuarios y sesiones') . $a('publicidad', 'panel.php?ver=publicidad', 'Publicidad y buscadores') . '</nav>';
}
