<?php
defined('ABSPATH') || exit;

// ============================================================
// Asesores y cuál está de turno — capa de datos + AJAX
// ============================================================
// Este archivo solo guarda y lee datos; la pantalla de Ajustes vive aparte en
// gudy-asesores-admin.php (más su JS y CSS en admin/).
//
// Compatibilidad: el asesor 1 usa las MISMAS opciones de siempre
// (gudy_chat_asesor_nombre / gudy_chat_asesor_foto), así que lo que ya estaba
// configurado queda como asesor 1 sin migrar nada. Los asesores 2 en adelante se
// guardan juntos en una sola opción (gudy_chat_asesores_extra). El que está de
// turno se guarda en gudy_chat_asesor_turno (por defecto 1).
//
// El header del chat no cambia: gudy_chat_renderizar_header_asesor()
// (perfil-asesor.php) llama a gudy_chat_obtener_asesor(), y esa función devuelve el
// asesor de turno.
//
// El plugin trae 5 asesores, todos disponibles para todos los usuarios. La
// constante GUDY_ASESORES_CANTIDAD es solo la cantidad de tarjetas de la pantalla
// de Ajustes: no depende de ninguna licencia, plan ni filtro.
// ============================================================

if (!defined('GUDY_ASESORES_CANTIDAD')) {
    define('GUDY_ASESORES_CANTIDAD', 5);
}

// Devuelve [1 => ['nombre'=>, 'foto'=>], 2 => [...], ..., 5 => [...]].
function gudy_asesores_obtener_todos() {
    $lista = [];

    $lista[1] = [
        'nombre' => (string) get_option('gudy_chat_asesor_nombre', ''),
        'foto'   => (string) get_option('gudy_chat_asesor_foto', ''),
    ];

    $extra = get_option('gudy_chat_asesores_extra', []);
    if (!is_array($extra)) {
        $extra = [];
    }

    for ($i = 2; $i <= GUDY_ASESORES_CANTIDAD; $i++) {
        $lista[$i] = [
            'nombre' => isset($extra[$i]['nombre']) ? (string) $extra[$i]['nombre'] : '',
            'foto'   => isset($extra[$i]['foto']) ? (string) $extra[$i]['foto'] : '',
        ];
    }

    return $lista;
}

// Número (1 a 5) del asesor de turno. Si el valor guardado no es válido, cae al
// asesor 1.
function gudy_asesores_obtener_turno() {
    $turno = (int) get_option('gudy_chat_asesor_turno', 1);
    return ($turno >= 1 && $turno <= GUDY_ASESORES_CANTIDAD) ? $turno : 1;
}

// ['nombre'=>, 'foto'=>] del asesor de turno.
function gudy_asesores_obtener_de_turno() {
    $todos = gudy_asesores_obtener_todos();
    return $todos[gudy_asesores_obtener_turno()];
}

// Guarda los asesores y el de turno. $datos llega YA saneado desde
// gudy-asesores-admin.php (la pantalla de Ajustes, que quita las barras y sanea
// nombre y foto campo por campo) con la forma [1 => ['nombre'=>, 'foto'=>], ...].
// Aquí se vuelve a sanear cada campo, por si otra parte del plugin llama a esta
// función, pero NO se quitan las barras otra vez (el desbarrado se hace una sola
// vez, donde se lee $_POST). Solo se guardan los asesores 1 a 5.
function gudy_asesores_guardar($datos, $turno) {
    $extra = get_option('gudy_chat_asesores_extra', []);
    if (!is_array($extra)) {
        $extra = [];
    }

    if (!is_array($datos)) {
        $datos = [];
    }

    for ($i = 1; $i <= GUDY_ASESORES_CANTIDAD; $i++) {
        // Si el asesor no vino en los datos, se conserva lo que ya había.
        if (!isset($datos[$i])) {
            continue;
        }

        $nombre = (isset($datos[$i]['nombre']) && is_scalar($datos[$i]['nombre'])) ? sanitize_text_field((string) $datos[$i]['nombre']) : '';
        $foto   = (isset($datos[$i]['foto']) && is_scalar($datos[$i]['foto'])) ? esc_url_raw((string) $datos[$i]['foto']) : '';

        if ($i === 1) {
            update_option('gudy_chat_asesor_nombre', $nombre);
            update_option('gudy_chat_asesor_foto', $foto);
        } else {
            $extra[$i] = ['nombre' => $nombre, 'foto' => $foto];
        }
    }

    update_option('gudy_chat_asesores_extra', $extra);

    $turno = (int) $turno;
    if ($turno >= 1 && $turno <= GUDY_ASESORES_CANTIDAD) {
        update_option('gudy_chat_asesor_turno', $turno);
    }
}

// Clic en "Poner de turno": guarda solo el turno, sin recargar la página.
add_action('wp_ajax_gudy_asesores_elegir_turno', 'gudy_asesores_ajax_elegir_turno');
function gudy_asesores_ajax_elegir_turno() {
    check_ajax_referer('gudy_asesores_turno', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('No autorizado');
    }

    $turno = isset($_POST['turno']) ? absint(wp_unslash($_POST['turno'])) : 0;
    if ($turno < 1 || $turno > GUDY_ASESORES_CANTIDAD) {
        wp_send_json_error('Asesor inválido');
    }

    update_option('gudy_chat_asesor_turno', $turno);
    wp_send_json_success(['turno' => $turno]);
}

// La purga de la caché de LiteSpeed al cambiar los asesores o el turno la hace
// gudy-purgar-cache.php (su lista gudy_chat_ajustes_que_purgan_cache() incluye
// estas opciones).

// ==================================================
// ASESOR DE TURNO EN VIVO, SIN RECARGAR LA PÁGINA
// ==================================================
// El nombre y la foto se imprimen en el HTML de la página al cargarla, así que un
// visitante con la página ya abierta (o con una copia vieja en caché) solo veía el
// cambio de turno al recargar. Este endpoint devuelve el asesor de turno actual, y
// includes/js/gudy-chat-asesor-turno.js lo consulta con el chat abierto y al
// abrirlo, y corrige el header en el momento (mismo criterio que
// gudy-estado-horario.php con el horario). Es solo lectura, no lee ningún dato
// enviado por el visitante y los datos que devuelve ya son públicos (se ven en el
// chat), por eso no lleva nonce. Es un POST a admin-ajax.php, que LiteSpeed no
// guarda en caché.
add_action('wp_ajax_gudy_asesores_obtener_turno', 'gudy_asesores_ajax_obtener_turno');
add_action('wp_ajax_nopriv_gudy_asesores_obtener_turno', 'gudy_asesores_ajax_obtener_turno');
function gudy_asesores_ajax_obtener_turno() {
    $asesor = gudy_asesores_obtener_de_turno();
    nocache_headers();
    wp_send_json_success([
        'nombre' => (string) $asesor['nombre'],
        'foto'   => esc_url_raw((string) $asesor['foto']),
    ]);
}

// El JS se encola desde este mismo archivo (no desde assets.php). Si la página no
// tiene el chat, el script no hace nada.
add_action('wp_enqueue_scripts', function () {
    $js_path = GUDY_CHAT_PATH . 'includes/js/gudy-chat-asesor-turno.js';
    $js_ver  = file_exists($js_path) ? filemtime($js_path) : '1.0';

    wp_enqueue_script('gudy-chat-asesor-turno', GUDY_CHAT_URL . 'includes/js/gudy-chat-asesor-turno.js', array(), $js_ver, true);
    wp_localize_script('gudy-chat-asesor-turno', 'gudyAsesorTurno', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
    ));
});