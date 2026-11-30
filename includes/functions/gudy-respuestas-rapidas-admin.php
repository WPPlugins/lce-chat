<?php
defined('ABSPATH') || exit;

// ============================================================
// Respuestas rápidas — pantalla de Ajustes (LCE Chat → Respuestas rápidas)
// ============================================================
// Solo la interfaz. Los datos están en gudy-respuestas-rapidas.php y el JS de
// agregar/quitar filas en admin/js/gudy-respuestas-rapidas-admin.js. Mismo patrón
// que perfil-asesor.php: su propia página en el menú de LCE Chat, sin tocar
// admin-menu.php.
//
// Los campos de $_POST se leen y sanean aquí, uno por uno, en el mismo punto. Las
// filas se imprimen con wp_kses() en el mismo echo. Si hay variables disponibles lo
// decide el filtro 'gudy_rr_variables_activas'.
// ============================================================

// Filtro de HTML para imprimir (lista de etiquetas permitidas, ver gudy-kses.php).
if (!function_exists('gudy_chat_kses_etiquetas')) {
    require_once plugin_dir_path(__FILE__) . 'gudy-kses.php';
}

// Prioridad 20 para que el menú padre "LCE Chat" ya exista.
add_action('admin_menu', function () {
    add_submenu_page(
        'gudy-chat',
        'Respuestas rápidas',
        'Respuestas rápidas',
        'manage_options',
        'gudy-chat-respuestas',
        'gudy_rr_mostrar_pagina'
    );
}, 20);

add_action('admin_enqueue_scripts', function ($hook) {
    // Mismo patrón que 'gudy-chat_page_gudy-chat-asesor'. El prefijo 'gudy-chat'
    // del hook se conserva en admin-menu.php aunque el título visible sea "LCE Chat".
    if ($hook !== 'gudy-chat_page_gudy-chat-respuestas') {
        return;
    }

    $js_path = GUDY_CHAT_PATH . 'admin/js/gudy-respuestas-rapidas-admin.js';
    $js_ver  = file_exists($js_path) ? filemtime($js_path) : '1.0';
    wp_enqueue_script('gudy-respuestas-rapidas-admin', GUDY_CHAT_URL . 'admin/js/gudy-respuestas-rapidas-admin.js', array(), $js_ver, true);
}, 20);

// HTML de una fila (título + texto + botón quitar). Cada valor variable se escapa
// aquí; quien la imprime la pasa además por wp_kses().
function gudy_rr_fila_html($i, $titulo, $texto) {
    $html  = '<div class="gudy-rr-fila" style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px;margin:0 0 10px;">';
    $html .= '<p style="margin:0 0 8px;"><input type="text" class="regular-text" style="width:100%;max-width:360px;" maxlength="' . esc_attr(GUDY_RR_MAX_TITULO) . '" name="gudy_rr[' . esc_attr($i) . '][titulo]" value="' . esc_attr($titulo) . '" placeholder="Título corto (ej. Horario)"></p>';
    $html .= '<p style="margin:0 0 8px;"><textarea class="large-text" rows="3" maxlength="' . esc_attr(GUDY_RR_MAX_TEXTO) . '" name="gudy_rr[' . esc_attr($i) . '][texto]" placeholder="Texto que se pega en la respuesta">' . esc_textarea($texto) . '</textarea></p>';
    $html .= '<p style="margin:0;"><button type="button" class="button-link-delete gudy-rr-quitar">Quitar</button></p>';
    $html .= '</div>';
    return $html;
}

function gudy_rr_mostrar_pagina() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Acceso denegado', 'lce-chat'));
    }

    if (isset($_POST['gudy_rr_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gudy_rr_nonce'])), 'gudy_rr_guardar')) {
        // El nonce y el permiso ya se comprobaron arriba. Cada campo se lee con
        // wp_unslash() y su función de saneamiento en la misma línea. Los índices
        // pueden tener huecos (el JS no los renumera al quitar filas), por eso se
        // recorre un rango amplio y se saltan los que no llegaron.
        $datos = array();
        for ($gudy_rr_i = 0; $gudy_rr_i < GUDY_RR_MAX * 10; $gudy_rr_i++) {
            if (
                !isset($_POST['gudy_rr'][$gudy_rr_i]['titulo'], $_POST['gudy_rr'][$gudy_rr_i]['texto'])
                || !is_scalar($_POST['gudy_rr'][$gudy_rr_i]['titulo'])
                || !is_scalar($_POST['gudy_rr'][$gudy_rr_i]['texto'])
            ) {
                continue;
            }
            $datos[] = array(
                'titulo' => sanitize_text_field(wp_unslash($_POST['gudy_rr'][$gudy_rr_i]['titulo'])),
                'texto'  => sanitize_textarea_field(wp_unslash($_POST['gudy_rr'][$gudy_rr_i]['texto'])),
            );
            if (count($datos) >= GUDY_RR_MAX) {
                break;
            }
        }
        $cantidad = gudy_rr_guardar($datos);
        echo '<div class="notice notice-success"><p>Respuestas rápidas guardadas (' . esc_html($cantidad) . ').</p></div>';
    }

    $respuestas      = gudy_rr_obtener();
    $tiene_variables = (bool) apply_filters('gudy_rr_variables_activas', false);

    echo '<div class="wrap"><h1>Respuestas rápidas</h1>';
    echo '<p>Guarda las frases que más repites. En el panel de conversaciones aparecen como botones sobre el cuadro de respuesta: un clic y el texto se pega para que lo edites y lo envíes. También puedes escribir <code>/</code> en el cuadro de respuesta para buscarlas por su título.</p>';

    if ($tiene_variables) {
        echo '<p>Puedes usar estas variables en el texto: <code>{nombre}</code> (nombre del visitante), <code>{asesor}</code> (asesor de turno) y <code>{sitio}</code> (nombre de tu sitio). Se llenan solas al pegar la respuesta.</p>';
    } else {
        echo '<p class="description">Las variables como <code>{nombre}</code> o <code>{asesor}</code>, que se llenan solas, están disponibles en LCE Chat Pro.</p>';
    }

    echo '<form method="post">';
    wp_nonce_field('gudy_rr_guardar', 'gudy_rr_nonce');

    // wp_kses() directamente en cada echo. Se amplía la lista de propiedades CSS
    // seguras solo mientras se imprimen las filas.
    add_filter('safe_style_css', 'gudy_chat_kses_estilos_permitidos');

    echo '<div id="gudy-rr-filas" data-max="' . esc_attr(GUDY_RR_MAX) . '" data-siguiente="' . esc_attr(count($respuestas)) . '">';
    foreach (array_values($respuestas) as $i => $r) {
        echo wp_kses(gudy_rr_fila_html($i, $r['titulo'], $r['texto']), gudy_chat_kses_etiquetas());
    }
    echo '</div>';

    // Plantilla para las filas nuevas (el JS reemplaza __I__ por el índice).
    echo '<script type="text/template" id="gudy-rr-plantilla">';
    echo wp_kses(gudy_rr_fila_html('__I__', '', ''), gudy_chat_kses_etiquetas());
    echo '</script>';

    remove_filter('safe_style_css', 'gudy_chat_kses_estilos_permitidos');

    echo '<p><button type="button" class="button" id="gudy-rr-anadir">+ Añadir respuesta</button> ';
    echo '<span id="gudy-rr-contador" class="description" style="margin-left:8px;"></span></p>';

    submit_button('Guardar respuestas rápidas');
    echo '</form></div>';
}