<?php
// Evitar acceso directo
if (!defined('ABSPATH')) {
    exit;
}

function gudy_chat_registrar_menu_admin() {
    // La posición null hace que WordPress agregue el menú al final de la lista,
    // sin chocar con ningún otro menú. Si prefieres un lugar fijo, usa un número
    // decimal alto, p. ej. 58.5.
    // El slug del menú ('gudy-chat') no cambia, porque otros archivos del plugin
    // lo usan en enlaces y redirecciones.
    add_menu_page(
        'LCE Chat',
        'LCE Chat',
        'manage_options',
        'gudy-chat',
        'gudy_chat_mostrar_panel_admin',
        'dashicons-format-chat',
        null
    );

    // El nombre del hook de cada pantalla del plugin depende del título del menú:
    // con el título "LCE Chat" WordPress lo arma como 'lce-chat_page_...'. Los
    // archivos que encolan scripts con "if ($hook !== 'gudy-chat_page_...')"
    // (Asesores, Respuestas rápidas, etc.) comparan con el prefijo 'gudy-chat'.
    // Esta línea conserva ese prefijo para que sigan funcionando sin tocarlos. Debe
    // ir justo después de add_menu_page y antes de registrar los submenús.
    global $admin_page_hooks;
    $admin_page_hooks['gudy-chat'] = 'gudy-chat';

    add_submenu_page(
        'gudy-chat',
        'Conversaciones',
        'Conversaciones',
        'manage_options',
        'gudy-chat',
        'gudy_chat_mostrar_panel_admin'
    );
    add_submenu_page(
        'gudy-chat',
        'Ajustes',
        'Ajustes',
        'manage_options',
        'gudy-chat-settings',
        'gudy_chat_settings_page'
    );
}
add_action('admin_menu', 'gudy_chat_registrar_menu_admin');

function gudy_chat_enqueue_admin_assets($hook) {
    // Assets de la pantalla de Ajustes (LCE Chat → Ajustes, slug
    // 'gudy-chat-settings'). Se encolan aquí, vía admin_enqueue_scripts, porque
    // un estilo encolado dentro del callback de la página llega tarde: para
    // entonces WordPress ya imprimió los estilos del <head>.
    // El JS de esta pantalla (gudy-ajustes.js) lo encola admin-settings.php.
    //
    // El nombre del hook depende del título del menú, así que se comprueba solo
    // la parte final.
    if (false !== strpos($hook, '_page_gudy-chat-settings')) {
        // wp-color-picker viene incluido en el core de WordPress.
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');

        $color_picker_js_path = plugin_dir_path(__FILE__) . 'js/color-picker-header.js';
        $color_picker_js_ver  = file_exists($color_picker_js_path) ? filemtime($color_picker_js_path) : '1.0';
        wp_enqueue_script(
            'gudy-chat-color-picker-header',
            plugin_dir_url(__FILE__) . 'js/color-picker-header.js',
            array('wp-color-picker'),
            $color_picker_js_ver,
            true
        );
    }

    // El panel de conversaciones carga su propio JS desde admin/panel-moderador.php
    // (admin/js/gudy-panel-conversaciones.js), porque el panel también se carga
    // por AJAX en el panel flotante de cualquier página del admin.
}
add_action('admin_enqueue_scripts', 'gudy_chat_enqueue_admin_assets');

// Mostrar contenido del panel
function gudy_chat_mostrar_panel_admin() {
    include GUDY_CHAT_PATH . 'admin/panel-moderador.php';
}

// Mostrar ajustes
function gudy_chat_settings_page() {
    include GUDY_CHAT_PATH . 'admin/admin-settings.php';
}