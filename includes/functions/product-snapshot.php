<?php
/**
 * LCE Chat — Snapshot de producto
 *
 * Arma un "snapshot" (foto instantánea) del producto que el visitante está
 * viendo cuando abre el chat, y lo mantiene actualizado si cambia de variación
 * (talla, color, etc.) sin recargar la página. También guarda dónde está
 * navegando cuando NO es una ficha de producto (carrito, checkout, categoría...).
 *
 * Se conecta al resto del plugin así:
 *  - includes/functions/assets.php: encola includes/js/gudy-chat-product-snapshot.js
 *    y localiza 'gudyChatSnapshotVars' (ajaxurl + nonce).
 *  - admin: nonce 'gudy_chat_snapshot_admin' para leer el snapshot desde el panel
 *    del moderador (admin/js/gudy-chat-snapshot-panel.js).
 *
 * Los datos del PRODUCTO (nombre, precio, stock, categoría) se leen siempre de
 * WooCommerce por ID; del navegador del visitante solo llegan el ID, las
 * opciones elegidas, el tipo y el título de la página, y la URL, y todo eso se
 * sanea al guardarlo y se escapa al mostrarlo en el panel.
 *
 * Guardado: el estado EN VIVO va en un transient de WordPress (2 horas).
 *
 * Acciones que avisan lo que hizo el visitante (cualquier módulo puede escucharlas):
 *   - 'gudy_chat_producto_visto'            ($session_id, $product_id, $nombre)
 *   - 'gudy_chat_navegacion_vista'          ($session_id, $tipo_pagina, $titulo, $url, $carrito)
 *   - 'gudy_chat_email_checkout_capturado'  ($session_id, $email)
 *
 * Filtro que puede rechazar una visita (por ejemplo, si no parece de una persona):
 *   - 'gudy_chat_visita_permitida'          ($permitida, $senal_humano)
 */

defined('ABSPATH') || exit;

// Cuánto dura guardado un snapshot sin actividad antes de expirar.
if (!defined('GUDY_CHAT_SNAPSHOT_TTL')) {
    define('GUDY_CHAT_SNAPSHOT_TTL', 2 * HOUR_IN_SECONDS);
}

// Límite de frecuencia para registros de historial (NO afecta al snapshot en vivo
// del panel, que se actualiza siempre al instante). Los endpoints de visitas son
// públicos (wp_ajax_nopriv): sin este tope, una sesión podía inundar las tablas
// con miles de filas por minuto. Una misma sesión solo suma UN registro de
// historial cada GUDY_CHAT_STATS_RATE_LIMIT_TTL segundos.
if (!defined('GUDY_CHAT_STATS_RATE_LIMIT_TTL')) {
    define('GUDY_CHAT_STATS_RATE_LIMIT_TTL', 10); // segundos
}

/**
 * true si esta sesión puede sumar un registro nuevo de historial para este
 * $tipo, false si ya registró uno hace menos de $ttl segundos.
 */
function gudy_chat_stats_dentro_de_limite($session_id, $tipo, $ttl = null) {
    $ttl = $ttl ?: GUDY_CHAT_STATS_RATE_LIMIT_TTL;
    $clave = 'gudy_chat_stats_limite_' . $tipo . '_' . md5($session_id);
    if (get_transient($clave)) {
        return false;
    }
    set_transient($clave, 1, $ttl);
    return true;
}

/**
 * Valida un identificador de sesión ya leído y saneado (letras, números y
 * . _ : -, entre 8 y 100 caracteres). Devuelve '' si no es válido.
 * Cada endpoint verifica el nonce, lee y sanea 'session_id' en su propio código
 * y se lo pasa a esta función.
 */
function gudy_chat_snapshot_validar_session_id($session_id) {
    $session_id = (string) $session_id;
    if ($session_id === '') {
        return '';
    }
    if (function_exists('gudy_chat_session_id_valido')) {
        return gudy_chat_session_id_valido($session_id) ? $session_id : '';
    }
    return preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $session_id) ? $session_id : '';
}

/**
 * Devuelve la URL solo si es del mismo sitio; si no, ''. El panel del moderador
 * muestra esa URL como enlace, así que no se acepta una dirección externa que
 * mande el navegador del visitante.
 */
function gudy_chat_url_del_sitio($url) {
    $url = esc_url_raw((string) $url);
    if ($url === '') {
        return '';
    }
    $host       = wp_parse_url($url, PHP_URL_HOST);
    $host_sitio = wp_parse_url(home_url(), PHP_URL_HOST);
    if (!$host || !$host_sitio || strtolower($host) !== strtolower($host_sitio)) {
        return '';
    }
    return $url;
}

/**
 * ¿Hay un módulo que guarde el historial de navegación? Por defecto no; un
 * módulo puede responder true con el filtro 'gudy_chat_historial_activo'.
 */
function gudy_chat_historial_activo() {
    return (bool) apply_filters('gudy_chat_historial_activo', false);
}

/**
 * Busca el valor de un atributo específico (ej. "talla") dentro de los atributos
 * propios de una variación, en formato legible. Se compara por la ETIQUETA
 * visible del atributo (ej. "Talla"), no por su slug técnico (pa_talla,
 * pa_tallas...), así funciona sin importar cómo esté nombrado por dentro.
 *
 * @param WC_Product_Variation $variacion
 * @param array $alias_buscados Palabras a buscar dentro de la etiqueta, en minúsculas.
 * @return string Valor legible, o '' si no se encontró.
 */
function gudy_chat_extraer_atributo_variacion($variacion, array $alias_buscados) {
    if (!$variacion instanceof WC_Product_Variation) {
        return '';
    }

    foreach ($variacion->get_attributes() as $nombre_atributo => $valor) {
        if ($valor === '') {
            continue; // "Cualquiera": sin valor específico en esta variación
        }

        $es_taxonomia = taxonomy_exists($nombre_atributo);
        $etiqueta = $es_taxonomia
            ? wc_attribute_label($nombre_atributo)
            : ucfirst(str_replace(['-', '_'], ' ', $nombre_atributo));
        $etiqueta_normalizada = strtolower($etiqueta);

        $coincide = false;
        foreach ($alias_buscados as $alias) {
            if (strpos($etiqueta_normalizada, $alias) !== false) {
                $coincide = true;
                break;
            }
        }
        if (!$coincide) {
            continue;
        }

        // Atributo global (taxonomía): el valor guardado es el slug del término.
        if ($es_taxonomia) {
            $termino = get_term_by('slug', $valor, $nombre_atributo);
            if ($termino && !is_wp_error($termino)) {
                return $termino->name;
            }
        }

        // Atributo personalizado: el valor ya es el texto tal cual.
        return $valor;
    }

    return '';
}

/**
 * Arma el snapshot de un producto (y opcionalmente de una variación específica)
 * con los datos que el admin necesita ver de un vistazo.
 *
 * @param int $product_id   ID del producto (padre, si es variable).
 * @param int $variation_id ID de la variación seleccionada, o 0 si no aplica.
 * @param array $atributos_seleccionados Pares etiqueta => valor leídos de los
 *   dropdowns visibles en el navegador (ver leerAtributosSeleccionados() en
 *   gudy-chat-product-snapshot.js). Tienen prioridad sobre los datos internos de
 *   la variación porque una variación con un atributo "Cualquiera" no guarda qué
 *   opción eligió el cliente; el dropdown en pantalla sí la tiene.
 * @return array|false Array con el snapshot, o false si el producto no existe.
 */
function gudy_chat_construir_snapshot($product_id, $variation_id = 0, array $atributos_seleccionados = []) {
    $product_id = absint($product_id);
    $variation_id = absint($variation_id);

    if (!function_exists('wc_get_product') || !$product_id || get_post_type($product_id) !== 'product') {
        return false;
    }

    // Con variación seleccionada se lee precio/stock de la variación (WooCommerce
    // hace el fallback al padre cuando la variación no gestiona los suyos).
    $objetivo_id = $variation_id ?: $product_id;
    $producto = wc_get_product($objetivo_id);

    if (!$producto) {
        return false;
    }

    $producto_padre = ($variation_id) ? wc_get_product($product_id) : $producto;
    if (!$producto_padre) {
        return false;
    }

    // Talla: primero lo que mandó el navegador; si no vino nada, los datos
    // internos de la variación.
    $talla = '';
    foreach ($atributos_seleccionados as $etiqueta => $valor) {
        if (stripos($etiqueta, 'talla') !== false || stripos($etiqueta, 'size') !== false) {
            $talla = $valor;
            break;
        }
    }

    // Nombre de la variación en formato legible, con la misma prioridad.
    $variacion_texto = '';
    if (!empty($atributos_seleccionados)) {
        $partes = [];
        foreach ($atributos_seleccionados as $etiqueta => $valor) {
            $partes[] = $etiqueta . ': ' . $valor;
        }
        $variacion_texto = implode(', ', $partes);
    } elseif ($variation_id && $producto->is_type('variation')) {
        $variacion_texto = wc_get_formatted_variation($producto, true, true, false);
        if ($talla === '') {
            $talla = gudy_chat_extraer_atributo_variacion($producto, ['talla', 'size']);
        }
    }

    // SKU de la variación seleccionada; si no tiene uno propio, el del padre.
    $sku = $producto->get_sku();
    if ($sku === '') {
        $sku = $producto_padre->get_sku();
    }

    // Categorías (siempre del padre: las variaciones no tienen categoría propia).
    $categorias = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']);
    $categorias_texto = (!is_wp_error($categorias) && !empty($categorias))
        ? implode(', ', $categorias)
        : '';

    // Stock: cantidad + estado legible.
    $stock_cantidad = $producto->get_stock_quantity();
    $stock_estado_raw = $producto->get_stock_status(); // instock | outofstock | onbackorder
    $stock_estado_legible = [
        'instock'     => 'En stock',
        'outofstock'  => 'Agotado',
        'onbackorder' => 'Bajo pedido',
    ];
    $stock_estado = $stock_estado_legible[$stock_estado_raw] ?? $stock_estado_raw;

    return [
        'producto_id'      => $product_id,
        'variacion_id'     => $variation_id,
        'nombre'           => $producto_padre->get_name(),
        'variacion_texto'  => $variacion_texto,
        'talla'            => $talla,
        'sku'              => $sku,
        'precio_formateado'=> wp_strip_all_tags(wc_price($producto->get_price())),
        'precio_raw'       => $producto->get_price(),
        'stock_cantidad'   => is_null($stock_cantidad) ? null : (int) $stock_cantidad,
        'stock_estado'     => $stock_estado,
        'categoria'        => $categorias_texto,
        'url'              => get_permalink($product_id),
        // 'tipo' distingue este registro de uno de ubicación; ambos se guardan
        // bajo la MISMA clave, así que lo último que haya hecho el visitante es
        // siempre el "estado actual" que se muestra en el panel.
        'tipo'             => 'producto',
        'actualizado'      => current_time('mysql'),
    ];
}

/**
 * Lee el contenido actual del carrito de WooCommerce del visitante (funciona en
 * una petición AJAX porque WooCommerce inicializa el carrito desde su cookie).
 */
function gudy_chat_obtener_contenido_carrito() {
    if (!function_exists('WC') || !WC()->cart) {
        return ['items' => [], 'total_formateado' => ''];
    }

    $items = [];
    foreach (WC()->cart->get_cart() as $item) {
        $producto = $item['data'];
        if (!$producto) {
            continue;
        }
        $items[] = [
            'nombre'              => $producto->get_name(),
            'cantidad'            => (int) $item['quantity'],
            'subtotal_formateado' => wp_strip_all_tags(wc_price($item['line_subtotal'])),
        ];
    }

    return [
        'items'           => $items,
        'total_formateado'=> wp_strip_all_tags(WC()->cart->get_cart_total()),
    ];
}

/**
 * Arma el registro de "dónde está navegando" el visitante cuando NO está en una
 * ficha de producto. Se guarda con la misma función y bajo la misma clave que el
 * snapshot de producto.
 *
 * @param array $carrito Resultado de gudy_chat_obtener_contenido_carrito(), o []
 *   si no aplica para este tipo de página.
 */
function gudy_chat_construir_ubicacion($tipo_pagina, $titulo, $url, array $carrito = []) {
    return [
        'tipo'                     => 'navegacion',
        'tipo_pagina'              => sanitize_text_field($tipo_pagina),
        'titulo'                   => sanitize_text_field($titulo),
        'url'                      => gudy_chat_url_del_sitio($url),
        'carrito_items'            => $carrito['items'] ?? [],
        'carrito_total_formateado' => $carrito['total_formateado'] ?? '',
        'actualizado'              => current_time('mysql'),
    ];
}

/**
 * Guarda el snapshot (de producto o de ubicación) asociado a una sesión de chat.
 * NO tiene límite de frecuencia a propósito: es el estado EN VIVO que ve el
 * moderador y tiene que actualizarse siempre al instante.
 */
function gudy_chat_guardar_snapshot($session_id, array $snapshot) {
    $clave = 'gudy_chat_snapshot_' . md5($session_id);
    set_transient($clave, $snapshot, GUDY_CHAT_SNAPSHOT_TTL);
}

/**
 * Lee el snapshot guardado de una sesión, o false si no hay (o expiró).
 */
function gudy_chat_obtener_snapshot_guardado($session_id) {
    $clave = 'gudy_chat_snapshot_' . md5($session_id);
    return get_transient($clave);
}

/**
 * Endpoint AJAX (visitante): recibe product_id/variation_id/session_id, arma el
 * snapshot y lo guarda. Lo llama gudy-chat-product-snapshot.js al cargar la
 * página de producto y cada vez que cambia de variación.
 */
function gudy_chat_ajax_actualizar_snapshot() {
    // Si la página venía de caché y el nonce caducó, se responde 'nonce_invalido'
    // y el JS lo ignora.
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_nonce')) {
        wp_send_json_error('nonce_invalido');
    }

    // Filtro de visitas humanas: la señal 'gudy_humano' la manda el JS del
    // visitante (ver gudy-chat-product-snapshot.js). Cualquier módulo puede
    // rechazar la visita con el filtro 'gudy_chat_visita_permitida'.
    $senal_humano = isset($_POST['gudy_humano']) ? sanitize_text_field(wp_unslash($_POST['gudy_humano'])) : '';
    if (!apply_filters('gudy_chat_visita_permitida', true, $senal_humano)) {
        wp_send_json_error('no_humano');
    }

    if (!function_exists('wc_get_product')) {
        wp_send_json_error('sin_woocommerce');
    }

    $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
    $variation_id = isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;
    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    $session_id = gudy_chat_snapshot_validar_session_id($session_id);

    if (!$product_id || $session_id === '') {
        wp_send_json_error('datos_incompletos');
    }

    // Atributos (talla, color...) leídos de los dropdowns visibles en el
    // navegador. Máximo 10 pares, con tope de largo en cada texto. El texto JSON
    // se sanea ANTES de decodificarlo, y cada clave y cada valor se vuelve a
    // sanear abajo.
    $atributos_seleccionados = [];
    $atributos_json = isset($_POST['atributos_texto']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['atributos_texto'])), 0, 4000) : '';
    if ($atributos_json !== '') {
        $decodificado = json_decode($atributos_json, true);
        if (is_array($decodificado)) {
            foreach (array_slice($decodificado, 0, 10, true) as $etiqueta => $valor) {
                if (!is_scalar($valor)) {
                    continue;
                }
                $atributos_seleccionados[mb_substr(sanitize_text_field((string) $etiqueta), 0, 60)] = mb_substr(sanitize_text_field((string) $valor), 0, 100);
            }
        }
    }

    $snapshot = gudy_chat_construir_snapshot($product_id, $variation_id, $atributos_seleccionados);
    if ($snapshot === false) {
        wp_send_json_error('producto_no_encontrado');
    }

    gudy_chat_guardar_snapshot($session_id, $snapshot);

    // Aviso para quien guarde historial (con su propio límite de frecuencia).
    do_action('gudy_chat_producto_visto', $session_id, $product_id, $snapshot['nombre']);

    wp_send_json_success($snapshot);
}
add_action('wp_ajax_gudy_chat_actualizar_snapshot', 'gudy_chat_ajax_actualizar_snapshot');
add_action('wp_ajax_nopriv_gudy_chat_actualizar_snapshot', 'gudy_chat_ajax_actualizar_snapshot');

/**
 * Endpoint AJAX (visitante): recibe en qué tipo de página está el visitante
 * cuando NO es una ficha de producto (carrito, checkout, categoría, etc.) y lo
 * guarda como "estado actual" — ver enviarUbicacionActual() en
 * gudy-chat-product-snapshot.js.
 */
function gudy_chat_ajax_actualizar_ubicacion() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_nonce')) {
        wp_send_json_error('nonce_invalido');
    }

    // Filtro de visitas humanas (ver gudy_chat_ajax_actualizar_snapshot()).
    $senal_humano = isset($_POST['gudy_humano']) ? sanitize_text_field(wp_unslash($_POST['gudy_humano'])) : '';
    if (!apply_filters('gudy_chat_visita_permitida', true, $senal_humano)) {
        wp_send_json_error('no_humano');
    }

    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    $session_id = gudy_chat_snapshot_validar_session_id($session_id);
    $tipo_pagina = isset($_POST['tipo_pagina']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['tipo_pagina'])), 0, 100) : 'Otra página';
    $titulo = isset($_POST['titulo']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['titulo'])), 0, 255) : '';
    $url = isset($_POST['url']) ? gudy_chat_url_del_sitio(esc_url_raw(wp_unslash($_POST['url']))) : '';

    if ($session_id === '') {
        wp_send_json_error('datos_incompletos');
    }

    $es_carrito_o_checkout = in_array($tipo_pagina, ['Carrito', 'Pagando (checkout)'], true);

    // En Carrito o Checkout se agrega también qué productos tiene y cuánto va a
    // pagar.
    $carrito = [];
    if ($es_carrito_o_checkout) {
        $carrito = gudy_chat_obtener_contenido_carrito();
    }

    $ubicacion = gudy_chat_construir_ubicacion($tipo_pagina, $titulo, $url, $carrito);
    gudy_chat_guardar_snapshot($session_id, $ubicacion);

    // Aviso para quien guarde historial (con su propio límite de frecuencia).
    do_action('gudy_chat_navegacion_vista', $session_id, $tipo_pagina, $titulo, $url, $carrito);

    wp_send_json_success($ubicacion);
}
add_action('wp_ajax_gudy_chat_actualizar_ubicacion', 'gudy_chat_ajax_actualizar_ubicacion');
add_action('wp_ajax_nopriv_gudy_chat_actualizar_ubicacion', 'gudy_chat_ajax_actualizar_ubicacion');

/**
 * Endpoint AJAX (visitante): recibe el email que el visitante escribió en el campo
 * de Checkout (ANTES de confirmar el pedido). Solo lo procesa un módulo que se
 * enganche a 'gudy_chat_email_checkout_capturado'; si no hay ninguno, responde
 * éxito sin leer ni guardar nada.
 */
function gudy_chat_ajax_actualizar_email_checkout() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_nonce')) {
        wp_send_json_error('nonce_invalido');
    }

    // Sin un módulo que lo use, este dato no se guarda ni se usa.
    if (!has_action('gudy_chat_email_checkout_capturado')) {
        wp_send_json_success();
    }

    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    $session_id = gudy_chat_snapshot_validar_session_id($session_id);
    $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';

    if ($session_id === '' || $email === '' || !is_email($email)) {
        wp_send_json_error('datos_incompletos');
    }

    do_action('gudy_chat_email_checkout_capturado', $session_id, $email);

    wp_send_json_success();
}
add_action('wp_ajax_gudy_chat_actualizar_email_checkout', 'gudy_chat_ajax_actualizar_email_checkout');
add_action('wp_ajax_nopriv_gudy_chat_actualizar_email_checkout', 'gudy_chat_ajax_actualizar_email_checkout');

/**
 * Endpoint AJAX (admin): devuelve el snapshot guardado de una sesión, para
 * pintarlo en el panel del moderador.
 */
function gudy_chat_ajax_obtener_snapshot() {
    // Primero el nonce y después el permiso; si cualquiera falla, la ejecución
    // se detiene.
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_snapshot_admin')) {
        wp_send_json_error('nonce_invalido');
    }
    if (!current_user_can('edit_posts')) {
        wp_send_json_error('acceso_denegado');
    }

    $session_id = isset($_POST['session_id']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['session_id'])), 0, 100) : '';
    if ($session_id === '') {
        wp_send_json_error('datos_incompletos');
    }

    $snapshot = gudy_chat_obtener_snapshot_guardado($session_id);
    wp_send_json_success([
        'snapshot' => $snapshot ?: null,
        // HTML ya renderizado, para que el sondeo del panel
        // (admin/js/gudy-chat-snapshot-panel.js) solo lo inserte tal cual.
        'html' => $snapshot ? gudy_chat_renderizar_snapshot_html($session_id, $snapshot) : '',
    ]);
}
add_action('wp_ajax_gudy_chat_obtener_snapshot', 'gudy_chat_ajax_obtener_snapshot');

/**
 * Versión POR LOTE de gudy_chat_ajax_obtener_snapshot(): recibe un array de
 * session_ids (todas las conversaciones visibles en el panel) y devuelve el
 * snapshot renderizado de todas juntas, en vez de una petición HTTP por cada una
 * (mismo motivo que gudy_chat_ajax_obtener_estado_leido_lote() en
 * leido-mensajes.php: el impacto en CPU del hosting). Tope de 100 conversaciones.
 *
 * Devuelve: { session_id: { snapshot: {...}|null, html: '...' }, ... }
 */
function gudy_chat_ajax_obtener_snapshot_lote() {
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'gudy_chat_snapshot_admin')) {
        wp_send_json_error('nonce_invalido');
    }
    if (!current_user_can('edit_posts')) {
        wp_send_json_error('acceso_denegado');
    }

    // La matriz se sanea completa al leerla (solo valores simples, cada uno con
    // sanitize_text_field) y después se recorta a 100.
    $session_ids_raw = (isset($_POST['session_ids']) && is_array($_POST['session_ids']))
        ? array_map('sanitize_text_field', wp_unslash($_POST['session_ids']))
        : [];
    $session_ids = [];
    foreach (array_slice($session_ids_raw, 0, 100) as $valor) {
        $limpio = mb_substr($valor, 0, 100);
        if ($limpio !== '') {
            $session_ids[] = $limpio;
        }
    }

    if (empty($session_ids)) {
        wp_send_json_success([]);
    }

    $resultado = [];
    foreach ($session_ids as $session_id) {
        $snapshot = gudy_chat_obtener_snapshot_guardado($session_id);
        $resultado[$session_id] = [
            'snapshot' => $snapshot ?: null,
            'html'     => $snapshot ? gudy_chat_renderizar_snapshot_html($session_id, $snapshot) : '',
        ];
    }

    wp_send_json_success($resultado);
}
add_action('wp_ajax_gudy_chat_obtener_snapshot_lote', 'gudy_chat_ajax_obtener_snapshot_lote');

/**
 * Devuelve el HTML (ya escapado) del bloque de snapshot para pintarlo en el panel
 * del moderador, o cadena vacía si no hay snapshot guardado para esa sesión
 * (conversación sin visita registrada, o transient expirado).
 * gudy_renderizar_conversacion_html() en render-conversacion.php solo la llama
 * con un echo.
 */
function gudy_chat_renderizar_snapshot_html($session_id, $snapshot = null) {
    // Quien ya leyó el snapshot puede pasarlo para no leer el transient otra vez.
    if ($snapshot === null) {
        $snapshot = gudy_chat_obtener_snapshot_guardado($session_id);
    }
    if (!$snapshot) {
        return '';
    }

    // Si lo último que hizo el visitante fue navegar a una página que no es de
    // producto (carrito, checkout, categoría...), se muestra un bloque distinto
    // y más simple.
    if (isset($snapshot['tipo']) && $snapshot['tipo'] === 'navegacion') {
        ob_start();
        echo "<div class='gudy-chat-snapshot' style='background:#f7f9fc; border:1px solid #d5dbe3; border-radius:6px; padding:8px 10px; margin-bottom:10px; font-size:12px; line-height:1.6;'>";
        echo "<strong>📍 Está en: " . esc_html($snapshot['tipo_pagina']) . "</strong>";
        if (!empty($snapshot['titulo'])) {
            echo "<br>" . esc_html($snapshot['titulo']);
        }
        // Contenido del carrito, solo si hay productos.
        if (!empty($snapshot['carrito_items'])) {
            echo "<div style='margin-top:6px; padding-top:6px; border-top:1px dashed #d5dbe3;'>";
            echo "<strong>🛍️ " . esc_html(count($snapshot['carrito_items'])) . " producto(s) en el carrito:</strong>";
            echo "<ul style='margin:4px 0 0 18px; padding:0;'>";
            foreach ($snapshot['carrito_items'] as $item) {
                echo "<li>" . esc_html($item['nombre']) . " × " . esc_html($item['cantidad']) . " — " . esc_html($item['subtotal_formateado']) . "</li>";
            }
            echo "</ul>";
            if (!empty($snapshot['carrito_total_formateado'])) {
                echo "<div style='margin-top:4px;'><strong>💰 Total: " . esc_html($snapshot['carrito_total_formateado']) . "</strong></div>";
            }
            echo "</div>";
        }
        if (!empty($snapshot['url'])) {
            echo "<br><a href='" . esc_url($snapshot['url']) . "' target='_blank' rel='noopener'>🔗 Ver página</a>";
        }
        echo "</div>";
        return ob_get_clean();
    }

    ob_start();
    echo "<div class='gudy-chat-snapshot' style='background:#f7f9fc; border:1px solid #d5dbe3; border-radius:6px; padding:8px 10px; margin-bottom:10px; font-size:12px; line-height:1.6;'>";
    echo "<strong>🛒 " . esc_html($snapshot['nombre']) . "</strong>";
    if (!empty($snapshot['variacion_texto'])) {
        echo " — " . esc_html($snapshot['variacion_texto']);
    }
    // Talla aparte, solo si no quedó ya incluida en variacion_texto (respaldo
    // para cuando solo se pudo usar el método anterior).
    if (!empty($snapshot['talla']) && stripos($snapshot['variacion_texto'], $snapshot['talla']) === false) {
        echo " <span style='color:#555;'>(Talla: " . esc_html($snapshot['talla']) . ")</span>";
    }
    echo "<br>";
    echo "💲 " . esc_html($snapshot['precio_formateado']);
    echo " &nbsp;|&nbsp; ";
    $stock_color = ($snapshot['stock_estado'] === 'En stock') ? '#2a8f4a' : '#a00';
    echo "📦 <span style='color:" . esc_attr($stock_color) . ";'>" . esc_html($snapshot['stock_estado']);
    if ($snapshot['stock_cantidad'] !== null) {
        echo " (" . esc_html($snapshot['stock_cantidad']) . ")";
    }
    echo "</span>";
    if (!empty($snapshot['categoria'])) {
        echo " &nbsp;|&nbsp; 🏷️ " . esc_html($snapshot['categoria']);
    }
    if (!empty($snapshot['sku'])) {
        echo " &nbsp;|&nbsp; #️⃣ SKU: " . esc_html($snapshot['sku']);
    }
    echo "<br>";
    echo "<a href='" . esc_url($snapshot['url']) . "' target='_blank' rel='noopener'>🔗 Ver producto</a>";
    echo "</div>";
    return ob_get_clean();
}

/**
 * Encola el JS que revisa cada 15s si el snapshot de las conversaciones visibles
 * en el panel cambió, y actualiza solo ese bloque. La versión sale de filemtime()
 * para que el navegador y LiteSpeed pidan el archivo nuevo cuando cambia.
 *
 * La página se reconoce por el nombre del hook que WordPress entrega ($hook). La
 * pantalla principal del plugin (slug 'gudy-chat') termina siempre en
 * '_page_gudy-chat'; las demás ('..._page_gudy-chat-settings', etc.) no.
 */
function gudy_chat_snapshot_admin_enqueue_assets($hook) {
    if (!preg_match('/(^|_page_)gudy-chat$/', (string) $hook)) {
        return;
    }

    $js_path = GUDY_CHAT_PATH . 'admin/js/gudy-chat-snapshot-panel.js';
    $js_ver  = file_exists($js_path) ? filemtime($js_path) : '1.0';

    wp_enqueue_script(
        'gudy-chat-snapshot-panel',
        GUDY_CHAT_URL . 'admin/js/gudy-chat-snapshot-panel.js',
        ['jquery'],
        $js_ver,
        true
    );
    wp_localize_script('gudy-chat-snapshot-panel', 'gudyChatSnapshotAdminVars', [
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('gudy_chat_snapshot_admin'),
    ]);
}
add_action('admin_enqueue_scripts', 'gudy_chat_snapshot_admin_enqueue_assets');