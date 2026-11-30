<?php
/**
 * LCE CHAT — encolado del CSS y el JS de la caja del chat del visitante.
 *
 * El CSS y el JS de la caja viven en archivos propios:
 *   - assets/css/gudy-chat-caja.css
 *   - includes/js/gudy-chat-caja.js
 * y este archivo los encola en el frontend con wp_enqueue_style y
 * wp_enqueue_script. El nonce y la URL de AJAX le llegan al script con
 * wp_localize_script (objeto JS gudyChatCaja).
 *
 * IMPORTANTE (LiteSpeed Cache): el JS de la caja no debe combinarse ni
 * retrasarse. Hay que EXCLUIRLO en LiteSpeed Cache → Optimización de página:
 *   - Excluir JS (minificar / combinar):  gudy-chat-caja.js
 *   - Excluir JS diferido (defer):        gudy-chat-caja.js
 *   - Excluir JS retrasado (delay):       gudy-chat-caja.js
 * Además, abajo se le agregan al <script> los atributos que algunos
 * optimizadores respetan (data-no-optimize, data-no-defer, data-cfasync),
 * pero la exclusión por nombre de archivo en LiteSpeed es la que cuenta.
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

    wp_localize_script('gudy-chat-caja', 'gudyChatCaja', array(
        'nonce'   => wp_create_nonce('gudy_chat_nonce'),
        'ajaxurl' => admin_url('admin-ajax.php'),
    ));
}
add_action('wp_enqueue_scripts', 'gudy_chat_caja_assets', 5);

/**
 * Atributos para que los optimizadores no combinen, difieran ni retrasen el JS
 * de la caja. Solo se aplican a este script.
 */
function gudy_chat_caja_atributos_script($etiqueta, $handle) {
    if ($handle !== 'gudy-chat-caja') {
        return $etiqueta;
    }
    return str_replace(
        ' src=',
        ' data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" src=',
        $etiqueta
    );
}
add_filter('script_loader_tag', 'gudy_chat_caja_atributos_script', 10, 2);