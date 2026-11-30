<?php
defined('ABSPATH') || exit;

// ============================================================
// URL para conocer la versión con más funciones
// ============================================================
// La usan los avisos informativos de Ajustes. Devuelve '' si Freemius todavía
// no está disponible.
//
// Debe ir en el array $gudy_chat_includes de lce-chat.php.
// ============================================================

function gudy_chat_url_mejora() {
    if (function_exists('gudy_chat_fs')) {
        $fs = gudy_chat_fs();
        if (is_object($fs) && method_exists($fs, 'get_upgrade_url')) {
            return (string) $fs->get_upgrade_url();
        }
    }
    return '';
}