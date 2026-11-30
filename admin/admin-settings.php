<?php
if (!defined('ABSPATH')) exit;
// Guardar ajustes
if (isset($_POST['gudy_guardar_ajustes'])) {
    check_admin_referer('gudy_chat_settings');
    // Además del nonce, guardar estos ajustes exige ser administrador
    // (manage_options): afectan a todo el sitio.
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('No tienes permisos para guardar estos ajustes.', 'lce-chat'), '', array('response' => 403));
    }
    update_option('gudy_chat_sonido', isset($_POST['gudy_chat_sonido']) ? 1 : 0);
    update_option('gudy_chat_sonido_mp3', isset($_POST['gudy_chat_sonido_mp3']) ? 1 : 0);
    update_option('gudy_chat_parpadeo', isset($_POST['gudy_chat_parpadeo']) ? 1 : 0);
    update_option('gudy_chat_contador', isset($_POST['gudy_chat_contador']) ? 1 : 0);

    // Posición configurable del botón — ver templates/chat-box.php, que lee esta
    // opción y aplica la clase gudy-chat-pos-<valor>. Se valida contra la lista de
    // valores permitidos para no guardar cualquier cosa si alguien manipula el POST
    // a mano.
    $gudy_posiciones_permitidas = array(
        'centro',
        'arriba-izquierda',
        'arriba-derecha',
        'abajo-izquierda',
        'abajo-derecha',
        'flotante',
    );
    $gudy_posicion_enviada = isset($_POST['gudy_chat_posicion']) ? sanitize_text_field(wp_unslash($_POST['gudy_chat_posicion'])) : 'centro';
    if (!in_array($gudy_posicion_enviada, $gudy_posiciones_permitidas, true)) {
        $gudy_posicion_enviada = 'centro';
    }
    update_option('gudy_chat_posicion', $gudy_posicion_enviada);

    // Ajustes de la barra inferior de la posición "Centro" — los lee
    // includes/functions/gudy-boton-centro.php. Se guardan siempre, aunque la
    // posición elegida sea otra: los campos solo se ocultan en pantalla, así el
    // valor no se pierde si se vuelve a "Centro".
    // Modo de la barra: 'footer' (pegada debajo del footer, solo se ve al llegar al
    // final de la página) o 'fija' (siempre visible, pegada a la pantalla). Se
    // valida contra la lista de valores permitidos.
    $gudy_centro_modo_enviado = isset($_POST['gudy_chat_centro_modo']) ? sanitize_text_field(wp_unslash($_POST['gudy_chat_centro_modo'])) : 'footer';
    if (!in_array($gudy_centro_modo_enviado, array('footer', 'fija'), true)) {
        $gudy_centro_modo_enviado = 'footer';
    }
    update_option('gudy_chat_centro_modo', $gudy_centro_modo_enviado);

    // Altura: entero entre 30 y 120 px (48 por defecto).
    $gudy_centro_alto_enviado = isset($_POST['gudy_chat_centro_alto']) ? absint(wp_unslash($_POST['gudy_chat_centro_alto'])) : 48;
    if ($gudy_centro_alto_enviado <= 0) {
        $gudy_centro_alto_enviado = 48;
    }
    $gudy_centro_alto_enviado = max(30, min(120, $gudy_centro_alto_enviado));
    update_option('gudy_chat_centro_alto', $gudy_centro_alto_enviado);

    // Color de la barra: hex válido, o vacío para que use el color del encabezado
    // del chat (sanitize_hex_color devuelve '' si viene vacío y null si no es un
    // color válido; ambos casos quedan como '').
    $gudy_centro_color_enviado = isset($_POST['gudy_chat_centro_color']) ? sanitize_hex_color(wp_unslash($_POST['gudy_chat_centro_color'])) : '';
    if (!$gudy_centro_color_enviado) {
        $gudy_centro_color_enviado = '';
    }
    update_option('gudy_chat_centro_color', $gudy_centro_color_enviado);

    // Mostrar/ocultar el botón del chat de cara al visitante. Es solo un
    // ocultamiento VISUAL del botón: no debe usarse para cortar la ejecución del
    // plugin. El checkbox solo controla si el HTML del botón se pinta o no en la
    // página del visitante.
    update_option('gudy_chat_mostrar_boton', isset($_POST['gudy_chat_mostrar_boton']) ? 1 : 0);

    // Color configurable del encabezado del chat — ver templates/chat-box.php, que
    // lee esta opción y la aplica como estilo inline sobre #gudy-chat-header.
    // sanitize_hex_color() devuelve el hex tal cual si es válido (con el '#'), o
    // null si no lo es; por eso el fallback al azul original (#0056b3) cubre tanto
    // un campo vacío como un valor manipulado a mano que no sea un color válido.
    $gudy_color_header_enviado = isset($_POST['gudy_chat_color_header']) ? sanitize_hex_color(wp_unslash($_POST['gudy_chat_color_header'])) : '';
    if (!$gudy_color_header_enviado) {
        $gudy_color_header_enviado = '#0056b3';
    }
    update_option('gudy_chat_color_header', $gudy_color_header_enviado);

    // Color configurable del botón "Enviar": se aplica tanto al Enviar del chat
    // normal como al del formulario de fuera de horario (#gudy-chat-enviar y
    // #gudy-fuera-horario-enviar en templates/chat-box.php), que comparten esta
    // opción para no quedar desparejos.
    $gudy_color_enviar_enviado = isset($_POST['gudy_chat_color_enviar']) ? sanitize_hex_color(wp_unslash($_POST['gudy_chat_color_enviar'])) : '';
    if (!$gudy_color_enviar_enviado) {
        $gudy_color_enviar_enviado = '#0056b3';
    }
    update_option('gudy_chat_color_enviar', $gudy_color_enviar_enviado);

    // Los módulos que añaden ajustes propios guardan lo suyo enganchándose a esta
    // acción. Se ejecuta DESPUÉS de verificar el nonce y el permiso (arriba); cada
    // módulo sigue comprobándolos por su cuenta.
    do_action('gudy_chat_ajustes_guardados');

    echo '<div class="notice notice-success is-dismissible"><p>Ajustes guardados correctamente.</p></div>';
}

$gudy_sonido        = get_option('gudy_chat_sonido', 1);
$gudy_sonido_mp3    = get_option('gudy_chat_sonido_mp3', 1);
$gudy_parpadeo      = get_option('gudy_chat_parpadeo', 1);
$gudy_contador      = get_option('gudy_chat_contador', 1);
$gudy_posicion      = get_option('gudy_chat_posicion', 'centro');
$gudy_centro_alto   = (int) get_option('gudy_chat_centro_alto', 48);
if ($gudy_centro_alto <= 0) {
    $gudy_centro_alto = 48;
}
$gudy_centro_color  = get_option('gudy_chat_centro_color', '');
$gudy_centro_modo   = (get_option('gudy_chat_centro_modo', 'footer') === 'fija') ? 'fija' : 'footer';
$gudy_mostrar_boton = get_option('gudy_chat_mostrar_boton', 1);
$gudy_color_header  = get_option('gudy_chat_color_header', '#0056b3');
$gudy_color_enviar  = get_option('gudy_chat_color_enviar', '#0056b3');

// El JS de esta pantalla (probar sonido, mostrar/ocultar las opciones de "Centro" y
// el selector de color de la barra) vive en admin/js/gudy-ajustes.js. Se encola en el
// pie de la página; la URL del sonido le llega con wp_localize_script. La versión
// sale de filemtime() para que el navegador pida el archivo nuevo cuando cambia.
$gudy_ajustes_js_ruta = plugin_dir_path(__FILE__) . 'js/gudy-ajustes.js';
$gudy_ajustes_js_ver  = file_exists($gudy_ajustes_js_ruta) ? filemtime($gudy_ajustes_js_ruta) : '1.0';
wp_enqueue_style('wp-color-picker');
wp_enqueue_script(
    'gudy-chat-ajustes',
    plugins_url('js/gudy-ajustes.js', __FILE__),
    array('jquery', 'wp-color-picker'),
    $gudy_ajustes_js_ver,
    true
);
wp_localize_script('gudy-chat-ajustes', 'gudyAjustesVars', array(
    'sonidoUrl' => plugins_url('../assets/sounds/alerta.mp3', __FILE__),
));
?>
<div class="wrap">
    <h1>⚙️ Ajustes de LCE Chat</h1>
    <form method="post">
        <?php wp_nonce_field('gudy_chat_settings'); ?>
        <div style="max-width:700px;background:#fff;padding:25px;border:1px solid #ddd;border-radius:8px;">
            <h2>🔔 Notificaciones</h2>
            <p>
                <label>
                    <input type="checkbox"
                           name="gudy_chat_sonido"
                           <?php checked($gudy_sonido); ?>>
                    Activar sonido del navegador
                </label>
                <br><small style="color:#666;">El aviso nativo que aparece antes de que hagas clic en el panel (antes de que se desbloquee el mp3).</small>
            </p>
            <p>
                <label>
                    <input type="checkbox"
                           name="gudy_chat_sonido_mp3"
                           <?php checked($gudy_sonido_mp3); ?>>
                    Activar sonido mp3
                </label>
                <br><small style="color:#666;">El sonido personalizado (alerta.mp3) que suena una vez que hiciste clic en el panel.</small>
            </p>
            <p>
                <label>
                    <input type="checkbox"
                           name="gudy_chat_parpadeo"
                           <?php checked($gudy_parpadeo); ?>>
                    Parpadear pestaña
                </label>
            </p>
            <p>
                <label>
                    <input type="checkbox"
                           name="gudy_chat_contador"
                           <?php checked($gudy_contador); ?>>
                    Mostrar contador lateral
                </label>
            </p>
            <hr>
            <h2>📍 Posición del botón</h2>
            <p>
                <label for="gudy_chat_posicion" style="display:block;margin-bottom:6px;">
                    Elige dónde aparece el botón del chat en el sitio:
                </label>
                <select name="gudy_chat_posicion" id="gudy_chat_posicion">
                    <option value="centro" <?php selected($gudy_posicion, 'centro'); ?>>Centro (barra inferior)</option>
                    <option value="arriba-izquierda" <?php selected($gudy_posicion, 'arriba-izquierda'); ?>>Arriba a la izquierda</option>
                    <option value="arriba-derecha" <?php selected($gudy_posicion, 'arriba-derecha'); ?>>Arriba a la derecha</option>
                    <option value="abajo-izquierda" <?php selected($gudy_posicion, 'abajo-izquierda'); ?>>Abajo a la izquierda</option>
                    <option value="abajo-derecha" <?php selected($gudy_posicion, 'abajo-derecha'); ?>>Abajo a la derecha</option>
                    <option value="flotante" <?php selected($gudy_posicion, 'flotante'); ?>>Redondo / solo ícono (abajo a la derecha)</option>
                </select>
                <br><small style="color:#666;">"Centro" es una barra a todo el ancho con el botón en el medio; abajo eliges si queda pegada al footer o fija en la pantalla. Las demás opciones fijan solo el botón a la pantalla. En todos los casos se ve igual en cualquier página o tema.</small>
            </p>
            <div id="gudy-centro-opciones" style="<?php echo esc_attr(($gudy_posicion === 'centro') ? '' : 'display:none;'); ?>margin:0 0 15px;padding:12px 14px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;">
                <p style="margin-top:0;">
                    <label for="gudy_chat_centro_modo" style="display:block;margin-bottom:6px;">
                        Comportamiento de la barra:
                    </label>
                    <select name="gudy_chat_centro_modo" id="gudy_chat_centro_modo">
                        <option value="footer" <?php selected($gudy_centro_modo, 'footer'); ?>>Pegada al footer (aparece al llegar al final de la página)</option>
                        <option value="fija" <?php selected($gudy_centro_modo, 'fija'); ?>>Fija (siempre visible en la pantalla)</option>
                    </select>
                    <br><small style="color:#666;">"Pegada al footer" deja la barra debajo del footer del tema, sin tapar nada. "Fija" la mantiene siempre a la vista y reserva espacio al final de la página.</small>
                </p>
                <p>
                    <label for="gudy_chat_centro_alto" style="display:block;margin-bottom:6px;">
                        Altura de la barra inferior (px):
                    </label>
                    <input type="number"
                           name="gudy_chat_centro_alto"
                           id="gudy_chat_centro_alto"
                           value="<?php echo esc_attr($gudy_centro_alto); ?>"
                           min="30"
                           max="120"
                           step="1"
                           style="width:90px;">
                    <br><small style="color:#666;">Entre 30 y 120. Es el alto de la barra; en modo fija es además el espacio que se reserva al final de la página. Si el tema ya tiene otra barra fija abajo (cookies, "añadir al carrito" en móvil), súbela hasta que no se pisen.</small>
                </p>
                <p style="margin-bottom:0;">
                    <label for="gudy_chat_centro_color" style="display:block;margin-bottom:6px;">
                        Color de la barra inferior:
                    </label>
                    <input type="text"
                           name="gudy_chat_centro_color"
                           id="gudy_chat_centro_color"
                           class="gudy-color-picker-centro"
                           value="<?php echo esc_attr($gudy_centro_color); ?>">
                    <br><small style="color:#666;">Si lo dejas vacío usa el mismo color del encabezado del chat. El botón es blanco, así que conviene un color que contraste con él.</small>
                </p>
            </div>
            <p>
                <label>
                    <input type="checkbox"
                           name="gudy_chat_mostrar_boton"
                           id="gudy_chat_mostrar_boton"
                           <?php checked($gudy_mostrar_boton); ?>>
                    Mostrar el botón del chat en la página del visitante
                </label>
                <br><small style="color:#666;">Si lo desmarcas, el botón deja de verse en el sitio, pero el plugin sigue funcionando por dentro. Para desactivar el chat por completo usa el interruptor de disponibilidad de la barra de admin.</small>
            </p>
            <hr>
            <h2>🎨 Color del encabezado</h2>
            <p>
                <label for="gudy_chat_color_header" style="display:block;margin-bottom:6px;">
                    Elige el color de fondo del encabezado del chat:
                </label>
                <input type="text"
                       name="gudy_chat_color_header"
                       id="gudy_chat_color_header"
                       class="gudy-color-picker"
                       value="<?php echo esc_attr($gudy_color_header); ?>"
                       data-default-color="#0056b3">
                <br><small style="color:#666;">Por defecto es azul (#0056b3). El título, el asesor y los íconos del encabezado son blancos, así que conviene elegir un color oscuro para que se sigan viendo bien.</small>
            </p>
            <hr>
            <h2>🎨 Color del botón Enviar</h2>
            <p>
                <label for="gudy_chat_color_enviar" style="display:block;margin-bottom:6px;">
                    Elige el color del botón "Enviar" (chat normal y formulario de fuera de horario):
                </label>
                <input type="text"
                       name="gudy_chat_color_enviar"
                       id="gudy_chat_color_enviar"
                       class="gudy-color-picker"
                       value="<?php echo esc_attr($gudy_color_enviar); ?>"
                       data-default-color="#0056b3">
                <br><small style="color:#666;">Por defecto es el mismo azul (#0056b3). El texto del botón es blanco, así que conviene elegir un color oscuro para que se siga viendo bien.</small>
            </p>
            <hr>
            <?php
            // Los módulos que añaden secciones propias a esta pantalla las imprimen
            // con esta acción, dentro de este mismo formulario. Sin ningún módulo, no
            // se imprime nada.
            do_action('gudy_chat_ajustes_secciones');
            ?>
            <hr>
            <button type="button"
                    id="gudy-probar-sonido"
                    class="button button-secondary">
                🔊 Probar sonido
            </button>
            <p style="margin-top:25px;">
                <input
                    type="submit"
                    name="gudy_guardar_ajustes"
                    class="button button-primary"
                    value="Guardar cambios">
            </p>
        </div>
    </form>
</div>