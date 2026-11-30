/**
 * LCE Chat — Snapshot de producto (frontend)
 *
 * Detecta en qué producto (y qué variación) está el visitante, y avisa
 * al servidor para que el admin vea esa info en el panel del chat.
 *
 * Dependencias:
 *   1) templates/chat-box.php trae el atributo data-gudy-product-id en
 *      #gudy-chat-box con el ID del producto actual (o vacío si la página no es
 *      una ficha de producto).
 *   2) includes/functions/assets.php encola este archivo y localiza el objeto
 *      `gudyChatSnapshotVars` con: { ajaxurl, nonce } (acción gudy_chat_nonce).
 *
 * Si falta alguna dependencia, este script se sale en silencio (con un aviso en
 * consola para que sea fácil de diagnosticar).
 *
 * Usa jQuery a propósito: WooCommerce dispara 'found_variation' y
 * 'reset_data' como eventos de jQuery sobre el formulario de
 * variaciones, no como eventos nativos del DOM — un listener con
 * addEventListener no los captura.
 *
 * FILTRO DE VISITANTES HUMANOS: ninguna visita (producto, categoría, carrito,
 * checkout, otras páginas) se envía al servidor hasta que gudy-chat-humano.js
 * confirma una interacción real del visitante (clic, toque, tecla, rueda o
 * varios movimientos de mouse). Los rastreadores cargan la página pero no
 * interactúan, así que no llegan a registrarse. Cada envío lleva además
 * gudy_humano=1, que el servidor puede evaluar con el filtro
 * 'gudy_chat_visita_permitida' (ver product-snapshot.php).
 */
jQuery(function ($) {
    'use strict';

    if (typeof gudyChatSnapshotVars === 'undefined' || !gudyChatSnapshotVars.ajaxurl) {
        console.warn('LCE Chat: gudyChatSnapshotVars no está definido. Snapshot de producto desactivado.');
        return;
    }

    // Sin el detector de humanos no se envía nada (falla "cerrada"):
    // preferible no registrar visitas que registrar bots.
    if (typeof window.gudyChatHumano === 'undefined') {
        console.warn('LCE Chat: falta gudy-chat-humano.js; las visitas no se registrarán.');
        return;
    }

    /**
     * Ejecuta $accion solo cuando el visitante ya mostró una interacción humana
     * real. Si ya la mostró, corre al instante.
     */
    function cuandoHumano($accion) {
        window.gudyChatHumano.cuandoHumano($accion);
    }

    // Identificador de sesión con una fuente aleatoria criptográfica (mismo
    // formato que usa gudy-chat-caja.js). Los IDs ya guardados siguen funcionando.
    function generarIdSesion() {
        var bytes = new Uint8Array(12);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(bytes);
        } else {
            for (var i = 0; i < bytes.length; i++) {
                bytes[i] = Math.floor(Math.random() * 256);
            }
        }
        return 'anon_' + Array.prototype.map.call(bytes, function (b) {
            return ('0' + b.toString(16)).slice(-2);
        }).join('');
    }

    var $chatBox = $('#gudy-chat-box');
    var productId = parseInt($chatBox.attr('data-gudy-product-id'), 10);

    // Mismo storage key que usa el chat en templates/chat-box.php, para
    // que ambos scripts terminen apuntando a la misma sesión sin
    // importar cuál se ejecute primero.
    var sessionId = localStorage.getItem('gudy_chat_id');
    if (!sessionId) {
        sessionId = generarIdSesion();
        localStorage.setItem('gudy_chat_id', sessionId);
    }

    // Si NO es ficha de producto, se hace seguimiento de por dónde está navegando
    // el visitante (carrito, checkout, categoría, etc.). Se detecta el tipo de
    // página con las clases que WordPress/WooCommerce ya agregan solas a <body>.
    if (!productId) {
        enviarUbicacionActual();
        return;
    }

    function detectarTipoPagina() {
        var clases = ' ' + document.body.className + ' ';
        if (clases.indexOf(' woocommerce-cart ') !== -1) return 'Carrito';
        if (clases.indexOf(' woocommerce-checkout ') !== -1) return 'Pagando (checkout)';
        if (clases.indexOf(' woocommerce-account ') !== -1) return 'Mi cuenta';
        if (clases.indexOf(' tax-product_cat ') !== -1) return 'Categoría de productos';
        if (clases.indexOf(' post-type-archive-product ') !== -1) return 'Tienda (todos los productos)';
        if (clases.indexOf(' search-results ') !== -1 || clases.indexOf(' search ') !== -1) return 'Resultados de búsqueda';
        if (clases.indexOf(' home ') !== -1 || clases.indexOf(' front-page ') !== -1) return 'Página de inicio';
        return 'Otra página';
    }

    // Guard anti-doble envío de la ubicación. Si el mismo URL ya reportó su
    // ubicación en esta pestaña hace menos de 10s (mismo margen que el límite del
    // servidor, GUDY_CHAT_STATS_RATE_LIMIT_TTL), no se vuelve a mandar. Cubre dos
    // casos: (1) este script ejecutándose dos veces en la misma carga de página —
    // la segunda ejecución ya encuentra la marca puesta por la primera, porque
    // sessionStorage se lee/escribe de forma síncrona; (2) recargas rápidas de la
    // misma página. sessionStorage es por pestaña, así que no interfiere con otras
    // pestañas ni con otros visitantes.
    function debeEnviarUbicacion() {
        var clave = 'gudy_ubicacion_enviada_' + window.location.href;
        var ahora = Date.now();
        try {
            var ultimo = parseInt(sessionStorage.getItem(clave), 10);
            if (ultimo && (ahora - ultimo) < 10000) {
                return false;
            }
            sessionStorage.setItem(clave, String(ahora));
        } catch (e) {
            // sessionStorage puede fallar (modo privado estricto, etc.):
            // en ese caso se envía igual.
        }
        return true;
    }

    function enviarUbicacionActual() {
        // Toda la lógica de envío espera a la interacción humana. La marca
        // anti-doble envío (debeEnviarUbicacion) se pone recién cuando de verdad
        // se va a enviar, no al cargar la página.
        cuandoHumano(function () {
            if (!debeEnviarUbicacion()) {
                return;
            }

            $.post(gudyChatSnapshotVars.ajaxurl, {
                action: 'gudy_chat_actualizar_ubicacion',
                nonce: gudyChatSnapshotVars.nonce,
                gudy_humano: 1,
                session_id: sessionId,
                tipo_pagina: detectarTipoPagina(),
                titulo: document.title,
                url: window.location.href
            }).fail(function () {
                console.warn('LCE Chat: no se pudo actualizar la ubicación del visitante.');
            });
        });
    }

    var ultimaVariacionEnviada = null;

    // Lee la talla/color/etc. directo de los selectores visibles en pantalla, en
    // vez de confiar solo en los datos internos de la variación. Necesario porque
    // cuando una variación tiene un atributo marcado como "Cualquiera" en
    // WooCommerce (para que aplique a todas las tallas con el mismo precio/stock),
    // esos datos internos NO guardan qué opción eligió el cliente — pero el
    // dropdown en pantalla sí la tiene seleccionada.
    function leerAtributosSeleccionados($formulario) {
        var seleccionados = {};

        $formulario.find('select[name^="attribute_"]').each(function () {
            var $select = $(this);
            var textoValor = $select.find('option:selected').text().trim();

            // Vacío = "Elegir una opción", todavía no ha elegido nada en este campo.
            if (!textoValor) {
                return;
            }

            var nombreAtributo = ($select.attr('name') || '').replace('attribute_', '');
            var $etiqueta = $formulario.find('label[for="' + $select.attr('id') + '"]');
            var etiqueta = $etiqueta.length ? $etiqueta.text().trim() : nombreAtributo;

            seleccionados[etiqueta] = textoValor;
        });

        return seleccionados;
    }

    function enviarSnapshot(variationId, atributosSeleccionados) {
        variationId = variationId || 0;
        atributosSeleccionados = atributosSeleccionados || {};

        // Evita reenviar el mismo estado dos veces seguidas (ej. si
        // WooCommerce dispara found_variation más de una vez para la
        // misma selección).
        var firma = variationId + '|' + JSON.stringify(atributosSeleccionados);
        if (ultimaVariacionEnviada === firma) {
            return;
        }
        ultimaVariacionEnviada = firma;

        // El envío espera a la interacción humana. Si el visitante todavía no
        // interactuó, queda en cola y sale en cuanto lo haga (en el mismo orden
        // en que se pidió).
        cuandoHumano(function () {
            $.post(gudyChatSnapshotVars.ajaxurl, {
                action: 'gudy_chat_actualizar_snapshot',
                nonce: gudyChatSnapshotVars.nonce,
                gudy_humano: 1,
                session_id: sessionId,
                product_id: productId,
                variation_id: variationId,
                atributos_texto: JSON.stringify(atributosSeleccionados)
            }).fail(function () {
                // Silencioso a propósito: si esto falla, el chat normal
                // sigue funcionando igual. No interrumpimos al visitante.
                console.warn('LCE Chat: no se pudo actualizar el snapshot del producto.');
            });
        });
    }

    // Snapshot inicial al cargar la página (sin variación seleccionada). Queda en
    // cola hasta la primera interacción humana.
    enviarSnapshot(0, {});

    // El visitante elige una combinación válida de variación.
    $(document).on('found_variation', '.variations_form', function (event, variation) {
        var atributos = leerAtributosSeleccionados($(this));
        if (variation && variation.variation_id) {
            enviarSnapshot(variation.variation_id, atributos);
        }
    });

    // También se manda mientras el visitante va eligiendo, aunque todavía no
    // complete todos los atributos (found_variation solo dispara cuando la
    // combinación completa es válida) — así el admin ve la talla apenas la elige,
    // sin esperar a que también haya elegido color.
    $(document).on('change', '.variations_form select[name^="attribute_"]', function () {
        var $formulario = $(this).closest('.variations_form');
        var atributos = leerAtributosSeleccionados($formulario);
        enviarSnapshot(ultimaVariacionEnviada ? parseInt(ultimaVariacionEnviada.split('|')[0], 10) || 0 : 0, atributos);
    });

    // El visitante limpia la selección (botón "Limpiar"/"Reset").
    $(document).on('reset_data', '.variations_form', function () {
        enviarSnapshot(0, {});
    });
});