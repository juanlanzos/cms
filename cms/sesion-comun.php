<?php
/**
 * Para pantallas PROPIAS de un sitio (las de cms-propio/) que tienen su propio login:
 * dice si la persona ya entró al panel común del CMS, sin tocar la sesión propia de la pantalla.
 *
 *     require_once $_SERVER['DOCUMENT_ROOT'] . '/cms/sesion-comun.php';
 *     if (cms_sesion_comun() !== null) { ...dar por entrado... }
 *
 * Devuelve el usuario del CMS, o null. Nunca rompe la pantalla.
 */
declare(strict_types=1);

if (!function_exists('cms_sesion_comun')) {
    function cms_sesion_comun(): ?string
    {
        $cid = (string) ($_COOKIE['cmshtml'] ?? '');
        if (!preg_match('/^[A-Za-z0-9,-]{16,128}$/', $cid)) return null;
        $habia = session_status() === PHP_SESSION_ACTIVE;
        $nombre = session_name();
        $id = $habia ? session_id() : '';
        $guardada = $habia ? $_SESSION : null;
        $quien = '';
        try {
            if ($habia) session_write_close();
            session_name('cmshtml');
            session_id($cid);
            session_start(['read_and_close' => true]);
            $quien = (string) ($_SESSION['user'] ?? '');
        } catch (Throwable $e) {
            $quien = '';
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $_SESSION = [];
            session_name($nombre);
            if ($habia) {
                session_id($id);
                session_start();
            } else {
                session_id('');
            }
        }
        if ($habia && $guardada !== null && $_SESSION === []) $_SESSION = $guardada;
        if ($quien === '') return null;
        try {
            require_once __DIR__ . '/lib.php';
            if (!isset(cms_users()[$quien])) return null;
        } catch (Throwable $e) {
            return null;
        }
        return $quien;
    }
}
