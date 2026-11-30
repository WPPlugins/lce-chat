<?php
defined('ABSPATH') || exit;

// ============================================================
// Respuestas rápidas — capa de datos + carga de scripts
// ============================================================
// El asesor guarda frases de uso frecuente y las usa en el panel de conversaciones
// con un clic, o escribiendo "/" en el cuadro de respuesta para buscarlas.
//
// Archivos del módulo:
//  - gudy-respuestas-rapidas.php (este): datos y scripts.
//  - gudy-respuestas-rapidas-admin.php: pantalla en LCE Chat → Respuestas rápidas.
//  - admin/js/gudy-respuestas-rapidas.js: botones y atajo "/" en el panel (se
//    engancha al formulario .gudy-chat-form que ya existe). Otros módulos pueden
//    transformar el texto antes de pegarlo definiendo
//    window.gudyRespuestasRapidasGanchos.resolver (ver ese archivo).
//  - admin/js/gudy-respuestas-rapidas-admin.js: agregar/quitar filas en la pantalla
//    de ajustes.
//
// Se guardan en UNA sola opción (gudy_chat_respuestas_rapidas, sin autoload): una
// lista de ['titulo' => ..., 'texto' => ...].
// ============================================================

if (!defined('GUDY_RR_OPCION')) {
    define('GUDY_RR_OPCION', 'gudy_chat_respuestas_rapidas');
}
// Topes técnicos: evitan que la opción crezca sin control.
if (!defined('GUDY_RR_MAX')) {
    define('GUDY_RR_MAX', 50);
}
if (!defined('GUDY_RR_MAX_TITULO')) {
    define('GUDY_RR_MAX_TITULO', 40);
}
if (!defined('GUDY_RR_MAX_TEXTO')) {
    define('GUDY_RR_MAX_TEXTO', 1000);
}

// Tres respuestas de ejemplo para que la función se vea viva desde el primer día.
// Solo se usan mientras el dueño no haya guardado nada.
function gudy_rr_por_defecto() {
    return array(
        array(
            'titulo' => 'Saludo',
            'texto'  => '¡Hola! Gracias por escribirnos. ¿En qué puedo ayudarte?',
        ),
        array(
            'titulo' => 'Ya lo reviso',
            'texto'  => 'Dame un momento, ya reviso tu consulta y te respondo.',
        ),
        array(
            'titulo' => 'Gracias',
            'texto'  => 'Gracias por contactarnos. Si necesitas algo más, aquí estoy.',
        ),
    );
}

function gudy_rr_cortar($cadena, $max) {
    $cadena = (string) $cadena;
    if (function_exists('mb_substr')) {
        return mb_substr($cadena, 0, $max);
    }
    return substr($cadena, 0, $max);
}

// Devuelve la lista [ ['titulo'=>, 'texto'=>], ... ].
function gudy_rr_obtener() {
    $guardadas = get_option(GUDY_RR_OPCION, null);

    // Nunca se ha guardado nada: se muestran las de ejemplo.
    if (!is_array($guardadas)) {
        return gudy_rr_por_defecto();
    }

    $lista = array();
    foreach ($guardadas as $r) {
        if (!is_array($r)) {
            continue;
        }
        $titulo = isset($r['titulo']) ? (string) $r['titulo'] : '';
        $texto  = isset($r['texto']) ? (string) $r['texto'] : '';
        if ($titulo === '' || $texto === '') {
            continue;
        }
        $lista[] = array('titulo' => $titulo, 'texto' => $texto);
    }
    return $lista;
}

// Guarda la lista que arma la pantalla de ajustes. $datos llega YA sin barras y
// saneado campo por campo desde gudy-respuestas-rapidas-admin.php, que lee $_POST
// en un solo lugar. Aquí se vuelve a sanear cada campo, por si otra parte del
// plugin llama a esta función, pero NO se quitan las barras otra vez.
// Ignora las filas vacías y respeta los topes. Devuelve cuántas guardó.
function gudy_rr_guardar($datos) {
    $lista = array();

    if (is_array($datos)) {
        foreach ($datos as $fila) {
            if (!is_array($fila)) {
                continue;
            }
            $titulo = (isset($fila['titulo']) && is_scalar($fila['titulo'])) ? sanitize_text_field((string) $fila['titulo']) : '';
            $texto  = (isset($fila['texto']) && is_scalar($fila['texto'])) ? sanitize_textarea_field((string) $fila['texto']) : '';

            $titulo = gudy_rr_cortar(trim($titulo), GUDY_RR_MAX_TITULO);
            $texto  = gudy_rr_cortar(trim($texto), GUDY_RR_MAX_TEXTO);

            if ($titulo === '' || $texto === '') {
                continue;
            }

            $lista[] = array('titulo' => $titulo, 'texto' => $texto);

            if (count($lista) >= GUDY_RR_MAX) {
                break;
            }
        }
    }

    // autoload en false (tercer parámetro): la lista no se carga en cada página.
    update_option(GUDY_RR_OPCION, $lista, false);

    return count($lista);
}

// Scripts y estilos del panel. Solo se encolan en la pantalla de conversaciones
// (hook 'toplevel_page_gudy-chat') y para quien puede responder chats; así la lista
// de respuestas no se manda al navegador en el resto de páginas del admin. Si hace
// falta en otra pantalla, se agrega con el filtro 'gudy_rr_paginas_admin'. Si la
// página no tiene ningún formulario de respuesta, el script no hace nada.
add_action('admin_enqueue_scripts', function ($hook) {
    if (!current_user_can('edit_posts')) {
        return;
    }

    $paginas = apply_filters('gudy_rr_paginas_admin', array('toplevel_page_gudy-chat'));
    if (!in_array($hook, (array) $paginas, true)) {
        return;
    }

    $js_path = GUDY_CHAT_PATH . 'admin/js/gudy-respuestas-rapidas.js';
    $js_ver  = file_exists($js_path) ? filemtime($js_path) : '1.0';

    wp_enqueue_script('gudy-respuestas-rapidas', GUDY_CHAT_URL . 'admin/js/gudy-respuestas-rapidas.js', array('jquery'), $js_ver, true);

    // Solo viaja la lista de respuestas. Otros módulos pueden agregar sus propios
    // datos al script.
    wp_localize_script('gudy-respuestas-rapidas', 'gudyRespuestasRapidas', array(
        'respuestas' => array_values(gudy_rr_obtener()),
    ));

    // Estilos mínimos, en línea (no hace falta un archivo CSS aparte).
    wp_register_style('gudy-respuestas-rapidas', false, array(), '1.0');
    wp_enqueue_style('gudy-respuestas-rapidas');
    wp_add_inline_style(
        'gudy-respuestas-rapidas',
        '.gudy-rr-barra{margin:0 0 6px;display:flex;flex-wrap:wrap;gap:6px;align-items:center;}'
        . '.gudy-rr-etiqueta{font-size:12px;color:#50575e;}'
        . '.gudy-rr-ayuda{font-size:11px;color:#8c8f94;}'
        . '.gudy-rr-lista{border:1px solid #c3c4c7;background:#fff;border-radius:4px;margin-top:4px;max-width:100%;box-shadow:0 2px 6px rgba(0,0,0,.12);}'
        . '.gudy-rr-item{padding:6px 10px;cursor:pointer;font-size:13px;}'
        . '.gudy-rr-item span{color:#646970;}'
        . '.gudy-rr-item:hover,.gudy-rr-activo{background:#f0f6fc;}'
    );
}, 20);