/**
 * LCE Chat — Polling del snapshot y de "leído" en el panel del moderador
 *
 * Junta el session_id de TODAS las conversaciones visibles y manda UNA sola
 * petición por ciclo, para cada una de las dos cosas — ver
 * gudy_chat_ajax_obtener_snapshot_lote() en product-snapshot.php y
 * gudy_chat_ajax_obtener_estado_leido_lote() en leido-mensajes.php. Así se evitan
 * decenas de peticiones por ciclo cuando hay muchas conversaciones abiertas.
 *
 * No recarga nada del polling normal del panel (el de admin/panel-moderador.php),
 * que sigue funcionando igual.
 */
jQuery(function ($) {
    'use strict';

    if (typeof gudyChatSnapshotAdminVars === 'undefined' || !gudyChatSnapshotAdminVars.ajaxurl) {
        console.warn('LCE Chat: gudyChatSnapshotAdminVars no está definido (revisar el enqueue en product-snapshot.php).');
        return;
    }

    // Junta los session_id de todas las conversaciones visibles en
    // pantalla en este momento — se recalcula en cada ciclo, así que
    // si el moderador cambia de pestaña (Pendientes → Archivadas), el
    // próximo ciclo ya sondea las conversaciones nuevas visibles.
    function obtenerSessionIdsVisibles() {
        var ids = [];
        $('.gudy-chat-conversacion').each(function () {
            var sessionId = $(this).data('session-id');
            if (sessionId) {
                ids.push(sessionId);
            }
        });
        return ids;
    }

    function actualizarSnapshotsVisibles() {
        var sessionIds = obtenerSessionIdsVisibles();
        if (sessionIds.length === 0) {
            return;
        }

        $.post(gudyChatSnapshotAdminVars.ajaxurl, {
            action: 'gudy_chat_obtener_snapshot_lote',
            nonce: gudyChatSnapshotAdminVars.nonce,
            session_ids: sessionIds
        }).done(function (response) {
            if (!response || !response.success || !response.data) {
                return;
            }

            $.each(response.data, function (sessionId, datos) {
                var $conversacion = $('.gudy-chat-conversacion[data-session-id="' + sessionId + '"]');
                if (!$conversacion.length) {
                    return;
                }

                var html = datos.html || '';
                var $bloqueActual = $conversacion.find('.gudy-chat-snapshot');

                if (html) {
                    if ($bloqueActual.length) {
                        // Solo reemplaza si el contenido realmente cambió,
                        // para no interrumpir si el admin tiene el texto
                        // seleccionado ahí (copiar SKU, por ejemplo).
                        if ($bloqueActual.prop('outerHTML') !== html) {
                            $bloqueActual.replaceWith(html);
                        }
                    } else {
                        // No había snapshot antes (ej. el visitante entró
                        // sin haber pasado por una ficha de producto, y
                        // luego sí navegó a una) — se inserta en el mismo
                        // lugar que usa render-conversacion.php: justo
                        // antes del panel de mensajes.
                        $conversacion.find('.gudy-chat-panel-mensajes').before(html);
                    }
                } else if ($bloqueActual.length) {
                    // El snapshot expiró (2 horas de inactividad) — se quita.
                    $bloqueActual.remove();
                }
            });
        });
    }

    // Actualiza los indicadores de leído de cada respuesta sin recargar nada más de
    // la conversación — solo toca el <span> puntual de cada mensaje
    // (ver gudy_chat_renderizar_indicador_leido() en
    // includes/functions/leido-mensajes.php, que le pone
    // data-mensaje-id para poder ubicarlo aquí).
    function actualizarEstadoLeido() {
        var sessionIds = obtenerSessionIdsVisibles();
        if (sessionIds.length === 0) {
            return;
        }

        $.post(gudyChatSnapshotAdminVars.ajaxurl, {
            action: 'gudy_chat_obtener_estado_leido_lote',
            nonce: gudyChatSnapshotAdminVars.nonce,
            session_ids: sessionIds
        }).done(function (response) {
            if (!response || !response.success || !response.data) {
                return;
            }

            $.each(response.data, function (sessionId, estadoPorMensaje) {
                var $conversacion = $('.gudy-chat-conversacion[data-session-id="' + sessionId + '"]');
                if (!$conversacion.length) {
                    return;
                }

                $conversacion.find('.gudy-chat-leido-indicador').each(function () {
                    var $indicador = $(this);
                    var mensajeId = $indicador.data('mensaje-id');
                    if (mensajeId === undefined || !(mensajeId in estadoPorMensaje)) {
                        return;
                    }

                    var leido = estadoPorMensaje[mensajeId] === 1;
                    var yaMarcadoLeido = $indicador.text().indexOf('\u2713\u2713') !== -1;

                    if (leido && !yaMarcadoLeido) {
                        $indicador.text('\u2713\u2713').css('color', '#4fc3f7').attr('title', 'Leído por el cliente');
                    }
                });
            });
        });
    }

    // Cada 15 segundos, para no sobrecargar el hosting con peticiones.
    setInterval(actualizarSnapshotsVisibles, 15000);
    setInterval(actualizarEstadoLeido, 15000);
});