<?php
/**
 * LCE CHAT — posición "Centro" como barra inferior.
 *
 * Qué hace:
 *  1. Agrega una clase al <body> cuando la posición elegida es "Centro"
 *     y el botón está visible. La clase depende del modo elegido en
 *     LCE Chat → Ajustes → "Comportamiento de la barra":
 *       - "footer" (por defecto): gudy-chat-centro-footer. La barra queda
 *         en el flujo normal, al final de la página, pegada debajo del
 *         footer del tema. No tapa contenido porque ocupa su propio espacio.
 *       - "fija": gudy-chat-centro-activo. La barra queda siempre a la
 *         vista, fija al borde inferior, y se reserva su alto como
 *         padding-bottom del <body>.
 *  2. Encola assets/css/gudy-boton-centro.css solo en ese caso, e
 *     imprime con wp_add_inline_style() la altura y el color de la barra
 *     elegidos en los ajustes (gudy_chat_centro_alto y
 *     gudy_chat_centro_color).
 *
 * Si el botón está oculto (gudy_chat_mostrar_boton = 0) no se agrega
 * clase ni se carga nada: no hay barra que mostrar.
 *
 * Se carga desde el array $gudy_chat_includes de lce-chat.php:
 *   includes/functions/gudy-boton-centro.php
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * ¿Está activa la barra inferior? Solo con posición "centro" y botón visible.
 */
function gudy_boton_centro_activo() {
    if (get_option('gudy_chat_posicion', 'centro') !== 'centro') {
        return false;
    }
    if (!(int) get_option('gudy_chat_mostrar_boton', 1)) {
        return false;
    }
    return true;
}

/**
 * Modo de la barra: 'footer' (pegada debajo del footer) o 'fija' (siempre visible).
 */
function gudy_boton_centro_modo() {
    $modo = get_option('gudy_chat_centro_modo', 'footer');
    return ($modo === 'fija') ? 'fija' : 'footer';
}

/**
 * Clase en el <body> según el modo.
 */
function gudy_boton_centro_body_class($clases) {
    if (gudy_boton_centro_activo()) {
        $clases[] = (gudy_boton_centro_modo() === 'fija')
            ? 'gudy-chat-centro-activo'
            : 'gudy-chat-centro-footer';
    }
    return $clases;
}
add_filter('body_class', 'gudy_boton_centro_body_class');

/**
 * CSS estático + variables con la altura y el color elegidos.
 */
function gudy_boton_centro_assets() {
    if (!gudy_boton_centro_activo()) {
        return;
    }

    wp_enqueue_style(
        'gudy-boton-centro',
        plugin_dir_url(__FILE__) . '../../assets/css/gudy-boton-centro.css',
        array(),
        '1.1' // versión fija; súbela si cambias el archivo CSS
    );

    // Altura: entre 30 y 120 px (48 por defecto).
    $alto = (int) get_option('gudy_chat_centro_alto', 48);
    if ($alto <= 0) {
        $alto = 48;
    }
    $alto = max(30, min(120, $alto));

    // Color: el elegido para la barra; si está vacío, el del encabezado
    // del chat; y si tampoco es válido, el azul de siempre.
    $color = sanitize_hex_color((string) get_option('gudy_chat_centro_color', ''));
    if (!$color) {
        $color = sanitize_hex_color((string) get_option('gudy_chat_color_header', '#0056b3'));
    }
    if (!$color) {
        $color = '#0056b3';
    }

    wp_add_inline_style(
        'gudy-boton-centro',
        ':root{--gudy-centro-alto:' . $alto . 'px;--gudy-centro-color:' . $color . ';}'
    );
}
add_action('wp_enqueue_scripts', 'gudy_boton_centro_assets');