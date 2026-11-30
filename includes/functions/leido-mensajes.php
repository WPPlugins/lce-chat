<?php
/**
 * LCE Chat — Confirmación de lectura ("leído")
 *
 * Marca las respuestas del moderador como leídas cuando el visitante tiene el
 * chat realmente ABIERTO en pantalla (no solo con el sondeo de fondo, que corre
 * siempre cada 5s esté abierto o cerrado) — ver includes/js/gudy-chat-leido.js.
 *
 * Reutiliza la columna 'leido_por_usuario' de la tabla gudy_chat_mensajes
 * (includes/functions/database.php) y el nonce 'gudy_chat_nonce' que ya se
 * localiza en gudyChatSnapshotVars (includes/functions/assets.php).
 */

defined('ABSPATH') || exit;

// Tabla propia del plugin (gudy_chat_mensajes): las consultas directas son
// intencionales y los valores variables van siempre con prepare().
// - $tabla es siempre $wpdb->prefix + un nombre fijo (nunca dato del usuario);
//   un nombre de tabla no puede ir como placeholder de prepare().
// - En la consulta por lote, los %s del IN (...) se generan con array_fill()
//   según cuántos ids lleguen; el verificador no reconoce placeholders que
//   viven dentro de una variable.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

/**
 * Endpoint AJAX (visitante): marca como leídas todas las respuestas pendientes
 * de leer de una sesión de chat.
 */
function gudy_chat_ajax_marcar_respuestas_leidas() {
    // Si la página venía de caché y el nonce caducó, se responde 'nonce_invalido'
    // y el JS lo ignora.
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_nonce')) {
        wp_send_json_error('nonce_invalido');
    }

    $chat_id = isset($_POST['chat_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['chat_id'])), 0, 100) : '';
    if ($chat_id === '' || (function_exists('gudy_chat_session_id_valido') && !gudy_chat_session_id_valido($chat_id))) {
        wp_send_json_error('datos_incompletos');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';

    $wpdb->query(
        $wpdb->prepare(
            "UPDATE $tabla
             SET leido_por_usuario = 1
             WHERE session_id = %s
               AND respuesta IS NOT NULL
               AND leido_por_usuario = 0",
            $chat_id
        )
    );

    wp_send_json_success();
}
add_action('wp_ajax_gudy_chat_marcar_respuestas_leidas', 'gudy_chat_ajax_marcar_respuestas_leidas');
add_action('wp_ajax_nopriv_gudy_chat_marcar_respuestas_leidas', 'gudy_chat_ajax_marcar_respuestas_leidas');

/**
 * Devuelve el HTML del indicador de leído (✓ o ✓✓) para una respuesta del
 * moderador. Se llama desde render-conversacion.php, junto al bloque de la
 * respuesta.
 *
 * @param int|string|null $leido_por_usuario Valor crudo de la columna.
 * @param int|null $mensaje_id ID de la fila, para que el sondeo del panel
 *   (admin/js/gudy-chat-snapshot-panel.js) pueda ubicar y actualizar este
 *   indicador sin recargar toda la conversación.
 * @return string HTML del indicador (ya escapado).
 */
function gudy_chat_renderizar_indicador_leido($leido_por_usuario, $mensaje_id = null) {
    $leido = (int) $leido_por_usuario === 1;
    $color = $leido ? '#4fc3f7' : '#999';
    $simbolo = $leido ? '✓✓' : '✓';
    $titulo = $leido ? 'Leído por el cliente' : 'Enviado, aún no leído';
    $atributo_id = $mensaje_id !== null ? " data-mensaje-id='" . esc_attr($mensaje_id) . "'" : '';

    return " <span class='gudy-chat-leido-indicador'" . $atributo_id . " title='" . esc_attr($titulo) . "' style='color:" . esc_attr($color) . "; font-size:11px; font-weight:bold; margin-left:4px;'>" . esc_html($simbolo) . "</span>";
}

/**
 * Endpoint AJAX (admin): devuelve, para una conversación, qué respuestas ya
 * fueron leídas por el visitante — {mensaje_id: 0|1}. Se mantiene por
 * compatibilidad, pero ya NO lo usa el sondeo del panel (ver la versión por
 * lote más abajo).
 */
function gudy_chat_ajax_obtener_estado_leido() {
    // Primero el nonce y después el permiso; si cualquiera falla, la ejecución
    // se detiene.
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_snapshot_admin')) {
        wp_send_json_error('nonce_invalido');
    }
    if (!current_user_can('edit_posts')) {
        wp_send_json_error('acceso_denegado');
    }

    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    if ($session_id === '') {
        wp_send_json_error('datos_incompletos');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    $filas = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, leido_por_usuario FROM $tabla WHERE session_id = %s AND respuesta IS NOT NULL",
            $session_id
        )
    );

    $estado = [];
    foreach ($filas as $fila) {
        $estado[$fila->id] = (int) $fila->leido_por_usuario;
    }

    wp_send_json_success($estado);
}
add_action('wp_ajax_gudy_chat_obtener_estado_leido', 'gudy_chat_ajax_obtener_estado_leido');

/**
 * Versión POR LOTE: recibe un array de session_ids (todas las conversaciones
 * visibles en el panel) y devuelve el estado de leído de todas juntas, con una
 * sola consulta (WHERE session_id IN (...)). Antes se hacía una petición HTTP
 * por conversación cada 5s, y con muchas conversaciones abiertas eso producía
 * picos de CPU en el hosting.
 *
 * Devuelve: { session_id: { mensaje_id: 0|1, ... }, ... }
 */
function gudy_chat_ajax_obtener_estado_leido_lote() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_snapshot_admin')) {
        wp_send_json_error('nonce_invalido');
    }
    if (!current_user_can('edit_posts')) {
        wp_send_json_error('acceso_denegado');
    }

    // La matriz se sanea completa al leerla (solo valores simples, cada uno con
    // sanitize_text_field) y después se recorta a 100 conversaciones por consulta.
    $session_ids_raw = (isset($_POST['session_ids']) && is_array($_POST['session_ids']))
        ? array_map('sanitize_text_field', wp_unslash($_POST['session_ids']))
        : [];
    $session_ids = [];
    foreach (array_slice($session_ids_raw, 0, 100) as $valor) {
        $limpio = mb_substr($valor, 0, 100);
        if ($limpio !== '') {
            $session_ids[] = $limpio;
        }
    }

    if (empty($session_ids)) {
        wp_send_json_success([]);
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';

    // Placeholders dinámicos (%s, %s, %s...) según cuántos session_ids lleguen.
    $placeholders = implode(', ', array_fill(0, count($session_ids), '%s'));

    $filas = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT session_id, id, leido_por_usuario FROM $tabla
             WHERE session_id IN ($placeholders) AND respuesta IS NOT NULL",
            ...$session_ids
        )
    );

    // Se agrupa por session_id para que el JS ubique fácil el bloque de cada
    // conversación visible.
    $resultado = [];
    foreach ($filas as $fila) {
        $resultado[$fila->session_id][$fila->id] = (int) $fila->leido_por_usuario;
    }

    wp_send_json_success($resultado);
}
add_action('wp_ajax_gudy_chat_obtener_estado_leido_lote', 'gudy_chat_ajax_obtener_estado_leido_lote');

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare