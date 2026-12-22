<?php
declare(strict_types=1);
/**
 * Modulo Formularios (CMS liviano): a quien se manda, desde que casilla y por que servidor.
 * Es la version para sitios simples del modulo `formularios` de la base (habi-core). Sale de Brandgger.
 *
 * La configuracion vive en cms/data/form.json (carpeta protegida, nunca se sube a
 * GitHub). La contraseña del SMTP se guarda ahi y el panel nunca la devuelve.
 * Cada mensaje recibido se guarda tambien en cms/data/leads.jsonl, aunque falle el mail.
 *
 * Si no hay SMTP configurado se envia con mail() del hosting (como hacia WordPress).
 */

if (!function_exists('cms_config')) require dirname(__DIR__, 2) . '/lib.php';

const CMS_FORM_DEFAULTS = [
    'to'         => [],
    'cc'         => [],
    'bcc'        => [],
    'from_email' => '',
    'from_name'  => '',
    'subject'    => 'Nuevo mensaje de {name}',
    'thanks'     => 'Gracias. Recibimos tu mensaje y te respondemos a la brevedad.',
    'error_text' => 'Completá tu nombre, un email válido y el mensaje.',
    'smtp_on'    => false,
    'smtp_host'  => 'smtp.hostinger.com',
    'smtp_port'  => 465,
    'smtp_secure'=> 'ssl',          // ssl | tls | none
    'smtp_user'  => '',
    'smtp_pass'  => '',
];

function cms_form_file(): string { return cms_data() . '/form.json'; }

function cms_form_conf(): array
{
    $c = cms_read_json(cms_form_file(), []);
    $c = (is_array($c) ? $c : []) + CMS_FORM_DEFAULTS;
    if ($c['from_name'] === '') $c['from_name'] = (string) (cms_config()['site_name'] ?? '');
    return $c;
}

/** Lo que ve el panel: todo menos la contraseña. */
function cms_form_public(): array
{
    $c = cms_form_conf();
    $c['smtp_pass_set'] = $c['smtp_pass'] !== '';
    unset($c['smtp_pass']);
    $c['leads'] = cms_form_leads(15);
    return $c;
}

function cms_form_emails($v): array
{
    $l = is_array($v) ? $v : preg_split('/[\s,;]+/', (string) $v);
    $o = [];
    foreach ($l as $e) {
        $e = strtolower(trim((string) $e));
        if ($e === '') continue;
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Email no válido: ' . $e);
        $o[$e] = 1;
    }
    return array_keys($o);
}

/** Guarda lo que manda el panel. La contraseña vacia = dejar la que estaba. */
function cms_form_save(array $in): array
{
    $c = cms_form_conf();
    $n = $c;
    $n['to']  = cms_form_emails($in['to'] ?? $c['to']);
    $n['cc']  = cms_form_emails($in['cc'] ?? $c['cc']);
    $n['bcc'] = cms_form_emails($in['bcc'] ?? $c['bcc']);
    if (!$n['to']) throw new InvalidArgumentException('Poné al menos un destinatario');
    $from = strtolower(trim((string) ($in['from_email'] ?? $c['from_email'])));
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('El remitente no es un email válido');
    $n['from_email'] = $from;
    $clean = fn($s, $max) => mb_substr(trim(str_replace(["\r", "\n"], ' ', (string) $s)), 0, $max);
    $n['from_name'] = $clean($in['from_name'] ?? $c['from_name'], 80) ?: (string) (cms_config()['site_name'] ?? '');
    $n['subject']   = $clean($in['subject'] ?? $c['subject'], 150) ?: CMS_FORM_DEFAULTS['subject'];
    $n['thanks']    = $clean($in['thanks'] ?? $c['thanks'], 300) ?: CMS_FORM_DEFAULTS['thanks'];
    $n['error_text'] = $clean($in['error_text'] ?? $c['error_text'], 300) ?: CMS_FORM_DEFAULTS['error_text'];
    $n['smtp_on']   = !empty($in['smtp_on']);
    $n['smtp_host'] = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($in['smtp_host'] ?? $c['smtp_host']));
    $n['smtp_port'] = max(1, min(65535, (int) ($in['smtp_port'] ?? $c['smtp_port'])));
    $sec = (string) ($in['smtp_secure'] ?? $c['smtp_secure']);
    $n['smtp_secure'] = in_array($sec, ['ssl', 'tls', 'none'], true) ? $sec : 'ssl';
    $n['smtp_user'] = $clean($in['smtp_user'] ?? $c['smtp_user'], 150);
    if (isset($in['smtp_pass']) && (string) $in['smtp_pass'] !== '') $n['smtp_pass'] = (string) $in['smtp_pass'];
    if (!empty($in['smtp_pass_clear'])) $n['smtp_pass'] = '';
    if ($n['smtp_on'] && ($n['smtp_host'] === '' || $n['smtp_user'] === '' || $n['smtp_pass'] === '')) {
        throw new InvalidArgumentException('Para usar SMTP completá servidor, usuario y contraseña');
    }
    cms_write_json(cms_form_file(), $n);
    @chmod(cms_form_file(), 0600);
    return $n;
}

/* ---------- mensajes recibidos ---------- */

function cms_form_log(array $lead): void
{
    @file_put_contents(cms_data() . '/leads.jsonl', json_encode($lead, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
}

function cms_form_leads(int $n): array
{
    $f = cms_data() . '/leads.jsonl';
    if (!is_file($f)) return [];
    $lines = array_slice(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -$n);
    $o = [];
    foreach (array_reverse($lines) as $l) {
        $j = json_decode($l, true);
        if (is_array($j)) $o[] = ['date' => $j['date'] ?? '', 'name' => $j['name'] ?? '', 'email' => $j['email'] ?? '', 'sent' => $j['sent'] ?? null, 'error' => $j['error'] ?? ''];
    }
    return $o;
}

/* ---------- filtro anti-spam ---------- */

/**
 * Nada de esto le pide nada al visitante: no hay captcha ni servicios de terceros.
 * Se juntan senales y se suman puntos; a partir de CMS_FORM_SPAM_UMBRAL el mensaje
 * no se manda por mail, pero SI queda guardado en leads.jsonl marcado como spam,
 * para poder revisar si el filtro se comio algo legitimo.
 */
const CMS_FORM_SPAM_UMBRAL = 3;   // puntos a partir de los cuales no se manda
const CMS_FORM_MAX_HORA    = 4;   // envios por IP en una hora
const CMS_FORM_MAX_DIA     = 10;  // envios por IP en un dia
const CMS_FORM_SEG_MINIMOS = 3;   // segundos minimos entre abrir la pagina y enviar

/** Frases que casi nunca aparecen en una consulta real. */
function cms_form_frases(): array
{
    return [
        3 => ['backlink', 'back link', 'link building', 'guest post', 'seo services',
              'seo expert', 'rank your', 'first page of google', 'top of google',
              'viagra', 'cialis', 'casino', 'binary option', 'buy followers',
              'loan offer', 'posicionamiento garantizado', 'enlaces de calidad'],
        2 => ['forex', 'crypto wallet', 'bitcoin investment', 'telegram.me', 't.me/',
              'investment opportunity', 'make money online'],
    ];
}

/** Envios de una IP en las ultimas $horas horas (cuenta tambien los descartados). */
function cms_form_ip_recientes(string $ip, int $horas): int
{
    if ($ip === '') return 0;
    $arch = cms_data() . '/leads.jsonl';
    if (!is_file($arch)) return 0;
    $lineas = array_slice(file($arch, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -500);
    $desde = time() - $horas * 3600;
    $n = 0;
    foreach ($lineas as $l) {
        $j = json_decode($l, true);
        if (!is_array($j) || ($j['ip'] ?? '') !== $ip) continue;
        if (strtotime((string) ($j['date'] ?? '')) >= $desde) $n++;
    }
    return $n;
}

/** ¿Ya entro este mismo mensaje hace un rato? */
function cms_form_repetido(string $email, string $message, int $minutos = 30): bool
{
    $arch = cms_data() . '/leads.jsonl';
    if (!is_file($arch)) return false;
    $lineas = array_slice(file($arch, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -200);
    $desde = time() - $minutos * 60;
    foreach ($lineas as $l) {
        $j = json_decode($l, true);
        if (!is_array($j)) continue;
        if (strtotime((string) ($j['date'] ?? '')) < $desde) continue;
        if (strcasecmp((string) ($j['email'] ?? ''), $email) === 0
            && trim((string) ($j['message'] ?? '')) === trim($message)) return true;
    }
    return false;
}

/** Dominio del sitio: el del pedido (y los de 'site_domains' en config.php, si hay). */
function cms_form_dominios(): array
{
    $d = array_map('strval', (array) (cms_config()['site_domains'] ?? []));
    $d[] = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $o = [];
    foreach ($d as $x) {
        $x = strtolower(preg_replace('/:\d+$/', '', preg_replace('#^https?://#', '', trim($x))));
        $x = preg_replace('/^www\./', '', rtrim($x, '/'));
        if ($x !== '') $o[$x] = 1;
    }
    return array_keys($o);
}

/** ¿La URL es de este sitio (o un subdominio)? */
function cms_form_es_propio(string $url): bool
{
    $h = strtolower((string) parse_url($url, PHP_URL_HOST));
    $h = preg_replace('/^www\./', '', $h);
    if ($h === '') return false;
    foreach (cms_form_dominios() as $d) if ($h === $d || str_ends_with($h, '.' . $d)) return true;
    return false;
}

/**
 * Devuelve [puntos, motivos]. $p es el POST crudo; $d los campos ya limpios.
 */
function cms_form_spam(array $p, array $d, string $ip): array
{
    $pts = 0; $por = [];
    $sumar = function (int $n, string $motivo) use (&$pts, &$por) { $pts += $n; $por[] = $motivo; };

    /* 1. demasiado rapido: el navegador manda cuantos milisegundos paso desde que
          cargo la pagina. Si no viene el dato no se penaliza (puede no haber JS). */
    if (isset($p['ts']) && is_numeric($p['ts'])) {
        $ms = (int) $p['ts'];
        if ($ms >= 0 && $ms < CMS_FORM_SEG_MINIMOS * 1000) $sumar(3, 'enviado en ' . round($ms / 1000, 1) . 's');
    }

    /* 2. enlaces en el mensaje */
    $enlaces = preg_match_all('#(https?://|www\.)#i', $d['message']);
    if ($enlaces >= 3)      $sumar(3, $enlaces . ' enlaces');
    elseif ($enlaces === 2) $sumar(1, '2 enlaces');
    if (preg_match('#\[/?url|<a\s+href#i', $d['message'])) $sumar(3, 'HTML o BBCode en el mensaje');

    /* 3. enlaces donde nunca van */
    if (preg_match('#(https?://|www\.)#i', $d['name'] . ' ' . $d['brand'])) $sumar(3, 'enlace en el nombre');

    /* 4. frases tipicas de spam */
    $txt = mb_strtolower($d['name'] . ' ' . $d['brand'] . ' ' . $d['message']);
    foreach (cms_form_frases() as $peso => $lista) {
        foreach ($lista as $frase) {
            if (str_contains($txt, $frase)) { $sumar((int) $peso, 'frase "' . $frase . '"'); break; }
        }
    }

    /* 5. de donde vino el pedido */
    $org = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if ($org !== '' && !cms_form_es_propio($org))      $sumar(4, 'enviado desde otro sitio');
    elseif ($ref !== '' && !cms_form_es_propio($ref))  $sumar(4, 'enviado desde otro sitio');
    elseif ($org === '' && $ref === '')                 $sumar(1, 'sin origen');

    /* 6. el mismo mensaje de nuevo */
    if (cms_form_repetido($d['email'], $d['message'])) $sumar(4, 'mensaje repetido');

    return [$pts, $por];
}

/* ---------- envio ---------- */

function cms_form_hdr(string $s): string
{
    $s = str_replace(["\r", "\n"], ' ', $s);
    return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

/**
 * Manda un mail. $m = [subject, body, reply_to, reply_name]. Devuelve '' si salio
 * bien o el motivo del error.
 */
function cms_form_mail(array $c, array $m): string
{
    if (!$c['to'] || !filter_var($c['from_email'], FILTER_VALIDATE_EMAIL)) {
        return 'falta configurar a quién llega y desde qué casilla sale (Panel → Configuración → Formulario de contacto)';
    }
    $to = $c['to'];
    $fromH = cms_form_hdr($c['from_name']) . ' <' . $c['from_email'] . '>';
    $h = [
        'Date: ' . date('r'),
        'From: ' . $fromH,
        'To: ' . implode(', ', $to),
    ];
    if ($c['cc']) $h[] = 'Cc: ' . implode(', ', $c['cc']);
    if (!empty($m['reply_to'])) $h[] = 'Reply-To: ' . cms_form_hdr((string) ($m['reply_name'] ?? '')) . ' <' . $m['reply_to'] . '>';
    $h[] = 'Subject: ' . cms_form_hdr($m['subject']);
    $h[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($c['from_email'], '@'), 1) . '>';
    $h[] = 'MIME-Version: 1.0';
    $h[] = 'Content-Type: text/plain; charset=UTF-8';
    $h[] = 'Content-Transfer-Encoding: base64';
    $body = rtrim(chunk_split(base64_encode($m['body']), 76, "\r\n"));

    if (empty($c['smtp_on'])) {
        /* mail() del hosting: To y Subject van aparte */
        $extra = array_values(array_filter($h, fn($l) => !preg_match('/^(To|Subject|Date):/', $l)));
        if ($c['bcc']) $extra[] = 'Bcc: ' . implode(', ', $c['bcc']);
        $ok = @mail(implode(', ', $to), cms_form_hdr($m['subject']), $body, implode("\r\n", $extra), '-f' . $c['from_email']);
        return $ok ? '' : 'El servidor no pudo enviar el mail (mail())';
    }
    try {
        cms_smtp_send($c, array_merge($to, $c['cc'], $c['bcc']), implode("\r\n", $h) . "\r\n\r\n" . $body);
        return '';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

/** Cliente SMTP minimo: SSL o STARTTLS, AUTH LOGIN. */
function cms_smtp_send(array $c, array $rcpt, string $data): void
{
    $host = $c['smtp_host'];
    $port = (int) $c['smtp_port'];
    $sec  = $c['smtp_secure'];
    $ctx  = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
    $s = @stream_socket_client(($sec === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) throw new RuntimeException('No se pudo conectar a ' . $host . ':' . $port . ' (' . $errstr . ')');
    stream_set_timeout($s, 20);
    $read = function () use ($s): array {
        $txt = '';
        while (($l = fgets($s, 1024)) !== false) { $txt .= $l; if (strlen($l) < 4 || $l[3] !== '-') break; }
        return [(int) substr($txt, 0, 3), trim($txt)];
    };
    $cmd = function (string $line, array $ok, string $what) use ($s, $read): string {
        fwrite($s, $line . "\r\n");
        [$code, $txt] = $read();
        if (!in_array($code, $ok, true)) throw new RuntimeException('El servidor SMTP rechazó ' . $what . ': ' . $txt);
        return $txt;
    };
    try {
        [$code, $txt] = $read();
        if ($code !== 220) throw new RuntimeException('El servidor SMTP no respondió bien: ' . $txt);
        $me = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        $cmd('EHLO ' . $me, [250], 'el saludo');
        if ($sec === 'tls') {
            $cmd('STARTTLS', [220], 'STARTTLS');
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('No se pudo activar TLS');
            $cmd('EHLO ' . $me, [250], 'el saludo');
        }
        $cmd('AUTH LOGIN', [334], 'el inicio de sesión');
        $cmd(base64_encode($c['smtp_user']), [334], 'el usuario');
        $cmd(base64_encode($c['smtp_pass']), [235], 'la contraseña (usuario o contraseña incorrectos)');
        $cmd('MAIL FROM:<' . $c['from_email'] . '>', [250], 'el remitente ' . $c['from_email']);
        foreach ($rcpt as $r) $cmd('RCPT TO:<' . $r . '>', [250, 251], 'el destinatario ' . $r);
        $cmd('DATA', [354], 'el mensaje');
        $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $data));
        $cmd($data . "\r\n.", [250], 'el mensaje');
        @fwrite($s, "QUIT\r\n");
    } finally {
        @fclose($s);
    }
}

/**
 * Procesa un envio del sitio. $p = $_POST. Devuelve [ok, mensaje para el visitante].
 * El visitante siempre ve "enviado" si los datos estan bien: el mensaje queda guardado
 * en leads.jsonl aunque falle el mail (y el panel muestra el error).
 */
function cms_form_handle(array $p): array
{
    $c = cms_form_conf();
    if (!empty($p['website'])) return [true, $c['thanks']];   // honeypot
    $clean = fn($s, $max) => mb_substr(trim(str_replace(["\r", "\n"], ' ', strip_tags((string) $s))), 0, $max);
    $name    = $clean($p['name'] ?? '', 120);
    $brand   = $clean($p['brand'] ?? '', 150);
    $email   = trim((string) ($p['email'] ?? ''));
    $phone   = $clean($p['phone'] ?? '', 60);
    $message = mb_substr(trim(strip_tags((string) ($p['message'] ?? ''))), 0, 5000);
    $page    = $clean($p['page'] ?? ($p['return'] ?? ''), 300);
    if ($name === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [false, $c['error_text']];
    }
    $date = date('Y-m-d H:i:s');
    $ip   = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $campos = ['name' => $name, 'brand' => $brand, 'email' => $email, 'message' => $message];

    /* tope de envios por IP: corta inundaciones sin mirar el contenido */
    $tope = '';
    if (cms_form_ip_recientes($ip, 1) >= CMS_FORM_MAX_HORA)       $tope = 'tope por hora';
    elseif (cms_form_ip_recientes($ip, 24) >= CMS_FORM_MAX_DIA)   $tope = 'tope por dia';

    [$pts, $motivos] = cms_form_spam($p, $campos, $ip);
    if ($tope !== '' || $pts >= CMS_FORM_SPAM_UMBRAL) {
        $razon = $tope !== '' ? $tope : implode(', ', $motivos) . ' (' . $pts . ' puntos)';
        cms_form_log(['date' => $date, 'name' => $name, 'brand' => $brand, 'email' => $email,
            'phone' => $phone, 'page' => $page, 'message' => $message, 'ip' => $ip,
            'sent' => false, 'spam' => true, 'error' => 'descartado como spam: ' . $razon]);
        return [true, $c['thanks']];   // el bot ve lo mismo que una persona
    }

    $sitio = cms_form_dominios()[0] ?? (string) (cms_config()['site_name'] ?? '');
    $body = "Mensaje nuevo desde {$sitio}\n\n"
          . "Name:    {$name}\n"
          . ($brand !== '' ? "Brand:   {$brand}\n" : '')
          . "Email:   {$email}\n"
          . ($phone !== '' ? "Phone:   {$phone}\n" : '')
          . "Page:    {$page}\n"
          . "Date:    {$date}\n\n"
          . "Message:\n{$message}\n";
    $subject = str_replace(['{name}', '{brand}', '{email}'], [$name, $brand, $email], $c['subject']);
    $err = cms_form_mail($c, ['subject' => $subject, 'body' => $body, 'reply_to' => $email, 'reply_name' => $name]);
    cms_form_log(['date' => $date, 'name' => $name, 'brand' => $brand, 'email' => $email, 'phone' => $phone,
        'page' => $page, 'message' => $message, 'ip' => $_SERVER['REMOTE_ADDR'] ?? '', 'sent' => $err === '', 'error' => $err]);
    return [true, $c['thanks']];
}
