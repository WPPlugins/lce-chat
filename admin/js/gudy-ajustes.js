/**
 * GUDY CHAT - JS de la pantalla GUDY CHAT > Ajustes.
 *
 * Se encola con wp_enqueue_script desde admin/admin-settings.php. Los datos que
 * necesita (la URL del sonido) le llegan en window.gudyAjustesVars, que imprime
 * wp_localize_script.
 */
(function () {
  'use strict';

  var datos = window.gudyAjustesVars || {};

  // Boton "Probar sonido". Si el navegador bloquea la reproduccion, no se
  // muestra nada: basta con volver a hacer clic.
  var botonSonido = document.getElementById('gudy-probar-sonido');
  if (botonSonido && datos.sonidoUrl) {
    botonSonido.addEventListener('click', function () {
      var audio = new Audio(datos.sonidoUrl);
      var reproduccion = audio.play();
      if (reproduccion && typeof reproduccion.catch === 'function') {
        reproduccion.catch(function () {});
      }
    });
  }

  // Las opciones de la barra inferior solo se muestran cuando la
  // posicion elegida es "Centro".
  var selectorPosicion = document.getElementById('gudy_chat_posicion');
  var opcionesCentro = document.getElementById('gudy-centro-opciones');
  if (selectorPosicion && opcionesCentro) {
    selectorPosicion.addEventListener('change', function () {
      opcionesCentro.style.display = (selectorPosicion.value === 'centro') ? '' : 'none';
    });
  }

  // Selector de color de WordPress para el color de la barra inferior.
  // Clase propia (gudy-color-picker-centro) para no chocar con
  // admin/js/color-picker-header.js, que inicializa .gudy-color-picker.
  // Si wp-color-picker no estuviera disponible, el campo sigue siendo un
  // texto donde se puede escribir el color en hexadecimal (ej. #0056b3).
  function iniciarSelectorColor() {
    if (window.jQuery && window.jQuery.fn && window.jQuery.fn.wpColorPicker) {
      window.jQuery('.gudy-color-picker-centro').wpColorPicker();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciarSelectorColor);
  } else {
    iniciarSelectorColor();
  }
})();