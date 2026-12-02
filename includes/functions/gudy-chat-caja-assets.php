<?php
/**
 * LCE CHAT — encolado del CSS y el JS de la caja del chat del visitante.
 *
 * El CSS y el JS de la caja viven en archivos propios:
 *   - assets/css/gudy-chat-caja.css
 *   - includes/js/gudy-chat-caja.js
 * y este archivo los encola en el frontend con wp_enqueue_style y
 * wp_enqueue_script.
 *
 * Datos de conexión (nonce y URL de AJAX): la vía principal son los atributos
 * data-gudy-ajaxurl y data-gudy-nonce de #gudy-chat-box, que imprime
 * templates/chat-box.php y ningún optimizador de JS toca. Con wp_localize_script
 * (objeto JS gudyChatCaja) se entregan los mismos datos como respaldo.
 *
 * Plugins de optimización (LiteSpeed Cache, WP Rocket, Autoptimize,
 * Cloudflare): los atributos y las exclusiones del JS y del CSS del chat las
 * hace el plugin solo, en includes/functions/gudy-optimizadores.php.
 *
 * La versión de los dos archivos sale de filemtime() para que el navegador y
 * LiteSpeed pidan el archivo nuevo cuando cambia.
 */

if (!defined('ABSPATH')) {
    exit;
}

function gudy_chat_caja_assets() {
    if (is_admin()) {
        return;
    }

    $css_ruta = plugin_dir_path(__FILE__) . '../../assets/css/gudy-chat-caja.css';
    $css_ver  = file_exists($css_ruta) ? filemtime($css_ruta) : '1.0';
    $js_ruta  = plugin_dir_path(__FILE__) . '../js/gudy-chat-caja.js';
    $js_ver   = file_exists($js_ruta) ? filemtime($js_ruta) : '1.0';

    // El CSS va en el <head>. Prioridad 5 (antes que el 10 por defecto) para
    // que quede ANTES de gudy-boton-centro.css y esa hoja pueda sobrescribirlo.
    wp_enqueue_style(
        'gudy-chat-caja',
        plugin_dir_url(__FILE__) . '../../assets/css/gudy-chat-caja.css',
        array(),
        $css_ver
    );

    // El JS va en el pie de la página, sin dependencias (no usa jQuery).
    wp_enqueue_script(
        'gudy-chat-caja',
        plugin_dir_url(__FILE__) . '../js/gudy-chat-caja.js',
        array(),
        $js_ver,
        true
    );

    // Respaldo: el JS lee primero los atributos data-* de #gudy-chat-box y usa
    // este objeto solo si esos atributos no están.
    wp_localize_script('gudy-chat-caja', 'gudyChatCaja', array(
        'nonce'   => wp_create_nonce('gudy_chat_nonce'),
        'ajaxurl' => admin_url('admin-ajax.php'),
    ));
}
add_action('wp_enqueue_scripts', 'gudy_chat_caja_assets', 5);