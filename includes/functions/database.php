<?php
defined('ABSPATH') || exit;

// Tablas propias del plugin: las consultas directas y los cambios de esquema son
// intencionales. Los nombres de tabla y de columna que se interpolan salen de
// constantes del propio plugin, nunca de entrada del usuario; además, un nombre
// de tabla o de columna no puede ir como placeholder de prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

// Versión del esquema. Para agregar una columna a futuro: editar el CREATE TABLE
// de gudy_chat_create_database() y subir este número.
define('GUDY_CHAT_DB_VERSION', '5');

add_action('admin_init', 'gudy_chat_verificar_actualizacion_bd');
function gudy_chat_verificar_actualizacion_bd() {
    if (get_option('gudy_chat_db_version') === GUDY_CHAT_DB_VERSION) {
        return;
    }
    if (gudy_chat_create_database()) {
        update_option('gudy_chat_db_version', GUDY_CHAT_DB_VERSION);
    }
}

// Antes de que dbDelta() pase las columnas de estado a NOT NULL, las filas que
// hayan quedado en NULL por versiones anteriores se llevan a 0. 'fecha_respuesta'
// no se toca: NULL significa "todavía no respondido".
function gudy_chat_normalizar_nulos($table_name) {
    global $wpdb;

    $existe = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_name)));
    if ($existe !== $table_name) {
        return;
    }

    foreach (array('resuelto', 'en_papelera', 'archivado') as $columna) {
        $columna_existe = $wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM $table_name LIKE %s", $columna));
        if (!empty($columna_existe)) {
            $wpdb->query("UPDATE $table_name SET $columna = 0 WHERE $columna IS NULL");
        }
    }
}

// Crea o actualiza la tabla de mensajes. Devuelve true solo si la tabla quedó con
// la columna más reciente del esquema, para no marcar la versión como actual
// cuando algo falló.
function gudy_chat_create_database() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'gudy_chat_mensajes';
    $charset_collate = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    gudy_chat_normalizar_nulos($table_name);

    // Columnas de estado, a nivel de CONVERSACIÓN (igual en todas las filas de un
    // mismo session_id): 'resuelto', 'en_papelera' y 'archivado'.
    // 'fecha_respuesta' queda en NULL mientras el moderador no responda.
    $sql = "CREATE TABLE $table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        session_id VARCHAR(255) NOT NULL,
        nombre_usuario VARCHAR(100) DEFAULT 'Anónimo',
        mensaje TEXT NOT NULL,
        respuesta TEXT,
        ip_usuario VARCHAR(100) DEFAULT NULL,
        leido_por_moderador TINYINT(1) DEFAULT 0,
        leido_por_usuario TINYINT(1) DEFAULT 0,
        moderador_id BIGINT(20) DEFAULT NULL,
        resuelto TINYINT(1) NOT NULL DEFAULT 0,
        en_papelera TINYINT(1) NOT NULL DEFAULT 0,
        archivado TINYINT(1) NOT NULL DEFAULT 0,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        fecha_respuesta DATETIME DEFAULT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";

    dbDelta($sql);

    $columna_nueva = $wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM $table_name LIKE %s", 'moderador_id'));
    return !empty($columna_nueva);
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter