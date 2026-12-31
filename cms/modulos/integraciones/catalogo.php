<?php
declare(strict_types=1);
/* Qué se puede conectar y qué puede contar como conversión. Sumar una plataforma = sumarla acá y en avisar.js. */

/** patron: cómo tiene que ser el código. pegado: saca el código si pegan el <script> entero. secreto: nunca vuelve al navegador. */
function cms_int_catalogo(): array
{
    return [
        'whatsapp' => ['nombre' => 'WhatsApp', 'grupo' => 'Contacto', 'color' => '#25D366', 'letra' => 'W', 'para' => 'El número del sitio, en un solo lugar.',
            'campos' => ['id' => ['etiqueta' => 'Número de WhatsApp', 'ejemplo' => '5491121670789', 'patron' => '/^[1-9]\d{9,14}$/', 'solo_numeros' => true,
                'ayuda' => 'Con código de país y sin el +. En los textos y links del sitio se escribe {{whatsapp}} y toma este número.']]],
        'ga4' => ['nombre' => 'Google Analytics', 'grupo' => 'Medir visitas', 'color' => '#E37400', 'letra' => 'GA', 'para' => 'Cuánta gente entra y qué hace.', 'destino' => true,
            'campos' => ['id' => ['etiqueta' => 'ID de medición', 'ejemplo' => 'G-ABC123XYZ9', 'patron' => '/^G-[A-Z0-9]{4,15}$/', 'mayusculas' => true, 'pegado' => '/\b(G-[A-Z0-9]{4,15})\b/i',
                'ayuda' => 'Analytics → Administrar → Flujos de datos → tu sitio.']]],
        'clarity' => ['nombre' => 'Microsoft Clarity', 'grupo' => 'Medir visitas', 'color' => '#5B5FC7', 'letra' => 'C', 'para' => 'Mapas de calor y grabaciones de visitas.',
            'campos' => ['id' => ['etiqueta' => 'ID del proyecto', 'ejemplo' => 'abcd1234ef', 'patron' => '/^[a-z0-9]{6,20}$/', 'pegado' => '/["\']script["\']\s*,\s*["\']([a-z0-9]+)["\']/i',
                'ayuda' => 'Clarity → tu proyecto → Configuración. Podés pegar el código entero.']]],
        'hotjar' => ['nombre' => 'Hotjar', 'grupo' => 'Medir visitas', 'color' => '#FD3A5C', 'letra' => 'H', 'para' => 'Mapas de calor. Con Clarity ya alcanza.',
            'campos' => ['id' => ['etiqueta' => 'ID del sitio', 'ejemplo' => '1234567', 'patron' => '/^\d{5,10}$/', 'pegado' => '/hjid\s*:\s*(\d+)/', 'ayuda' => 'Hotjar → Sitios. Podés pegar el código entero.']]],
        'gtm' => ['nombre' => 'Google Tag Manager', 'grupo' => 'Medir visitas', 'color' => '#4285F4', 'letra' => 'TM', 'para' => 'Etiquetas que ya maneja una agencia.', 'destino' => true,
            'campos' => ['id' => ['etiqueta' => 'Contenedor', 'ejemplo' => 'GTM-ABC1234', 'patron' => '/^GTM-[A-Z0-9]{4,12}$/', 'mayusculas' => true, 'pegado' => '/\b(GTM-[A-Z0-9]{4,12})\b/i', 'ayuda' => 'Arriba a la derecha en tagmanager.google.com.']]],
        'meta' => ['nombre' => 'Meta (Facebook e Instagram)', 'grupo' => 'Publicidad', 'color' => '#0866FF', 'letra' => 'M', 'para' => 'El píxel, para medir y hacer publicidad.', 'destino' => true,
            'campos' => ['id' => ['etiqueta' => 'ID del píxel', 'ejemplo' => '123456789012345', 'patron' => '/^\d{10,20}$/', 'pegado' => '/fbq\(\s*["\']init["\']\s*,\s*["\'](\d+)["\']/', 'ayuda' => 'Administrador de eventos → Orígenes de datos → tu píxel.'],
                'clave' => ['etiqueta' => 'Clave de la API de conversiones (opcional)', 'ejemplo' => 'EAAB…', 'patron' => '/^[A-Za-z0-9_|-]{40,600}$/', 'secreto' => true,
                    'ayuda' => 'Avisa también desde el servidor, así Meta cuenta a quien bloquea el píxel. Los dos avisos llevan el mismo número y Meta cuenta uno solo.']]],
        'ads' => ['nombre' => 'Google Ads', 'grupo' => 'Publicidad', 'color' => '#34A853', 'letra' => 'Ads', 'para' => 'Saber qué anuncio trajo cada contacto.', 'destino' => true,
            'campos' => ['id' => ['etiqueta' => 'ID de conversión', 'ejemplo' => 'AW-123456789', 'patron' => '/^AW-\d{6,15}$/', 'mayusculas' => true, 'pegado' => '/\b(AW-\d{6,15})\b/i', 'ayuda' => 'Google Ads → Objetivos → Conversiones → Configurar etiqueta.']]],
        'chatgpt' => ['nombre' => 'ChatGPT Ads', 'grupo' => 'Publicidad', 'color' => '#0D0D0D', 'letra' => 'AI', 'para' => 'Medir los anuncios que salen en ChatGPT.', 'destino' => true,
            'campos' => ['id' => ['etiqueta' => 'ID del píxel', 'ejemplo' => 'R9fg4ty6gjhZX7K1Mci3kJ', 'patron' => '/^[A-Za-z0-9]{10,40}$/', 'pegado' => '/pixelId["\']?\s*:\s*["\']([A-Za-z0-9]+)["\']/', 'ayuda' => 'Administrador de anuncios de ChatGPT → Conversiones.']]],
        'reddit' => ['nombre' => 'Reddit Ads', 'grupo' => 'Publicidad', 'color' => '#FF4500', 'letra' => 'R', 'para' => 'Medir los anuncios que salen en Reddit.', 'destino' => true,
            'campos' => ['id' => ['etiqueta' => 'ID del píxel', 'ejemplo' => 'a2_k6hun25y55gv', 'patron' => '/^(a2|t2)_[a-z0-9]{4,30}$/', 'pegado' => '/rdt\(\s*["\']init["\']\s*,\s*["\']([A-Za-z0-9_]+)["\']/', 'ayuda' => 'ads.reddit.com → Events Manager.']]],
    ];
}

/** "Cuando pase esto". valor: qué hay que escribir (opcional: vacío = todos). k: cómo lo anota contar.js de Estadísticas. gtm: palabras que delatan que Tag Manager ya mide lo mismo. */
function cms_int_disparadores(): array
{
    return [
        'whatsapp' => ['nombre' => 'Tocan WhatsApp', 'gtm' => '/whats|wa\.me/i', 'evento' => 'contacto'],
        'instagram' => ['nombre' => 'Tocan Instagram', 'gtm' => '/instagram/i', 'evento' => 'contacto'],
        'telefono' => ['nombre' => 'Tocan el teléfono', 'gtm' => '/tel(e|é)fono|phone|"tel:/iu', 'evento' => 'contacto'],
        'mail' => ['nombre' => 'Tocan el mail', 'gtm' => '/mailto|email/i', 'evento' => 'contacto'],
        'formulario' => ['nombre' => 'Envían un formulario', 'gtm' => '/form|generate_lead|"lead/i', 'evento' => 'consulta'],
        'boton' => ['nombre' => 'Tocan un botón o link', 'gtm' => '', 'evento' => 'contacto', 'valor' => 'Texto del botón o parte del link', 'ejemplo' => 'Pedir turno'],
        'pagina' => ['nombre' => 'Llegan a una página', 'gtm' => '', 'evento' => 'consulta', 'valor' => 'Dirección de la página', 'ejemplo' => '/gracias'],
        /* estos los avisa contar.js: hace falta Estadísticas */
        'descarga' => ['nombre' => 'Bajan un archivo', 'gtm' => '/file_download|descarga/i', 'evento' => 'contacto', 'k' => 'descarga', 'opcional' => true, 'valor' => 'Nombre del archivo (vacío = todos)', 'ejemplo' => 'folleto.pdf'],
        'video' => ['nombre' => 'Miran un video', 'gtm' => '/video/i', 'evento' => 'contacto', 'k' => 'video', 'opcional' => true, 'valor' => 'Nombre del video (vacío = todos)', 'ejemplo' => 'presentacion.mp4'],
        'scroll' => ['nombre' => 'Leen casi toda la página', 'gtm' => '/scroll/i', 'evento' => 'contacto', 'k' => 'scroll'],
        'reserva' => ['nombre' => 'Tocan reservar', 'gtm' => '/booking|reserv/i', 'evento' => 'contacto', 'k' => 'booking'],
        'calendario' => ['nombre' => 'Abren el calendario', 'gtm' => '/calendar/i', 'evento' => 'contacto', 'k' => 'calendar'],
        'salida' => ['nombre' => 'Salen a otro sitio', 'gtm' => '/outbound/i', 'evento' => 'contacto', 'k' => 'outbound', 'opcional' => true, 'valor' => 'Parte del link (vacío = todos)', 'ejemplo' => 'mercadolibre.com'],
    ];
}

/** El "código" con que cada plataforma recibe la conversión. libre: se puede escribir otro (Google Ads: la etiqueta, obligatoria). */
function cms_int_codigos(): array
{
    return [
        'ga4' => ['etiqueta' => 'Nombre del evento', 'patron' => '/^[a-z][a-z0-9_]{1,39}$/', 'contacto' => 'generate_lead', 'consulta' => 'generate_lead', 'libre' => true],
        'gtm' => ['etiqueta' => 'Nombre del evento', 'patron' => '/^[A-Za-z][A-Za-z0-9_]{1,39}$/', 'contacto' => 'contacto', 'consulta' => 'consulta', 'libre' => true],
        'ads' => ['etiqueta' => 'Etiqueta de la conversión', 'patron' => '/^[A-Za-z0-9_-]{6,40}$/', 'contacto' => '', 'consulta' => '', 'libre' => true, 'ejemplo' => 'AbCdEfGhIjKlMnOp'],
        'meta' => ['etiqueta' => 'Evento', 'opciones' => ['Contact' => 'Contacto', 'Lead' => 'Cliente potencial', 'Schedule' => 'Turno o reserva', 'CompleteRegistration' => 'Registro'], 'contacto' => 'Contact', 'consulta' => 'Lead'],
        'chatgpt' => ['etiqueta' => 'Evento', 'opciones' => ['lead_created' => 'Cliente potencial', 'appointment_scheduled' => 'Turno o reserva', 'registration_completed' => 'Registro'], 'contacto' => 'lead_created', 'consulta' => 'lead_created'],
        'reddit' => ['etiqueta' => 'Evento', 'opciones' => ['Lead' => 'Cliente potencial', 'SignUp' => 'Registro'], 'contacto' => 'Lead', 'consulta' => 'Lead'],
    ];
}
