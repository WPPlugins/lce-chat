// Inicializa el selector de color nativo de WordPress (wp-color-picker, ya incluido
// en el core: no hace falta cargarlo aparte) sobre los campos de color de LCE Chat →
// Ajustes ("Color del encabezado" y "Color del botón Enviar"). Se encola solo en esa
// pantalla, junto con su dependencia 'wp-color-picker' — ver
// gudy_chat_enqueue_admin_assets() en admin-menu.php.
jQuery(function ($) {
  $('.gudy-color-picker').wpColorPicker();
});