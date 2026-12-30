<?php
declare(strict_types=1);
/* Aviso a Meta desde el servidor (API de conversiones). Lleva el mismo número que el del navegador: Meta cuenta uno solo.
   Solo acepta conversiones que existen y están prendidas, pedidas desde el propio sitio, con tope por persona. */
require_once __DIR__ . '/datos.php';
http_response_code(204);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !cms_modulo_instalado('integraciones')) exit;
$casa = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
$de = strtolower((string) parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
if ($de === '' || $de !== $casa) exit;
$in = json_decode((string) file_get_contents('php://input', false, null, 0, 4000), true);
$d = cms_int_leer();
$c = $d['conversiones'][(string) ($in['r'] ?? '')] ?? null;
$clave = cms_int_clave('meta');
$pixel = (string) ($d['conectadas']['meta']['id'] ?? $d['tag_manager']['tiene']['meta'] ?? '');
$n = (string) ($in['n'] ?? '');
if (!$c || empty($c['activa']) || empty($c['avisar']['meta']) || $clave === '' || !ctype_digit($pixel) || !preg_match('/^[a-f0-9]{8}_[a-z0-9]{6,24}$/', $n)) exit;
if (cms_int_doble($d, $c['cuando'], 'meta')) exit;

/* tope: 20 por hora por persona. Se guarda una huella que cambia cada día, nunca la IP. */
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$l = fopen(cms_data() . '/integraciones-topes.lock', 'c');
if (!$l || !flock($l, LOCK_EX)) exit;
$f = cms_data() . '/integraciones-topes.json';
$t = array_filter(cms_read_json($f, []), fn($x) => ($x['h'] ?? '') === date('YmdH'));
$k = substr(hash('sha256', $ip . date('Ymd') . $clave), 0, 16);
$t[$k] = ['h' => date('YmdH'), 'n' => ($t[$k]['n'] ?? 0) + 1];
if (count($t) < 5000) cms_write_json($f, $t);
flock($l, LOCK_UN);
if ($t[$k]['n'] > 20) exit;

$persona = ['client_ip_address' => $ip, 'client_user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400)];
foreach (['fbp', 'fbc'] as $g) if (preg_match('/^fb\.\d\.\d+\.[\w.-]{1,250}$/', (string) ($in[$g] ?? ''))) $persona[$g] = $in[$g];
$url = (string) ($in['u'] ?? '');
if (strtolower((string) preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST))) !== preg_replace('/^www\./', '', $casa)) $url = 'https://' . $casa . '/';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
$ch = curl_init((string) (cms_config()['integraciones_meta_url'] ?? 'https://graph.facebook.com/v21.0/') . $pixel . '/events');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $clave],
    CURLOPT_POSTFIELDS => json_encode(['data' => [['event_name' => $c['avisar']['meta'], 'event_time' => time(), 'event_id' => $n, 'action_source' => 'website',
        'event_source_url' => $url, 'user_data' => $persona]]])]);
curl_exec($ch);
curl_close($ch);
