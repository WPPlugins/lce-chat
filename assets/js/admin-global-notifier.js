/**
 * LCE Chat - Notificador global del admin.
 *
 * Corre en cualquier página de wp-admin (excepto la del propio panel de chat, ver
 * admin/admin-notifier.php) y avisa de mensajes sin responder. Los datos le llegan
 * en window.gudyNotificador (wp_localize_script).
 */
jQuery(document).ready(function ($) {
    if (typeof gudyNotificador === 'undefined') {
        return;
    }

    let ultimoTotalConocido = (typeof gudyNotificador.totalInicial !== 'undefined')
        ? parseInt(gudyNotificador.totalInicial, 10)
        : null;
    let intervaloParpadeo;
    let tituloOriginal = document.title;
    let audio = new Audio(gudyNotificador.sonido);

    // Desbloquear el audio en el primer clic del admin (política de autoplay del
    // navegador). Se silencia durante el desbloqueo para que no suene un blip real.
    let audioDesbloqueado = false;
    function desbloquearAudio() {
        if (audioDesbloqueado) return;
        const volumenOriginal = audio.volume;
        audio.volume = 0;
        audio.play()
            .then(() => {
                audio.pause();
                audio.currentTime = 0;
                audio.volume = volumenOriginal;
                audioDesbloqueado = true;
            })
            .catch(() => {
                audio.volume = volumenOriginal;
            });
    }
    $(document).one('click keydown touchstart', desbloquearAudio);

    // Módulo compartido de aviso persistente por conversación
    // (assets/js/gudy-aviso-persistente.js). El aviso no depende del foco ni de la
    // página: sigue activo en cualquier página del admin mientras haya chats con
    // mensajes sin responder que no se hayan abierto.
    const Aviso = window.GudyAvisoPersistente || null;
    if (Aviso) {
        Aviso.iniciar({
            titulo: 'Nuevo mensaje!',
            parpadeo: gudyNotificador.ajusteParpadeo == 1,
            contador: true,
            panelUrl: gudyNotificador.panelUrl || '',
            alRepetir: function () {
                // Devuelve una promesa true/false (¿sonó el mp3?) para que el módulo
                // reclame el turno del sonido solo si realmente sonó.
                const reproducido = reproducirMp3();
                // Cada repetición del aviso (60 s) también vuelve a lanzar la
                // notificación nativa del sistema si no estás mirando esta pestaña.
                // El popup solo suena (sonido del sistema) si el mp3 NO pudo sonar.
                reproducido.then(function (sono) { mostrarNotificacionNavegador(sono); });
                return reproducido;
            }
        });
    }

    // Notification API: respaldo para el hueco de antes del primer clic, en
    // cualquier página del admin.
    let notificacionesPermitidas = (typeof Notification !== 'undefined' && Notification.permission === 'granted');

    // Botón para pedir el permiso de notificaciones. Se puede ocultar con el botón de cerrar y
    // esa decisión se recuerda en este navegador, para no quedar fijo en todas las
    // páginas del admin.
    const CLAVE_AVISO_OCULTO = 'gudyNotifGlobalOculto';
    function avisoPermisosOculto() {
        try {
            return window.localStorage.getItem(CLAVE_AVISO_OCULTO) === '1';
        } catch (e) {
            return false;
        }
    }

    if (typeof Notification !== 'undefined' && Notification.permission === 'default'
        && !avisoPermisosOculto() && !$('#gudy-activar-notificaciones-global').length) {
        $('body').prepend(
            '<div id="gudy-activar-notificaciones-global" style="position:fixed; top:32px; right:10px; z-index:99999; display:flex; gap:4px;">' +
                '<button type="button" id="gudy-activar-notificaciones-global-btn" class="button">\uD83D\uDD14 Activar notificaciones LCE Chat</button>' +
                '<button type="button" id="gudy-ocultar-notificaciones-global" class="button" title="Ocultar este aviso" aria-label="Ocultar este aviso">\u2715</button>' +
            '</div>'
        );
    }

    $(document).on('click', '#gudy-activar-notificaciones-global-btn', function () {
        Notification.requestPermission().then(function (permiso) {
            notificacionesPermitidas = (permiso === 'granted');
            if (notificacionesPermitidas) {
                $('#gudy-activar-notificaciones-global').remove();
            }
        });
    });

    $(document).on('click', '#gudy-ocultar-notificaciones-global', function () {
        try {
            window.localStorage.setItem(CLAVE_AVISO_OCULTO, '1');
        } catch (e) {
            // Sin localStorage, el aviso solo se oculta hasta la próxima página.
        }
        $('#gudy-activar-notificaciones-global').remove();
    });

    // Reproduce el mp3 y devuelve una promesa true/false (¿sonó de verdad?). Si
    // suena, marca el audio como desbloqueado. Se usa para decidir si el popup del
    // sistema debe sonar: solo cuando el mp3 NO pudo sonar (así nunca suenan los dos).
    function reproducirMp3() {
        if (gudyNotificador.ajusteSonidoMp3 != 1) return Promise.resolve(false);
        audio.currentTime = 0;
        return audio.play()
            .then(() => { audioDesbloqueado = true; return true; })
            .catch(() => false);
    }

    // Referencia a la última notificación mostrada, para cerrarla antes de lanzar la
    // siguiente (Firefox no soporta 'renotify').
    let ultimaNotificacion = null;

    function mostrarNotificacionNavegador(mp3Sono) {
        // Sale siempre que no se tenga el foco (con el volumen bajo o en silencio el
        // sonido no basta).
        if (!notificacionesPermitidas || document.hasFocus()) return;
        // Con la repetición del aviso (cada 60 s) no hace falta que el popup se quede
        // pegado: se oculta solo y vuelve a salir. Antes de lanzar el siguiente se
        // cierra el anterior para que nunca se apilen.
        try { if (ultimaNotificacion) ultimaNotificacion.close(); } catch (e) {}
        const n = new Notification('LCE Chat', {
            body: 'Tienes un nuevo mensaje sin responder',
            // El popup suena con el sonido del sistema SOLO si el mp3 no pudo sonar;
            // si el mp3 sonó, sale en silencio para que nunca suenen los dos.
            silent: gudyNotificador.ajusteSonido != 1 || mp3Sono === true,
            tag: 'gudy-chat-nuevo',
            renotify: true
        });
        ultimaNotificacion = n;
        n.onclick = function () {
            window.focus();
            if (gudyNotificador.panelUrl) {
                window.location.href = gudyNotificador.panelUrl;
            }
            n.close();
        };
    }

    // El sondeo lleva un nonce (gudyNotificador.nonceSondeo). Un nonce de WordPress
    // caduca entre las 12 y las 24 horas; como este panel se deja abierto todo el
    // día, si el servidor lo rechaza ('nonce_invalido') se pide uno nuevo y se
    // reintenta UNA vez, para que los avisos no se apaguen en silencio.
    function renovarNonceSondeo(alTerminar) {
        $.post(gudyNotificador.ajaxurl, {
            action: 'gudy_renovar_nonce_sondeo'
        }, function (respuesta) {
            if (respuesta && respuesta.success && respuesta.data && respuesta.data.nonce) {
                gudyNotificador.nonceSondeo = respuesta.data.nonce;
                alTerminar();
            }
        });
    }

    function verificarMensajes(esReintento) {
        $.post(gudyNotificador.ajaxurl, {
            action: 'gudy_verificar_nuevos_mensajes_pendientes',
            nonce: gudyNotificador.nonceSondeo
        }, function (response) {
            if (!response.success) {
                if (response.data === 'nonce_invalido' && !esReintento) {
                    renovarNonceSondeo(function () { verificarMensajes(true); });
                }
                return;
            }

            const totalActual = response.data.total || 0;
            const esRealmenteNuevo = ultimoTotalConocido !== null && totalActual > ultimoTotalConocido;

            // El módulo lleva la cuenta de qué conversaciones están sin abrir y
            // mantiene el parpadeo/banner/sonido repetido en cualquier página.
            if (Aviso && Array.isArray(response.data.sesiones_pendientes)) {
                Aviso.sincronizar(response.data.sesiones_pendientes);
            }

            if (esRealmenteNuevo) {
                notificarModerador();
            } else if (totalActual === 0) {
                // Con el módulo, sincronizar() ya apaga todo cuando no hay pendientes.
                if (!Aviso) detenerParpadeo();
            }

            ultimoTotalConocido = totalActual;
        });
    }

    function notificarModerador() {
        // Primero el mp3; el popup se lanza cuando se sabe si el mp3 sonó.
        reproducirMp3().then(function (sono) { mostrarNotificacionNavegador(sono); });

        // Con el módulo compartido, el parpadeo lo maneja él (persistente). El bloque
        // de abajo queda solo como respaldo si el módulo no cargó.
        if (Aviso) return;

        if (gudyNotificador.ajusteParpadeo != 1) return;

        let visible = false;
        clearInterval(intervaloParpadeo);
        intervaloParpadeo = setInterval(() => {
            document.title = visible ? '\uD83D\uDFE2 Nuevo mensaje!' : tituloOriginal;
            visible = !visible;
        }, 1000);
    }

    function detenerParpadeo() {
        clearInterval(intervaloParpadeo);
        intervaloParpadeo = null;
        document.title = tituloOriginal;
    }

    // Al enfocar la ventana solo se apaga el parpadeo si el módulo persistente no
    // está disponible; con el módulo, el aviso sigue hasta abrir cada conversación.
    $(window).on('focus', function () {
        if (!Aviso) detenerParpadeo();
    });

    // Este script corre en CUALQUIER página de wp-admin (excepto la del propio panel
    // de chat), así que si el admin tiene varias pestañas abiertas cada una suma su
    // propio sondeo; por eso el intervalo es de 15 s y no de 5 s.
    verificarMensajes();
    setInterval(function () { verificarMensajes(); }, 15000);
});