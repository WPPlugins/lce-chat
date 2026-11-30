<?php
// Seguridad: evitar acceso directo
if (!defined('ABSPATH')) {
    exit;
}

// Tabla propia del plugin (gudy_chat_mensajes): las consultas directas a la base
// de datos son intencionales y no se guardan en caché porque el chat necesita
// datos al instante. Los valores variables siempre van con prepare() o con los
// formatos de insert/update/delete. $tabla es siempre $wpdb->prefix + un nombre
// fijo (nunca dato del usuario); un nombre de tabla no puede ir como placeholder
// de prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

// ==================================================
// AYUDAS COMUNES
// ==================================================
// Cada handler verifica su nonce primero y después lee y sanea sus propios campos.

// El identificador que genera el chat del visitante (anon_xxxx... o un UUID)
// solo usa letras, números y estos signos. Se valida en lo que llega de
// visitantes; el panel del moderador usa los que ya están en la base de datos.
function gudy_chat_session_id_valido($session_id) {
    return is_string($session_id) && (bool) preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $session_id);
}

// Límite simple de frecuencia: devuelve false si ya se llegó al máximo dentro
// de la ventana de tiempo. Se usa para frenar el envío masivo de mensajes.
function gudy_chat_limitar_frecuencia($clave, $maximo, $ventana = MINUTE_IN_SECONDS) {
    $clave_transient = 'gudy_rl_' . md5($clave);
    $cuenta = (int) get_transient($clave_transient);
    if ($cuenta >= $maximo) {
        return false;
    }
    set_transient($clave_transient, $cuenta + 1, $ventana);
    return true;
}

// ==================================================
// RESPONDER DESDE EL PANEL, SIN RECARGAR LA PÁGINA
// ==================================================
// El JS intercepta el envío del formulario, manda los datos por AJAX y solo
// reemplaza el HTML de esa conversación, así el scroll no se mueve.
add_action('wp_ajax_gudy_responder_moderador', 'gudy_responder_moderador');
function gudy_responder_moderador() {
    check_ajax_referer('gudy_moderador_responder', '_wpnonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';

    $respuesta  = isset($_POST['respuesta']) ? sanitize_textarea_field(wp_unslash($_POST['respuesta'])) : '';
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    $id         = isset($_POST['mensaje_id']) ? absint($_POST['mensaje_id']) : 0;

    if (empty($respuesta) || empty($session_id)) {
        wp_send_json_error('Datos incompletos');
    }

    if ($id > 0) {
        // Responder el mensaje específico. 'fecha_respuesta' guarda la hora
        // real de respuesta.
        $wpdb->update(
            $tabla,
            ['respuesta' => $respuesta, 'leido_por_moderador' => 1, 'fecha_respuesta' => current_time('mysql')],
            ['id' => $id],
            ['%s', '%d', '%s'],
            ['%d']
        );

        // Los mensajes anteriores sin respuesta de esa sesión se cierran como
        // respondidos en el mismo momento.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE $tabla 
                 SET respuesta = '[Respondido en mensaje posterior]', leido_por_moderador = 1, fecha_respuesta = %s
                 WHERE session_id = %s 
                 AND id < %d 
                 AND respuesta IS NULL",
                current_time('mysql'),
                $session_id,
                $id
            )
        );
    } else {
        // No hay mensaje del cliente sin responder: nota o mensaje propio del
        // moderador ('mensaje' queda vacío).
        $wpdb->insert(
            $tabla,
            [
                'session_id'          => $session_id,
                'nombre_usuario'      => null,
                'mensaje'             => '',
                'respuesta'           => $respuesta,
                'leido_por_moderador' => 1,
                'fecha'               => current_time('mysql'),
                'fecha_respuesta'     => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s', '%d', '%s', '%s']
        );
    }

    // Aviso para quien necesite saber que el moderador respondió.
    do_action('gudy_chat_moderador_respondio', $session_id);

    if (!function_exists('gudy_renderizar_conversacion_html')) {
        require_once plugin_dir_path(__FILE__) . 'functions/render-conversacion.php';
    }

    wp_send_json_success([
        'html' => gudy_renderizar_conversacion_html($session_id)
    ]);
}

// ========== ENVIAR MENSAJE (VISITANTE) ==========
add_action('wp_ajax_gudy_enviar_mensaje', 'gudy_enviar_mensaje');
add_action('wp_ajax_nopriv_gudy_enviar_mensaje', 'gudy_enviar_mensaje');
function gudy_enviar_mensaje() {
    // El nonce llega en cada envío y el JS lo refresca (evento
    // 'gudy-chat-nonce'), así que no depende de la caché de páginas. Si no es
    // válido se responde con el código 'nonce' para que el JS pida uno nuevo y
    // reintente.
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_nonce')) {
        wp_send_json_error(['codigo' => 'nonce'], 403);
    }

    global $wpdb;
    $mensaje    = isset($_POST['mensaje']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['mensaje'])), 0, 2000) : '';
    $nombre     = isset($_POST['nombre']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['nombre'])), 0, 80) : 'Anónimo';
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    $ip_usuario = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

    if (empty($mensaje)) {
        wp_send_json_error('Mensaje vacío');
    }

    if (!empty($session_id) && !gudy_chat_session_id_valido($session_id)) {
        wp_send_json_error('ID de sesión no válido');
    }

    // Límite de frecuencia: por sesión y por IP (detrás de un proxy o CDN la IP
    // puede ser compartida, por eso el tope por IP es más alto).
    if ($ip_usuario !== '' && !gudy_chat_limitar_frecuencia('ip_' . $ip_usuario, 60)) {
        wp_send_json_error('Demasiados mensajes. Espera un momento.', 429);
    }
    if (!empty($session_id) && !gudy_chat_limitar_frecuencia('sesion_' . $session_id, 20)) {
        wp_send_json_error('Demasiados mensajes. Espera un momento.', 429);
    }

    if (empty($session_id)) {
        $session_id = wp_generate_uuid4();
        setcookie('gudy_session_id', $session_id, [
            'expires'  => time() + YEAR_IN_SECONDS,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';

    // Si el cliente escribe de nuevo en una conversación enviada a la papelera,
    // se restaura sola (un mensaje nuevo reabre la conversación). Sin esto el
    // mensaje nuevo quedaría con en_papelera=0 mientras los viejos siguen en 1,
    // y la conversación desaparecería de todas las pestañas.
    $wpdb->update($tabla, ['en_papelera' => 0], ['session_id' => $session_id, 'en_papelera' => 1], ['%d'], ['%s', '%d']);

    // 'archivado' se comporta igual: un mensaje nuevo desarchiva toda la
    // conversación (todas las filas de esa sesión, para que quede uniforme y
    // los contadores coincidan con lo que se ve).
    $wpdb->update($tabla, ['archivado' => 0], ['session_id' => $session_id, 'archivado' => 1], ['%d'], ['%s', '%d']);

    $resultado = $wpdb->insert(
        $tabla,
        [
            'mensaje'        => $mensaje,
            'nombre_usuario' => $nombre,
            'session_id'     => $session_id,
            'ip_usuario'     => $ip_usuario,
            'archivado'      => 0,
            'fecha'          => current_time('mysql')
        ],
        ['%s', '%s', '%s', '%s', '%d', '%s']
    );
    if ($resultado !== false) {
        wp_send_json_success(['session_id' => $session_id]);
    } else {
        wp_send_json_error('No se pudo guardar el mensaje');
    }
}

// ==================================================
// ESTADO EN LÍNEA DEL ADMINISTRADOR
// ==================================================
// Se reutiliza el sondeo que ya hace panel-moderador.php cada 5 segundos. Cada
// vez que llega (marcado con origen=panel, ver
// gudy_verificar_nuevos_mensajes_pendientes más abajo) se guarda la marca de
// tiempo; si el admin sale del panel del chat, pasado el umbral se considera
// fuera de línea. admin-global-notifier.js sondea la misma acción desde
// cualquier página de wp-admin, pero sin ese origen, para que "en línea"
// refleje que el admin está viendo el panel del chat.
define('GUDY_ADMIN_HEARTBEAT_KEY', 'gudy_admin_ultimo_visto');
define('GUDY_ADMIN_HEARTBEAT_UMBRAL', 20); // segundos (4x el intervalo de sondeo de 5s)

// Solo se llama desde gudy_verificar_nuevos_mensajes_pendientes(), después de
// verificar el nonce del sondeo.
function gudy_registrar_heartbeat_admin() {
    if (current_user_can('edit_posts')) {
        set_transient(GUDY_ADMIN_HEARTBEAT_KEY, time(), 60);
    }
}

function gudy_admin_esta_en_linea() {
    $ultimo_visto = get_transient(GUDY_ADMIN_HEARTBEAT_KEY);
    if (!$ultimo_visto) {
        return false;
    }
    return (time() - intval($ultimo_visto)) <= GUDY_ADMIN_HEARTBEAT_UMBRAL;
}

// ==================================================
// ESTADO "EN LÍNEA" QUE VE EL VISITANTE
// ==================================================
// Comportamiento básico: panel abierto = en línea para todos. El resultado se
// puede ajustar con el filtro 'gudy_chat_admin_en_linea_visitante' (recibe el
// estado actual y el identificador de la conversación).
function gudy_chat_admin_en_linea_para_visitante($chat_id) {
    $en_linea = gudy_admin_esta_en_linea();
    return (bool) apply_filters('gudy_chat_admin_en_linea_visitante', $en_linea, (string) $chat_id);
}

// ==================================================
// INDICADORES DE "ESTÁ ESCRIBIENDO..."
// ==================================================
// Usa transients cortos (6s) por sesión:
//   gudy_escribiendo_cliente_{session_id}
//   gudy_escribiendo_moderador_{session_id}
// El front reenvía el aviso cada ~2s mientras hay tecleo activo; si deja de
// teclear, el transient expira solo a los 6s.
define('GUDY_ESCRIBIENDO_TTL', 6); // segundos
define('GUDY_DESCONOCIDOS_MAX', 50); // tope de visitantes nuevos escribiendo a la vez

// Marca que alguien (cliente o moderador) está escribiendo en una sesión.
add_action('wp_ajax_gudy_marcar_escribiendo', 'gudy_marcar_escribiendo');
add_action('wp_ajax_nopriv_gudy_marcar_escribiendo', 'gudy_marcar_escribiendo');
function gudy_marcar_escribiendo() {
    // El nonce se comprueba ANTES de leer cualquier otro campo. El cliente usa
    // 'gudy_chat_nonce' y el moderador su propio nonce 'gudy_moderador_escribiendo';
    // el campo de rol decide cuál debe ser el válido.
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    $nonce_cliente   = wp_verify_nonce($nonce, 'gudy_chat_nonce');
    $nonce_moderador = wp_verify_nonce($nonce, 'gudy_moderador_escribiendo');
    if (!$nonce_cliente && !$nonce_moderador) {
        wp_send_json_error('Nonce no válido', 403);
    }

    $rol = isset($_POST['rol']) ? sanitize_text_field(wp_unslash($_POST['rol'])) : '';
    if (!in_array($rol, ['cliente', 'moderador'], true)) {
        wp_send_json_error('Datos inválidos');
    }

    if ($rol === 'moderador') {
        // Un visitante no logueado nunca puede hacerse pasar por el moderador:
        // necesita el nonce del moderador y la capacidad.
        if (!$nonce_moderador || !current_user_can('edit_posts')) {
            wp_send_json_error('No autorizado');
        }
    } elseif (!$nonce_cliente) {
        wp_send_json_error('Nonce no válido', 403);
    }

    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    if (empty($session_id) || ($rol === 'cliente' && !gudy_chat_session_id_valido($session_id))) {
        wp_send_json_error('Datos inválidos');
    }

    set_transient('gudy_escribiendo_' . $rol . '_' . $session_id, 1, GUDY_ESCRIBIENDO_TTL);

    // Si es un cliente escribiendo y esa sesión todavía no tiene ningún
    // mensaje guardado (visitante nuevo, sin tarjeta en el panel), se registra
    // en la lista de "desconocidos escribiendo ahora" para que el admin sepa
    // que alguien está por escribirle. Se guarda { session_id: timestamp } para
    // poder contar cuántos hay a la vez.
    if ($rol === 'cliente') {
        global $wpdb;
        $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
        $tiene_mensajes = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM $tabla WHERE session_id = %s", $session_id)
        );
        if ($tiene_mensajes === 0) {
            $desconocidos = get_option('gudy_desconocidos_escribiendo', []);
            if (!is_array($desconocidos)) {
                $desconocidos = [];
            }
            $ahora = time();

            // Si esta sesión ya se marcó hace menos de 2 segundos, no se vuelve
            // a escribir la opción (evita escrituras de más en la base).
            if (isset($desconocidos[$session_id]) && ($ahora - (int) $desconocidos[$session_id]) < 2) {
                wp_send_json_success();
            }

            // Limpia entradas vencidas para que la opción no crezca sin límite.
            foreach ($desconocidos as $sid => $marca_tiempo) {
                if (($ahora - (int) $marca_tiempo) > GUDY_ESCRIBIENDO_TTL) {
                    unset($desconocidos[$sid]);
                }
            }
            if (isset($desconocidos[$session_id]) || count($desconocidos) < GUDY_DESCONOCIDOS_MAX) {
                $desconocidos[$session_id] = $ahora;
                update_option('gudy_desconocidos_escribiendo', $desconocidos, false);
            }
        }
    }

    wp_send_json_success();
}

// Cuántos visitantes nuevos (sin mensajes guardados todavía) están escribiendo
// en este momento.
add_action('wp_ajax_gudy_verificar_desconocido_escribiendo', 'gudy_verificar_desconocido_escribiendo');
function gudy_verificar_desconocido_escribiendo() {
    check_ajax_referer('gudy_moderador_escribiendo', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    $desconocidos = get_option('gudy_desconocidos_escribiendo', []);
    if (!is_array($desconocidos)) {
        $desconocidos = [];
    }

    $ahora = time();
    $activos = 0;
    foreach ($desconocidos as $marca_tiempo) {
        if (($ahora - (int) $marca_tiempo) <= GUDY_ESCRIBIENDO_TTL) {
            $activos++;
        }
    }

    wp_send_json_success(['cantidad' => $activos]);
}

// El moderador puede tener varias conversaciones visibles a la vez, así que
// consulta el estado de "cliente escribiendo" de todas de un solo golpe.
add_action('wp_ajax_gudy_verificar_escribiendo_clientes', 'gudy_verificar_escribiendo_clientes');
function gudy_verificar_escribiendo_clientes() {
    check_ajax_referer('gudy_moderador_escribiendo', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    // La matriz se sanea completa al leerla (solo valores simples, cada uno con
    // sanitize_text_field) y después se recorta a 100.
    $session_ids = (isset($_POST['session_ids']) && is_array($_POST['session_ids']))
        ? array_map('sanitize_text_field', wp_unslash($_POST['session_ids']))
        : [];
    $session_ids = array_slice($session_ids, 0, 100);
    $resultado = [];

    foreach ($session_ids as $session_id) {
        $session_id = mb_substr($session_id, 0, 100);
        if (empty($session_id)) {
            continue;
        }
        $resultado[$session_id] = (bool) get_transient('gudy_escribiendo_cliente_' . $session_id);
    }

    wp_send_json_success($resultado);
}

// Apaga el aviso de inmediato (al perder el foco la ventana o el campo de
// texto) en vez de esperar a que el transient expire a los 6s.
add_action('wp_ajax_gudy_detener_escribiendo', 'gudy_detener_escribiendo');
add_action('wp_ajax_nopriv_gudy_detener_escribiendo', 'gudy_detener_escribiendo');
function gudy_detener_escribiendo() {
    // Mismo orden que gudy_marcar_escribiendo(): primero el nonce, después los campos.
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    $nonce_cliente   = wp_verify_nonce($nonce, 'gudy_chat_nonce');
    $nonce_moderador = wp_verify_nonce($nonce, 'gudy_moderador_escribiendo');
    if (!$nonce_cliente && !$nonce_moderador) {
        wp_send_json_error('Nonce no válido', 403);
    }

    $rol = isset($_POST['rol']) ? sanitize_text_field(wp_unslash($_POST['rol'])) : '';
    if (!in_array($rol, ['cliente', 'moderador'], true)) {
        wp_send_json_error('Datos inválidos');
    }

    if ($rol === 'moderador') {
        if (!$nonce_moderador || !current_user_can('edit_posts')) {
            wp_send_json_error('No autorizado');
        }
    } elseif (!$nonce_cliente) {
        wp_send_json_error('Nonce no válido', 403);
    }

    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    if (empty($session_id)) {
        wp_send_json_error('Datos inválidos');
    }

    delete_transient('gudy_escribiendo_' . $rol . '_' . $session_id);
    wp_send_json_success();
}

// ========== OBTENER MENSAJES (VISITANTE) ==========
add_action('wp_ajax_gudy_obtener_mensajes', 'gudy_obtener_mensajes');
add_action('wp_ajax_nopriv_gudy_obtener_mensajes', 'gudy_obtener_mensajes');
function gudy_obtener_mensajes() {
    check_ajax_referer('gudy_chat_nonce', 'nonce');
    global $wpdb;
    $chat_id = isset($_POST['chat_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['chat_id'])), 0, 100) : '';
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    if (empty($chat_id) || !gudy_chat_session_id_valido($chat_id)) {
        wp_send_json_error('ID de sesión no válido');
    }
    // 'm.id ASC' como segundo criterio de orden: cuando dos mensajes se guardan
    // en el mismo segundo, MySQL no garantiza el mismo orden entre consultas, y
    // la comparación de "¿cambió algo?" del front daba falso positivo en cada
    // sondeo, disparando la alerta sin parar.
    $mensajes = $wpdb->get_results($wpdb->prepare("
        SELECT m.id, m.mensaje, m.respuesta, m.fecha, m.nombre_usuario
        FROM $tabla m
        WHERE m.session_id = %s
        ORDER BY m.fecha ASC, m.id ASC
    ", $chat_id));

    // Los módulos que agregan datos a los mensajes lo hacen con este filtro.
    $mensajes = apply_filters('gudy_chat_mensajes_para_visitante', $mensajes, $chat_id);

    // El sistema guarda textos internos en 'respuesta' para cerrar mensajes que
    // nunca recibieron una respuesta real. Sirven para el panel y las
    // estadísticas, pero el visitante no debe verlos como mensajes del
    // "Moderador" (ni oír la alerta por algo que nadie escribió). Se vacían solo
    // en lo que se envía al visitante.
    if (is_array($mensajes)) {
        $respuestas_internas = [
            '[Respondido en mensaje posterior]',
            '[Marcado como resuelto]',
        ];
        foreach ($mensajes as $fila_mensaje) {
            if (in_array($fila_mensaje->respuesta, $respuestas_internas, true)) {
                $fila_mensaje->respuesta = null;
            }
        }
    }

    wp_send_json_success([
        'mensajes'              => $mensajes,
        'admin_en_linea'        => gudy_chat_admin_en_linea_para_visitante($chat_id),
        'moderador_escribiendo' => (bool) get_transient('gudy_escribiendo_moderador_' . $chat_id)
    ]);
}

// ========== VERIFICAR NUEVOS MENSAJES PENDIENTES ==========
// Este handler verifica el nonce 'gudy_moderador_sondeo' (campo 'nonce') antes
// de leer nada, y después el permiso. El nonce llega al JS desde
// admin-notifier.php (admin-global-notifier.js) y desde panel-moderador.php
// (gudy-panel-conversaciones.js).
add_action('wp_ajax_gudy_verificar_nuevos_mensajes_pendientes', 'gudy_verificar_nuevos_mensajes_pendientes');
function gudy_verificar_nuevos_mensajes_pendientes() {
    // Primero el nonce y después el permiso. Si el nonce caducó, el JS responde
    // pidiendo uno nuevo con gudy_renovar_nonce_sondeo (más abajo) y reintenta
    // una vez.
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_moderador_sondeo')) {
        wp_send_json_error('nonce_invalido');
    }
    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    // Esta acción la sondean dos scripts cada 5s: admin-global-notifier.js (en
    // cualquier página de wp-admin) y panel-moderador.php (solo con el panel
    // abierto). Solo cuenta como "heartbeat" si viene del panel (origen=panel).
    $origen = isset($_POST['origen']) ? sanitize_text_field(wp_unslash($_POST['origen'])) : '';
    if ($origen === 'panel') {
        gudy_registrar_heartbeat_admin();
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    // Cuenta también las archivadas: es preferible un sonido "de más" que
    // perder un mensaje real. La pestaña "Archivadas" muestra su propio número.
    $total = $wpdb->get_var(
        "SELECT COUNT(*) FROM $tabla WHERE respuesta IS NULL"
    );

    // Mismo criterio que la pestaña real (archivadas: archivado=1 y fuera de la
    // papelera), para que el badge y lo que se ve al entrar coincidan.
    $total_archivadas = $wpdb->get_var(
        "SELECT COUNT(*) FROM $tabla WHERE respuesta IS NULL AND archivado = 1 AND en_papelera = 0"
    );

    // Pendientes: sin responder, fuera de la papelera y sin archivar.
    $total_pendientes = $wpdb->get_var(
        "SELECT COUNT(*) FROM $tabla WHERE respuesta IS NULL AND en_papelera = 0 AND archivado = 0"
    );

    // Conversaciones con mensajes sin responder (una fila por conversación),
    // para el aviso persistente (assets/js/gudy-aviso-persistente.js).
    // 's' = session_id y 'u' = id del último mensaje pendiente: si el visitante
    // vuelve a escribir, 'u' sube y la conversación vuelve a contar como "sin
    // abrir". Se excluye la papelera. Tope de 200.
    $filas_pendientes = $wpdb->get_results(
        "SELECT session_id, MAX(id) AS ultimo_id
         FROM $tabla
         WHERE respuesta IS NULL AND en_papelera = 0
         GROUP BY session_id
         ORDER BY ultimo_id DESC
         LIMIT 200"
    );
    $sesiones_pendientes = [];
    if (is_array($filas_pendientes)) {
        foreach ($filas_pendientes as $fila_pendiente) {
            $sesiones_pendientes[] = [
                's' => $fila_pendiente->session_id,
                'u' => (int) $fila_pendiente->ultimo_id,
            ];
        }
    }

    wp_send_json_success([
        'nuevo' => $total > 0,
        'total' => intval($total),
        'total_archivadas' => intval($total_archivadas),
        'total_pendientes' => intval($total_pendientes),
        'sesiones_pendientes' => $sesiones_pendientes,
    ]);
}

// ========== RENOVAR EL NONCE DEL SONDEO ==========
// Un nonce de WordPress caduca entre las 12 y las 24 horas y el panel se deja abierto
// todo el día. Si el sondeo es rechazado por nonce vencido, el JS llama aquí (la
// sesión del administrador ya lo identifica) y reintenta con el nonce nuevo. No lee
// ningún dato enviado y exige el permiso del moderador.
add_action('wp_ajax_gudy_renovar_nonce_sondeo', 'gudy_renovar_nonce_sondeo');
function gudy_renovar_nonce_sondeo() {
    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }
    wp_send_json_success(['nonce' => wp_create_nonce('gudy_moderador_sondeo')]);
}

// ==================================================
// MARCAR CONVERSACIÓN COMO RESUELTA
// ==================================================
// 'resuelto' es a nivel de toda la conversación (todas las filas de ese
// session_id). Si el cliente vuelve a escribir, el mensaje nuevo entra con
// resuelto=0 y la conversación reaparece sola en Pendientes.
// A propósito no se toca 'fecha_respuesta': esto cierra mensajes que nunca
// recibieron una respuesta de texto real, y contarlos ensuciaría el promedio
// del tiempo de respuesta.
add_action('wp_ajax_gudy_marcar_conversacion_resuelta', 'gudy_marcar_conversacion_resuelta');
function gudy_marcar_conversacion_resuelta() {
    check_ajax_referer('gudy_resolver_conversacion', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';

    if (empty($session_id)) {
        wp_send_json_error('ID de sesión inválido');
    }

    // Los contadores de pendientes cuentan por "respuesta IS NULL" y no miran
    // 'resuelto', así que aquí se cierra cualquier mensaje sin respuesta de la
    // sesión (mismo criterio que gudy_responder_moderador() con los mensajes
    // viejos).
    $wpdb->query(
        $wpdb->prepare(
            "UPDATE $tabla 
             SET respuesta = '[Marcado como resuelto]', leido_por_moderador = 1 
             WHERE session_id = %s 
             AND respuesta IS NULL",
            $session_id
        )
    );

    $actualizado = $wpdb->update(
        $tabla,
        ['resuelto' => 1],
        ['session_id' => $session_id],
        ['%d'],
        ['%s']
    );

    if ($actualizado !== false) {
        wp_send_json_success();
    } else {
        wp_send_json_error('No se pudo marcar la conversación como resuelta');
    }
}

// ========== ELIMINAR MENSAJE ==========
add_action('wp_ajax_gudy_eliminar_mensaje', 'gudy_eliminar_mensaje');
function gudy_eliminar_mensaje() {
    check_ajax_referer('gudy_eliminar_mensaje', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    $id = isset($_POST['id']) ? absint($_POST['id']) : 0;

    if ($id <= 0) {
        wp_send_json_error('ID inválido');
    }

    $eliminado = $wpdb->delete($tabla, ['id' => $id], ['%d']);

    if ($eliminado !== false) {
        wp_send_json_success();
    } else {
        wp_send_json_error('No se pudo eliminar el mensaje');
    }
}

// ==================================================
// PAPELERA
// ==================================================
// Enviar a la papelera es reversible (solo pone en_papelera=1). Eliminar (más
// abajo) es permanente e irreversible: vive aparte, con su propio nonce, y solo
// se usa desde dentro de la papelera.

add_action('wp_ajax_gudy_enviar_a_papelera', 'gudy_enviar_a_papelera');
function gudy_enviar_a_papelera() {
    check_ajax_referer('gudy_papelera', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';

    if (empty($session_id)) {
        wp_send_json_error('ID de sesión inválido');
    }

    $actualizado = $wpdb->update($tabla, ['en_papelera' => 1], ['session_id' => $session_id], ['%d'], ['%s']);

    if ($actualizado !== false) {
        wp_send_json_success();
    } else {
        wp_send_json_error('No se pudo enviar la conversación a la papelera');
    }
}

add_action('wp_ajax_gudy_restaurar_de_papelera', 'gudy_restaurar_de_papelera');
function gudy_restaurar_de_papelera() {
    check_ajax_referer('gudy_papelera', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';

    if (empty($session_id)) {
        wp_send_json_error('ID de sesión inválido');
    }

    $actualizado = $wpdb->update($tabla, ['en_papelera' => 0], ['session_id' => $session_id], ['%d'], ['%s']);

    if ($actualizado !== false) {
        wp_send_json_success();
    } else {
        wp_send_json_error('No se pudo restaurar la conversación');
    }
}

// "Vaciar papelera" borra PERMANENTEMENTE todo lo marcado con en_papelera=1.
add_action('wp_ajax_gudy_vaciar_papelera', 'gudy_vaciar_papelera');
function gudy_vaciar_papelera() {
    check_ajax_referer('gudy_papelera', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';

    $eliminado = $wpdb->query("DELETE FROM $tabla WHERE en_papelera = 1");

    if ($eliminado !== false) {
        wp_send_json_success();
    } else {
        wp_send_json_error('No se pudo vaciar la papelera');
    }
}

// ==================================================
// ARCHIVAR
// ==================================================
// Tercer estado, distinto de 'resuelto' y de 'en_papelera'. Una conversación
// archivada solo vive en su pestaña "📦 Archivadas" y se reabre sola si el
// cliente vuelve a escribir (ver gudy_enviar_mensaje()).

add_action('wp_ajax_gudy_archivar_conversacion', 'gudy_archivar_conversacion');
function gudy_archivar_conversacion() {
    check_ajax_referer('gudy_archivar', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';

    if (empty($session_id)) {
        wp_send_json_error('ID de sesión inválido');
    }

    $actualizado = $wpdb->update($tabla, ['archivado' => 1], ['session_id' => $session_id], ['%d'], ['%s']);

    if ($actualizado !== false) {
        wp_send_json_success();
    } else {
        wp_send_json_error('No se pudo archivar la conversación');
    }
}

add_action('wp_ajax_gudy_desarchivar_conversacion', 'gudy_desarchivar_conversacion');
function gudy_desarchivar_conversacion() {
    check_ajax_referer('gudy_archivar', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';

    if (empty($session_id)) {
        wp_send_json_error('ID de sesión inválido');
    }

    $actualizado = $wpdb->update($tabla, ['archivado' => 0], ['session_id' => $session_id], ['%d'], ['%s']);

    // Si al desarchivar ya no queda ningún mensaje sin responder, se marca
    // 'resuelto' para que caiga en "Respondidos" y no en "Pendientes". Si queda
    // algo sin responder, cae en Pendientes de verdad.
    if ($actualizado !== false) {
        $sin_responder = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $tabla WHERE session_id = %s AND respuesta IS NULL",
                $session_id
            )
        );
        if ($sin_responder === 0) {
            $wpdb->update($tabla, ['resuelto' => 1], ['session_id' => $session_id], ['%d'], ['%s']);
        }
    }

    if ($actualizado !== false) {
        wp_send_json_success();
    } else {
        wp_send_json_error('No se pudo desarchivar la conversación');
    }
}

// ==================================================
// ELIMINAR CONVERSACIÓN COMPLETA — PERMANENTE
// ==================================================
// Borra todas las filas de esa session_id. Es irreversible: solo se usa desde
// dentro de la papelera (ver render-conversacion.php).
add_action('wp_ajax_gudy_eliminar_conversacion', 'gudy_eliminar_conversacion');
function gudy_eliminar_conversacion() {
    check_ajax_referer('gudy_eliminar_conversacion', 'nonce');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error('No autorizado');
    }

    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';

    if (empty($session_id)) {
        wp_send_json_error('ID de sesión inválido');
    }

    $eliminado = $wpdb->delete($tabla, ['session_id' => $session_id], ['%s']);

    if ($eliminado !== false) {
        wp_send_json_success();
    } else {
        wp_send_json_error('No se pudo eliminar la conversación');
    }
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter