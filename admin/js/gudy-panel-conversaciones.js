/**
 * LCE Chat - JS del panel de conversaciones.
 *
 * Lo imprime admin/panel-moderador.php con wp_print_script_tag(). Los valores que
 * necesita llegan en window.gudyPanelVars: sonidoUrl, panelUrl, totalInicial,
 * ajustes y nonces.
 *
 * El sondeo de mensajes pendientes manda un nonce (nonces.sondeo) y lo renueva si
 * caduca. Otros módulos pueden conectarse al formulario de respuesta con dos
 * funciones opcionales:
 *   - window.gudyPanelArchivoSeleccionado($form) -> File | null
 *   - window.gudyPanelSubirArchivo($form, archivo) -> promesa de jQuery
 * Si esas funciones no existen, el formulario de respuesta solo manda texto.
 */
(function ($) {
    'use strict';

    var V = window.gudyPanelVars || {};
    var ajustes = V.ajustes || {};
    var nonces = V.nonces || {};

    // Al cargar la pagina, cada panel de mensajes abre mostrando el mas
    // reciente (abajo), no el mas viejo (arriba).
    $('.gudy-chat-panel-mensajes').each(function () {
        this.scrollTop = this.scrollHeight;
    });

    const audioNotificacion = new Audio(V.sonidoUrl || '');
    const gudyEliminarNonce = nonces.eliminar || '';
    const gudyResolverNonce = nonces.resolver || '';
    const gudyEliminarConversacionNonce = nonces.eliminarConversacion || '';
    const gudyPapeleraNonce = nonces.papelera || '';
    const gudyArchivarNonce = nonces.archivar || '';
    const gudyEscribiendoNonce = nonces.escribiendo || '';
    // Nonce del sondeo. Es 'let' porque se reemplaza si caduca.
    let gudySondeoNonce = nonces.sondeo || '';
    const gudyAjusteSonido = !!ajustes.sonido;
    const gudyAjusteSonidoMp3 = !!ajustes.sonidoMp3;
    const gudyAjusteParpadeo = !!ajustes.parpadeo;
    const gudyAjusteContador = !!ajustes.contador;
    const gudyPanelUrl = V.panelUrl || '';
    let tituloOriginal = document.title;
    let intervaloParpadeo;
    let pestanaActiva = true;
    let contadorPendientes = 0;
    let hayPendientes = false;
    let ultimoTotalConocido = parseInt(V.totalInicial, 10) || 0;

    // Modulo compartido de aviso persistente por conversacion
    // (assets/js/gudy-aviso-persistente.js, encolado desde admin-notifier.php).
    // Lleva la cuenta de que conversaciones con mensajes sin responder todavia
    // no se han abierto, y mantiene el parpadeo del titulo, el banner y el
    // sonido repetido aunque se cambie de pestana o de pagina del admin. Abrir
    // una conversacion (clic o foco dentro de su tarjeta) la descuenta sola. Si
    // el modulo no carga, todo sigue funcionando como respaldo.
    const Aviso = window.GudyAvisoPersistente || null;
    if (Aviso) {
        Aviso.iniciar({
            titulo: 'Nuevo mensaje!',
            parpadeo: gudyAjusteParpadeo,
            contador: gudyAjusteContador,
            panelUrl: gudyPanelUrl,
            alRepetir: function () {
                // Devuelve una promesa true/false (¿sono el mp3?) para que el
                // modulo reclame el turno del sonido solo si realmente sono.
                const reproducido = reproducirMp3();
                // Cada repeticion (60 s) tambien vuelve a lanzar la notificacion
                // nativa si no se esta mirando el panel. El popup solo suena
                // (sonido del sistema) si el mp3 NO pudo sonar.
                reproducido.then(function (sono) { mostrarNotificacionNavegador(ultimoTotalConocido, sono); });
                return reproducido;
            }
        });
    }

    // Boton para activar/desactivar el aviso persistente (por navegador). Se
    // enlaza directo al elemento (no al document) para que, si este panel se
    // carga varias veces, el clic no se dispare repetido.
    function pintarToggleAvisoPersistente() {
        const $boton = $('#gudy-toggle-aviso-persistente');
        const $nota = $('#gudy-aviso-persistente-nota');
        if (!Aviso) { $boton.hide(); $nota.hide(); return; }
        $boton
            .text(Aviso.activado() ? '\uD83D\uDD14 Aviso persistente: activado' : '\uD83D\uDD15 Aviso persistente: desactivado')
            .show();
        $nota.css('display', 'inline-block');
    }
    pintarToggleAvisoPersistente();
    $('#gudy-toggle-aviso-persistente').on('click', function () {
        if (!Aviso) return;
        Aviso.activar(!Aviso.activado());
        pintarToggleAvisoPersistente();
    });
    // Si se cambia desde otra pestana del admin, el texto del boton se actualiza.
    window.addEventListener('storage', function (e) {
        if (e.key === 'gudyAvisoPersistenteActivo') pintarToggleAvisoPersistente();
    });

    // ============================================================
    // Capa extra: Notification API del navegador. No reemplaza alerta.mp3:
    // solo tapa el hueco de ANTES del primer clic del admin, momento en el que
    // ningun <audio> puede sonar por politica de los navegadores.
    // ============================================================
    let notificacionesPermitidas = (typeof Notification !== 'undefined' && Notification.permission === 'granted');
    let audioDesbloqueado = false;

    // Desbloqueo del audio en el primer clic o tecla de toda la pagina. Se
    // silencia (volumen 0) durante el desbloqueo para que no suene un blip real
    // si ese era el primer clic del dia (por ejemplo en un enlace de pestana).
    $(document).one('click keydown', function () {
        const volumenOriginal = audioNotificacion.volume;
        audioNotificacion.volume = 0;
        audioNotificacion.play().then(() => {
            audioNotificacion.pause();
            audioNotificacion.currentTime = 0;
            audioNotificacion.volume = volumenOriginal;
            audioDesbloqueado = true;
        }).catch(() => {
            audioNotificacion.volume = volumenOriginal;
        });
    });

    if (typeof Notification !== 'undefined' && Notification.permission === 'default') {
        $('#gudy-activar-notificaciones').show();
    }

    $(document).on('click', '#gudy-activar-notificaciones', function () {
        Notification.requestPermission().then(function (permiso) {
            notificacionesPermitidas = (permiso === 'granted');
            if (notificacionesPermitidas) {
                $('#gudy-activar-notificaciones').hide();
            }
        });
    });

    // Reproduce el mp3 y devuelve una promesa true/false (¿sono de verdad?). Si
    // suena, marca el audio como desbloqueado. Se usa para decidir si el popup
    // del sistema debe sonar: solo cuando el mp3 NO pudo sonar (asi nunca suenan
    // los dos).
    function reproducirMp3() {
        if (!gudyAjusteSonidoMp3) return Promise.resolve(false);
        audioNotificacion.currentTime = 0;
        return audioNotificacion.play()
            .then(() => { audioDesbloqueado = true; return true; })
            .catch(() => false);
    }

    // Referencia a la ultima notificacion mostrada, para cerrarla antes de
    // lanzar la siguiente (Firefox no soporta 'renotify').
    let ultimaNotificacion = null;

    function mostrarNotificacionNavegador(total, mp3Sono) {
        // Solo se omite si se esta mirando el panel en este momento.
        if (!notificacionesPermitidas || (pestanaActiva && document.hasFocus())) return;
        try { if (ultimaNotificacion) ultimaNotificacion.close(); } catch (e) {}
        const notificacion = new Notification('LCE Chat', {
            body: total > 1
                ? `Tienes ${total} mensajes sin responder`
                : 'Tienes un nuevo mensaje sin responder',
            // El popup suena con el sonido del sistema SOLO si el mp3 no pudo
            // sonar; si el mp3 sono, sale en silencio.
            silent: !gudyAjusteSonido || mp3Sono === true,
            tag: 'gudy-chat-nuevo',
            renotify: true
        });
        ultimaNotificacion = notificacion;
        notificacion.onclick = function () {
            window.focus();
            notificacion.close();
        };
    }

    // Aviso de escritorio cuando un cliente EMPIEZA a escribir (no en cada
    // sondeo mientras sigue escribiendo). No depende de audioDesbloqueado: aqui
    // no hay ningun sonido de por medio, solo importa tener permiso y que la
    // pestana no este activa.
    function mostrarNotificacionEscribiendo() {
        if (!notificacionesPermitidas || pestanaActiva) return;
        new Notification('LCE Chat', {
            body: 'Alguien está escribiendo...',
            silent: !gudyAjusteSonido
        });
    }

    document.addEventListener('visibilitychange', function () {
        pestanaActiva = !document.hidden;
        // Con el aviso persistente, volver a la pestana NO apaga el parpadeo:
        // solo se apaga al abrir las conversaciones pendientes. Sin el modulo,
        // se apaga al volver.
        if (pestanaActiva && !Aviso) detenerParpadeoTitulo();
    });

    function iniciarParpadeoTitulo() {
        // Con el modulo, el parpadeo del titulo lo maneja el. Este bloque queda
        // de respaldo.
        if (Aviso) return;

        if (!intervaloParpadeo && !pestanaActiva && hayPendientes) {
            const textoParpadeo = gudyAjusteContador
                ? `\uD83D\uDD14 (${contadorPendientes}) !!!`
                : `\uD83D\uDD14 Nuevo mensaje!!!`;
            intervaloParpadeo = setInterval(() => {
                document.title = (document.title === textoParpadeo)
                    ? tituloOriginal
                    : textoParpadeo;
            }, 1500);
        }
    }

    function detenerParpadeoTitulo() {
        clearInterval(intervaloParpadeo);
        intervaloParpadeo = null;
        document.title = tituloOriginal;
        contadorPendientes = 0;
        hayPendientes = false;
    }

    // Un nonce de WordPress caduca entre las 12 y las 24 horas y este panel se
    // deja abierto todo el dia. Si el servidor rechaza el sondeo por nonce vencido
    // ('nonce_invalido'), se pide uno nuevo y se reintenta UNA vez, para que los
    // avisos no se apaguen en silencio.
    function renovarNonceSondeo(alTerminar) {
        $.post(ajaxurl, {
            action: 'gudy_renovar_nonce_sondeo'
        }, function (respuesta) {
            if (respuesta && respuesta.success && respuesta.data && respuesta.data.nonce) {
                gudySondeoNonce = respuesta.data.nonce;
                alTerminar();
            }
        });
    }

    function verificarNuevosMensajes(esReintento) {
        $.post(ajaxurl, {
            action: 'gudy_verificar_nuevos_mensajes_pendientes',
            nonce: gudySondeoNonce,
            // Marca que este sondeo viene del panel del chat, para que cuente
            // como heartbeat de "admin en linea" (ver chat-handler.php).
            // admin-global-notifier.js NO manda esto a proposito.
            origen: 'panel'
        }, function (response) {
            if (!response.success) {
                if (response.data === 'nonce_invalido' && !esReintento) {
                    renovarNonceSondeo(function () { verificarNuevosMensajes(true); });
                }
                return;
            }

            // Badges de "Pendientes" y "Archivadas" actualizados en vivo cada 5s.
            const totalArchivadasActual = response.data.total_archivadas || 0;
            const $badgeArchivadas = $('#gudy-badge-archivadas');
            if ($badgeArchivadas.length) {
                $badgeArchivadas.text(totalArchivadasActual);
                $badgeArchivadas.toggle(totalArchivadasActual > 0);
            }

            const totalPendientesActual = response.data.total_pendientes || 0;
            const $badgePendientes = $('#gudy-badge-pendientes');
            if ($badgePendientes.length) {
                $badgePendientes.text(totalPendientesActual);
                $badgePendientes.toggle(totalPendientesActual > 0);
            }

            const totalActual = response.data.total || 0;
            const esRealmenteNuevo = ultimoTotalConocido !== null && totalActual > ultimoTotalConocido;

            // El modulo recibe la lista de conversaciones con mensajes sin
            // responder y decide cuales siguen "sin abrir".
            if (Aviso && Array.isArray(response.data.sesiones_pendientes)) {
                Aviso.sincronizar(response.data.sesiones_pendientes);
            }

            if (esRealmenteNuevo) {
                $('#gudy-alerta-nuevos-mensajes').fadeIn();

                // Primero el mp3; el popup se lanza cuando se sabe si el mp3 sono.
                const promesaMp3 = reproducirMp3();

                contadorPendientes = totalActual;
                hayPendientes = true;

                if (gudyAjusteParpadeo) {
                    iniciarParpadeoTitulo();
                }

                promesaMp3.then(function (sono) { mostrarNotificacionNavegador(totalActual, sono); });

                // Si ya estaba viendo el final de esa conversacion (cerca del
                // fondo), sigue el mensaje nuevo hasta el fondo (como
                // WhatsApp/Slack). Si habia scrolleado arriba a proposito para
                // leer algo viejo, se respeta esa posicion.
                const estadosScroll = {};
                $('.gudy-chat-panel-mensajes').each(function () {
                    const margenAlFondo = this.scrollHeight - this.scrollTop - this.clientHeight;
                    estadosScroll[this.id] = {
                        scrollTop: this.scrollTop,
                        cercaDelFondo: margenAlFondo < 40 // px de margen
                    };
                });

                // Recargar la lista de conversaciones sin refrescar toda la pagina
                $('#gudy-lista-conversaciones').load(location.href + ' #gudy-lista-conversaciones > *', function () {
                    $('.gudy-chat-panel-mensajes').each(function () {
                        const estado = estadosScroll[this.id];
                        if (!estado) return;
                        this.scrollTop = estado.cercaDelFondo ? this.scrollHeight : estado.scrollTop;
                    });
                });
            } else if (totalActual === 0) {
                $('#gudy-alerta-nuevos-mensajes').fadeOut();
                detenerParpadeoTitulo();
            }

            ultimoTotalConocido = totalActual;
        });
    }

    // Se envuelve en una funcion para no pasar argumentos al sondeo desde el temporizador.
    setInterval(function () { verificarNuevosMensajes(); }, 5000);
    // Primer chequeo inmediato al cargar el panel, asi el aviso persistente se
    // retoma al instante al entrar.
    verificarNuevosMensajes();

    // ==================================================
    // "El cliente esta escribiendo..." / "El moderador esta escribiendo..."
    // ==================================================

    // Avisa que el moderador esta escribiendo, maximo cada 2s mientras haya
    // tecleo activo en cualquier textarea de respuesta abierta.
    let ultimoAvisoEscribiendo = 0;
    // Recuerda cual conversacion tiene el foco, para avisarle "deje de escribir"
    // si cambia de ventana/app.
    let sessionEscribiendoActual = null;

    // El foco por si solo (clic en el campo, sin escribir) NO cuenta como "esta
    // escribiendo": 'focus' solo actualiza sessionEscribiendoActual y el aviso
    // real lo dispara 'input'.
    $(document).on('focus', '.gudy-chat-form textarea[name="respuesta"]', function () {
        sessionEscribiendoActual = $(this).closest('form').find('input[name="session_id"]').val();
    });

    $(document).on('input', '.gudy-chat-form textarea[name="respuesta"]', function () {
        sessionEscribiendoActual = $(this).closest('form').find('input[name="session_id"]').val();

        const ahora = Date.now();
        if (ahora - ultimoAvisoEscribiendo < 2000) return;
        ultimoAvisoEscribiendo = ahora;

        $.post(ajaxurl, {
            action: 'gudy_marcar_escribiendo',
            nonce: gudyEscribiendoNonce,
            session_id: sessionEscribiendoActual,
            rol: 'moderador'
        });
    });

    // Apaga el aviso de inmediato al perder el foco el textarea, al cambiar a
    // otra ventana/app, o al enviar la respuesta, en vez de esperar a que
    // expire solo a los 6s.
    function avisarDetenerEscribiendoModerador() {
        if (!sessionEscribiendoActual) return;
        $.post(ajaxurl, {
            action: 'gudy_detener_escribiendo',
            nonce: gudyEscribiendoNonce,
            session_id: sessionEscribiendoActual,
            rol: 'moderador'
        });
        sessionEscribiendoActual = null;
    }
    $(document).on('blur', '.gudy-chat-form textarea[name="respuesta"]', avisarDetenerEscribiendoModerador);
    $(window).on('blur', avisarDetenerEscribiendoModerador);
    $(document).on('submit', '.gudy-chat-form', avisarDetenerEscribiendoModerador);

    // Cada 3s consulta, en un solo request, que conversaciones VISIBLES tienen
    // al cliente escribiendo. Recuerda quien estaba escribiendo en el sondeo
    // anterior para distinguir "recien empezo" (dispara aviso de escritorio) de
    // "sigue escribiendo desde antes" (no lo repite cada 3s).
    let sessionesEscribiendoAnterior = new Set();

    function verificarClientesEscribiendo() {
        const sessionIds = $('.gudy-chat-conversacion').map(function () {
            return $(this).data('session-id');
        }).get();

        if (sessionIds.length === 0) return;

        $.post(ajaxurl, {
            action: 'gudy_verificar_escribiendo_clientes',
            nonce: gudyEscribiendoNonce,
            session_ids: sessionIds
        }, function (response) {
            if (!response.success) return;

            const sessionesEscribiendoAhora = new Set();

            $('.gudy-cliente-escribiendo').each(function () {
                const sessionId = $(this).data('session-id');
                const escribiendo = !!response.data[sessionId];
                $(this).toggle(escribiendo);
                if (escribiendo) {
                    sessionesEscribiendoAhora.add(sessionId);
                }
            });

            // Cualquier session_id que escriba AHORA y no estaba en el sondeo
            // anterior = recien empezo.
            let alguienEmpezoAEscribir = false;
            sessionesEscribiendoAhora.forEach(function (sessionId) {
                if (!sessionesEscribiendoAnterior.has(sessionId)) {
                    alguienEmpezoAEscribir = true;
                }
            });
            if (alguienEmpezoAEscribir) {
                mostrarNotificacionEscribiendo();
            }

            sessionesEscribiendoAnterior = sessionesEscribiendoAhora;
        });
    }

    setInterval(verificarClientesEscribiendo, 3000);

    // Avisa cuando un visitante NUEVO (sin conversacion todavia en el panel)
    // empieza a escribir. Solo en la transicion (no cada 3s mientras sigue
    // escribiendo) y solo con la pestana sin foco.
    let desconocidoEscribiendoAntes = false;

    function verificarDesconocidoEscribiendo() {
        $.post(ajaxurl, {
            action: 'gudy_verificar_desconocido_escribiendo',
            nonce: gudyEscribiendoNonce
        }, function (response) {
            if (!response.success) return;

            const cantidad = (response.data && response.data.cantidad) || 0;
            const escribiendoAhora = cantidad > 0;

            // Cartel dentro del panel: se muestra/oculta en cada sondeo, como un
            // indicador en vivo que desaparece solo si la persona deja de escribir.
            const textoCartel = cantidad > 1
                ? `${cantidad} personas nuevas están escribiendo...`
                : 'Alguien nuevo está escribiendo...';
            $('#gudy-desconocido-escribiendo-texto').text(textoCartel);
            $('#gudy-alerta-desconocido-escribiendo').toggle(escribiendoAhora);

            if (escribiendoAhora && !desconocidoEscribiendoAntes) {
                if (notificacionesPermitidas && !pestanaActiva) {
                    new Notification('LCE Chat', {
                        body: textoCartel,
                        silent: !gudyAjusteSonido
                    });
                }
            }
            desconocidoEscribiendoAntes = escribiendoAhora;
        });
    }

    setInterval(verificarDesconocidoEscribiendo, 3000);

    $(document).on('click', '.toggle-respuesta-btn', function () {
        const id = $(this).data('id');
        const $form = $('#form-respuesta-' + id);

        // Al abrir el formulario, hace scroll suave hasta el y pone el foco en
        // el textarea (antes quedaba fuera del area visible).
        $form.slideToggle(200, function () {
            if ($form.is(':visible')) {
                $form[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                $form.find('textarea[name="respuesta"]').trigger('focus');
            }
        });
    });

    $(document).on('keydown', '.gudy-chat-form textarea', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            $(this).closest('form').submit();
        }
    });

    // Intercepta el envio del formulario de respuesta y lo manda por AJAX
    // (gudy_responder_moderador). Si otro modulo conecto las funciones opcionales
    // y hay un archivo elegido, se sube PRIMERO con window.gudyPanelSubirArchivo() y
    // despues, si ademas hay texto, se manda el texto con el flujo de siempre. Si
    // solo hay archivo, no se llama a gudy_responder_moderador: alcanza con el HTML
    // que ya devuelve el endpoint de subida.
    $(document).on('submit', '.gudy-chat-form', function (e) {
        e.preventDefault();

        const $form = $(this);
        const $conversacion = $form.closest('.gudy-chat-conversacion');
        const $boton = $form.find('button[type="submit"]');
        const archivoSeleccionado = (typeof window.gudyPanelArchivoSeleccionado === 'function')
            ? window.gudyPanelArchivoSeleccionado($form)
            : null;
        const textoRespuesta = $form.find('textarea[name="respuesta"]').val().trim();

        if (!archivoSeleccionado && !textoRespuesta) {
            return; // nada para enviar
        }

        $boton.prop('disabled', true).text('Enviando...');

        function reemplazarConversacion(html) {
            const $nueva = $(html);
            $conversacion.replaceWith($nueva);

            const $nuevoPanel = $nueva.find('.gudy-chat-panel-mensajes');
            if ($nuevoPanel.length) {
                // El mensaje que se acaba de enviar es nuevo: se muestra el
                // fondo del panel para verlo.
                $nuevoPanel[0].scrollTop = $nuevoPanel[0].scrollHeight;
            }

            // Deja el formulario abierto y listo para seguir escribiendo. Al ser
            // HTML nuevo, el input de archivo ya vuelve vacio solo.
            $nueva.find('.gudy-chat-form').show();
            $nueva.find('textarea[name="respuesta"]').trigger('focus');
        }

        function subirArchivoSiHay() {
            if (!archivoSeleccionado || typeof window.gudyPanelSubirArchivo !== 'function') {
                return $.Deferred().resolve(null).promise();
            }
            return window.gudyPanelSubirArchivo($form, archivoSeleccionado);
        }

        subirArchivoSiHay()
            .done(function (respuestaArchivo) {
                if (archivoSeleccionado && (!respuestaArchivo || !respuestaArchivo.success)) {
                    alert('No se pudo enviar el archivo: ' + (respuestaArchivo && respuestaArchivo.data ? respuestaArchivo.data : ''));
                    $boton.prop('disabled', false).text('Enviar mensaje');
                    return;
                }

                if (!textoRespuesta) {
                    // Solo se mando archivo.
                    reemplazarConversacion(respuestaArchivo.data.html);
                    return;
                }

                // Hay texto (se haya mandado archivo antes o no).
                $.post(ajaxurl, $form.serialize() + '&action=gudy_responder_moderador')
                    .done(function (response) {
                        if (!response.success) {
                            alert('No se pudo enviar el mensaje.');
                            $boton.prop('disabled', false).text('Enviar mensaje');
                            return;
                        }
                        reemplazarConversacion(response.data.html);
                    })
                    .fail(function () {
                        alert('Error de conexión al enviar el mensaje.');
                        $boton.prop('disabled', false).text('Enviar mensaje');
                    });
            })
            .fail(function () {
                alert('Error de conexión al enviar el archivo.');
                $boton.prop('disabled', false).text('Enviar mensaje');
            });
    });

    // Eliminar mensaje
    $(document).on('click', '.gudy-chat-eliminar-btn', function () {
        const id = $(this).data('id');
        const $mensaje = $(this).closest('.gudy-chat-mensaje');
        if (!confirm('¿Eliminar este mensaje? Esta acción no se puede deshacer.')) return;

        $.post(ajaxurl, {
            action: 'gudy_eliminar_mensaje',
            id: id,
            nonce: gudyEliminarNonce
        }, function (response) {
            if (response.success) {
                $mensaje.fadeOut(200, function () { $(this).remove(); });
            } else {
                alert('No se pudo eliminar el mensaje.');
            }
        });
    });

    // Marcar toda la conversacion como resuelta, sin recargar la pagina.
    $(document).on('click', '.gudy-chat-resolver-btn', function () {
        const sessionId = $(this).data('session-id');
        const $conversacion = $(this).closest('.gudy-chat-conversacion');

        $.post(ajaxurl, {
            action: 'gudy_marcar_conversacion_resuelta',
            nonce: gudyResolverNonce,
            session_id: sessionId
        }, function (response) {
            if (response.success) {
                $conversacion.fadeOut(200, function () { $(this).remove(); });
            } else {
                alert('No se pudo marcar la conversación como resuelta.');
            }
        });
    });

    // Enviar la conversacion a la papelera (reversible, no borra nada todavia).
    $(document).on('click', '.gudy-chat-papelera-btn', function () {
        const sessionId = $(this).data('session-id');
        const $conversacion = $(this).closest('.gudy-chat-conversacion');

        $.post(ajaxurl, {
            action: 'gudy_enviar_a_papelera',
            nonce: gudyPapeleraNonce,
            session_id: sessionId
        }, function (response) {
            if (response.success) {
                $conversacion.fadeOut(200, function () { $(this).remove(); });
            } else {
                alert('No se pudo enviar la conversación a la papelera.');
            }
        });
    });

    // Restaurar una conversacion desde la papelera.
    $(document).on('click', '.gudy-chat-restaurar-btn', function () {
        const sessionId = $(this).data('session-id');
        const $conversacion = $(this).closest('.gudy-chat-conversacion');

        $.post(ajaxurl, {
            action: 'gudy_restaurar_de_papelera',
            nonce: gudyPapeleraNonce,
            session_id: sessionId
        }, function (response) {
            if (response.success) {
                $conversacion.fadeOut(200, function () { $(this).remove(); });
            } else {
                alert('No se pudo restaurar la conversación.');
            }
        });
    });

    // Archivar una conversacion. No pide confirmacion porque es reversible.
    $(document).on('click', '.gudy-chat-archivar-btn', function () {
        const sessionId = $(this).data('session-id');
        const $conversacion = $(this).closest('.gudy-chat-conversacion');

        $.post(ajaxurl, {
            action: 'gudy_archivar_conversacion',
            nonce: gudyArchivarNonce,
            session_id: sessionId
        }, function (response) {
            if (response.success) {
                $conversacion.fadeOut(200, function () { $(this).remove(); });
            } else {
                alert('No se pudo archivar la conversación.');
            }
        });
    });

    // Desarchivar: la conversacion vuelve a Pendientes o Respondidos segun como
    // haya quedado 'resuelto'.
    $(document).on('click', '.gudy-chat-desarchivar-btn', function () {
        const sessionId = $(this).data('session-id');
        const $conversacion = $(this).closest('.gudy-chat-conversacion');

        $.post(ajaxurl, {
            action: 'gudy_desarchivar_conversacion',
            nonce: gudyArchivarNonce,
            session_id: sessionId
        }, function (response) {
            if (response.success) {
                $conversacion.fadeOut(200, function () { $(this).remove(); });
            } else {
                alert('No se pudo desarchivar la conversación.');
            }
        });
    });

    // Vaciar la papelera: borra PERMANENTEMENTE todo lo que esta en ella de un
    // solo golpe. Doble confirmacion por ser irreversible.
    $(document).on('click', '#gudy-vaciar-papelera', function () {
        if (!confirm('¿Vaciar la papelera? Se borrarán PERMANENTEMENTE todas las conversaciones que están en ella y no se puede deshacer.')) return;
        if (!confirm('Última confirmación: esto no se puede deshacer. ¿Continuar?')) return;

        const $boton = $(this);
        $boton.prop('disabled', true).text('Vaciando...');

        $.post(ajaxurl, {
            action: 'gudy_vaciar_papelera',
            nonce: gudyPapeleraNonce
        }, function (response) {
            if (response.success) {
                $('#gudy-lista-conversaciones').empty().html('<p>La papelera está vacía.</p>');
                $boton.remove();
            } else {
                alert('No se pudo vaciar la papelera.');
                $boton.prop('disabled', false).text('\uD83D\uDDD1\uFE0F Vaciar papelera (borrar todo permanentemente)');
            }
        });
    });

    // Eliminar la conversacion COMPLETA y PERMANENTEMENTE (todos sus mensajes).
    // Solo se usa desde dentro de la papelera.
    $(document).on('click', '.gudy-chat-eliminar-conversacion-btn', function () {
        const sessionId = $(this).data('session-id');
        const $conversacion = $(this).closest('.gudy-chat-conversacion');
        if (!confirm('¿Eliminar TODA esta conversación de forma permanente? Se borrarán todos sus mensajes y no se puede deshacer.')) return;

        $.post(ajaxurl, {
            action: 'gudy_eliminar_conversacion',
            nonce: gudyEliminarConversacionNonce,
            session_id: sessionId
        }, function (response) {
            if (response.success) {
                $conversacion.fadeOut(200, function () { $(this).remove(); });
            } else {
                alert('No se pudo eliminar la conversación.');
            }
        });
    });

})(jQuery);