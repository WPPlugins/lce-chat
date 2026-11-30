/**
 * LCE Chat — Aviso persistente por conversación (módulo compartido del admin)
 *
 * Qué resuelve: un aviso de "chat nuevo" que solo dura un instante (sonido +
 * notificación + parpadeo) se apaga si el admin cambia de pestaña, enfoca la
 * ventana o navega a otra página de wp-admin, y el chat queda olvidado. Este
 * módulo mantiene el aviso hasta que se abre cada conversación.
 *
 * Cómo funciona:
 *  - El servidor entrega en cada sondeo la lista de conversaciones con mensajes
 *    sin responder: [{ s: session_id, u: id_del_último_mensaje_pendiente }].
 *  - El navegador guarda (localStorage, compartido entre pestañas) cuál fue el
 *    último mensaje "visto" de cada conversación.
 *  - Una conversación cuenta como "sin abrir" mientras su último mensaje
 *    pendiente sea más nuevo que el último visto. Si el visitante vuelve a
 *    escribir, vuelve a contar como sin abrir.
 *  - Mientras haya al menos una sin abrir: parpadeo del título, banner con el
 *    número y sonido repetido cada 60 s, en cualquier página del admin.
 *  - El sonido NO espera a los 60 s para la primera vez. Apenas se activa el
 *    aviso (por ejemplo, al abrir el escritorio con un chat sin abrir) intenta
 *    sonar de inmediato. Si el navegador lo bloquea (todavía no hubo ningún clic
 *    en la página), queda pendiente y suena en el primer clic, tecla o toque;
 *    desde ahí sigue la repetición cada 60 s.
 *  - "Abrir" una conversación = hacer clic o poner el foco dentro de su
 *    tarjeta (.gudy-chat-conversacion), tanto en el panel como en el panel
 *    flotante. Cada una se descuenta sola; el aviso se apaga al abrir la última.
 *  - "Descartar" en el banner marca todas las actuales como vistas.
 *
 * API: GudyAvisoPersistente.iniciar(opts) / sincronizar(lista) /
 *      marcarAbierta(session_id) / descartar() / activo() /
 *      activar(true|false) / activado()   (interruptor por navegador)
 */
(function (window, document) {
    'use strict';

    if (window.GudyAvisoPersistente) return;

    var CLAVE_VISTAS = 'gudyAvisoVistas';
    var CLAVE_SONIDO = 'gudyAvisoUltimoSonido';
    var CLAVE_ACTIVO = 'gudyAvisoPersistenteActivo'; // interruptor del aviso persistente (por navegador)
    var REPETIR_MS   = 60000; // el sonido se repite cada 60 s mientras haya chats sin abrir
    // Espera tras el primer clic/tecla antes de reintentar el sonido pendiente. Los
    // scripts del panel desbloquean el audio en ese mismo primer clic (lo reproducen en
    // silencio y lo pausan); si sonáramos en el mismo instante, ese desbloqueo cortaría el sonido.
    var RETRASO_GESTO_MS = 350;
    var ID_BANNER    = 'gudy-aviso-persistente';
    var ID_TEXTO     = 'gudy-aviso-persistente-texto';

    var cfg = {
        titulo: 'Nuevo mensaje!',
        parpadeo: true,
        contador: true,
        panelUrl: '',
        alRepetir: null
    };

    var tituloOriginal = document.title;
    var timerParpadeo = null;
    var timerSonido = null;
    var corriendo = false;
    var ultimaLista = null; // { session_id: ultimo_id } del último sondeo
    var sinAbrir = 0;
    var vistasMem = null;   // respaldo si localStorage no está disponible
    var activadoMem = true; // respaldo del interruptor si localStorage no está disponible
    var esperandoGesto = false; // hay un sonido pendiente esperando el primer clic/tecla

    // ---------- almacenamiento ----------
    function leerVistas() {
        var raw = null;
        try { raw = window.localStorage.getItem(CLAVE_VISTAS); } catch (e) {}
        if (raw) {
            try { return JSON.parse(raw) || {}; } catch (e2) {}
        }
        return vistasMem; // null = nunca inicializado en este navegador
    }

    function escribirVistas(obj) {
        vistasMem = obj;
        try { window.localStorage.setItem(CLAVE_VISTAS, JSON.stringify(obj)); } catch (e) {}
    }

    // ---------- interruptor: aviso persistente activado / desactivado ----------
    // Por defecto está ACTIVADO. Desactivarlo apaga solo la parte persistente (parpadeo,
    // banner y sonido/notificación repetidos); los avisos puntuales de cada mensaje nuevo
    // (sonido y popup al llegar) siguen funcionando igual. Se guarda por navegador.
    function estaActivado() {
        try {
            var v = window.localStorage.getItem(CLAVE_ACTIVO);
            if (v !== null) return v !== '0';
        } catch (e) {}
        return activadoMem;
    }

    function activar(valor) {
        activadoMem = !!valor;
        try { window.localStorage.setItem(CLAVE_ACTIVO, valor ? '1' : '0'); } catch (e) {}
        recalcular();
    }

    // ---------- interfaz ----------
    function tituloAviso() {
        return '\uD83D\uDD14 ' + (cfg.contador ? '(' + sinAbrir + ') ' : '') + cfg.titulo;
    }

    function textoBanner() {
        return sinAbrir === 1
            ? '\uD83D\uDD14 Tienes 1 chat sin abrir'
            : '\uD83D\uDD14 Tienes ' + sinAbrir + ' chats sin abrir';
    }

    function mostrarBanner() {
        var existente = document.getElementById(ID_BANNER);
        if (existente) {
            var t = document.getElementById(ID_TEXTO);
            if (t) t.textContent = textoBanner();
            return;
        }
        if (!document.body) return;

        var caja = document.createElement('div');
        caja.id = ID_BANNER;
        caja.setAttribute('style',
            'position:fixed;bottom:20px;right:20px;z-index:99999;background:#d63638;color:#fff;' +
            'padding:12px 16px;border-radius:6px;box-shadow:0 2px 10px rgba(0,0,0,.3);' +
            'font-size:14px;display:flex;align-items:center;gap:10px;');

        var texto = document.createElement('span');
        texto.id = ID_TEXTO;
        texto.textContent = textoBanner();
        caja.appendChild(texto);

        if (cfg.panelUrl) {
            var abrir = document.createElement('a');
            abrir.href = cfg.panelUrl;
            abrir.className = 'button';
            abrir.textContent = 'Abrir panel';

            abrir.style.color = '#ffffff';
            abrir.style.backgroundColor = '#d93030';
            abrir.style.border = '1px solid #ffffff';
            abrir.style.fontSize = '16px';
            abrir.style.fontWeight = '400';
            abrir.style.fontFamily = 'inherit';
            abrir.style.padding = '6px 12px';
            abrir.style.borderRadius = '3px';
            abrir.style.boxShadow = 'none';
            abrir.style.textDecoration = 'none';

            caja.appendChild(abrir);
        }

        var descartarBtn = document.createElement('button');
        descartarBtn.type = 'button';
        descartarBtn.className = 'button-link';
        descartarBtn.style.color = '#fff';
        descartarBtn.textContent = 'Descartar';
        descartarBtn.addEventListener('click', descartar);
        caja.appendChild(descartarBtn);

        document.body.appendChild(caja);
    }

    function quitarBanner() {
        var caja = document.getElementById(ID_BANNER);
        if (caja && caja.parentNode) caja.parentNode.removeChild(caja);
    }

    function marcarTurnoSonido(marca) {
        try { window.localStorage.setItem(CLAVE_SONIDO, String(marca)); } catch (e) {}
    }

    // Intenta sonar. Se usa tanto en cada repetición (cada 60 s) como, apenas se
    // activa el aviso, para sonar de inmediato (alAbrir = true). Si es la llamada
    // inmediata y el navegador bloquea el sonido, queda pendiente hasta el primer
    // clic/tecla/toque.
    function intentarSonido(alAbrir) {
        if (typeof cfg.alRepetir !== 'function') return;

        // Con varias pestañas abiertas, solo suena la primera que despierte.
        var ahora = Date.now();
        var ultimo = 0;
        try { ultimo = parseInt(window.localStorage.getItem(CLAVE_SONIDO) || '0', 10); } catch (e) {}
        if (ahora - ultimo < REPETIR_MS - 5000) return;

        var resultado = cfg.alRepetir();

        // El turno solo se reclama si el sonido realmente se reprodujo (alRepetir devuelve
        // una promesa true/false); así, si el audio de esta pestaña está bloqueado por el
        // navegador, las demás pestañas no se saltan su turno.
        if (resultado && typeof resultado.then === 'function') {
            resultado.then(function (sono) {
                if (sono !== false) {
                    marcarTurnoSonido(ahora);
                } else if (alAbrir) {
                    esperarPrimerGesto();
                }
            }, function () {
                if (alAbrir) esperarPrimerGesto();
            });
        } else {
            marcarTurnoSonido(ahora);
        }
    }

    function repetirSonido() {
        intentarSonido(false);
    }

    // Sonido pendiente. El navegador bloqueó el sonido de apertura porque todavía no
    // hubo ninguna interacción con la página; en cuanto haya un clic, tecla o toque, se
    // reintenta una vez (si el aviso sigue activo).
    function esperarPrimerGesto() {
        if (esperandoGesto) return;
        esperandoGesto = true;

        var eventos = ['click', 'keydown', 'touchstart'];

        function alPrimerGesto() {
            eventos.forEach(function (nombre) {
                document.removeEventListener(nombre, alPrimerGesto, true);
            });
            esperandoGesto = false;

            // Espera un instante para no pisar el desbloqueo de audio que hacen los otros
            // scripts del panel en este mismo primer gesto.
            setTimeout(function () {
                if (corriendo) intentarSonido(false);
            }, RETRASO_GESTO_MS);
        }

        eventos.forEach(function (nombre) {
            document.addEventListener(nombre, alPrimerGesto, true);
        });
    }

    function arrancar() {
        if (corriendo) return;
        corriendo = true;

        if (cfg.parpadeo) {
            var visible = true;
            document.title = tituloAviso();
            timerParpadeo = setInterval(function () {
                document.title = visible ? tituloOriginal : tituloAviso();
                visible = !visible;
            }, 1000);
        }

        timerSonido = setInterval(repetirSonido, REPETIR_MS);

        // Primer sonido inmediato (ver intentarSonido).
        intentarSonido(true);
    }

    function detener() {
        clearInterval(timerParpadeo);
        clearInterval(timerSonido);
        timerParpadeo = null;
        timerSonido = null;
        if (corriendo) document.title = tituloOriginal;
        corriendo = false;
        quitarBanner();
    }

    // ---------- lógica por conversación ----------
    function recalcular() {
        var vistas = leerVistas() || {};
        var n = 0;
        if (ultimaLista) {
            Object.keys(ultimaLista).forEach(function (s) {
                if (ultimaLista[s] > (parseInt(vistas[s], 10) || 0)) n++;
            });
        }
        sinAbrir = n;

        // Solo se activa si el interruptor está encendido.
        if (n > 0 && estaActivado()) {
            arrancar();
            mostrarBanner();
        } else {
            detener();
        }
    }

    // Se llama con la lista de pendientes que devuelve el servidor en cada sondeo.
    function sincronizar(lista) {
        if (!Array.isArray(lista)) return;

        var mapa = {};
        lista.forEach(function (it) {
            if (it && it.s) mapa[it.s] = parseInt(it.u, 10) || 0;
        });
        ultimaLista = mapa;

        var vistas = leerVistas();
        if (vistas === null) {
            // Primera vez en este navegador: lo que ya estaba pendiente antes
            // cuenta como visto, para no avisar de chats viejos de golpe.
            vistas = {};
            Object.keys(mapa).forEach(function (s) { vistas[s] = mapa[s]; });
            escribirVistas(vistas);
        } else {
            // Limpia las conversaciones que ya no están pendientes.
            var cambio = false;
            Object.keys(vistas).forEach(function (s) {
                if (!(s in mapa)) { delete vistas[s]; cambio = true; }
            });
            if (cambio) escribirVistas(vistas);
        }

        recalcular();
    }

    function marcarAbierta(sessionId) {
        if (!sessionId || !ultimaLista || !(sessionId in ultimaLista)) return;
        var vistas = leerVistas() || {};
        if ((parseInt(vistas[sessionId], 10) || 0) >= ultimaLista[sessionId]) return;
        vistas[sessionId] = ultimaLista[sessionId];
        escribirVistas(vistas);
        recalcular();
    }

    function descartar() {
        if (!ultimaLista) return;
        var vistas = leerVistas() || {};
        Object.keys(ultimaLista).forEach(function (s) { vistas[s] = ultimaLista[s]; });
        escribirVistas(vistas);
        recalcular();
    }

    function activo() {
        return corriendo || sinAbrir > 0;
    }

    function iniciar(opciones) {
        opciones = opciones || {};
        for (var k in opciones) {
            if (Object.prototype.hasOwnProperty.call(opciones, k)) cfg[k] = opciones[k];
        }
        if (!corriendo) tituloOriginal = document.title;
    }

    // ---------- "abrir" una conversación: clic o foco dentro de su tarjeta ----------
    function sesionDe(e) {
        var t = e.target;
        if (!t || !t.closest) return '';
        var tarjeta = t.closest('.gudy-chat-conversacion');
        return tarjeta ? (tarjeta.getAttribute('data-session-id') || '') : '';
    }
    document.addEventListener('click', function (e) { marcarAbierta(sesionDe(e)); }, true);
    document.addEventListener('focusin', function (e) { marcarAbierta(sesionDe(e)); }, true);

    // Sincroniza entre pestañas: si otra pestaña marca algo como visto, esta también lo refleja.
    window.addEventListener('storage', function (e) {
        if (e.key === CLAVE_VISTAS || e.key === CLAVE_ACTIVO) recalcular();
    });

    window.GudyAvisoPersistente = {
        iniciar: iniciar,
        sincronizar: sincronizar,
        marcarAbierta: marcarAbierta,
        descartar: descartar,
        activo: activo,
        activar: activar,
        activado: estaActivado
    };
})(window, document);