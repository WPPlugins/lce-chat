<?php
defined('ABSPATH') || exit;

// ============================================================
// Información de LCE Chat Pro — tarjeta en Ajustes y enlace en la lista de plugins
// ============================================================
// Dos puntos discretos, sin ventanas emergentes y sin insistir:
//  1) Una tarjeta al final de LCE Chat → Ajustes, con las funciones de Pro y dos
//     enlaces: ver los planes y, para quien ya compró, abrir su cuenta.
//  2) Un enlace "Conocer LCE Chat Pro" en la fila del plugin, en la pantalla de
//     Plugins, junto a los enlaces propios del plugin.
// Ninguno bloquea ni desactiva nada: solo llevan a la pantalla de planes o a la
// cuenta de Freemius, que son páginas del propio SDK.
//
// lce-chat.php carga este archivo junto con gudy-pro-avisos.php (de donde viene
// gudy_pro_url_mejora()).
// ============================================================

// URL de la cuenta de Freemius (donde quien ya compró activa su licencia). Devuelve
// '' si el SDK no la entrega; en ese caso el enlace no se muestra.
function gudy_pro_url_cuenta() {
    if (function_exists('gudy_chat_fs')) {
        $fs = gudy_chat_fs();
        if (is_object($fs) && method_exists($fs, 'get_account_url')) {
            return (string) $fs->get_account_url();
        }
    }
    return '';
}

// Tarjeta al final de la pantalla de Ajustes (acción que imprime admin-settings.php
// dentro del formulario). Solo contiene enlaces.
add_action('gudy_chat_ajustes_secciones', function () {
    if (!function_exists('gudy_pro_url_mejora')) {
        return;
    }
    $url_planes = gudy_pro_url_mejora();
    if ($url_planes === '') {
        return;
    }
    $url_cuenta = gudy_pro_url_cuenta();

    echo '<div style="margin:0 0 15px;padding:14px 16px;background:#f6f7f7;border:1px solid #dcdcde;border-left:4px solid #dba617;border-radius:6px;">';
    echo '<h2 style="margin:0 0 6px;">LCE Chat Pro</h2>';
    echo '<p style="margin:0 0 10px;">Telegram, adjuntos, estadísticas, variables en las respuestas rápidas y recordatorios de carrito olvidado con autorización del cliente.</p>';
    echo '<p style="margin:0;">';
    echo '<a class="button button-primary" href="' . esc_url($url_planes) . '">Ver planes de LCE Chat Pro</a>';
    if ($url_cuenta !== '') {
        echo ' <a href="' . esc_url($url_cuenta) . '" style="margin-left:10px;">Ya compré: activar mi licencia</a>';
    }
    echo '</p>';
    echo '</div>';
}, 99);

// Enlace permanente en la fila del plugin (pantalla de Plugins).
add_filter('plugin_action_links_' . plugin_basename(GUDY_CHAT_PATH . 'lce-chat.php'), function ($enlaces) {
    if (!function_exists('gudy_pro_url_mejora')) {
        return $enlaces;
    }
    $url_planes = gudy_pro_url_mejora();
    if ($url_planes === '') {
        return $enlaces;
    }
    $enlaces[] = '<a href="' . esc_url($url_planes) . '">' . esc_html__('Conocer LCE Chat Pro', 'lce-chat') . '</a>';
    return $enlaces;
});