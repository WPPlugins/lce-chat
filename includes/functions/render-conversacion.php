<?php
defined('ABSPATH') || exit;

// Tabla propia del plugin (gudy_chat_mensajes): las consultas directas son
// intencionales y sin caché (el panel necesita el dato al instante). $tabla es
// siempre $wpdb->prefix + un nombre fijo (nunca dato del usuario); un nombre de
// tabla no puede ir como placeholder de prepare(). Los valores variables van con
// prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * Renderiza el HTML completo de UNA conversación (badge, botón de
 * resolver, hilo de mensajes, botón/formulario de escribir, indicador
 * de "cliente escribiendo").
 *
 * La usan DOS lugares distintos:
 * - admin/panel-moderador.php, para pintar la lista completa.
 * - gudy_responder_moderador() en includes/chat-handler.php, para devolver solo
 *   el HTML de ESA conversación después de responder por AJAX, sin recargar la
 *   página completa (así el navegador no mueve el scroll).
 *
 * El HTML que devuelve esta función se imprime en panel-moderador.php con
 * wp_kses() y la lista de etiquetas de gudy-kses.php. Cada valor variable ya se
 * escapa aquí al armar el HTML; el filtro es la segunda capa en el punto donde
 * se imprime.
 *
 * Ofrece ganchos para que otros módulos agreguen contenido:
 *   - filtro 'gudy_chat_adjunto_html_mensaje' ($html, $mensaje_id): contenido
 *     adicional de un mensaje.
 *   - acción 'gudy_chat_formulario_respuesta_campos' ($session_id): campos extra
 *     dentro del formulario de respuesta del moderador.
 *   - filtro 'gudy_chat_id_corto' ($id_corto, $session_id): ID corto del chat.
 */
function gudy_renderizar_conversacion_html($session_id) {
    global $wpdb;
    $tabla = $wpdb->prefix . 'gudy_chat_mensajes';

    $mensajes = $wpdb->get_results(
        $wpdb->prepare("SELECT * FROM $tabla WHERE session_id = %s ORDER BY fecha ASC", $session_id)
    );

    $fila_conteo = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT
                SUM(CASE WHEN respuesta IS NULL THEN 1 ELSE 0 END) AS sin_responder,
                MIN(en_papelera) AS en_papelera,
                MIN(archivado) AS archivado
             FROM $tabla WHERE session_id = %s",
            $session_id
        )
    );
    $sin_responder = $fila_conteo ? (int) $fila_conteo->sin_responder : 0;
    $esta_en_papelera = $fila_conteo && (int) $fila_conteo->en_papelera === 1;
    $esta_archivada = $fila_conteo && (int) $fila_conteo->archivado === 1;

    $ultimo_id_usuario_sin_respuesta = 0;
    foreach ($mensajes as $msg) {
        if (empty($msg->respuesta)) {
            $ultimo_id_usuario_sin_respuesta = $msg->id;
        }
    }

    ob_start();

    // El badge de "sin responder" se deja también en las archivadas: un mensaje
    // nuevo puede llegar estando archivada (no se reabre sola a propósito), y es
    // la única pista visual de que hay algo nuevo dentro de "Archivadas".
    $tiene_urgente = $sin_responder > 0 && !$esta_en_papelera;
    $estilo_borde = $tiene_urgente ? 'border:2px solid #d63638;' : 'border:1px solid #ccc;';
    echo "<div id='conversacion-" . esc_attr($session_id) . "' class='gudy-chat-conversacion' data-session-id='" . esc_attr($session_id) . "' style='" . esc_attr($estilo_borde . " padding:10px; margin-bottom:20px;") . "'>";

    echo "<div style='display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;'>";

    // ID corto del chat/visitante. Se arma quitando el prefijo 'anon_' y pasando a
    // mayúsculas (o, si no hay prefijo, con un resumen del session_id). Otros
    // módulos pueden reemplazarlo con el filtro 'gudy_chat_id_corto'.
    $id_chat_corto = (strpos($session_id, 'anon_') === 0 && strlen($session_id) > 5)
        ? strtoupper(substr($session_id, 5))
        : strtoupper(substr(md5($session_id), 0, 8));
    $id_chat_corto = (string) apply_filters('gudy_chat_id_corto', $id_chat_corto, $session_id);

    // Lado izquierdo = badge de "sin responder" (si hay) + ID del chat.
    echo "<div style='display:flex; align-items:center; gap:8px;'>";
    if ($tiene_urgente) {
        $texto_badge = $sin_responder === 1
            ? '🆕 1 mensaje sin responder'
            : '🆕 ' . $sin_responder . ' mensajes sin responder';
        echo "<span style='background:#d63638; color:#fff; padding:3px 10px; border-radius:12px; font-size:12px; font-weight:bold;'>" . esc_html($texto_badge) . "</span>";
    }
    echo "<span class='gudy-chat-id-corto' title='ID del chat' style='background:#f0f0f1; color:#50575e; padding:3px 8px; border-radius:4px; font-size:12px; font-family:monospace;'>ID " . esc_html($id_chat_corto) . "</span>";
    echo "</div>";

    // Los botones cambian según el estado — normal, en la papelera, o archivada.
    // Fuera de papelera/archivo se puede resolver, archivar, o enviar a la papelera.
    // Dentro de la papelera solo restaurar o eliminar PERMANENTEMENTE. Archivada
    // solo se puede desarchivar (o mandar a la papelera desde ahí, por si se quiere
    // borrar algo viejo que ya no hace falta conservar) — ver
    // gudy_archivar_conversacion(), gudy_enviar_a_papelera(),
    // gudy_restaurar_de_papelera() y gudy_eliminar_conversacion() en
    // chat-handler.php.
    if ($esta_en_papelera) {
        echo "<button type='button' class='button gudy-chat-restaurar-btn' data-session-id='" . esc_attr($session_id) . "'>♻️ Restaurar</button> ";
        echo "<button type='button' class='button gudy-chat-eliminar-conversacion-btn' data-session-id='" . esc_attr($session_id) . "' style='color:#a00;'>🗑️ Eliminar permanentemente</button>";
    } elseif ($esta_archivada) {
        echo "<button type='button' class='button gudy-chat-desarchivar-btn' data-session-id='" . esc_attr($session_id) . "'>↩️ Desarchivar</button> ";
        echo "<button type='button' class='button gudy-chat-papelera-btn' data-session-id='" . esc_attr($session_id) . "' style='color:#a00;'>🗑️ Enviar a la papelera</button>";
    } else {
        echo "<button type='button' class='button gudy-chat-resolver-btn' data-session-id='" . esc_attr($session_id) . "'>✅ Marcar como resuelta</button> ";
        echo "<button type='button' class='button gudy-chat-archivar-btn' data-session-id='" . esc_attr($session_id) . "'>📦 Archivar</button> ";
        echo "<button type='button' class='button gudy-chat-papelera-btn' data-session-id='" . esc_attr($session_id) . "' style='color:#a00;'>🗑️ Enviar a la papelera</button>";
    }
    echo "</div>";

    // Toda la lógica y el HTML del snapshot viven en
    // gudy_chat_renderizar_snapshot_html() (includes/functions/product-snapshot.php).
    // Devuelve '' si no hay snapshot para esta sesión.
    if (function_exists('gudy_chat_renderizar_snapshot_html')) {
        echo wp_kses_post(gudy_chat_renderizar_snapshot_html($session_id));
    }

    echo "<div id='gudy-chat-panel-mensajes-" . esc_attr($session_id) . "' class='gudy-chat-panel-mensajes' style='max-height:400px; overflow-y:auto; display:flex; flex-direction:column; gap:10px;'>";

    foreach ($mensajes as $msg) {
        echo "<div class='gudy-chat-mensaje' data-id='" . esc_attr($msg->id) . "' style='position:relative;'>";

        echo "<button type='button' class='gudy-chat-eliminar-btn' data-id='" . esc_attr($msg->id) . "' title='Eliminar mensaje' "
           . "style='position:absolute; top:0; right:0; background:none; border:none; color:#a00; font-weight:bold; font-size:16px; line-height:1; cursor:pointer; padding:4px 8px;'>&times;</button>";

        if (!empty($msg->mensaje)) {
            echo "<p><strong>" . esc_html($msg->nombre_usuario ?: 'Usuario') . ":</strong> " . esc_html($msg->mensaje) . "</p>";
            echo "<p><small><em>Fecha: " . esc_html($msg->fecha) . " | IP: " . esc_html($msg->ip_usuario ?: 'Desconocida');
            // Toda la lógica vive en gudy_chat_renderizar_pais_html()
            // (includes/functions/geolocalizacion.php). Devuelve '' si no se pudo
            // determinar el país (IP local, etc.), y ahí no cambia nada de lo que
            // ya se ve.
            if (function_exists('gudy_chat_renderizar_pais_html')) {
                echo wp_kses_post(gudy_chat_renderizar_pais_html($msg->ip_usuario ?? ''));
            }
            echo "</em></small></p>";
        } else {
            echo "<p><small><em>Fecha: " . esc_html($msg->fecha) . "</em></small></p>";
        }

        // Contenido adicional del mensaje: un módulo se engancha al filtro
        // 'gudy_chat_adjunto_html_mensaje'; sin él, el filtro devuelve '' y no se
        // imprime nada.
        echo wp_kses_post((string) apply_filters('gudy_chat_adjunto_html_mensaje', '', $msg->id));

        if (!empty($msg->respuesta)) {
            echo "<div class='gudy-chat-respuesta' style='background:#f0f0f0; padding:5px; border-left:4px solid #0073aa; margin-top:5px'><strong>Moderador:</strong> " . esc_html($msg->respuesta);
            // ✓ enviado / ✓✓ leído — función en includes/functions/leido-mensajes.php.
            if (function_exists('gudy_chat_renderizar_indicador_leido')) {
                echo wp_kses_post(gudy_chat_renderizar_indicador_leido($msg->leido_por_usuario, $msg->id));
            }
            echo "</div>";
        }

        echo "</div>";
    }

    echo "</div>"; // cierra gudy-chat-panel-mensajes

    echo '<button class="button toggle-respuesta-btn" data-id="' . esc_attr($session_id) . '">✍️ Escribir mensaje</button>';
    echo '<form method="post" class="gudy-chat-form" id="form-respuesta-' . esc_attr($session_id) . '" style="display:none; margin-top:10px">';
    wp_nonce_field('gudy_moderador_responder');
    echo "<input type='hidden' name='session_id' value='" . esc_attr($session_id) . "'>";
    echo "<input type='hidden' name='mensaje_id' value='" . esc_attr($ultimo_id_usuario_sin_respuesta) . "'>";
    // El textarea no lleva 'required': la validación de que algo debe ir está en
    // JS (ver panel-moderador.php).
    echo '<textarea name="respuesta" rows="3" placeholder="Escribir mensaje..." style="width:100%; margin-bottom:10px"></textarea>';

    // Campos extra del formulario: un módulo puede imprimirlos con la acción
    // 'gudy_chat_formulario_respuesta_campos'. Sin ese módulo, el moderador solo
    // manda texto.
    do_action('gudy_chat_formulario_respuesta_campos', $session_id);

    echo '<button type="submit" class="button button-primary">Enviar mensaje</button>';
    echo '</form>';

    echo "<div class='gudy-cliente-escribiendo' data-session-id='" . esc_attr($session_id) . "' style='display:none; font-size:12px; font-style:italic; color:#666; margin-top:6px;'>✍️ El cliente está escribiendo...</div>";

    echo "</div>"; // cierra gudy-chat-conversacion

    return ob_get_clean();
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter