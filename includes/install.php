<?php
defined('ABSPATH') || exit;

// Esta función la registra lce-chat.php con register_activation_hook(): el hook de
// activación solo funciona si apunta al archivo PRINCIPAL del plugin.
function gudy_chat_instalar() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    // Tabla de conversaciones
    $tabla_conversaciones = $wpdb->prefix . 'gudy_chat_conversaciones';
    $sql_conversaciones = "CREATE TABLE $tabla_conversaciones (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        session_id VARCHAR(100) NOT NULL,
        usuario_nombre VARCHAR(100) DEFAULT NULL,
        estado ENUM('pendiente', 'respondido', 'cerrado') DEFAULT 'pendiente',
        fecha_inicio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        fecha_ultima DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY session_id (session_id)
    ) $charset_collate;";
    dbDelta($sql_conversaciones);

    // Tabla de mensajes: su esquema completo vive en database.php (se carga antes
    // que este archivo), para que exista una sola definición.
    if (function_exists('gudy_chat_create_database') && defined('GUDY_CHAT_DB_VERSION')) {
        if (gudy_chat_create_database()) {
            update_option('gudy_chat_db_version', GUDY_CHAT_DB_VERSION);
        }
    }
}