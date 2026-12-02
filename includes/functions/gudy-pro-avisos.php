<?php
defined('ABSPATH') || exit;

// ============================================================
// Aviso informativo de LCE Chat Pro
// ============================================================
// Una franja superior, descartable, que aparece únicamente dentro de las
// pantallas de LCE Chat. Nada de ventanas emergentes ni banners en todo el
// escritorio: solo informa y se puede ocultar para siempre.
//
// El enlace principal lleva a la prueba gratuita de 14 días (sin pago) mientras
// la prueba esté disponible; si ya se usó, lleva a los planes. Cuando el enlace
// es el de la prueba, la franja avisa de que se descargará la versión avanzada.
//
// lce-chat.php carga este archivo mientras no exista la constante
// GUDY_CHAT_ESTADISTICAS_ACTIVAS.
// ============================================================

// URL para conocer Pro. Devuelve '' si Freemius no la entrega; en ese
// caso el aviso no se muestra.
function gudy_pro_url_mejora() {
    if (function_exists('gudy_chat_fs')) {
        $fs = gudy_chat_fs();
        if (is_object($fs) && method_exists($fs, 'get_upgrade_url')) {
            return (string) $fs->get_upgrade_url();
        }
    }
    return '';
}

// Se conserva por compatibilidad con otros archivos que pueden llamarla.
function gudy_pro_url_prueba() {
    return '';
}

// Enlace principal de los avisos: "Probar avanzado" (prueba gratuita) si la prueba
// está disponible; si no, "Conocer LCE Chat Pro" (planes). Devuelve un arreglo con
// 'texto', 'url' y 'es_prueba', o un arreglo vacío si no hay ninguna URL que ofrecer.
// La disponibilidad de la prueba la decide lce-prueba-avanzado.php.
function gudy_pro_enlace_principal() {
    if (function_exists('gudy_chat_prueba_puede_mostrarse') && function_exists('gudy_chat_prueba_url') && gudy_chat_prueba_puede_mostrarse()) {
        $url_prueba = gudy_chat_prueba_url();
        if ($url_prueba !== '') {
            return array(
                'texto'     => 'Probar avanzado',
                'url'       => $url_prueba,
                'es_prueba' => true,
            );
        }
    }
    $url_mejora = gudy_pro_url_mejora();
    if ($url_mejora === '') {
        return array();
    }
    return array(
        'texto'     => 'Conocer LCE Chat Pro',
        'url'       => $url_mejora,
        'es_prueba' => false,
    );
}

// Enlace de un aviso. Es opcional. El resultado pasa por wp_kses() aquí mismo, así
// quien lo imprima recibe HTML ya filtrado (solo <a> con class y href).
function gudy_pro_enlaces_aviso( $como_boton = false ) {
    $enlace = gudy_pro_enlace_principal();
    if (empty($enlace)) {
        return '';
    }

    $clase = $como_boton ? 'button button-primary' : '';
    $html  = '<a class="' . esc_attr($clase) . '" href="' . esc_url($enlace['url']) . '">' . esc_html($enlace['texto']) . '</a>';

    return wp_kses($html, array('a' => array('class' => array(), 'href' => array())));
}

// Insignia "Pro". Quien la imprima debe pasarla por wp_kses().
function gudy_pro_insignia() {
    return '<span style="display:inline-block;background:#dba617;color:#fff;border-radius:3px;padding:1px 8px;font-size:11px;font-weight:600;vertical-align:middle;margin-left:6px;">Pro</span>';
}

// Se conserva vacía por compatibilidad: admin/admin-settings.php puede llamarla.
function gudy_pro_aviso_telegram() {
    return;
}

// ------------------------------------------------------------
// Franja superior en las pantallas de LCE Chat.
// ------------------------------------------------------------

// ¿El usuario ocultó la franja? Se guarda un tiempo límite en su perfil.
function gudy_pro_franja_oculta() {
    $hasta = (int) get_user_meta(get_current_user_id(), 'gudy_chat_franja_pro_hasta', true);
    return $hasta > time();
}

// Enlace "No mostrar más": oculta la franja de forma permanente para ese usuario y
// vuelve a la misma pantalla. Primero se comprueba el permiso y luego el nonce.
add_action('admin_init', function () {
    if (!isset($_GET['gudy_pro_ocultar'])) {
        return;
    }
    if (!current_user_can('manage_options')) {
        return;
    }
    $gudy_nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
    if (!wp_verify_nonce($gudy_nonce, 'gudy_pro_ocultar')) {
        return;
    }
    update_user_meta(get_current_user_id(), 'gudy_chat_franja_pro_hasta', time() + 10 * YEAR_IN_SECONDS);
    wp_safe_redirect(remove_query_arg(array('gudy_pro_ocultar', '_wpnonce')));
    exit;
});

add_action('admin_notices', function () {
    if (!current_user_can('manage_options') || !function_exists('get_current_screen')) {
        return;
    }
    $pantalla = get_current_screen();
    if (!$pantalla) {
        return;
    }

    // Solo en las pantallas de LCE Chat (menú principal y submenús). El slug del
    // menú sigue siendo 'gudy-chat' aunque el título visible sea "LCE Chat".
    $propia = ('gudy-chat' === $pantalla->parent_base) || (false !== strpos((string) $pantalla->id, 'gudy-chat'));
    if (!$propia) {
        return;
    }
    if (gudy_pro_franja_oculta()) {
        return;
    }

    $enlace = gudy_pro_enlace_principal();
    if (empty($enlace)) {
        return;
    }
    $url_ocultar = wp_nonce_url(add_query_arg('gudy_pro_ocultar', '1'), 'gudy_pro_ocultar');

    echo '<div class="notice notice-info" style="padding:10px 14px;">';
    echo '<p style="margin:0 0 8px;"><strong>Versión gratuita.</strong> Telegram, adjuntos de archivos (JPG, PNG, WebP y PDF), estadísticas, variables en las respuestas rápidas y recordatorios de carrito olvidado con autorización del cliente se incluyen en LCE Chat Pro.</p>';
    echo '<p style="margin:0;">';
    echo '<a class="button button-primary" href="' . esc_url($enlace['url']) . '">' . esc_html($enlace['texto']) . '</a> ';
    echo '<a href="' . esc_url($url_ocultar) . '" style="margin-left:10px;">No mostrar más</a>';
    echo '</p>';
    if (!empty($enlace['es_prueba'])) {
        echo '<p style="margin:8px 0 0;"><small style="color:#666;">14 días gratis, sin tarjeta. Para activar la prueba tendrás que descargar la versión avanzada (un archivo .zip) e instalarla desde Plugins &gt; Añadir nuevo &gt; Subir plugin.</small></p>';
    }
    echo '</div>';
});