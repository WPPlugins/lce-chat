<?php
defined('ABSPATH') || exit;

// ============================================================
// Filtro de HTML para imprimir (wp_kses) — lista compartida
// ============================================================
// Las funciones propias que arman HTML (gudy_chat_renderizar_header_asesor() y
// gudy_renderizar_conversacion_html()) escapan cada valor al armarlo, pero lo que
// se imprime pasa además por wp_kses() en el mismo punto del echo. wp_kses_post()
// no sirve para el panel: quita <form>, <input> y <textarea>, y borra de los
// estilos en línea propiedades como display (el formulario de respuesta se vería
// abierto de entrada).
//
// gudy_chat_kses_etiquetas() devuelve una lista propia:
//   - parte de las etiquetas que WordPress permite en una entrada (wp_kses_post);
//   - agrega form, input y textarea con los atributos que usa el panel;
//   - permite los atributos data-* (los usa el JS del panel) y style.
//
// gudy_chat_kses_estilos_permitidos() amplía la lista de propiedades CSS seguras y
// se engancha al filtro 'safe_style_css' solo mientras se imprime. Plugin Check no
// reconoce las funciones propias como funciones de escape, por eso wp_kses() va
// directamente en cada echo, con la lista de gudy_chat_kses_etiquetas() como
// segundo argumento.
//
// gudy_chat_kses() es un atajo para quien necesite el HTML ya filtrado en una
// variable.
// ============================================================

// Propiedades CSS extra que usan los estilos en línea del panel y del header.
// Se añaden a la lista segura de WordPress solo durante gudy_chat_kses().
function gudy_chat_kses_estilos_permitidos($propiedades) {
    return array_merge((array) $propiedades, array(
        'display',
        'cursor',
        'position',
        'top',
        'right',
        'bottom',
        'left',
        'z-index',
        'gap',
        'flex',
        'flex-direction',
        'flex-shrink',
        'flex-wrap',
        'align-items',
        'justify-content',
        'overflow',
        'overflow-x',
        'overflow-y',
        'text-overflow',
        'white-space',
        'vertical-align',
        'font-family',
        'font-style',
        'opacity',
        'min-width',
        'max-width',
        'max-height',
        'border-left',
        'border-radius',
        'line-height',
    ));
}

// Etiquetas y atributos permitidos. Se calcula una sola vez por petición.
function gudy_chat_kses_etiquetas() {
    static $permitidas = null;
    if ($permitidas !== null) {
        return $permitidas;
    }

    // Base: lo que WordPress permite en el contenido de una entrada (incluye div,
    // span, p, small, em, strong, a, img, ul, li, button, label, br y los
    // atributos globales class, id, style, title, role y data-*).
    $permitidas = wp_kses_allowed_html('post');

    $globales = array(
        'class'      => true,
        'id'         => true,
        'style'      => true,
        'title'      => true,
        'role'       => true,
        'hidden'     => true,
        'data-*'     => true,
        'aria-label' => true,
    );

    // El panel del moderador usa un formulario que envía el JS por AJAX.
    $permitidas['form'] = $globales + array(
        'method' => true,
        'name'   => true,
    );

    $permitidas['input'] = $globales + array(
        'type'        => true,
        'name'        => true,
        'value'       => true,
        'placeholder' => true,
        'accept'      => true,
        'checked'     => true,
        'disabled'    => true,
        'readonly'    => true,
        'required'    => true,
        'min'         => true,
        'max'         => true,
        'step'        => true,
        'maxlength'   => true,
    );

    $permitidas['textarea'] = $globales + array(
        'name'        => true,
        'rows'        => true,
        'cols'        => true,
        'placeholder' => true,
        'disabled'    => true,
        'readonly'    => true,
        'required'    => true,
        'maxlength'   => true,
    );

    // Botones: type, name, value y disabled, además de los globales.
    $botones = $globales + array(
        'type'     => true,
        'name'     => true,
        'value'    => true,
        'disabled' => true,
    );
    $permitidas['button'] = isset($permitidas['button']) && is_array($permitidas['button'])
        ? array_merge($permitidas['button'], $botones)
        : $botones;

    return $permitidas;
}

// Filtra $html con la lista de arriba y devuelve HTML listo para imprimir.
function gudy_chat_kses($html) {
    add_filter('safe_style_css', 'gudy_chat_kses_estilos_permitidos');
    $limpio = wp_kses((string) $html, gudy_chat_kses_etiquetas());
    remove_filter('safe_style_css', 'gudy_chat_kses_estilos_permitidos');
    return $limpio;
}