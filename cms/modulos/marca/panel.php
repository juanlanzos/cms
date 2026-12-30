<?php
/** Módulo Marca: muestra la marca de este sitio. Se cambia en un solo lugar, Site Control, para que nunca haya dos versiones. */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/lib.php';
require_once dirname(__DIR__, 2) . '/modulos.php';
require __DIR__ . '/marca.php';
if (!cms_user()) { header('Location: ../../'); exit; }
if (!cms_modulo_instalado('marca')) { http_response_code(404); exit('El módulo Marca no está instalado.'); }
header('X-Robots-Tag: noindex');
require_once dirname(__DIR__, 2) . '/marco.php';
cms_marco_envolver('Marca', 'marca');

$e = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$m = cms_marca_leer();
$conf = cms_marca_config();
$colores = array_merge(cms_marca_originales(), (array) ($m['colores'] ?? []));
$central = rtrim((string) (cms_config()['central_url'] ?? 'https://sites-control.habi.ar'), '/') . '/marca/' . rawurlencode((string) (cms_config()['central_id'] ?? ''));
$nombres = ['principal' => 'Principal', 'secundario' => 'Secundario', 'texto' => 'Texto', 'textoSuave' => 'Texto suave', 'fondo' => 'Fondo'];
$preguntas = ['frase' => 'Frase de la marca', 'queHace' => 'Qué hace', 'aQuien' => 'A quién le habla', 'tono' => 'Cómo habla', 'trato' => 'Trato', 'palabrasSi' => 'Palabras que usa', 'palabrasNo' => 'Palabras que evita', 'letras' => 'Tipografías', 'notas' => 'Notas'];
?><!doctype html><html lang="es"><head><meta charset="utf-8"><title>Marca</title><style>
.mk{max-width:900px;padding:24px;color:#0E1726}.mk h2{font-size:16px;margin:24px 0 10px}.mk p{color:#5A6475;margin:0 0 12px}
.mk-c{display:flex;flex-wrap:wrap;gap:12px}.mk-i{width:140px;border:1px solid #E3E7EE;border-radius:12px;overflow:hidden;background:#fff;font-size:13px}
.mk-i i{display:block;height:64px;border-bottom:1px solid #E3E7EE}.mk-i span{display:block;padding:8px 10px}.mk-i b{display:block}
.mk-l{height:96px;width:240px;display:grid;place-items:center;border:1px solid #E3E7EE;border-radius:12px;padding:16px;background:#fff}.mk-l.osc{background:#1b2430}.mk-l img{max-width:100%;max-height:60px}
.mk dl{display:grid;grid-template-columns:minmax(120px,180px) 1fr;gap:8px 16px;font-size:14px}.mk dt{color:#5A6475}.mk dd{margin:0}
.mk-b{display:inline-block;background:#0077C0;color:#fff;border-radius:10px;padding:10px 16px;font-weight:600;text-decoration:none}
</style></head><body><div class="mk">
<p><?= $m ? 'Marca publicada el ' . $e(date('d/m/Y', (int) strtotime((string) $m['cuando']))) . '.' : 'Todavía no se publicó ningún cambio: el sitio usa sus colores y logos de siempre.' ?> Se cambia desde Site Control, en un solo lugar.</p>
<a class="mk-b" href="<?= $e($central) ?>">Cambiar la marca en Site Control</a>
<h2>Colores</h2><div class="mk-c">
<?php foreach ($nombres as $k => $n) if (isset($colores[$k])): ?><div class="mk-i"><i style="background:<?= $e($colores[$k]) ?>"></i><span><b><?= $e($n) ?></b><?= $e($colores[$k]) ?></span></div><?php endif; ?>
</div><h2>Logos</h2><div class="mk-c">
<?php foreach (CMS_MARCA_LOGOS as $l): $u = !empty($m['logos'][$l]) ? '/cms/uploads/marca/' . $m['logos'][$l] : ($conf['logos'][$l][0] ?? ''); if ($u === '') continue; ?>
<div class="mk-l<?= $l === 'oscuro' ? ' osc' : '' ?>"><img src="<?= $e($u) ?>" alt="Logo para fondo <?= $l ?>"></div>
<?php endforeach; ?></div>
<?php $con = array_filter($preguntas, static fn($k) => trim((string) ($m['datos'][$k] ?? '')) !== '', ARRAY_FILTER_USE_KEY); if ($con): ?><h2>La marca en palabras</h2><dl>
<?php foreach ($con as $k => $n): ?><dt><?= $e($n) ?></dt><dd><?= nl2br($e($m['datos'][$k])) ?></dd><?php endforeach; ?></dl><?php endif; ?>
</div></body></html>
