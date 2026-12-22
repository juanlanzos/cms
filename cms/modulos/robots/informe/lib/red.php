<?php
/** Pedido HTTP simple con tiempo límite (para Google, Bing y las listas de IPs). */
function pedir_url(string $metodo, string $url, $cuerpo = null, array $cabeceras = [], int $segundos = 20): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => $segundos,
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => $cabeceras,
        CURLOPT_USERAGENT => 'CMS-Robots/1.0',
    ]);
    if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
    $res = curl_exec($ch);
    $codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    return ['codigo' => $codigo, 'cuerpo' => (string)$res, 'error' => $error];
}
