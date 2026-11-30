<?php
defined('ABSPATH') || exit;

// ============================================================
// Horario de atención — configurable desde el admin, sin tocar código
// ============================================================
// Archivo autocontenido: registra su propia página de Ajustes ("Horario") en el
// menú de LCE Chat. Guarda el horario en el option 'gudy_chat_horario' (un
// array con cada día de la semana: si está abierto y hora de inicio/fin).
// ============================================================

function gudy_chat_horario_default() {
    return [
        'lunes'     => ['abierto' => 1, 'inicio' => '08:00', 'fin' => '18:00'],
        'martes'    => ['abierto' => 1, 'inicio' => '08:00', 'fin' => '18:00'],
        'miercoles' => ['abierto' => 1, 'inicio' => '08:00', 'fin' => '18:00'],
        'jueves'    => ['abierto' => 1, 'inicio' => '08:00', 'fin' => '18:00'],
        'viernes'   => ['abierto' => 1, 'inicio' => '08:00', 'fin' => '18:00'],
        'sabado'    => ['abierto' => 0, 'inicio' => '08:00', 'fin' => '13:00'],
        'domingo'   => ['abierto' => 0, 'inicio' => '08:00', 'fin' => '13:00'],
    ];
}

function gudy_chat_obtener_horario() {
    $guardado = get_option('gudy_chat_horario', []);
    $default  = gudy_chat_horario_default();
    if (!is_array($guardado)) {
        return $default;
    }
    // Combina con el default por si falta algún día (ej. plugin recién actualizado)
    return array_merge($default, $guardado);
}

// Devuelve true si AHORA MISMO (hora del servidor / zona horaria configurada en
// WordPress, no la del navegador del visitante) cae dentro del horario de
// atención. Con "Disponible las 24 horas" activado devuelve true siempre.
function gudy_chat_esta_en_horario() {
    if (get_option('gudy_chat_siempre_disponible', 0)) {
        return true;
    }

    $horario = gudy_chat_obtener_horario();

    $dias = ['sunday' => 'domingo', 'monday' => 'lunes', 'tuesday' => 'martes', 'wednesday' => 'miercoles', 'thursday' => 'jueves', 'friday' => 'viernes', 'saturday' => 'sabado'];
    $dia_hoy = $dias[strtolower(current_time('l'))] ?? 'lunes';

    $config_hoy = $horario[$dia_hoy] ?? null;
    if (!$config_hoy || empty($config_hoy['abierto'])) {
        return false;
    }

    $hora_actual = current_time('H:i');
    return ($hora_actual >= $config_hoy['inicio'] && $hora_actual <= $config_hoy['fin']);
}

// Texto corto para mostrar debajo del título del chat, ej.
// "Lun-Vie 08:00-18:00, Sáb 08:00-13:00".
function gudy_chat_texto_horario() {
    if (get_option('gudy_chat_siempre_disponible', 0)) {
        return 'Disponible ahora';
    }

    $horario = gudy_chat_obtener_horario();
    $abreviaturas = ['lunes' => 'Lun', 'martes' => 'Mar', 'miercoles' => 'Mié', 'jueves' => 'Jue', 'viernes' => 'Vie', 'sabado' => 'Sáb', 'domingo' => 'Dom'];

    $abiertos = array_filter($horario, function ($dia) {
        return !empty($dia['abierto']);
    });

    if (empty($abiertos)) {
        return '';
    }

    // Agrupa días consecutivos con el mismo horario en un solo texto.
    $orden = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];
    $grupos = [];
    $grupo_actual = null;

    foreach ($orden as $dia) {
        if (empty($horario[$dia]['abierto'])) {
            $grupo_actual = null;
            continue;
        }
        $rango = $horario[$dia]['inicio'] . '-' . $horario[$dia]['fin'];
        if ($grupo_actual && $grupo_actual['rango'] === $rango) {
            $grupo_actual['hasta'] = $dia;
            $grupos[count($grupos) - 1] = $grupo_actual;
        } else {
            $grupo_actual = ['desde' => $dia, 'hasta' => $dia, 'rango' => $rango];
            $grupos[] = $grupo_actual;
        }
    }

    $partes = array_map(function ($g) use ($abreviaturas) {
        $etiqueta = $g['desde'] === $g['hasta']
            ? $abreviaturas[$g['desde']]
            : $abreviaturas[$g['desde']] . '-' . $abreviaturas[$g['hasta']];
        return $etiqueta . ' ' . $g['rango'];
    }, $grupos);

    return implode(', ', $partes);
}

// Devuelve la hora si tiene formato HH:MM válido, o el valor por defecto.
function gudy_chat_horario_hora_valida($hora, $defecto) {
    return (is_string($hora) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) ? $hora : $defecto;
}

// ============================================================
// Pantalla de Ajustes: Horario
// ============================================================

// Prioridad 20 (por defecto es 10) para que este submenú se registre DESPUÉS de
// que admin-menu.php cree el menú padre "LCE Chat"; si corriera antes, el link
// del submenú quedaría mal armado y terminaría en un 404.
add_action('admin_menu', function () {
    add_submenu_page(
        'gudy-chat',
        'Horario de atención',
        'Horario',
        'manage_options',
        'gudy-chat-horario',
        'gudy_chat_mostrar_pagina_horario'
    );
}, 20);

function gudy_chat_mostrar_pagina_horario() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Acceso denegado', 'lce-chat'));
    }

    // Atenúa visualmente la tabla de días mientras el interruptor de "24 horas"
    // esté marcado. Es solo visual: los campos no se deshabilitan, así igual se
    // guardan por si después se desactiva el interruptor.
    wp_register_script('gudy-chat-horario-admin', false, array(), '1.0', true);
    wp_enqueue_script('gudy-chat-horario-admin');
    wp_add_inline_script(
        'gudy-chat-horario-admin',
        '(function () {
            var check = document.getElementById("gudy-siempre-disponible");
            var tabla = document.getElementById("gudy-tabla-horario");
            if (!check || !tabla) return;
            function actualizar() {
                tabla.style.opacity = check.checked ? "0.4" : "1";
                tabla.style.pointerEvents = check.checked ? "none" : "auto";
            }
            check.addEventListener("change", actualizar);
            actualizar();
        })();'
    );

    $nonce_enviado = isset($_POST['gudy_horario_nonce']) ? sanitize_text_field(wp_unslash($_POST['gudy_horario_nonce'])) : '';
    if ($nonce_enviado !== '' && wp_verify_nonce($nonce_enviado, 'gudy_guardar_horario')) {
        update_option('gudy_chat_siempre_disponible', isset($_POST['gudy_siempre_disponible']) ? 1 : 0);

        $dias = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];
        $nuevo_horario = [];
        foreach ($dias as $dia) {
            $inicio = isset($_POST['inicio_' . $dia]) ? sanitize_text_field(wp_unslash($_POST['inicio_' . $dia])) : '';
            $fin    = isset($_POST['fin_' . $dia]) ? sanitize_text_field(wp_unslash($_POST['fin_' . $dia])) : '';
            $nuevo_horario[$dia] = [
                'abierto' => isset($_POST['abierto_' . $dia]) ? 1 : 0,
                'inicio'  => gudy_chat_horario_hora_valida($inicio, '08:00'),
                'fin'     => gudy_chat_horario_hora_valida($fin, '18:00'),
            ];
        }
        update_option('gudy_chat_horario', $nuevo_horario);
        echo '<div class="notice notice-success"><p>Horario guardado.</p></div>';
    }

    $siempre_disponible = get_option('gudy_chat_siempre_disponible', 0);
    $horario = gudy_chat_obtener_horario();
    $dias_es = ['lunes' => 'Lunes', 'martes' => 'Martes', 'miercoles' => 'Miércoles', 'jueves' => 'Jueves', 'viernes' => 'Viernes', 'sabado' => 'Sábado', 'domingo' => 'Domingo'];

    echo '<div class="wrap"><h1>Horario de atención</h1>';
    echo '<p>Fuera de este horario, en vez del chat normal se le muestra a los visitantes un formulario para dejar sus datos de contacto.</p>';
    echo '<form method="post">';
    wp_nonce_field('gudy_guardar_horario', 'gudy_horario_nonce');

    // Interruptor general: si está activo, ignora todo el horario de abajo y el
    // chat queda siempre disponible.
    echo '<p style="background:#f0f6ff; border:1px solid #74c0fc; border-radius:5px; padding:12px; max-width:600px;">';
    echo '<label style="font-weight:bold;"><input type="checkbox" id="gudy-siempre-disponible" name="gudy_siempre_disponible" ' . checked(1, $siempre_disponible, false) . '> Disponible las 24 horas, todos los días</label><br>';
    echo '<span style="font-weight:normal; color:#555;">Con esto activado, el chat nunca muestra el formulario de "fuera de horario" — ignora por completo los días y horas configurados abajo.</span>';
    echo '</p>';

    echo '<table class="form-table" id="gudy-tabla-horario"><tbody>';

    foreach ($dias_es as $clave => $nombre) {
        $dia = $horario[$clave];
        echo '<tr>';
        echo '<th scope="row">' . esc_html($nombre) . '</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="abierto_' . esc_attr($clave) . '" ' . checked(1, $dia['abierto'], false) . '> Abierto</label> ';
        echo '<input type="time" name="inicio_' . esc_attr($clave) . '" value="' . esc_attr($dia['inicio']) . '"> a ';
        echo '<input type="time" name="fin_' . esc_attr($clave) . '" value="' . esc_attr($dia['fin']) . '">';
        echo '</td></tr>';
    }

    echo '</tbody></table>';
    submit_button('Guardar horario');
    echo '</form></div>';
}

// ============================================================
// Endpoint AJAX: formulario de contacto fuera de horario
// ============================================================
// Todos los campos son opcionales (hay gente sin correo o sin WhatsApp); solo se
// exige que al menos UNO de los cuatro venga con contenido. Se guarda como un
// mensaje más de la conversación, con un texto formateado, así se ve tanto en el
// panel del admin como en el historial del visitante.
// ============================================================

add_action('wp_ajax_gudy_enviar_formulario_fuera_horario', 'gudy_enviar_formulario_fuera_horario');
add_action('wp_ajax_nopriv_gudy_enviar_formulario_fuera_horario', 'gudy_enviar_formulario_fuera_horario');
function gudy_enviar_formulario_fuera_horario() {
    check_ajax_referer('gudy_chat_nonce', 'nonce');

    $nombre   = isset($_POST['nombre']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['nombre'])), 0, 80) : '';
    $whatsapp = isset($_POST['whatsapp']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['whatsapp'])), 0, 30) : '';
    $correo   = isset($_POST['correo']) ? sanitize_email(wp_unslash($_POST['correo'])) : '';
    $mensaje_usuario = isset($_POST['mensaje']) ? mb_substr(sanitize_textarea_field(wp_unslash($_POST['mensaje'])), 0, 2000) : '';

    if (empty($nombre) && empty($whatsapp) && empty($correo) && empty($mensaje_usuario)) {
        wp_send_json_error('Completa al menos un dato para poder contactarte.');
    }

    $ip_usuario = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

    // Límite de frecuencia por IP (función de chat-handler.php).
    if ($ip_usuario !== '' && function_exists('gudy_chat_limitar_frecuencia')
        && !gudy_chat_limitar_frecuencia('form_ip_' . $ip_usuario, 10, 10 * MINUTE_IN_SECONDS)) {
        wp_send_json_error('Demasiados envíos. Prueba de nuevo en unos minutos.', 429);
    }

    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    if (!empty($session_id) && function_exists('gudy_chat_session_id_valido') && !gudy_chat_session_id_valido($session_id)) {
        wp_send_json_error('ID de sesión no válido');
    }
    if (empty($session_id)) {
        $session_id = wp_generate_uuid4();
        setcookie('gudy_session_id', $session_id, [
            'expires'  => time() + MONTH_IN_SECONDS,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    $lineas = ['📋 Mensaje fuera de horario:'];
    if ($nombre)          $lineas[] = 'Nombre: ' . $nombre;
    if ($whatsapp)        $lineas[] = 'WhatsApp: ' . $whatsapp;
    if ($correo)          $lineas[] = 'Correo: ' . $correo;
    if ($mensaje_usuario) $lineas[] = 'Mensaje: ' . $mensaje_usuario;
    $texto_final = implode("\n", $lineas);

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';

    // Tabla propia del plugin; el INSERT usa los formatos de $wpdb->insert().
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $resultado = $wpdb->insert($tabla, [
        'mensaje'        => $texto_final,
        'nombre_usuario' => $nombre ?: 'Anónimo',
        'session_id'     => $session_id,
        'ip_usuario'     => $ip_usuario,
        'fecha'          => current_time('mysql'),
    ], ['%s', '%s', '%s', '%s', '%s']);

    if ($resultado !== false) {
        wp_send_json_success(['session_id' => $session_id]);
    } else {
        wp_send_json_error('No se pudo enviar. Prueba de nuevo.');
    }
}