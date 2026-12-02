<?php
defined('ABSPATH') || exit;

// Este archivo es solo el HTML de la caja del chat. El CSS está en
// assets/css/gudy-chat-caja.css y el JS en includes/js/gudy-chat-caja.js; los
// dos se encolan desde includes/functions/gudy-chat-caja-assets.php. El nonce y
// la URL de AJAX le llegan al JS como atributos data-gudy-nonce y
// data-gudy-ajaxurl de #gudy-chat-box (más abajo); ningún plugin de
// optimización de JS los toca. El objeto gudyChatCaja de wp_localize_script
// queda solo como respaldo.

// Filtro de HTML para imprimir (lista de etiquetas permitidas). Si por cualquier
// motivo todavía no estuviera cargado, se carga aquí.
if (!function_exists('gudy_chat_kses_etiquetas')) {
    require_once plugin_dir_path(__FILE__) . '../includes/functions/gudy-kses.php';
}

// Si la página actual es una ficha de producto de WooCommerce, se guarda su ID
// para que includes/js/gudy-chat-product-snapshot.js lo lea desde el
// data-attribute de #gudy-chat-box. En cualquier otra página vale 0 y ese
// script no hace nada.
$gudy_producto_id = (function_exists('is_product') && is_product()) ? get_the_ID() : 0;

// Datos de conexión del chat: dirección de admin-ajax.php y nonce. Se imprimen
// como atributos del HTML para que el JS los tenga desde el primer momento, sin
// depender de un script en línea que un optimizador podría retrasar o quitar.
// NOTA (caché): con caché de páginas el nonce impreso puede estar vencido;
// includes/js/gudy-chat-estado.js lo refresca con el evento 'gudy-chat-nonce'.
$gudy_ajaxurl    = admin_url('admin-ajax.php');
$gudy_nonce_chat = wp_create_nonce('gudy_chat_nonce');

// Horario de atención — ver includes/functions/horario-atencion.php. Se calcula
// una sola vez, al cargar la página (con la hora del servidor, no la del
// navegador del visitante).
// NOTA (caché): este valor queda fijo en el HTML. Si la página la guarda
// LiteSpeed, la copia conserva el estado del momento en que se guardó. Por eso
// includes/js/gudy-chat-estado.js lo vuelve a consultar por AJAX (ver
// includes/functions/gudy-estado-horario.php) y corrige la página. Lo que se
// imprime acá es solo el estado inicial.
$gudy_en_horario = function_exists('gudy_chat_esta_en_horario') ? gudy_chat_esta_en_horario() : true;
$gudy_texto_horario = function_exists('gudy_chat_texto_horario') ? gudy_chat_texto_horario() : '';

// Fuera de horario, el formulario de contacto SOLO se muestra a quien nunca
// escribió (sin conversación previa); si ya tenía mensajes, sigue viendo el
// chat normal. El chatID vive en localStorage, que PHP no puede leer acá, así
// que se usa la cookie 'gudy_session_id' para saber si ya existe una
// conversación con al menos un mensaje guardado.
$gudy_tiene_conversacion_previa = false;
if (!empty($_COOKIE['gudy_session_id'])) {
    global $wpdb;
    $gudy_session_cookie = sanitize_text_field(wp_unslash($_COOKIE['gudy_session_id']));
    $gudy_tabla_mensajes = $wpdb->prefix . 'gudy_chat_mensajes';
    // Tabla propia del plugin; el valor va con prepare(). $gudy_tabla_mensajes es
    // $wpdb->prefix + un nombre fijo; un nombre de tabla no puede ir como
    // placeholder de prepare().
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $gudy_tiene_conversacion_previa = (bool) $wpdb->get_var(
        $wpdb->prepare("SELECT 1 FROM $gudy_tabla_mensajes WHERE session_id = %s LIMIT 1", $gudy_session_cookie)
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
}
$gudy_mostrar_formulario_fuera_horario = !$gudy_en_horario && !$gudy_tiene_conversacion_previa;

// Posición configurable del botón — LCE Chat → Ajustes. Valores posibles:
// centro (por defecto), arriba-izquierda, arriba-derecha, abajo-izquierda,
// abajo-derecha, flotante. Se guarda como clase CSS en el wrapper del botón; el
// CSS (assets/css/gudy-chat-caja.css y gudy-boton-centro.css) decide cómo
// posicionarlo.
$gudy_posicion_boton = get_option('gudy_chat_posicion', 'centro');
$gudy_clase_posicion = 'gudy-chat-pos-' . sanitize_html_class($gudy_posicion_boton, 'centro');

// Ícono/favicon del sitio (Ajustes → General → Identidad del sitio → Icono del
// sitio) para mostrarlo junto al título. Devuelve '' si el sitio no tiene uno.
// Se pide en 64px y se reduce por CSS para que se vea nítido en pantallas
// retina.
$gudy_favicon_url = function_exists('get_site_icon_url') ? get_site_icon_url(64) : '';

// Color de fondo configurable del encabezado del chat — LCE Chat → Ajustes →
// "Color del encabezado". Por defecto #0056b3. Se aplica como atributo style
// sobre #gudy-chat-header; un estilo en línea le gana en especificidad a la
// regla de fondo del CSS sin usar !important.
$gudy_color_header = get_option('gudy_chat_color_header', '#0056b3');

// Color de fondo configurable del botón "Enviar" — LCE Chat → Ajustes → "Color
// del botón Enviar". Por defecto #0056b3. Se aplica sobre los dos botones
// "Enviar" (#gudy-chat-enviar y #gudy-fuera-horario-enviar), que comparten esta
// opción para no quedar desparejos.
$gudy_color_enviar = get_option('gudy_chat_color_enviar', '#0056b3');

// Mostrar/ocultar el botón del chat de cara al visitante — LCE Chat → Ajustes
// → "Mostrar el botón del chat en la página del visitante". Es un ocultamiento
// VISUAL únicamente: no se omite nada de la caja ni del JS. Se aplica como una
// clase extra sobre el wrapper del botón (ver .gudy-chat-boton-oculto en el CSS).
$gudy_mostrar_boton = get_option('gudy_chat_mostrar_boton', 1);
$gudy_clase_boton_oculto = $gudy_mostrar_boton ? '' : ' gudy-chat-boton-oculto';
?>

<!-- Dentro del footer -->
<div id="gudy-chat-button-wrapper" class="<?php echo esc_attr(trim($gudy_clase_posicion . $gudy_clase_boton_oculto)); ?>">
  <!-- El texto "Chat" queda en su propio span para poder ocultarlo solo en la
       variante "flotante" (ver CSS), que muestra únicamente el ícono 💬 en un
       círculo. En el resto de las posiciones se ve "Chat💬". -->
  <div id="gudy-chat-button"><span id="gudy-chat-button-texto">Chat</span>💬</div>
</div>


<!-- Caja de chat forzada a la derecha -->
<div id="gudy-chat-box" class="gudy-chat-oculto gudy-chat-pos-abajo-derecha" data-gudy-product-id="<?php echo esc_attr($gudy_producto_id); ?>" data-gudy-ajaxurl="<?php echo esc_url($gudy_ajaxurl); ?>" data-gudy-nonce="<?php echo esc_attr($gudy_nonce_chat); ?>" data-gudy-en-horario="<?php echo $gudy_en_horario ? '1' : '0'; ?>" data-gudy-mostrar-form-fuera-horario="<?php echo $gudy_mostrar_formulario_fuera_horario ? '1' : '0'; ?>">
  <div id="gudy-chat-container">
    <div id="gudy-chat-header" style="background: <?php echo esc_attr($gudy_color_header); ?>;">
      <div id="gudy-chat-header-fila-titulo">
        <span id="gudy-chat-header-titulo-texto">
          <?php if ($gudy_favicon_url): ?>
          <img id="gudy-chat-favicon" src="<?php echo esc_url($gudy_favicon_url); ?>" alt="">
          <?php endif; ?>
          Soporte
        </span>
        <span class="gudy-chat-close">X</span>
      </div>
      <?php
      // Cuadrito con foto + nombre del asesor (LCE Chat → Asesor) y el badge
      // "En línea"/"Fuera de línea" a la derecha, todo en la misma fila (ver
      // includes/functions/perfil-asesor.php). Se pasa true para que arme la
      // fila combinada incluso cuando no hay nombre/foto configurados, porque el
      // badge necesita dónde vivir.
      // El contenedor se imprime SIEMPRE y se oculta con la clase
      // gudy-chat-oculto cuando no estamos en horario, así
      // includes/js/gudy-chat-estado.js puede mostrarlo u ocultarlo según el
      // estado real (consultado por AJAX) sin depender de lo que quedó en la
      // caché de páginas.
      $gudy_clase_asesor_contenedor = $gudy_en_horario ? '' : 'gudy-chat-oculto';
      echo '<div id="gudy-chat-asesor-contenedor" class="' . esc_attr($gudy_clase_asesor_contenedor) . '">';
      if (function_exists('gudy_chat_renderizar_header_asesor')) {
          echo wp_kses(gudy_chat_renderizar_header_asesor(true), gudy_chat_kses_etiquetas());
      }
      echo '</div>';
      ?>
      <!-- Horario de atención y controles de volumen comparten fila: el texto
           del horario a la izquierda y el volumen/mute a la derecha. El span del
           horario se imprime SIEMPRE (vacío si no hay texto) para que
           includes/js/gudy-chat-estado.js pueda actualizar su contenido con el
           horario real consultado por AJAX. -->
      <div id="gudy-chat-header-fila-horario">
        <span id="gudy-chat-texto-horario"><?php if ($gudy_texto_horario) { echo '🕐 ' . esc_html($gudy_texto_horario); } ?></span>
        <span id="gudy-chat-controles-audio">
          <input type="range" id="gudy-chat-volumen" min="0" max="1" step="0.01" title="Volumen">
          <span id="gudy-chat-mute-btn" title="Silenciar/Activar sonido" style="cursor:pointer;">🔊</span>
        </span>
      </div>
    </div>

    <?php
    // Los DOS bloques (chat normal y formulario de fuera de horario) se imprimen
    // siempre; el que no corresponde queda oculto con la clase
    // 'gudy-chat-oculto'. Si se imprimiera solo uno, el JS fallaría: busca los
    // elementos por ID y un addEventListener sobre null cortaría el resto del
    // script.
    $gudy_clase_normal = $gudy_mostrar_formulario_fuera_horario ? ' gudy-chat-oculto' : '';
    $gudy_clase_fuera_horario = $gudy_mostrar_formulario_fuera_horario ? '' : ' gudy-chat-oculto';
    ?>

    <!-- Fuera de horario — formulario de contacto en vez del chat normal, pero
         SOLO para quien nunca escribió antes (sin conversación previa). Todos
         los campos son opcionales, pero se exige al menos uno con contenido
         (validado en JS y de nuevo en el backend) — ver
         gudy_enviar_formulario_fuera_horario() en
         includes/functions/horario-atencion.php. -->
    <div id="gudy-chat-fuera-horario" class="<?php echo esc_attr(trim($gudy_clase_fuera_horario)); ?>">
      <p id="gudy-chat-fuera-horario-texto">Déjanos tus datos y te contactamos apenas volvamos.</p>
      <input type="text" id="gudy-fuera-horario-nombre" placeholder="Tu nombre (opcional)">
      <input type="text" id="gudy-fuera-horario-whatsapp" placeholder="Tu WhatsApp (opcional)">
      <input type="email" id="gudy-fuera-horario-correo" placeholder="Tu correo (opcional)">
      <textarea id="gudy-fuera-horario-mensaje" placeholder="Cuéntanos qué necesitas (opcional)"></textarea>
      <button type="button" id="gudy-fuera-horario-enviar" style="background: <?php echo esc_attr($gudy_color_enviar); ?>;">Enviar</button>
      <div id="gudy-fuera-horario-estado"></div>
    </div>

    <!-- Chat normal — siempre se imprime; se oculta con CSS si corresponde
         mostrar el formulario de fuera de horario en su lugar. -->
    <div id="gudy-chat-normal" class="<?php echo esc_attr(trim($gudy_clase_normal)); ?>">
    <!-- Indicador de "el asesor está escribiendo...". Se muestra según
         res.data.moderador_escribiendo, que viene de gudy_obtener_mensajes() en
         chat-handler.php. -->
    <div id="gudy-chat-escribiendo" class="gudy-chat-oculto">✍️ El asesor está escribiendo...</div>
    <div id="gudy-chat-historial" class="gudy-chat-historial-vacio">Esperando mensajes...</div>
    <input type="text" id="gudy-chat-nombre" placeholder="Tu nombre (opcional)">
    <textarea id="gudy-chat-mensaje" placeholder="Escribe tu mensaje..."></textarea>

    <?php
    // Punto de extensión: otros módulos pueden imprimir aquí una fila adicional
    // (por ejemplo, un selector de archivo). Sin ellos no se imprime nada.
    do_action('gudy_chat_caja_adjunto');
    ?>

    <button id="gudy-chat-enviar" style="background: <?php echo esc_attr($gudy_color_enviar); ?>;">Enviar</button>
    <div id="gudy-chat-estado"></div>
    </div>
  </div>
</div>

<!-- Sonido de alerta -->
<audio id="gudy-alerta-audio" src="<?php echo esc_url(plugin_dir_url(__FILE__) . '../assets/sounds/alerta.mp3'); ?>" preload="auto"></audio>