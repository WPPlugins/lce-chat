<?php
defined('ABSPATH') || exit;

// ============================================================
// Asesores — pantalla de Ajustes (LCE Chat → Asesores)
// ============================================================
// Solo la interfaz. Los datos y el AJAX del turno están en gudy-asesores.php; el JS
// en admin/js/gudy-asesores.js y el CSS en admin/css/gudy-asesores.css. La página usa
// el slug 'gudy-chat-asesor' que registra perfil-asesor.php, que delega aquí (ver
// gudy_chat_mostrar_pagina_asesor()).
//
// Se muestran todos los asesores que devuelve gudy_asesores_obtener_todos() (los 5).
// Esta pantalla no impone ningún tope: guarda los asesores que ya existen en los datos.
// ============================================================

add_action('admin_enqueue_scripts', function ($hook) {
    // Mismo patrón que 'gudy-chat_page_gudy-chat-settings' en admin-menu.php.
    // admin-menu.php conserva el prefijo 'gudy-chat' en los hooks aunque el
    // título del menú sea "LCE Chat"; por eso esta comparación sigue igual.
    if ($hook !== 'gudy-chat_page_gudy-chat-asesor') {
        return;
    }

    wp_enqueue_media();

    $css_path = GUDY_CHAT_PATH . 'admin/css/gudy-asesores.css';
    $css_ver  = file_exists($css_path) ? filemtime($css_path) : '1.0';
    wp_enqueue_style('gudy-asesores-admin', GUDY_CHAT_URL . 'admin/css/gudy-asesores.css', array(), $css_ver);

    $js_path = GUDY_CHAT_PATH . 'admin/js/gudy-asesores.js';
    $js_ver  = file_exists($js_path) ? filemtime($js_path) : '1.0';
    wp_enqueue_script('gudy-asesores-admin', GUDY_CHAT_URL . 'admin/js/gudy-asesores.js', array(), $js_ver, true);

    wp_localize_script('gudy-asesores-admin', 'gudyAsesores', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('gudy_asesores_turno'),
    ));
}, 20);

function gudy_asesores_mostrar_pagina() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Acceso denegado', 'lce-chat'));
    }

    $nonce_enviado = isset($_POST['gudy_asesores_nonce']) ? sanitize_text_field(wp_unslash($_POST['gudy_asesores_nonce'])) : '';
    if ($nonce_enviado !== '' && wp_verify_nonce($nonce_enviado, 'gudy_guardar_asesores')) {
        // La matriz de asesores se sanea aquí, campo por campo (nombre como texto
        // y foto como URL), antes de pasarla a gudy_asesores_guardar(). Solo se
        // aceptan los índices de asesores que existen en los datos y solo los dos
        // campos conocidos; cualquier otro dato enviado a mano se descarta.
        $indices_validos = array_keys(gudy_asesores_obtener_todos());
        $datos           = array();
        foreach ($indices_validos as $indice) {
            if (!isset($_POST['gudy_asesor'][$indice]) || !is_array($_POST['gudy_asesor'][$indice])) {
                continue;
            }
            $datos[$indice] = array(
                'nombre' => (isset($_POST['gudy_asesor'][$indice]['nombre']) && !is_array($_POST['gudy_asesor'][$indice]['nombre']))
                    ? sanitize_text_field(wp_unslash($_POST['gudy_asesor'][$indice]['nombre'])) : '',
                'foto'   => (isset($_POST['gudy_asesor'][$indice]['foto']) && !is_array($_POST['gudy_asesor'][$indice]['foto']))
                    ? esc_url_raw(wp_unslash($_POST['gudy_asesor'][$indice]['foto'])) : '',
            );
        }
        $turno = isset($_POST['gudy_asesor_turno']) ? absint(wp_unslash($_POST['gudy_asesor_turno'])) : 1;
        gudy_asesores_guardar($datos, $turno);
        echo '<div class="notice notice-success"><p>Asesores guardados.</p></div>';
    }

    $todos = gudy_asesores_obtener_todos();
    $turno = gudy_asesores_obtener_turno();

    echo '<div class="wrap"><h1>Asesores</h1>';
    echo '<p>Configura tus asesores y elige cuál está de turno. El asesor de turno es el que ven los visitantes arriba del chat. Para cambiarlo, haz clic en "Poner de turno" en la tarjeta del asesor.</p>';

    echo '<form method="post">';
    wp_nonce_field('gudy_guardar_asesores', 'gudy_asesores_nonce');
    echo '<input type="hidden" name="gudy_asesor_turno" id="gudy-asesor-turno-input" value="' . esc_attr($turno) . '">';

    echo '<div id="gudy-asesores-grid">';

    // Todo valor variable de las tarjetas se escapa en el mismo punto donde se
    // imprime (esc_attr / esc_html / esc_url).
    foreach ($todos as $i => $asesor) {
        $de_turno = ($i === $turno);
        $sin_foto = empty($asesor['foto']);

        echo '<div class="gudy-asesor-card' . ($de_turno ? ' gudy-asesor-de-turno' : '') . '" data-indice="' . esc_attr($i) . '">';

        echo '<div class="gudy-asesor-card-cabecera">';
        echo '<strong>Asesor ' . esc_html($i) . '</strong>';
        echo '<span class="gudy-asesor-insignia">De turno</span>';
        echo '</div>';

        echo '<div class="gudy-asesor-foto-fila">';
        echo '<img class="gudy-asesor-foto-preview' . ($sin_foto ? ' gudy-oculto' : '') . '" src="' . esc_url($asesor['foto']) . '" alt="">';
        echo '<input type="hidden" class="gudy-asesor-foto-input" name="gudy_asesor[' . esc_attr($i) . '][foto]" value="' . esc_attr($asesor['foto']) . '">';
        echo '<button type="button" class="button gudy-asesor-elegir-foto">Elegir foto</button>';
        echo '<button type="button" class="button gudy-asesor-quitar-foto' . ($sin_foto ? ' gudy-oculto' : '') . '">Quitar</button>';
        echo '</div>';

        echo '<input type="text" class="regular-text gudy-asesor-nombre-input" name="gudy_asesor[' . esc_attr($i) . '][nombre]" value="' . esc_attr($asesor['nombre']) . '" placeholder="Nombre del asesor">';

        echo '<button type="button" class="button button-primary gudy-asesor-elegir-turno">Poner de turno</button>';

        echo '</div>';
    }
    echo '</div>';

    echo '<p id="gudy-asesores-estado" class="description"></p>';

    submit_button('Guardar asesores');
    echo '</form></div>';
}