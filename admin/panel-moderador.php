<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!current_user_can('edit_posts')) {
    wp_die(esc_html__('Acceso denegado', 'lce-chat'));
}

// Función compartida para renderizar una conversación: la usa este archivo
// (lista completa) y gudy_responder_moderador() en chat-handler.php (para
// refrescar solo una conversación por AJAX).
if (!function_exists('gudy_renderizar_conversacion_html')) {
    require_once plugin_dir_path(__FILE__) . '../includes/functions/render-conversacion.php';
}

// Filtro de HTML para imprimir (lista de etiquetas permitidas, ver gudy-kses.php).
if (!function_exists('gudy_chat_kses_etiquetas')) {
    require_once plugin_dir_path(__FILE__) . '../includes/functions/gudy-kses.php';
}

// Todo el cuerpo de este archivo vive dentro de la función
// gudy_chat_panel_moderador_mostrar(), para que las variables ($tabla, $estado,
// $busqueda, $sesiones...) sean locales y no globales sin prefijo. Al final del
// archivo se llama a la función, así que quien incluye este archivo
// (admin-menu.php) sigue funcionando igual.
if (!function_exists('gudy_chat_panel_moderador_mostrar')) {
function gudy_chat_panel_moderador_mostrar() {

global $wpdb;
$tabla = $wpdb->prefix . 'gudy_chat_mensajes';

// Filtros de la pantalla (pestaña y búsqueda). Solo se leen si llegan con un
// nonce válido (las pestañas, el buscador y el enlace "Limpiar" lo incluyen).
// Sin nonce válido se usan los valores por defecto. El estado se valida contra
// una lista fija y la búsqueda se sanea; la pantalla exige 'edit_posts' (arriba).
$estados_validos = array('todos', 'pendientes', 'respondidos', 'archivadas', 'papelera');
$estado          = 'todos';
$busqueda        = '';
$nonce_filtros   = wp_create_nonce('gudy_panel_filtros');

$nonce_recibido = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
if ($nonce_recibido !== '' && wp_verify_nonce($nonce_recibido, 'gudy_panel_filtros')) {
    if (isset($_GET['estado'])) {
        $estado_pedido = sanitize_text_field(wp_unslash($_GET['estado']));
        if (in_array($estado_pedido, $estados_validos, true)) {
            $estado = $estado_pedido;
        }
    }
    if (isset($_GET['busqueda'])) {
        $busqueda = sanitize_text_field(wp_unslash($_GET['busqueda']));
    }
}

// Las consultas de este archivo usan la tabla propia del plugin. Las partes
// variables (HAVING, búsqueda) salen de valores fijos o de prepare(). $tabla es
// siempre $wpdb->prefix + un nombre fijo; un nombre de tabla no puede ir como
// placeholder de prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

// Qué CONVERSACIONES aparecen en cada pestaña, a nivel de las columnas
// 'resuelto', 'en_papelera' y 'archivado' (no por mensaje). El hilo de mensajes
// dentro de cada conversación siempre se muestra completo.
switch ($estado) {
    case 'pendientes':
        $condicion_having = "HAVING MIN(resuelto) = 0 AND MAX(en_papelera) = 0 AND MIN(archivado) = 0";
        break;
    case 'respondidos':
        $condicion_having = "HAVING MIN(resuelto) = 1 AND MAX(en_papelera) = 0 AND MIN(archivado) = 0";
        break;
    case 'papelera':
        $condicion_having = "HAVING MIN(en_papelera) = 1";
        break;
    case 'archivadas':
        $condicion_having = "HAVING MIN(archivado) = 1 AND MAX(en_papelera) = 0";
        break;
    default:
        $condicion_having = "HAVING MAX(en_papelera) = 0 AND MIN(archivado) = 0";
        break;
}

// 'sin_responder' cuenta cuántos mensajes de esa conversación siguen sin
// respuesta: es la señal de "urgente de verdad" (badge 🆕 y orden de la lista).

if ($busqueda !== '') {
    // Búsqueda GLOBAL: ignora el filtro de pestaña y trae coincidencias de todos
    // los estados; más abajo se indica en qué pestaña real está cada resultado.
    $termino = '%' . $wpdb->esc_like($busqueda) . '%';

    $sesiones = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT m.session_id,
                    MAX(m.id) AS ultimo_id,
                    SUM(CASE WHEN m.respuesta IS NULL THEN 1 ELSE 0 END) AS sin_responder,
                    MIN(m.resuelto) AS resuelto_min,
                    MAX(m.en_papelera) AS en_papelera_max,
                    MIN(m.archivado) AS archivado_min
             FROM $tabla m
             WHERE EXISTS (
                 SELECT 1
                 FROM $tabla s
                 WHERE s.session_id = m.session_id
                   AND (
                       s.nombre_usuario LIKE %s
                       OR s.mensaje LIKE %s
                       OR s.respuesta LIKE %s
                       OR s.session_id LIKE %s
                   )
             )
             GROUP BY m.session_id
             ORDER BY sin_responder DESC, ultimo_id DESC
             LIMIT 100",
            $termino,
            $termino,
            $termino,
            $termino
        )
    );
} else {
    $sesiones = $wpdb->get_results(
        "SELECT session_id,
                MAX(id) AS ultimo_id,
                SUM(CASE WHEN respuesta IS NULL THEN 1 ELSE 0 END) AS sin_responder
         FROM $tabla
         GROUP BY session_id
         $condicion_having
         ORDER BY sin_responder DESC, ultimo_id DESC
         LIMIT 50"
    );
}

// Total real de pendientes en este momento, para no perder mensajes que lleguen
// entre la carga de la página y el primer chequeo AJAX.
$gudy_total_inicial = (int) $wpdb->get_var("SELECT COUNT(*) FROM $tabla WHERE respuesta IS NULL");

// Mensajes sin responder escondidos dentro de "Archivadas" y dentro de
// "Pendientes" (mismo criterio que las pestañas reales).
$gudy_total_archivadas_pendientes = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM $tabla WHERE respuesta IS NULL AND archivado = 1 AND en_papelera = 0"
);
$gudy_total_pendientes_badge = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM $tabla WHERE respuesta IS NULL AND en_papelera = 0 AND archivado = 0"
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

echo '<div class="wrap">';

// WordPress mueve los avisos de administración (los del plugin y los del tema)
// justo después del primer título de .wrap. Sin un <h1>, el primer título serían
// las pestañas y los avisos saldrían debajo de ellas. Este título oculto y la
// marca wp-header-end los dejan encima.
echo '<h1 class="screen-reader-text">' . esc_html__('Conversaciones', 'lce-chat') . '</h1>';
echo '<hr class="wp-header-end">';

// Pestañas
echo '<h2 class="nav-tab-wrapper">';
$estados = array(
    'todos'       => 'Todos',
    'pendientes'  => 'Pendientes',
    'respondidos' => 'Respondidos',
    'archivadas'  => '📦 Archivadas',
    'papelera'    => '🗑️ Papelera',
);

foreach ($estados as $key => $label) {
    $active = ($estado === $key) ? ' nav-tab-active' : '';

    // El link de cada pestaña lleva el nonce de filtros y conserva "busqueda" si
    // hay una activa.
    $parametros_tab = array('page' => 'gudy-chat', 'estado' => $key, '_wpnonce' => $nonce_filtros);
    if ($busqueda !== '') {
        $parametros_tab['busqueda'] = $busqueda;
    }

    // Id fijo en los links de "Pendientes" y "Archivadas" y en sus badges, para
    // que el JS actualice el número cada 5s sin recargar la pestaña.
    echo '<a href="' . esc_url(add_query_arg($parametros_tab, admin_url('admin.php'))) . '"';
    if ($key === 'archivadas') {
        echo ' id="gudy-tab-archivadas"';
    } elseif ($key === 'pendientes') {
        echo ' id="gudy-tab-pendientes"';
    }
    echo ' class="nav-tab' . esc_attr($active) . '">' . esc_html($label);

    if ($key === 'archivadas') {
        $estilo_badge = 'display:inline-block;' . ($gudy_total_archivadas_pendientes > 0 ? '' : ' display:none;') . ' background:#d63638; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:bold;';
        echo ' <span id="gudy-badge-archivadas" style="' . esc_attr($estilo_badge) . '">' . absint($gudy_total_archivadas_pendientes) . '</span>';
    } elseif ($key === 'pendientes') {
        $estilo_badge = 'display:inline-block;' . ($gudy_total_pendientes_badge > 0 ? '' : ' display:none;') . ' background:#d63638; color:#fff; border-radius:10px; padding:1px 7px; font-size:11px; font-weight:bold;';
        echo ' <span id="gudy-badge-pendientes" style="' . esc_attr($estilo_badge) . '">' . absint($gudy_total_pendientes_badge) . '</span>';
    }

    echo '</a>';
}
echo '</h2>';

// Buscador de conversaciones
echo '<form method="get" style="margin:15px 0; display:flex; align-items:center; gap:8px; max-width:720px;">';
echo '<input type="hidden" name="page" value="gudy-chat">';
echo '<input type="hidden" name="estado" value="' . esc_attr($estado) . '">';
wp_nonce_field('gudy_panel_filtros', '_wpnonce', false);
echo '<span style="font-size:18px;" aria-hidden="true">🔎</span>';
echo '<input type="search"
             name="busqueda"
             value="' . esc_attr($busqueda) . '"
             placeholder="Buscar palabra, frase o usuario... (busca en todas las pestañas)"
             style="width:360px; max-width:100%; padding:6px 10px;">';
echo '<button type="submit" class="button button-primary">Buscar</button>';
if ($busqueda !== '') {
    $url_limpiar = add_query_arg(
        array('page' => 'gudy-chat', 'estado' => $estado, '_wpnonce' => $nonce_filtros),
        admin_url('admin.php')
    );
    echo '<a href="' . esc_url($url_limpiar) . '" class="button">Limpiar</a>';
}
echo '</form>';

// "Vaciar papelera": borra PERMANENTEMENTE todo lo que está en la papelera.
// Solo aparece en esa pestaña.
if ($estado === 'papelera') {
    echo '<p><button type="button" id="gudy-vaciar-papelera" class="button" style="color:#a00;">🗑️ Vaciar papelera (borrar todo permanentemente)</button></p>';
}

// Notificaciones del navegador
echo '<button id="gudy-activar-notificaciones" class="button" style="display:none; margin:10px 0;">🔔 Activar notificaciones del navegador</button>';

// Interruptor del aviso persistente (se guarda por navegador). Queda oculto
// hasta que el JS confirma que el módulo gudy-aviso-persistente.js está cargado.
echo '<button type="button" id="gudy-toggle-aviso-persistente" class="button" style="display:none; margin:10px 0;" title="Activado: el aviso (parpadeo, banner y sonido cada 60 s) se repite hasta que abras cada chat. Desactivado: solo avisa una vez al llegar el mensaje. Se guarda por navegador."></button>';
echo '<span id="gudy-aviso-persistente-nota" style="display:none; vertical-align:top; margin:10px 0 0 8px; line-height:30px; color:#666; font-size:12px;">Se repite cada 60 s hasta que abras el chat. Necesita el navegador abierto y las notificaciones permitidas.</span>';

echo '<div id="gudy-alerta-nuevos-mensajes"
        style="display:none; margin:10px 0;width: 500px; padding:10px; background:#fff8e1; border:1px solid #ffe082; border-radius:5px;"
        role="alert" aria-live="polite">
        🔔 <strong>¡Tienes nuevos mensajes sin responder!</strong>
          </div>';

// Cartel dentro del panel cuando un visitante NUEVO (sin conversación todavía)
// está escribiendo; se ve siempre que se mire el panel, sin depender de los
// permisos de notificaciones del navegador.
echo '<div id="gudy-alerta-desconocido-escribiendo"
        style="display:none; margin:10px 0; width:500px; padding:10px; background:#e7f5ff; border:1px solid #74c0fc; border-radius:5px;"
        role="status" aria-live="polite">
        🆕 <strong id="gudy-desconocido-escribiendo-texto">Alguien nuevo está escribiendo...</strong>
      </div>';

echo '<div id="gudy-lista-conversaciones">';

$mapa_estados_label = array(
    'pendientes'  => 'Pendientes',
    'respondidos' => 'Respondidos',
    'archivadas'  => '📦 Archivadas',
    'papelera'    => '🗑️ Papelera',
);

// Con búsqueda, los resultados se separan en dos grupos: los que pertenecen a la
// pestaña actual (tarjeta completa) y los de OTRAS pestañas (resumen con link
// que conserva la búsqueda).
$sesiones_pestana_actual = array();
$sesiones_otras_pestanas = array(); // agrupadas por estado real

foreach ($sesiones as $sesion) {
    if ($busqueda === '') {
        $sesiones_pestana_actual[] = $sesion;
        continue;
    }

    // En qué pestaña vive realmente la conversación, con la misma prioridad que
    // el switch de arriba: papelera > archivada > respondida > pendiente.
    if ((int) $sesion->en_papelera_max === 1) {
        $estado_real = 'papelera';
    } elseif ((int) $sesion->archivado_min === 1) {
        $estado_real = 'archivadas';
    } elseif ((int) $sesion->resuelto_min === 1) {
        $estado_real = 'respondidos';
    } else {
        $estado_real = 'pendientes';
    }

    // "Todos" agrupa pendientes + respondidos.
    $pertenece_a_pestana_actual = ($estado === 'todos')
        ? in_array($estado_real, array('pendientes', 'respondidos'), true)
        : ($estado_real === $estado);

    if ($pertenece_a_pestana_actual) {
        $sesiones_pestana_actual[] = $sesion;
    } else {
        $sesiones_otras_pestanas[$estado_real][] = $sesion;
    }
}

if (empty($sesiones_pestana_actual) && empty($sesiones_otras_pestanas)) {
    echo $busqueda !== ''
        ? '<p>No se encontraron conversaciones para esa búsqueda.</p>'
        : '<p>No hay conversaciones disponibles en este estado.</p>';
}

// Resumen de resultados en OTRAS pestañas: agrupado por pestaña, con contador y
// link que conserva el término de búsqueda y salta a la primera coincidencia.
if (!empty($sesiones_otras_pestanas)) {
    echo '<div style="margin:0 0 15px; padding:10px 12px; background:#f0f6fc; border:1px solid #c3dbea; border-radius:5px; font-size:13px;">';
    echo '🔎 <strong>También hay resultados en otras pestañas:</strong> ';
    $es_primer_enlace = true;
    foreach ($sesiones_otras_pestanas as $estado_real => $lista) {
        $primera_sesion = $lista[0];
        $url_pestana = add_query_arg(
            array(
                'page'     => 'gudy-chat',
                'estado'   => $estado_real,
                'busqueda' => $busqueda,
                '_wpnonce' => $nonce_filtros,
            ),
            admin_url('admin.php')
        ) . '#conversacion-' . rawurlencode($primera_sesion->session_id);
        $nombre_pestana = isset($mapa_estados_label[$estado_real]) ? $mapa_estados_label[$estado_real] : ucfirst($estado_real);
        if (!$es_primer_enlace) {
            echo ' · ';
        }
        $es_primer_enlace = false;
        echo '<a href="' . esc_url($url_pestana) . '">' . esc_html($nombre_pestana . ' (' . count($lista) . ')') . '</a>';
    }
    echo '</div>';
}

// El HTML de cada conversación se imprime con wp_kses() y la lista de etiquetas
// de gudy-kses.php. Mientras dura el bucle se amplía la lista de propiedades CSS
// seguras (display, cursor...), y se restablece al terminar para no afectar a
// otros plugins.
add_filter('safe_style_css', 'gudy_chat_kses_estilos_permitidos');
foreach ($sesiones_pestana_actual as $sesion) {
    echo wp_kses(gudy_renderizar_conversacion_html($sesion->session_id), gudy_chat_kses_etiquetas());
}
remove_filter('safe_style_css', 'gudy_chat_kses_estilos_permitidos');

echo '</div>'; // cierra #gudy-lista-conversaciones
echo '</div>';

// ==================================================
// JS DEL PANEL
// ==================================================
// El script vive en admin/js/gudy-panel-conversaciones.js. Los valores que
// necesita (nonces, ajustes, URLs) van en window.gudyPanelVars.
$gudy_panel_vars = array(
    'sonidoUrl'    => GUDY_CHAT_URL . 'assets/sounds/alerta.mp3',
    'panelUrl'     => add_query_arg(
        array('page' => 'gudy-chat', 'estado' => 'pendientes', '_wpnonce' => $nonce_filtros),
        admin_url('admin.php')
    ),
    'totalInicial' => $gudy_total_inicial,
    'ajustes'      => array(
        'sonido'    => (bool) get_option('gudy_chat_sonido', 1),
        'sonidoMp3' => (bool) get_option('gudy_chat_sonido_mp3', 1),
        'parpadeo'  => (bool) get_option('gudy_chat_parpadeo', 1),
        'contador'  => (bool) get_option('gudy_chat_contador', 1),
    ),
    'nonces'       => array(
        'eliminar'             => wp_create_nonce('gudy_eliminar_mensaje'),
        'resolver'             => wp_create_nonce('gudy_resolver_conversacion'),
        'eliminarConversacion' => wp_create_nonce('gudy_eliminar_conversacion'),
        'papelera'             => wp_create_nonce('gudy_papelera'),
        'archivar'             => wp_create_nonce('gudy_archivar'),
        'escribiendo'          => wp_create_nonce('gudy_moderador_escribiendo'),
        'sondeo'               => wp_create_nonce('gudy_moderador_sondeo'),
    ),
);

$gudy_panel_js_ruta = GUDY_CHAT_PATH . 'admin/js/gudy-panel-conversaciones.js';
$gudy_panel_js_ver  = file_exists($gudy_panel_js_ruta) ? filemtime($gudy_panel_js_ruta) : '1.0';

wp_print_inline_script_tag('window.gudyPanelVars = ' . wp_json_encode($gudy_panel_vars) . ';');
wp_print_script_tag(array(
    'src' => add_query_arg('ver', $gudy_panel_js_ver, GUDY_CHAT_URL . 'admin/js/gudy-panel-conversaciones.js'),
));

// Punto de extensión: otros módulos pueden imprimir aquí su propio script,
// después del script principal.
do_action('gudy_chat_panel_scripts');

} // fin de gudy_chat_panel_moderador_mostrar()
} // fin del if (!function_exists(...))

gudy_chat_panel_moderador_mostrar();