<?php
declare(strict_types=1);
/**
 * Bloques basicos para agregar a cualquier pagina (como los widgets de
 * Elementor). Cada uno trae su HTML, su estilo y, si hace falta, su script,
 * todo con el prefijo "cmsw-" para no chocar con el sitio. Las imagenes
 * arrancan con una foto de muestra que despues se reemplaza desde el panel.
 *
 * Para sumar un bloque: agregar una entrada a este array.
 */

function cms_widgets(): array
{
    $ph = cms_site_url() . 'cms/assets/placeholder.svg';
    $lg = cms_site_url() . 'cms/assets/placeholder-logo.svg';

    $css = <<<'CSS'
<style>
.cmsw{box-sizing:border-box;padding:60px 6%;max-width:1400px;margin:0 auto}
.cmsw *{box-sizing:border-box}
.cmsw-title{font-size:clamp(24px,3vw,40px);line-height:1.15;margin:0 0 14px}
.cmsw-text{font-size:16px;line-height:1.6;margin:0 0 20px;max-width:720px}
.cmsw-btn{display:inline-block;padding:12px 26px;border:1px solid currentColor;text-decoration:none;color:inherit;letter-spacing:.08em;text-transform:uppercase;font-size:12px}
.cmsw-center{text-align:center}.cmsw-center .cmsw-text{margin-left:auto;margin-right:auto}
.cmsw-slider{position:relative;overflow:hidden;padding:0}
.cmsw-slider__track{display:flex;transition:transform .6s ease}
.cmsw-slider__slide{flex:0 0 100%;margin:0;position:relative}
.cmsw-slider__slide img{display:block;width:100%;height:clamp(260px,50vw,620px);object-fit:cover}
.cmsw-slider__slide figcaption{position:absolute;left:6%;bottom:8%;color:#fff;font-size:clamp(20px,2.6vw,34px);text-shadow:0 2px 14px rgba(0,0,0,.4);max-width:70%}
.cmsw-slider__nav{position:absolute;top:50%;transform:translateY(-50%);width:44px;height:44px;border:0;border-radius:50%;background:rgba(255,255,255,.85);cursor:pointer;font-size:22px;line-height:44px;padding:0}
.cmsw-slider__nav--prev{left:16px}.cmsw-slider__nav--next{right:16px}
.cmsw-logos__viewport{overflow:hidden}
.cmsw-logos__track{display:flex;align-items:center;gap:60px;width:max-content;animation:cmsw-scroll 30s linear infinite}
.cmsw-logos__item{flex:none;width:160px;display:flex;align-items:center;justify-content:center}
.cmsw-logos__item img{max-width:100%;max-height:80px;object-fit:contain}
@keyframes cmsw-scroll{to{transform:translateX(-50%)}}
.cmsw-split{display:grid;grid-template-columns:1fr 1fr;gap:5%;align-items:center}
.cmsw-split img{width:100%;height:auto;display:block}
.cmsw-gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px}
.cmsw-gallery figure{margin:0}
.cmsw-gallery img{width:100%;aspect-ratio:4/3;object-fit:cover;display:block}
@media (max-width:767px){.cmsw{padding:40px 6%}.cmsw-split{grid-template-columns:1fr}}
</style>
CSS;

    $sliderJs = <<<'JS'
<script>
(function(){if(window.cmswSlider)return;window.cmswSlider=1;
function init(){document.querySelectorAll('[data-cmsw="slider"]:not([data-cmsw-on])').forEach(function(s){s.setAttribute('data-cmsw-on','1');
var t=s.querySelector('.cmsw-slider__track'),i=0;function n(){return t.children.length}
function go(){t.style.transform='translateX('+(-i*100)+'%)'}
var p=s.querySelector('.cmsw-slider__nav--prev'),x=s.querySelector('.cmsw-slider__nav--next');
if(p)p.addEventListener('click',function(){i=(i-1+n())%n();go()});
if(x)x.addEventListener('click',function(){i=(i+1)%n();go()});
if(!document.documentElement.classList.contains('cms-ed'))setInterval(function(){i=(i+1)%n();go()},5000);});}
if(document.readyState!=='loading')init();else document.addEventListener('DOMContentLoaded',init);})();
</script>
JS;

    $logosJs = <<<'JS'
<script>
(function(){if(window.cmswLogos)return;window.cmswLogos=1;
function init(){if(document.documentElement.classList.contains('cms-ed'))return;
document.querySelectorAll('[data-cmsw="logos"] .cmsw-logos__track:not([data-cmsw-on])').forEach(function(t){t.setAttribute('data-cmsw-on','1');
Array.prototype.slice.call(t.children).forEach(function(c){var k=c.cloneNode(true);k.setAttribute('aria-hidden','true');t.appendChild(k);});});}
if(document.readyState!=='loading')init();else document.addEventListener('DOMContentLoaded',init);})();
</script>
JS;

    $slide = fn($n) => '<figure class="cmsw-slider__slide"><img src="' . $ph . '" alt="Foto ' . $n . '"><figcaption>Texto sobre la foto ' . $n . '</figcaption></figure>';
    $logo = fn($n) => '<div class="cmsw-logos__item"><img src="' . $lg . '" alt="Marca ' . $n . '"></div>';
    $logos = implode('', array_map($logo, [1, 2, 3, 4, 5, 6]));
    $foto = fn($n) => '<figure><img src="' . $ph . '" alt="Foto ' . $n . '"></figure>';

    return [
        'slider' => [
            'name' => 'Slider de imágenes',
            'icon' => '🎞',
            'desc' => 'Fotos grandes que pasan solas, con flechas y un texto encima.',
            'html' => '<section class="cmsw cmsw-slider" data-cmsw="slider"><div class="cmsw-slider__track">'
                . $slide(1) . $slide(2) . $slide(3)
                . '</div><button class="cmsw-slider__nav cmsw-slider__nav--prev" aria-label="Anterior">‹</button><button class="cmsw-slider__nav cmsw-slider__nav--next" aria-label="Siguiente">›</button>'
                . $css . $sliderJs . '</section>',
        ],
        'logos' => [
            'name' => 'Carrusel de logos',
            'icon' => '⭐',
            'desc' => 'Marcas o clientes que se desplazan en loop.',
            /* la tira va dos veces para que el loop no tenga cortes; se edita la primera */
            'html' => '<section class="cmsw cmsw-logos cmsw-center" data-cmsw="logos"><h2 class="cmsw-title">Trusted by</h2><div class="cmsw-logos__viewport"><div class="cmsw-logos__track">'
                . $logos . '</div></div>' . $css . $logosJs . '</section>',
        ],
        'texto' => [
            'name' => 'Título, texto y botón',
            'icon' => '¶',
            'desc' => 'Un bloque de texto centrado con un botón.',
            'html' => '<section class="cmsw cmsw-center"><h2 class="cmsw-title">Un título para esta sección</h2><p class="cmsw-text">Escribí acá el texto. Se cambia haciendo clic en él desde el panel.</p><a class="cmsw-btn" href="#contact">Contactanos</a>' . $css . '</section>',
        ],
        'split' => [
            'name' => 'Imagen y texto',
            'icon' => '◧',
            'desc' => 'Foto de un lado, título y texto del otro.',
            'html' => '<section class="cmsw cmsw-split"><div><img src="' . $ph . '" alt="Foto"></div><div><h2 class="cmsw-title">Título al lado de la foto</h2><p class="cmsw-text">Texto que acompaña la imagen.</p><a class="cmsw-btn" href="#contact">Ver más</a></div>' . $css . '</section>',
        ],
        'galeria' => [
            'name' => 'Galería de fotos',
            'icon' => '▦',
            'desc' => 'Grilla de fotos que se acomoda sola.',
            'html' => '<section class="cmsw"><div class="cmsw-gallery">' . implode('', array_map($foto, [1, 2, 3, 4, 5, 6])) . '</div>' . $css . '</section>',
        ],
    ];
}
