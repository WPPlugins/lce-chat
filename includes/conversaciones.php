<?php
defined('ABSPATH') || exit;

// Tabla propia del plugin (gudy_chat_conversaciones): las consultas directas son
// intencionales y sin caché (el chat necesita el dato al instante). $tabla es
// $wpdb->prefix + un nombre fijo (nunca dato del usuario); un nombre de tabla no
// puede ir como placeholder de prepare(). Los valores variables van con prepare()
// o con los formatos de insert/update.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

// Obtener o generar un session_id único
function gudy_chat_obtener_session_id() {
    // 1. Si hay cookie válida, usarla
    $sid_cookie = isset($_COOKIE['gudy_chat_sid']) ? sanitize_text_field(wp_unslash($_COOKIE['gudy_chat_sid'])) : '';
    if ($sid_cookie !== '' && preg_match('/^anon_[a-z0-9]{10}$/', $sid_cookie)) {
        return $sid_cookie;
    }

    // 2. Generar nueva ID y devolverla
    $nuevo_sid = 'anon_' . wp_generate_password(10, false, false);
    // Establecer cookie por 30 días
    setcookie('gudy_chat_sid', $nuevo_sid, time() + 30 * DAY_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN);
    // Reflejar el valor en $_COOKIE para uso inmediato en esta petición
    $_COOKIE['gudy_chat_sid'] = $nuevo_sid;

    return $nuevo_sid;
}

// Crear una nueva conversación o actualizar su timestamp
function gudy_chat_crear_o_actualizar_conversacion($nombre_usuario = null) {
    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_conversaciones';
    $session_id = gudy_chat_obtener_session_id();

    // Verificar si la conversación ya existe
    $existe = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $tabla WHERE session_id = %s",
        $session_id
    ));

    if (!$existe) {
        // Insertar nueva conversación
        $wpdb->insert($tabla, [
            'session_id'     => $session_id,
            'usuario_nombre' => $nombre_usuario,
            'estado'         => 'pendiente'
        ]);
    } else {
        // Actualizar fecha de última actividad
        $wpdb->update(
            $tabla,
            ['fecha_ultima' => current_time('mysql')],
            ['session_id' => $session_id]
        );
    }
}

// Marcar conversación como respondida
function gudy_chat_marcar_conversacion_respondida($session_id) {
    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_conversaciones';

    $wpdb->update(
        $tabla,
        [
            'estado'        => 'respondido',
            'fecha_ultima'  => current_time('mysql')
        ],
        ['session_id' => sanitize_text_field($session_id)]
    );
}

// Marcar conversación como cerrada
function gudy_chat_marcar_conversacion_cerrada($session_id) {
    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_conversaciones';

    $wpdb->update(
        $tabla,
        ['estado' => 'cerrado'],
        ['session_id' => sanitize_text_field($session_id)]
    );
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter