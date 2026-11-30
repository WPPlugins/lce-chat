<?php
defined('ABSPATH') || exit;

// ============================================================
// Limpieza al desinstalar LCE Chat
// ============================================================
// Con Freemius NO se usa uninstall.php (Freemius lo rechaza y bloquearía su
// propio flujo de desinstalación). La limpieza se engancha a la acción
// 'after_uninstall' del SDK, que corre cuando el usuario borra el plugin desde la
// pantalla de Plugins.
//
// Qué borra (en cada sitio, si es multisitio):
//  - Las opciones propias del plugin (ajustes, asesores, respuestas rápidas,
//    contador de visitas rechazadas, visitantes nuevos escribiendo).
//  - Los transitorios (caché temporal) con esos mismos prefijos, más
//    gudy_escribiendo_, gudy_admin_ y gudy_rl_ (límite de frecuencia).
//  - Las tablas que empiezan por {prefijo}gudy_chat_ (mensajes, conversaciones,
//    historial, etc.).
//  - La preferencia por usuario 'gudy_chat_franja_pro_hasta' (ocultar el aviso para
//    siempre). Es global en multisitio, por eso se borra una sola vez.
//
// Qué NO toca:
//  - Las opciones fs_* de Freemius (las gestiona el propio SDK).
//  - Los archivos subidos a la carpeta uploads.
//  - Opciones de otros plugins del mismo autor.
//
// Para CONSERVAR las conversaciones y ajustes al desinstalar, el dueño del sitio
// puede agregar esto a wp-config.php:
//   define('GUDY_CHAT_CONSERVAR_DATOS', true);
// ============================================================

function gudy_chat_limpiar_sitio_actual() {
    global $wpdb;

    // Opciones propias del plugin.
    $prefijos_opciones = array('gudy_chat_', 'gudy_telegram_', 'gudy_desconocidos_');

    foreach ($prefijos_opciones as $prefijo) {
        $patron = $wpdb->esc_like($prefijo) . '%';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $patron));
    }

    // Transitorios (caché temporal) y sus tiempos de expiración: además de los
    // prefijos de arriba, "gudy_escribiendo_" (indicador de "está escribiendo"),
    // "gudy_admin_" (marca de "admin en línea") y "gudy_rl_" (límite de
    // frecuencia de chat-handler.php).
    $prefijos_transitorios = array('gudy_chat_', 'gudy_telegram_', 'gudy_escribiendo_', 'gudy_admin_', 'gudy_rl_');

    foreach ($prefijos_transitorios as $prefijo) {
        $patron_transient = $wpdb->esc_like('_transient_' . $prefijo) . '%';
        $patron_timeout   = $wpdb->esc_like('_transient_timeout_' . $prefijo) . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $patron_transient, $patron_timeout));
    }

    // Tablas propias del plugin en este sitio.
    $patron_tablas = $wpdb->esc_like($wpdb->prefix . 'gudy_chat_') . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $tablas = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $patron_tablas));

    if (is_array($tablas)) {
        foreach ($tablas as $tabla) {
            // El nombre sale de SHOW TABLES, no de entrada del usuario.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($tabla) . '`');
        }
    }
}

function gudy_chat_limpiar_al_desinstalar() {
    // Si el dueño del sitio pidió conservar los datos, no se borra nada.
    if (defined('GUDY_CHAT_CONSERVAR_DATOS') && GUDY_CHAT_CONSERVAR_DATOS) {
        return;
    }

    if (is_multisite()) {
        $sitios = get_sites(array('fields' => 'ids', 'number' => 0));
        foreach ($sitios as $id_sitio) {
            switch_to_blog($id_sitio);
            gudy_chat_limpiar_sitio_actual();
            restore_current_blog();
        }
    } else {
        gudy_chat_limpiar_sitio_actual();
    }

    // Preferencia por usuario del aviso informativo (ocultarlo para siempre). Es una
    // meta de usuario, global en multisitio: se borra una sola vez, para todos los
    // usuarios.
    delete_metadata('user', 0, 'gudy_chat_franja_pro_hasta', '', true);
}

// Se registra en el SDK de Freemius (ya iniciado en lce-chat.php).
if (function_exists('gudy_chat_fs')) {
    gudy_chat_fs()->add_action('after_uninstall', 'gudy_chat_limpiar_al_desinstalar');
}