/**
 * Gudy Chat — Confirmación de lectura (frontend)
 *
 * Detecta cuando el visitante tiene el chat REALMENTE ABIERTO en pantalla (no solo
 * activo en segundo plano: el chat ya hace un sondeo de fondo cada 5 s esté abierto
 * o cerrado) y avisa al servidor para marcar las respuestas del moderador como
 * leídas.
 *
 * Archivo aislado: no modifica el JS de la caja del chat. Reutiliza
 * gudyChatSnapshotVars (ajaxurl + nonce) que se localiza en
 * includes/functions/assets.php; mismo nonce, sin crear uno nuevo.
 */
jQuery(function ($) {
    'use strict';

    if (typeof gudyChatSnapshotVars === 'undefined' || !gudyChatSnapshotVars.ajaxurl) {
        return; // Mismas dependencias que gudy-chat-product-snapshot.js.
    }

    var $chatBox = $('#gudy-chat-box');
    if (!$chatBox.length) {
        return; // Esta página no tiene el chat (tema distinto, etc.).
    }

    function obtenerSessionId() {
        try {
            return localStorage.getItem('gudy_chat_id') || '';
        } catch (e) {
            return '';
        }
    }

    function marcarComoLeidoSiEstaAbierto() {
        var sessionId = obtenerSessionId();

        // Sin conversación iniciada, con la pestaña en segundo plano (no se puede
        // haber leído nada) o con el chat cerrado ahora mismo, no se hace nada.
        if (!sessionId || document.hidden || $chatBox.hasClass('gudy-chat-oculto')) {
            return;
        }

        $.post(gudyChatSnapshotVars.ajaxurl, {
            action: 'gudy_chat_marcar_respuestas_leidas',
            nonce: gudyChatSnapshotVars.nonce,
            chat_id: sessionId
        });
    }

    // Al abrir el chat (clic en el botón).
    $(document).on('click', '#gudy-chat-button', marcarComoLeidoSiEstaAbierto);

    // Y cada 5 s mientras siga abierto, por si llega una respuesta nueva justo
    // mientras el visitante ya lo tiene abierto viendo.
    setInterval(marcarComoLeidoSiEstaAbierto, 5000);
});