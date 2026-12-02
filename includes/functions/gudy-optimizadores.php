<?php
/**
 * LCE CHAT — convivencia con los plugins de optimización.
 *
 * Plugins como LiteSpeed Cache, WP Rocket, Autoptimize o el Rocket Loader de
 * Cloudflare combinan, minifican, difieren o retrasan el JavaScript de la
 * página. Si lo hacen con el script de la caja del chat, o con los datos que
 * este recibe, el chat puede quedarse sin la dirección de admin-ajax.php y
 * mostrar "Error de red" al enviar un mensaje.
 *
 * Este archivo reúne lo que el plugin hace para evitarlo, sin que la persona
 * tenga que configurar nada:
 *   1. Atributos en la etiqueta <script> de la caja del chat
 *      (data-no-optimize, data-no-defer, data-no-minify, data-cfasync).
 *   2. Atributo data-no-optimize en las hojas de estilo de la caja y del
 *      botón del chat.
 *   3. Exclusiones con los filtros públicos de LiteSpeed Cache, WP Rocket y
 *      Autoptimize. Solo se AÑADEN los archivos del chat a sus listas; no se
 *      modifica ningún ajuste guardado de esos plugins.
 *
 * La protección principal no está aquí: el nonce y la dirección de AJAX
 * viajan como atributos data-gudy-ajaxurl y data-gudy-nonce de #gudy-chat-box
 * (templates/chat-box.php), que ningún optimizador de JS toca. Lo de este
 * archivo es una segunda capa.
 *
 * Se carga desde el array $gudy_chat_includes de lce-chat.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Cadenas con las que los optimizadores reconocen el JS de la caja del chat:
 * el nombre del archivo y el nombre del objeto de datos (script en línea).
 */
function gudy_optimizadores_cadenas_js() {
    return array('gudy-chat-caja.js', 'gudyChatCaja');
}

/**
 * Cadenas con las que los optimizadores reconocen las hojas de estilo del chat.
 */
function gudy_optimizadores_cadenas_css() {
    return array('gudy-chat-caja.css', 'gudy-boton-centro.css');
}

/**
 * Suma $cadenas a una lista de exclusión. Los optimizadores entregan la lista
 * como arreglo (LiteSpeed, WP Rocket) o como texto separado por comas
 * (Autoptimize). Cualquier otro tipo se devuelve sin tocar.
 */
function gudy_optimizadores_mezclar($lista, $cadenas) {
    if (is_array($lista)) {
        return array_values(array_unique(array_merge($lista, $cadenas)));
    }
    if (is_string($lista)) {
        $extra = implode(',', $cadenas);
        $lista = trim($lista);
        return ($lista === '') ? $extra : $lista . ',' . $extra;
    }
    return $lista;
}

function gudy_optimizadores_lista_js($lista) {
    return gudy_optimizadores_mezclar($lista, gudy_optimizadores_cadenas_js());
}

function gudy_optimizadores_lista_css($lista) {
    return gudy_optimizadores_mezclar($lista, gudy_optimizadores_cadenas_css());
}

// LiteSpeed Cache: excluir de minificar/combinar, de diferir/retrasar y del modo invitado.
add_filter('litespeed_optimize_js_excludes', 'gudy_optimizadores_lista_js');
add_filter('litespeed_optm_js_defer_exc', 'gudy_optimizadores_lista_js');
add_filter('litespeed_optm_gm_js_exc', 'gudy_optimizadores_lista_js');
add_filter('litespeed_optimize_css_excludes', 'gudy_optimizadores_lista_css');

// WP Rocket: excluir de minificar/combinar, de diferir y de "retrasar JS".
add_filter('rocket_exclude_js', 'gudy_optimizadores_lista_js');
add_filter('rocket_exclude_defer_js', 'gudy_optimizadores_lista_js');
add_filter('rocket_delay_js_exclusions', 'gudy_optimizadores_lista_js');
add_filter('rocket_exclude_css', 'gudy_optimizadores_lista_css');

// Autoptimize: excluir de agregar y minificar.
add_filter('autoptimize_filter_js_exclude', 'gudy_optimizadores_lista_js');
add_filter('autoptimize_filter_css_exclude', 'gudy_optimizadores_lista_css');

/**
 * Atributos en el <script> de la caja del chat, que no depende de otros
 * scripts. Los respetan LiteSpeed Cache (data-no-optimize, data-no-defer),
 * Autoptimize y similares, y el Rocket Loader de Cloudflare (data-cfasync).
 */
function gudy_optimizadores_atributos_script($etiqueta, $handle) {
    if ($handle !== 'gudy-chat-caja' || strpos($etiqueta, 'data-no-optimize') !== false) {
        return $etiqueta;
    }
    return str_replace(
        ' src=',
        ' data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" src=',
        $etiqueta
    );
}
add_filter('script_loader_tag', 'gudy_optimizadores_atributos_script', 10, 2);

/**
 * Atributo data-no-optimize en las hojas de estilo de la caja y del botón,
 * para que un CSS combinado, cargado en diferido o un CSS crítico viejo no
 * pise sus reglas de posición.
 */
function gudy_optimizadores_atributos_estilo($etiqueta, $handle) {
    if (!in_array($handle, array('gudy-chat-caja', 'gudy-boton-centro'), true) || strpos($etiqueta, 'data-no-optimize') !== false) {
        return $etiqueta;
    }
    return str_replace('<link ', '<link data-no-optimize="1" ', $etiqueta);
}
add_filter('style_loader_tag', 'gudy_optimizadores_atributos_estilo', 10, 2);