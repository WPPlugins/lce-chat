<?php
// Seguridad: evitar acceso directo
if (!defined('ABSPATH')) {
    exit;
}

// ==================================================
// GUDY CHAT — FOTO Y NOMBRE DEL ASESOR SOLO CUANDO ESTÁ EN LÍNEA
// ==================================================
// En el header del chat, la fila #gudy-chat-asesor tiene dos partes:
//   - #gudy-chat-asesor-info    → foto + nombre del asesor de turno
//   - #gudy-chat-estado-admin   → el badge "🟢 En línea" / "⚪ Fuera de línea"
// El JS de la caja del chat (includes/js/gudy-chat-caja.js) cambia la clase del
// badge en cada sondeo (gudy-chat-en-linea / gudy-chat-fuera-linea), y esa clase
// refleja el estado real.
//
// Cuando el badge dice "fuera de línea" se esconde la foto y el nombre, y el badge
// queda a la derecha. Cuando pasa a "en línea", reaparecen.
//
// Se hace por DOS vías a la vez, para que no dependa de una sola:
//   1) CSS con :has() (rápido, sin parpadeo, ya viene en la página).
//   2) Un script pequeño que vigila el badge y pone/quita el estilo. Sirve de
//      respaldo si algún optimizador de CSS (por ejemplo el de LiteSpeed) llega a
//      quitar o reescribir la regla con :has().
// Las dos se agregan a los archivos de la caja del chat con wp_add_inline_style() y
// wp_add_inline_script() (ver gudy-chat-caja-assets.php), no con etiquetas a mano.
//
// Para desactivarlo: add_filter('gudy_chat_asesor_solo_en_linea', '__return_false');

add_action('wp_enqueue_scripts', 'gudy_chat_asesor_en_linea_assets', 20);
function gudy_chat_asesor_en_linea_assets() {
    if (is_admin() || !apply_filters('gudy_chat_asesor_solo_en_linea', true)) {
        return;
    }

    if (wp_style_is('gudy-chat-caja', 'enqueued')) {
        $css = '
/* Fuera de línea: se esconde foto + nombre del asesor. */
#gudy-chat-asesor:has(#gudy-chat-estado-admin.gudy-chat-fuera-linea) #gudy-chat-asesor-info {
  display: none !important;
}
/* ...y el badge queda a la derecha, como cuando compartía fila con el asesor. */
#gudy-chat-asesor:has(#gudy-chat-estado-admin.gudy-chat-fuera-linea) {
  justify-content: flex-end;
}';
        wp_add_inline_style('gudy-chat-caja', $css);
    }

    if (wp_script_is('gudy-chat-caja', 'enqueued')) {
        $js = '(function () {
  function aplicar() {
    var badge = document.getElementById("gudy-chat-estado-admin");
    var info  = document.getElementById("gudy-chat-asesor-info");
    var fila  = document.getElementById("gudy-chat-asesor");
    if (!badge || !info) return;

    var enLinea = badge.classList.contains("gudy-chat-en-linea");

    if (!enLinea) {
      info.style.setProperty("display", "none", "important");
      if (fila) fila.style.justifyContent = "flex-end";
    } else {
      info.style.removeProperty("display");
      if (fila) fila.style.justifyContent = "";
    }
  }

  function iniciar() {
    var caja = document.getElementById("gudy-chat-box");
    if (!caja) return;

    aplicar();

    // Se vigila toda la caja del chat (no solo el badge): así sigue funcionando
    // aunque otro script vuelva a pintar el header.
    new MutationObserver(aplicar).observe(caja, {
      subtree: true,
      childList: true,
      attributes: true,
      attributeFilter: ["class"]
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", iniciar);
  } else {
    iniciar();
  }
})();';
        wp_add_inline_script('gudy-chat-caja', $js, 'after');
    }
}