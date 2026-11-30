<?php
// Seguridad
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Estado del horario de atención por AJAX, para que NO quede congelado dentro del
 * HTML que guarda la caché de páginas.
 *
 * Problema que resuelve: templates/chat-box.php calcula en el servidor (al generar
 * la página) si estamos en horario, el texto del horario y si hay que mostrar el
 * formulario de fuera de horario. Si LiteSpeed guarda esa página, esos valores
 * quedan fijos en la copia guardada, y cada página muestra el estado del momento
 * en que se guardó.
 *
 * Solución: las llamadas a admin-ajax.php nunca se guardan en caché. Hay dos
 * endpoints, y el JS includes/js/gudy-chat-estado.js corrige la página al
 * cargarla, al abrir el chat y cada 30 s mientras el chat está abierto:
 *
 *  1) gudy_estado_horario — público y SIN entradas: no lee ningún dato enviado por
 *     el navegador. Devuelve el estado del horario, el texto y un nonce recién
 *     generado (el que se imprime en el HTML cacheado caduca a las 12-24 horas, y
 *     una página guardada más tiempo deja el chat sin poder enviar ni recibir
 *     mensajes).
 *
 *  2) gudy_estado_conversacion_previa — público, con nonce verificado. Solo se
 *     llama fuera de horario, con el nonce que entregó el endpoint anterior, y
 *     responde si el visitante ya tiene una conversación con mensajes guardados.
 */

add_action('wp_ajax_gudy_estado_horario', 'gudy_chat_ajax_estado_horario');
add_action('wp_ajax_nopriv_gudy_estado_horario', 'gudy_chat_ajax_estado_horario');

function gudy_chat_ajax_estado_horario() {
    nocache_headers();

    $en_horario = function_exists('gudy_chat_esta_en_horario') ? gudy_chat_esta_en_horario() : true;
    $texto      = function_exists('gudy_chat_texto_horario') ? gudy_chat_texto_horario() : '';

    wp_send_json_success(array(
        'en_horario'    => (bool) $en_horario,
        'texto_horario' => $texto,
        'nonce'         => wp_create_nonce('gudy_chat_nonce'),
    ));
}

add_action('wp_ajax_gudy_estado_conversacion_previa', 'gudy_chat_ajax_estado_conversacion_previa');
add_action('wp_ajax_nopriv_gudy_estado_conversacion_previa', 'gudy_chat_ajax_estado_conversacion_previa');

function gudy_chat_ajax_estado_conversacion_previa() {
    check_ajax_referer('gudy_chat_nonce', 'nonce');
    nocache_headers();

    // Misma lógica que templates/chat-box.php: el formulario de fuera de horario
    // solo se muestra a quien nunca escribió (sin ningún mensaje guardado). Se busca
    // por la cookie gudy_session_id y por el session_id que manda el JS desde
    // localStorage.
    $candidatos = array();
    if (!empty($_COOKIE['gudy_session_id'])) {
        $candidatos[] = mb_substr(sanitize_text_field(wp_unslash($_COOKIE['gudy_session_id'])), 0, 100);
    }
    if (isset($_POST['session_id'])) {
        $candidatos[] = mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100);
    }
    $candidatos = array_values(array_unique(array_filter($candidatos, function ($valor) {
        return $valor !== '' && function_exists('gudy_chat_session_id_valido') && gudy_chat_session_id_valido($valor);
    })));

    $tiene_conversacion_previa = false;
    if (!empty($candidatos)) {
        global $wpdb;
        $tabla         = $wpdb->prefix . 'gudy_chat_mensajes';
        $placeholders  = implode(',', array_fill(0, count($candidatos), '%s'));
        // Tabla propia del plugin; los valores van con prepare().
        // - $tabla es $wpdb->prefix + un nombre fijo; no puede ir como placeholder.
        // - Los %s del IN (...) se generan con array_fill() según cuántos candidatos
        //   haya; el verificador no reconoce placeholders dentro de una variable.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $tiene_conversacion_previa = (bool) $wpdb->get_var(
            $wpdb->prepare("SELECT 1 FROM $tabla WHERE session_id IN ($placeholders) LIMIT 1", $candidatos)
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    wp_send_json_success(array(
        'tiene_conversacion_previa' => $tiene_conversacion_previa,
    ));
}

// Encolado del JS que consulta estos endpoints. Se encola desde este mismo archivo,
// no desde assets.php. La versión es la fecha del archivo (filemtime), así que al
// subir uno nuevo el navegador y LiteSpeed piden el actual.
add_action('wp_enqueue_scripts', 'gudy_chat_encolar_js_estado');
function gudy_chat_encolar_js_estado() {
    $ruta = plugin_dir_path(__FILE__) . '../js/gudy-chat-estado.js';
    $ver  = file_exists($ruta) ? filemtime($ruta) : '1.0';

    wp_enqueue_script(
        'gudy-chat-estado',
        plugin_dir_url(__FILE__) . '../js/gudy-chat-estado.js',
        array(),
        $ver,
        true
    );
    wp_localize_script('gudy-chat-estado', 'gudyChatEstadoVars', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
    ));
}