<?php
/* Textos del informe de Estadísticas en castellano. El informe se escribió en inglés (nació en San Blas); si la ficha
   del sitio no dice 'idioma_panel' => 'en', se pasa todo a castellano al mostrarlo. Las palabras sueltas van con > y <
   para cambiar solo el texto que se ve, nunca los links de los filtros. */
$p = [
    'The counter just started.' => 'El contador recién empieza.',
    'From now on every visit to the website is counted here' => 'Desde ahora cada visita al sitio se cuenta acá',
    '(it does not include earlier visits). Come back in a few hours to see the first numbers.' => '(no incluye las visitas de antes). Volvé en unas horas para ver los primeros números.',
    'Your own visits from this browser are not counted.' => 'Tus propias visitas desde este navegador no se cuentan.',
    '>Visit by visit<' => '>Visita por visita<',
    'on the site right now' => 'en el sitio ahora',
    '>Went to pay<' => '>Fueron a pagar<',
    '>Revenue<' => '>Ingresos<',
    ' visits</span>' => ' visitas</span>', '>max ' => '>máx. ',
    '>Source / medium<' => '>Fuente / medio<',
    '>Page with the link<' => '>Página con el link<',
    '>Campaign<' => '>Campaña<',
    '<b>Views</b>: times the page was opened. <b>Visits</b>: visits that saw it at least once. <b>Time</b>: average time looking at it.' =>
        '<b>Vistas</b>: veces que se abrió la página. <b>Visitas</b>: visitas que la vieron al menos una vez. <b>Tiempo</b>: tiempo promedio mirándola.',
    '<b>Entrances</b>: visits that started there. <b>Exits</b>: visits that left the site from there. Click a page to see only the visits that went through it.' =>
        '<b>Entradas</b>: visitas que empezaron ahí. <b>Salidas</b>: visitas que se fueron del sitio desde ahí. Tocá una página para ver solo las visitas que pasaron por ella.',
    'Open page' => 'Abrir la página', '>Views<' => '>Vistas<', '>Time<' => '>Tiempo<', '>Entrances<' => '>Entradas<', '>Exits<' => '>Salidas<',
    '>Landing page<' => '>Página de entrada<', 'Most common journeys' => 'Recorridos más comunes',
    'The order of pages people follow (first 4 steps, visits with 2+ pages).' => 'El orden de páginas que sigue la gente (primeros 4 pasos, visitas de 2 o más páginas).',
    '>Journey<' => '>Recorrido<', 'No visits with more than one page yet.' => 'Todavía no hay visitas de más de una página.',
    'Where they go next' => 'A dónde van después', 'After each page, the 3 most common next steps.' => 'Después de cada página, los 3 pasos siguientes más comunes.',
    '>From page<' => '>Desde la página<', '>Next<' => '>Después<',
    'WhatsApp click' => 'Clic en WhatsApp', 'Instagram click' => 'Clic en Instagram', 'Phone call click' => 'Clic en llamar', 'Email click' => 'Clic en mail',
    'Form sent' => 'Formulario enviado', 'Went to pay on Rezdy' => 'Fue a pagar en Rezdy', 'Opened the calendar page' => 'Abrió el calendario', 'Link to another site' => 'Link a otro sitio',
    '>Country<' => '>País<', '>Device<' => '>Dispositivo<',
    '>Visitor<' => '>Visitante<',
    '>Browser<' => '>Navegador<', '>System<' => '>Sistema<',
    '>Language<' => '>Idioma<', '>Hour<' => '>Hora<',
    'The last 100 visits of the period. Open one to see every page in order, how long they stayed and what they clicked. Visitors are anonymous.' =>
        'Las últimas 100 visitas del período. Abrí una para ver cada página en orden, cuánto se quedó y qué tocó. Las visitas son anónimas.',
    'No visits in this period yet.' => 'Todavía no hay visitas en este período.', '>returning<' => '>vuelve<',
    '>went to pay<' => '>fue a pagar<', ' booked ' => ' reservó ', 'Came from: ' => 'Vino de: ',
    'How it works: the website counts visits by itself (no Google needed). A visit ends after 30 minutes without activity.' =>
        'Cómo funciona: el sitio cuenta las visitas solo (sin Google). Una visita termina después de 30 minutos sin actividad.',
    'It does not save IP addresses or personal data. Robots are not counted, and neither are your own visits from a browser where you opened this page.' =>
        'No guarda direcciones IP ni datos personales. Los robots no se cuentan, ni tus propias visitas desde un navegador donde abriste esta página.',
    'Numbers can be a bit lower than Google Analytics because of ad blockers, and a bit different because each tool counts in its own way.' =>
        'Los números pueden ser un poco menores que en Google Analytics por los bloqueadores de anuncios, y algo distintos porque cada herramienta cuenta a su manera.',
    'No data for this period yet.' => 'Todavía no hay datos de este período.',
    '<title>Statistics</title>' => '<title>Estadísticas</title>', '<strong>Statistics</strong>' => '<strong>Estadísticas</strong>', '>Statistics <small' => '>Estadísticas <small',
    '>Today<' => '>Hoy<', '>Yesterday<' => '>Ayer<', '>Last 7 days<' => '>Últimos 7 días<', '>Last 30 days<' => '>Últimos 30 días<', '>Last 90 days<' => '>Últimos 90 días<',
    '>This month<' => '>Este mes<', '>Last month<' => '>Mes pasado<', ' Last 7 days<' => ' Últimos 7 días<', ' Last 30 days<' => ' Últimos 30 días<',
    ' Last 90 days<' => ' Últimos 90 días<', ' Today<' => ' Hoy<', ' Yesterday<' => ' Ayer<', ' This month<' => ' Este mes<', ' Last month<' => ' Mes pasado<',
    '<span>to</span>' => '<span>a</span>', '>Go<' => '>Ver<', 'page<' => 'página<', ' pages<' => ' páginas<',
    '>Visits<' => '>Visitas<', '>Visitors<' => '>Visitantes<', '>Pages<' => '>Páginas<', '>Page<' => '>Página<',
    '>Sales<' => '>Ventas<',
    '>Channel<' => '>Canal<', '>Direct<' => '>Directo<', '>Organic search<' => '>Buscadores<', '>Paid search<' => '>Anuncios en buscadores<',
    '>Organic social<' => '>Redes sociales<', '>Paid social<' => '>Anuncios en redes<', '>AI assistants<' => '>Asistentes de IA<', '>Referral<' => '>Otros sitios<',
    '>Email<' => '>Mail<', '>Display<' => '>Banners<', '>Other campaigns<' => '>Otras campañas<',
    '>Mobile<' => '>Celular<', '>Desktop<' => '>Compu<', '>Tablet<' => '>Tablet<', '>Unknown<' => '>Sin dato<',
    '>United States<' => '>Estados Unidos<', '>Spain<' => '>España<', '>Mexico<' => '>México<', '>Panama<' => '>Panamá<', '>Peru<' => '>Perú<',
    '>Brazil<' => '>Brasil<', '>Canada<' => '>Canadá<', '>United Kingdom<' => '>Reino Unido<', '>France<' => '>Francia<', '>Germany<' => '>Alemania<',
    '>Netherlands<' => '>Países Bajos<', '>Italy<' => '>Italia<', '>Switzerland<' => '>Suiza<', '>Belgium<' => '>Bélgica<', '>Dominican Rep.<' => '>Rep. Dominicana<',
    '>Ireland<' => '>Irlanda<', '>Sweden<' => '>Suecia<', '>Norway<' => '>Noruega<', '>Denmark<' => '>Dinamarca<', '>Finland<' => '>Finlandia<', '>Poland<' => '>Polonia<',
    '(left the site)' => '(se fue del sitio)', '&middot; Mobile &middot;' => '&middot; Celular &middot;', '&middot; Desktop &middot;' => '&middot; Compu &middot;', '>Unknown &middot;' => '>Sin dato &middot;',
    '>Conversions<' => '>Conversiones<', '>Conversions here<' => '>Conversiones acá<', '>converted<' => '>convirtió<',
    'pages &middot;' => 'páginas &middot;', ' page &middot;' => ' página &middot;', '>Button: ' => '>Botón: ', '>Download: ' => '>Descarga: ', '>Site search: ' => '>Buscó: ',
];
return $p;
