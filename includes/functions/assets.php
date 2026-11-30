<?php
// Seguridad
if (!defined('ABSPATH')) {
    exit;
}

function gudy_chat_enqueue_assets() {
    // Versión dinámica (filemtime) para el JS del snapshot y el de "leído": la
    // versión cambia sola cada vez que se sube el archivo, así el navegador y
    // LiteSpeed descargan el actual en vez de servir uno viejo.
    $snapshot_js_path = plugin_dir_path(__FILE__) . '../js/gudy-chat-product-snapshot.js';
    $snapshot_js_ver  = file_exists($snapshot_js_path) ? filemtime($snapshot_js_path) : '1.0';
    $leido_js_path    = plugin_dir_path(__FILE__) . '../js/gudy-chat-leido.js';
    $leido_js_ver     = file_exists($leido_js_path) ? filemtime($leido_js_path) : '1.0';

    // Script del snapshot de producto
    wp_enqueue_script(
        'gudy-chat-product-snapshot',
        plugin_dir_url(__FILE__) . '../js/gudy-chat-product-snapshot.js',
        ['jquery'],
        $snapshot_js_ver,
        true
    );
    wp_localize_script('gudy-chat-product-snapshot', 'gudyChatSnapshotVars', [
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('gudy_chat_nonce'),
    ]);

    // Script de confirmación de lectura ("leído"). Reutiliza el gudyChatSnapshotVars
    // de arriba, por eso depende de ese script: así sus datos siempre están
    // impresos antes de que corra.
    wp_enqueue_script(
        'gudy-chat-leido',
        plugin_dir_url(__FILE__) . '../js/gudy-chat-leido.js',
        ['jquery', 'gudy-chat-product-snapshot'],
        $leido_js_ver,
        true
    );
}
add_action('wp_enqueue_scripts', 'gudy_chat_enqueue_assets');