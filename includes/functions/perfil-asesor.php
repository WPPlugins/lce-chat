<?php
defined('ABSPATH') || exit;

// ============================================================
// Perfil del asesor — nombre y foto que se muestran en el header del chat
// ============================================================
// Se configuran varios asesores y uno está "de turno": los datos y el AJAX están
// en includes/functions/gudy-asesores.php y la pantalla de Ajustes en
// gudy-asesores-admin.php. Este archivo arma el HTML del header del chat y
// registra el submenú "Asesores" (la pantalla la dibuja gudy-asesores-admin.php).
// ============================================================

function gudy_chat_obtener_asesor() {
    // Si gudy-asesores.php está cargado, se devuelve el asesor de turno. Si no, se
    // cae al comportamiento original (un solo asesor).
    if (function_exists('gudy_asesores_obtener_de_turno')) {
        return gudy_asesores_obtener_de_turno();
    }

    return [
        'nombre' => get_option('gudy_chat_asesor_nombre', ''),
        'foto'   => get_option('gudy_chat_asesor_foto', ''),
    ];
}

// HTML (ya escapado) del cuadrito nombre + foto para el header del chat. Con
// $incluir_estado_admin = true arma UNA sola fila (#gudy-chat-asesor) con el asesor
// a la izquierda y el badge "En línea"/"Fuera de línea" a la derecha. El badge debe
// poder aparecer aunque el sitio no haya configurado nombre ni foto de asesor, por
// eso en ese caso no devuelve ''. Con false, devuelve '' si no hay ni nombre ni foto.
function gudy_chat_renderizar_header_asesor($incluir_estado_admin = false) {
    $asesor = gudy_chat_obtener_asesor();
    $tiene_asesor = !empty($asesor['nombre']) || !empty($asesor['foto']);

    if (!$tiene_asesor && !$incluir_estado_admin) {
        return '';
    }

    $html = '<div id="gudy-chat-asesor">';

    // El cuadrito foto+nombre queda agrupado en su propio <div>
    // (#gudy-chat-asesor-info) para poder compartir la fila con el badge sin que se
    // desarme si falta nombre o foto.
    $html .= '<div id="gudy-chat-asesor-info">';
    if (!empty($asesor['foto'])) {
        $html .= '<img id="gudy-chat-asesor-foto" src="' . esc_url($asesor['foto']) . '" alt="">';
    }
    if (!empty($asesor['nombre'])) {
        $html .= '<span id="gudy-chat-asesor-nombre">' . esc_html($asesor['nombre']) . '</span>';
    }
    $html .= '</div>';

    // Badge de estado del admin. El JS de la caja del chat lo actualiza en cada
    // sondeo (actualizarEstadoAdmin() en includes/js/gudy-chat-caja.js).
    if ($incluir_estado_admin) {
        $html .= '<span id="gudy-chat-estado-admin" class="gudy-chat-fuera-linea">⚪ Fuera de línea</span>';
    }

    $html .= '</div>';

    return $html;
}

// ============================================================
// Submenú: Asesores
// ============================================================

// Prioridad 20 (por defecto 10) para que "LCE Chat" (el menú padre) ya exista
// cuando esto se registra, sin importar el orden en el array $gudy_chat_includes
// de lce-chat.php.
add_action('admin_menu', function () {
    add_submenu_page(
        'gudy-chat',
        'Asesores',
        'Asesores',
        'manage_options',
        'gudy-chat-asesor',
        'gudy_chat_mostrar_pagina_asesor'
    );
}, 20);

function gudy_chat_mostrar_pagina_asesor() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Acceso denegado', 'lce-chat'));
    }

    // La pantalla real está en gudy-asesores-admin.php.
    if (function_exists('gudy_asesores_mostrar_pagina')) {
        gudy_asesores_mostrar_pagina();
    }
}