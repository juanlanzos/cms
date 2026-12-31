<?php
/* Textos del informe de Estadísticas en castellano. El informe se escribió en inglés (nació en San Blas); si la ficha
   del sitio no dice 'idioma_panel' => 'en', se pasa todo a castellano al mostrarlo. Las palabras sueltas van con > y <
   para cambiar solo el texto que se ve, nunca los links de los filtros. */
$p = [
    'The counter just started.' => 'El contador recién empieza.',
    'From now on every session to the website is counted here' => 'Desde ahora cada sesión en el sitio se cuenta acá',
    '(it does not include earlier sessions). Come back in a few hours to see the first numbers.' => '(no incluye las sesiones de antes). Volvé en unas horas para ver los primeros números.',
    'Your own sessions from this browser are not counted.' => 'Tus propias sesiones desde este navegador no se cuentan.',
    '>Summary<' => '>Resumen<', '>Journeys<' => '>Recorridos<', '>What they do<' => '>Qué hacen<',
    '>This week<' => '>Esta semana<', ' This week<' => ' Esta semana<', '>Last year<' => '>Último año<', ' Last year<' => ' Último año<', '>Everything<' => '>Todo<', ' Everything<' => ' Todo<',
    '>Session by session<' => '>Sesión por sesión<',
    'sessions on the site right now' => 'sesiones en el sitio ahora',
    '>Went to pay<' => '>Fueron a pagar<',
    '>Revenue<' => '>Facturación<',
    ' sessions</span>' => ' sesiones</span>', '>max ' => '>máx. ',
    '>Source / medium<' => '>Fuente / medio<',
    '>Page with the link<' => '>Página con el link<',
    '>Campaign<' => '>Campaña<',
    '<b>Views</b>: times the page was opened. <b>Sessions</b>: sessions that saw it at least once. <b>Time</b>: average time looking at it.' =>
        '<b>Vistas</b>: veces que se abrió la página. <b>Sesiones</b>: sesiones que la vieron al menos una vez. <b>Tiempo</b>: tiempo promedio mirándola.',
    '<b>Entrances</b>: sessions that started there. <b>Exits</b>: sessions that left the site from there. Click a page to see only the sessions that went through it.' =>
        '<b>Entradas</b>: sesiones que empezaron ahí. <b>Salidas</b>: sesiones que se fueron del sitio desde ahí. Tocá una página para ver solo las sesiones que pasaron por ella.',
    'Open page' => 'Abrir la página', '>Views<' => '>Vistas<', '>Time<' => '>Tiempo<', '>Entrances<' => '>Entradas<', '>Exits<' => '>Salidas<',
    '>Landing page<' => '>Página de entrada<', 'Most common journeys' => 'Recorridos más comunes',
    'The order of pages people follow (first 4 steps, sessions with 2+ pages).' => 'El orden de páginas que sigue la gente (primeros 4 pasos, sesiones de 2 o más páginas).',
    '>Journey<' => '>Recorrido<', 'No sessions with more than one page yet.' => 'Todavía no hay sesiones de más de una página.',
    'Where they go next' => 'A dónde van después', 'After each page, the 3 most common next steps.' => 'Después de cada página, los 3 pasos siguientes más comunes.',
    '>From page<' => '>Desde la página<', '>Next<' => '>Después<',
    'WhatsApp click' => 'Clic en WhatsApp', 'Instagram click' => 'Clic en Instagram', 'Phone call click' => 'Clic en llamar', 'Email click' => 'Clic en mail',
    'Form sent' => 'Formulario enviado', 'Went to pay on Rezdy' => 'Fue a pagar en Rezdy', 'Opened the calendar page' => 'Abrió el calendario', 'Link to another site' => 'Link a otro sitio',
    '>Country<' => '>País<', '>Device<' => '>Dispositivo<',
    '>User<' => '>Usuario<',
    '>Browser<' => '>Navegador<', '>System<' => '>Sistema<',
    '>Language<' => '>Idioma<', '>Hour<' => '>Hora<',
    'The last 200 sessions of the period. Open one to see every page in order, how long they stayed and what they clicked. Users are anonymous.' =>
        'Las últimas 200 sesiones del período. Abrí una para ver cada página en orden, cuánto se quedó y qué tocó. Las sesiones son anónimas.',
    'No sessions in this period yet.' => 'Todavía no hay sesiones en este período.', '>returning<' => '>vuelve<',
    '>went to pay<' => '>fue a pagar<', ' booked ' => ' reservó ', 'Came from: ' => 'Vino de: ',
    'How it works: the website counts sessions by itself (no Google needed). A session ends after 30 minutes without activity.' =>
        'Cómo funciona: el sitio cuenta las sesiones solo (sin Google). Una sesión termina después de 30 minutos sin actividad.',
    'It does not save IP addresses or personal data. Robots are not counted, and neither are your own sessions from a browser where you opened this page.' =>
        'No guarda direcciones IP ni datos personales. Los robots no se cuentan, ni tus propias sesiones desde un navegador donde abriste esta página.',
    'Numbers can be a bit lower than Google Analytics because of ad blockers, and a bit different because each tool counts in its own way.' =>
        'Los números pueden ser un poco menores que en Google Analytics por los bloqueadores de anuncios, y algo distintos porque cada herramienta cuenta a su manera.',
    'No data for this period yet.' => 'Todavía no hay datos de este período.',
    '<title>Statistics</title>' => '<title>Estadísticas</title>', '<strong>Statistics</strong>' => '<strong>Estadísticas</strong>', '>Statistics <small' => '>Estadísticas <small',
    '>Today<' => '>Hoy<', '>Yesterday<' => '>Ayer<', '>Last 7 days<' => '>Últimos 7 días<', '>Last 30 days<' => '>Últimos 30 días<', '>Last 90 days<' => '>Últimos 90 días<',
    '>This month<' => '>Este mes<', '>Last month<' => '>Mes pasado<', ' Last 7 days<' => ' Últimos 7 días<', ' Last 30 days<' => ' Últimos 30 días<',
    ' Last 90 days<' => ' Últimos 90 días<', ' Today<' => ' Hoy<', ' Yesterday<' => ' Ayer<', ' This month<' => ' Este mes<', ' Last month<' => ' Mes pasado<',
    '<span>to</span>' => '<span>a</span>', '>Go<' => '>Ver<', 'page<' => 'página<', ' pages<' => ' páginas<',
    '>Sessions<' => '>Sesiones<', '>Users<' => '>Usuarios<', '>Pages<' => '>Páginas<', '>Page<' => '>Página<',
    '>Sales<' => '>Ventas<',
    '>Channel<' => '>Canal<', '>Direct<' => '>Directo<', '>Organic search<' => '>Buscadores<', '>Paid search<' => '>Anuncios en buscadores<',
    '>Organic social<' => '>Redes sociales<', '>Paid social<' => '>Anuncios en redes<', '>AI assistants<' => '>Asistentes de IA<', '>Referral<' => '>Otros sitios<',
    '>Email<' => '>Mail<', '>Display<' => '>Banners<', '>Other campaigns<' => '>Otras campañas<',
    '>Mobile<' => '>Celular<', '>Desktop<' => '>Compu<', '>Tablet<' => '>Tablet<', '>Unknown<' => '>Sin dato<',
    '>United States<' => '>Estados Unidos<', '>Spain<' => '>España<', '>Mexico<' => '>México<', '>Panama<' => '>Panamá<', '>Peru<' => '>Perú<',
    '>Brazil<' => '>Brasil<', '>Canada<' => '>Canadá<', '>United Kingdom<' => '>Reino Unido<', '>France<' => '>Francia<', '>Germany<' => '>Alemania<',
    '>Netherlands<' => '>Países Bajos<', '>Italy<' => '>Italia<', '>Switzerland<' => '>Suiza<', '>Belgium<' => '>Bélgica<', '>Dominican Rep.<' => '>Rep. Dominicana<',
    '>Ireland<' => '>Irlanda<', '>Sweden<' => '>Suecia<', '>Norway<' => '>Noruega<', '>Denmark<' => '>Dinamarca<', '>Finland<' => '>Finlandia<', '>Poland<' => '>Polonia<',
    'Unknown &middot; Mobile &middot;' => 'Sin dato &middot; Celular &middot;', 'Unknown &middot; Desktop &middot;' => 'Sin dato &middot; Compu &middot;', 'Unknown &middot; Tablet &middot;' => 'Sin dato &middot; Tablet &middot;',
    '(left the site)' => '(se fue del sitio)', '&middot; Mobile &middot;' => '&middot; Celular &middot;', '&middot; Desktop &middot;' => '&middot; Compu &middot;', '>Unknown &middot;' => '>Sin dato &middot;',
    '>Conversions<' => '>Conversiones<', '>Conversions here<' => '>Conversiones acá<', '>converted<' => '>convirtió<',
    'pages &middot;' => 'páginas &middot;', ' page &middot;' => ' página &middot;', '>Button: ' => '>Botón: ', '>Download: ' => '>Descarga: ', '>Site search: ' => '>Buscó: ',
];
return $p;
