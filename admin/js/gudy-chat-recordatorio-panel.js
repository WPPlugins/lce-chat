/**
 * Gudy Chat — casilla "Recordatorio enviado" en Estadísticas.
 *
 * En "Carritos sin finalizar", cada carrito con autorización tiene una
 * casilla para acordarse de que ya se le envió el recordatorio. Al
 * marcarla o desmarcarla se guarda en el servidor (con fecha y hora) sin
 * recargar la página. Como el mismo carrito puede aparecer dos veces (en
 * la tabla principal y dentro de "Ver todos"), al guardar se sincronizan
 * todas las casillas de esa misma sesión.
 */
(function ($) {
    'use strict';

    if (typeof gudyChatRecordatorioVars === 'undefined') {
        return;
    }

    function casillasDeSesion(sessionId) {
        return $('.gudy-recordatorio-check').filter(function () {
            return $(this).data('session') === sessionId;
        });
    }

    $(document).on('change', '.gudy-recordatorio-check', function () {
        var $casilla = $(this);
        var sessionId = $casilla.data('session');
        var marcada = $casilla.is(':checked');

        $casilla.prop('disabled', true);

        $.post(gudyChatRecordatorioVars.ajaxurl, {
            action: 'gudy_chat_marcar_recordatorio',
            nonce: gudyChatRecordatorioVars.nonce,
            session_id: sessionId,
            enviado: marcada ? '1' : '0'
        }).done(function (resp) {
            if (resp && resp.success) {
                var $todas = casillasDeSesion(sessionId);
                $todas.prop('checked', marcada);
                $todas.each(function () {
                    $(this).closest('.gudy-recordatorio').find('.gudy-recordatorio-texto').text(resp.data.texto);
                });
            } else {
                $casilla.prop('checked', !marcada);
                window.alert('No se pudo guardar el recordatorio. Intenta de nuevo.');
            }
        }).fail(function () {
            $casilla.prop('checked', !marcada);
            window.alert('No se pudo guardar el recordatorio. Intenta de nuevo.');
        }).always(function () {
            $casilla.prop('disabled', false);
        });
    });
    // NUEVO: enlace "✉️ Escribir". Si ya se le envió un recordatorio, pide
    // confirmación (data-confirmar). Luego abre la redacción de Gmail en una
    // ventana emergente pegada al borde derecho, para que el panel de
    // Estadísticas siga visible a la izquierda. Si el navegador bloquea la
    // ventana emergente, no se cancela nada y el enlace abre pestaña nueva.
    $(document).on('click', '.gudy-escribir-correo', function (e) {
        var mensaje = $(this).attr('data-confirmar');
        if (mensaje && !window.confirm(mensaje)) {
            e.preventDefault();
            return;
        }

        var ancho = 640;
        var alto = 720;
        var izquierda = Math.max(0, (window.screenX || 0) + (window.outerWidth || window.screen.width) - ancho - 20);
        var arriba = (window.screenY || 0) + 60;
        var ventana = window.open(
            $(this).attr('href'),
            'gudyChatCorreo',
            'width=' + ancho + ',height=' + alto + ',left=' + izquierda + ',top=' + arriba + ',resizable=yes,scrollbars=yes'
        );
        if (ventana) {
            // NUEVO: se corta la relación con la ventana del admin, para que
            // lo que pase dentro de la ventana de Gmail (selector de cuenta,
            // redirecciones) no pueda navegar ni tapar el panel.
            try {
                ventana.opener = null;
            } catch (err) { /* sin acción */ }
            e.preventDefault();
            ventana.focus();
        }
    });
})(jQuery);