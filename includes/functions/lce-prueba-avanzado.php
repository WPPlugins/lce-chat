<?php
/**
 * Prueba de la versión avanzada (Pro) durante 14 días.
 *
 * - En la lista de plugins (enlace permanente): "Probar avanzado".
 * - Las funciones de este archivo (disponibilidad y URL de la prueba) también las
 *   usan la tarjeta de Ajustes (gudy-pro-tarjeta.php) y el aviso descartable
 *   (gudy-pro-avisos.php).
 *
 * Solo se muestran a administradores y solo si la prueba tiene sentido: no se
 * muestran si ya hay licencia, si hay una prueba en curso o si la prueba ya se usó.
 * La prueba la gestiona Freemius (14 días, sin tarjeta).
 */
if (!defined('ABSPATH')) exit;

/**
 * Indica si se deben mostrar los botones de prueba.
 *
 * @return bool
 */
function gudy_chat_prueba_puede_mostrarse() {
    if (!function_exists('gudy_chat_fs')) {
        return false;
    }
    if (!current_user_can('manage_options')) {
        return false;
    }
    $fs = gudy_chat_fs();
    if ($fs->is_paying() || $fs->is_trial() || $fs->is_trial_utilized()) {
        return false;
    }
    return true;
}

/**
 * URL que inicia la prueba gratuita en Freemius.
 *
 * @return string
 */
function gudy_chat_prueba_url() {
    $fs = gudy_chat_fs();
    if (method_exists($fs, 'get_trial_url')) {
        return $fs->get_trial_url();
    }
    return admin_url('admin.php?page=gudy-chat-pricing&trial=true');
}

/**
 * Enlace permanente en la lista de plugins.
 *
 * @param array $enlaces Enlaces de acción del plugin.
 * @return array
 */
function gudy_chat_prueba_enlace_lista($enlaces) {
    if (!gudy_chat_prueba_puede_mostrarse()) {
        return $enlaces;
    }
    $enlaces['gudy_chat_prueba'] = '<a href="' . esc_url(gudy_chat_prueba_url()) . '" style="font-weight:600;">' . esc_html__('Probar avanzado', 'lce-chat') . '</a>';
    return $enlaces;
}
add_filter('plugin_action_links_' . plugin_basename(GUDY_CHAT_PATH . 'lce-chat.php'), 'gudy_chat_prueba_enlace_lista');