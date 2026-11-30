<?php
// Seguridad
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Purga automática de LiteSpeed Cache al cambiar un ajuste que altera el HTML o el
 * aspecto del botón del chat (posición, mostrar/ocultar, colores, asesores).
 *
 * Por qué existe: LiteSpeed guarda copias de cada página en el servidor. Si cambias
 * la posición del botón en Ajustes, esas copias siguen mostrando la posición
 * anterior hasta que alguien purgue a mano.
 *
 * Cómo funciona: se engancha a update_option_{opción} y add_option_{opción}, que
 * WordPress dispara justo después de guardar la opción. Así NO hace falta tocar
 * admin-settings.php: cualquier cambio en estas opciones (desde ese formulario o
 * desde otro lugar) purga la caché.
 *
 * Se usa la API oficial de LiteSpeed (do_action('litespeed_purge_all')). Si
 * LiteSpeed Cache no está activo, do_action no hace nada y no pasa nada malo.
 */

// Opciones cuyo cambio modifica lo que ve el visitante. El nombre y la foto del
// asesor se imprimen dentro del HTML de la página, así que un cambio en ellos
// también deja copias viejas en LiteSpeed. 'gudy_chat_asesores_extra' guarda un
// array (asesores adicionales).
function gudy_chat_ajustes_que_purgan_cache() {
    return array(
        'gudy_chat_posicion',
        'gudy_chat_mostrar_boton',
        'gudy_chat_color_header',
        'gudy_chat_color_enviar',
        'gudy_chat_asesor_turno',
        'gudy_chat_asesor_nombre',
        'gudy_chat_asesor_foto',
        'gudy_chat_asesores_extra',
    );
}

// Opción que YA existía en la base de datos y cambió de valor.
// Se compara como texto serializado: el formulario guarda 1/0 (enteros) y
// get_option() los devuelve como "1"/"0" (texto), y así un "1" contra un 1 no
// cuenta como cambio. maybe_serialize() deja los números y textos como están y
// convierte los arrays a texto comparable, así sirve para todos los casos.
function gudy_chat_purgar_cache_al_actualizar($old_value, $value, $option = '') {
    if ((string) maybe_serialize($old_value) === (string) maybe_serialize($value)) {
        return;
    }
    // 'litespeed_purge_all' es un hook del plugin LiteSpeed Cache (de terceros), no uno propio: no lleva el prefijo gudy_.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
    do_action('litespeed_purge_all');
}

// Opción que NO existía todavía en la base de datos y se guarda por
// primera vez (WordPress dispara add_option_* en lugar de update_option_*).
function gudy_chat_purgar_cache_al_crear($option = '', $value = '') {
    // Hook de LiteSpeed Cache (de terceros), igual que arriba.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
    do_action('litespeed_purge_all');
}

foreach (gudy_chat_ajustes_que_purgan_cache() as $gudy_chat_ajuste) {
    add_action('update_option_' . $gudy_chat_ajuste, 'gudy_chat_purgar_cache_al_actualizar', 10, 3);
    add_action('add_option_' . $gudy_chat_ajuste, 'gudy_chat_purgar_cache_al_crear', 10, 2);
}