<?php
// Seguridad: evitar acceso directo
if (!defined('ABSPATH')) {
    exit;
}

// ==================================================
// LCE CHAT — PANEL DEL MODERADOR EN VIVO
// ==================================================
// Problema: si una conversación cambia fuera del panel (por ejemplo, se responde
// desde otra pestaña o sesión), el panel abierto no se enteraba hasta recargar la
// página, porque su sondeo de 5s solo cuenta mensajes pendientes y recarga la
// lista cuando AUMENTAN.
//
// Solución, sin tocar panel-moderador.php ni render-conversacion.php:
//   1) Cada 5s el panel pide una "firma" (huella) de cada conversación
//      visible: cantidad de filas, último id, respuestas, estado de
//      leído/resuelto/archivado, etc. (gudy_panel_firmas).
//   2) Si la firma de una conversación cambió, se le pide su HTML ya
//      renderizado (gudy_panel_refrescar_conversacion, que reutiliza
//      gudy_renderizar_conversacion_html) y se reemplaza SOLO esa
//      conversación.
// Al reemplazarla se conserva lo que el moderador tenía: el borrador
// del textarea, si el formulario estaba abierto, el foco y la posición
// del scroll (abajo si ya estaba al final, o donde estaba si había
// subido a leer). No se refresca una conversación que esté enviando.
//
// El JS vive en admin/js/gudy-panel-sincronizar.js.

// Tabla propia del plugin (gudy_chat_mensajes): consulta directa intencional,
// sin caché porque el panel necesita el dato al instante.
// - $tabla es $wpdb->prefix + un nombre fijo; no puede ir como placeholder.
// - Los %s del IN (...) se generan con array_fill() según cuántos ids lleguen;
//   el verificador no reconoce placeholders dentro de una variable.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

// ----- Firmas de las conversaciones visibles -----
add_action('wp_ajax_gudy_panel_firmas', 'gudy_panel_ajax_firmas');
function gudy_panel_ajax_firmas() {
    check_ajax_referer('gudy_panel_sync', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    // La matriz se sanea completa al leerla (solo valores simples, cada uno con
    // sanitize_text_field) y después se recorta a 100.
    $ids = (isset($_POST['session_ids']) && is_array($_POST['session_ids']))
        ? array_map('sanitize_text_field', wp_unslash($_POST['session_ids']))
        : array();
    $ids = array_values(array_filter($ids));
    $ids = array_slice($ids, 0, 100);

    if (empty($ids)) {
        wp_send_json_success(array());
    }

    global $wpdb;
    $tabla       = $wpdb->prefix . 'gudy_chat_mensajes';
    $marcadores  = implode(',', array_fill(0, count($ids), '%s'));

    $filas = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT session_id,
                    COUNT(*) AS c,
                    MAX(id) AS mx,
                    SUM(CASE WHEN respuesta IS NULL THEN 0 ELSE 1 END) AS r,
                    SUM(LENGTH(IFNULL(respuesta, ''))) AS lr,
                    MAX(fecha_respuesta) AS fr,
                    MAX(leido_por_usuario) AS lu,
                    MIN(resuelto) AS rs,
                    MAX(en_papelera) AS ep,
                    MIN(archivado) AS ar
             FROM $tabla
             WHERE session_id IN ($marcadores)
             GROUP BY session_id",
            $ids
        )
    );

    $firmas = array();
    foreach ($filas as $fila) {
        $firmas[$fila->session_id] = md5(implode('|', array(
            $fila->c, $fila->mx, $fila->r, $fila->lr, $fila->fr, $fila->lu, $fila->rs, $fila->ep, $fila->ar,
        )));
    }

    wp_send_json_success($firmas);
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

// ----- HTML de UNA conversación -----
add_action('wp_ajax_gudy_panel_refrescar_conversacion', 'gudy_panel_ajax_refrescar_conversacion');
function gudy_panel_ajax_refrescar_conversacion() {
    check_ajax_referer('gudy_panel_sync', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
    if ($session_id === '') {
        wp_send_json_error('Sesión inválida');
    }

    if (!function_exists('gudy_renderizar_conversacion_html')) {
        require_once plugin_dir_path(__FILE__) . 'render-conversacion.php';
    }

    wp_send_json_success(array(
        'html' => gudy_renderizar_conversacion_html($session_id),
    ));
}

// ----- JS: solo en la pantalla del panel (admin.php?page=gudy-chat) -----
// La pantalla se reconoce por el nombre del hook que WordPress entrega ($hook).
// La pantalla principal del plugin (slug 'gudy-chat') termina siempre en
// '_page_gudy-chat'; las demás ('..._page_gudy-chat-settings', etc.) no.
add_action('admin_enqueue_scripts', 'gudy_panel_sincronizar_encolar_js');
function gudy_panel_sincronizar_encolar_js($hook) {
    if (!preg_match('/(^|_page_)gudy-chat$/', (string) $hook) || !current_user_can('edit_posts')) {
        return;
    }

    $js_ruta = GUDY_CHAT_PATH . 'admin/js/gudy-panel-sincronizar.js';
    $js_ver  = file_exists($js_ruta) ? filemtime($js_ruta) : '1.0';

    wp_enqueue_script(
        'gudy-panel-sincronizar',
        GUDY_CHAT_URL . 'admin/js/gudy-panel-sincronizar.js',
        array('jquery'),
        $js_ver,
        true
    );
    wp_localize_script('gudy-panel-sincronizar', 'gudyPanelSyncVars', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('gudy_panel_sync'),
    ));
}