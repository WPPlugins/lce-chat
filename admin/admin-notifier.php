<?php
if (!defined('ABSPATH')) exit;

function gudy_chat_cargar_notificador_global($hook) {
    if (!current_user_can('manage_options')) {
        return;
    }

    // Módulo compartido del aviso persistente por conversación. Se encola en
    // TODAS las páginas del admin (incluida la del panel), porque panel-moderador.php
    // lo usa para sincronizar los chats pendientes y el propio módulo detecta cuándo
    // se abre una conversación (clic/foco en su tarjeta).
    // Va en el <head> (no en el pie de página) porque el script que imprime
    // panel-moderador.php se ejecuta ANTES del pie, y el módulo debe existir ya.
    $aviso_path = GUDY_CHAT_PATH . 'assets/js/gudy-aviso-persistente.js';
    $aviso_ver  = file_exists($aviso_path) ? filemtime($aviso_path) : '1.0';
    wp_enqueue_script(
        'gudy-chat-aviso-persistente',
        GUDY_CHAT_URL . 'assets/js/gudy-aviso-persistente.js',
        ['jquery'],
        $aviso_ver,
        false
    );

    // En la página del propio panel (toplevel_page_gudy-chat), panel-moderador.php
    // ya tiene su propio sistema completo de avisos (con los ajustes de
    // sonido/parpadeo/contador conectados). Cargar también este script ahí
    // duplicaba el sonido y el aviso nativo.
    if ($hook === 'toplevel_page_gudy-chat') {
        return;
    }

    // La versión sale de filemtime() para que el navegador pida el archivo nuevo
    // cada vez que cambia en el servidor.
    $js_path = GUDY_CHAT_PATH . 'assets/js/admin-global-notifier.js';
    $js_ver  = file_exists($js_path) ? filemtime($js_path) : '1.0';

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    // Tabla propia del plugin; consulta fija, sin datos del usuario. $tabla es
    // $wpdb->prefix + un nombre fijo; un nombre de tabla no puede ir como
    // placeholder de prepare().
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $total_inicial = (int) $wpdb->get_var("SELECT COUNT(*) FROM $tabla WHERE respuesta IS NULL");

    // Destino del botón "Abrir panel" del banner y del clic en la notificación
    // nativa. Lleva el nonce de filtros del panel (gudy_panel_filtros); sin él, el
    // panel ignora la pestaña y abre "Todos".
    $panel_url = add_query_arg(
        [
            'page'     => 'gudy-chat',
            'estado'   => 'pendientes',
            '_wpnonce' => wp_create_nonce('gudy_panel_filtros'),
        ],
        admin_url('admin.php')
    );

    wp_enqueue_script(
        'gudy-chat-notificador-global',
        GUDY_CHAT_URL . 'assets/js/admin-global-notifier.js',
        ['jquery', 'gudy-chat-aviso-persistente'],
        $js_ver,
        true
    );
    wp_localize_script(
        'gudy-chat-notificador-global',
        'gudyNotificador',
        [
            'ajaxurl'         => admin_url('admin-ajax.php'),
            // Nonce del sondeo de mensajes pendientes (acción
            // gudy_verificar_nuevos_mensajes_pendientes en chat-handler.php).
            'nonceSondeo'     => wp_create_nonce('gudy_moderador_sondeo'),
            'sonido'          => GUDY_CHAT_URL . 'assets/sounds/alerta.mp3',
            'totalInicial'    => $total_inicial,
            'ajusteSonido'    => (int) get_option('gudy_chat_sonido', 1),
            'ajusteSonidoMp3' => (int) get_option('gudy_chat_sonido_mp3', 1),
            'ajusteParpadeo'  => (int) get_option('gudy_chat_parpadeo', 1),
            'panelUrl'        => $panel_url,
        ]
    );
}
add_action('admin_enqueue_scripts', 'gudy_chat_cargar_notificador_global');