<?php
defined('ABSPATH') || exit;

// ============================================================
// Información de LCE Chat Pro — tarjeta única en Ajustes
// ============================================================
// Una sola tarjeta discreta al final de LCE Chat → Ajustes, sin ventanas
// emergentes y sin insistir. Muestra las funciones de Pro y estos enlaces:
//  - "Probar avanzado" (prueba gratuita de 14 días), mientras la prueba esté
//    disponible (lo decide lce-prueba-avanzado.php). La nota bajo el botón avisa
//    de que, al empezar, se pedirá descargar la versión avanzada.
//  - "Ver planes", y para quien ya compró, "Ya compré: activar mi licencia".
// No bloquea ni desactiva nada: solo lleva a páginas del propio SDK de Freemius.
//
// El enlace de la fila del plugin (pantalla de Plugins) lo imprime
// lce-prueba-avanzado.php como "Probar avanzado".
//
// lce-chat.php carga este archivo junto con gudy-pro-avisos.php (de donde viene
// gudy_pro_url_mejora()).
// ============================================================

// URL de la cuenta de Freemius (donde quien ya compró activa su licencia). Devuelve
// '' si el SDK no la entrega; en ese caso el enlace no se muestra.
function gudy_pro_url_cuenta() {
    if (function_exists('gudy_chat_fs')) {
        $fs = gudy_chat_fs();
        // La página de cuenta de Freemius solo existe cuando el sitio está
        // conectado (el usuario aceptó el opt-in). Si no, el enlace daría
        // "no tienes permisos para acceder a esta página".
        if (is_object($fs) && method_exists($fs, 'is_registered') && $fs->is_registered() && method_exists($fs, 'get_account_url')) {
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

    // Prueba gratuita: solo si está disponible.
    $url_prueba = '';
    if (function_exists('gudy_chat_prueba_puede_mostrarse') && function_exists('gudy_chat_prueba_url') && gudy_chat_prueba_puede_mostrarse()) {
        $url_prueba = gudy_chat_prueba_url();
    }

    echo '<div style="margin:0 0 15px;padding:14px 16px;background:#f6f7f7;border:1px solid #dcdcde;border-left:4px solid #dba617;border-radius:6px;">';
    echo '<h2 style="margin:0 0 6px;">🚀 LCE Chat Pro</h2>';
    echo '<p style="margin:0 0 10px;">Telegram, adjuntos de archivos (JPG, PNG, WebP y PDF), estadísticas, variables en las respuestas rápidas y recordatorios de carrito olvidado con autorización del cliente.</p>';
    echo '<p style="margin:0;">';
    if ($url_prueba !== '') {
        echo '<a class="button button-primary" href="' . esc_url($url_prueba) . '">Probar avanzado</a>';
        echo ' <a href="' . esc_url($url_planes) . '" style="margin-left:10px;">Ver planes</a>';
    } else {
        echo '<a class="button button-primary" href="' . esc_url($url_planes) . '">Ver planes de LCE Chat Pro</a>';
    }
    if ($url_cuenta !== '') {
        echo ' <a href="' . esc_url($url_cuenta) . '" style="margin-left:10px;">Ya compré: activar mi licencia</a>';
    }
    echo '</p>';
    if ($url_prueba !== '') {
        echo '<p style="margin:8px 0 0;"><small style="color:#666;">14 días gratis, sin tarjeta. Para activar la prueba tendrás que descargar la versión avanzada (un archivo .zip) e instalarla desde Plugins &gt; Añadir nuevo &gt; Subir plugin.</small></p>';
    }
    echo '</div>';
}, 99);