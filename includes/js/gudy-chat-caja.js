/**
 * LCE Chat - JS de la caja del chat del visitante.
 *
 * Se encola desde includes/functions/gudy-chat-caja-assets.php.
 *
 * Datos de conexión (ajaxurl y nonce). Llegan de dos maneras:
 *   - Principal: atributos data-gudy-ajaxurl y data-gudy-nonce de #gudy-chat-box,
 *     que imprime templates/chat-box.php. Ningún plugin de optimización de JS
 *     los toca.
 *   - Respaldo: window.gudyChatCaja, que llega con wp_localize_script (script en
 *     línea que un optimizador puede retrasar o quitar).
 * El nonce se refresca con el evento 'gudy-chat-nonce' que dispara
 * gudy-chat-estado.js, porque con caché de páginas el impreso puede estar vencido.
 *
 * Este archivo ofrece dos puntos de conexion opcionales para otros scripts:
 *   - window.gudyChatCajaContexto: funciones para leer el nonce y el id del chat y
 *     mostrar un texto de estado (las crea este script al iniciar).
 *   - window.gudyChatCajaGanchos: funciones que otro script puede definir
 *     (hayArchivo, subirArchivo y renderizarAdjunto). Se consultan en el momento de
 *     usarlas, asi que no importa en que orden carguen los scripts. Si no existen, el
 *     chat solo maneja texto.
 *
 * Plugins de optimización: includes/functions/gudy-optimizadores.php marca este
 * archivo con data-no-optimize, data-no-defer, data-no-minify y data-cfasync, y
 * lo añade a las exclusiones de LiteSpeed Cache, WP Rocket y Autoptimize.
 */
(function () {
  var datos = window.gudyChatCaja || {};

  // El nonce y el escucha del evento 'gudy-chat-nonce' se registran de una vez,
  // fuera de iniciarChat(), para no perder un nonce nuevo que llegue antes de
  // que corra el resto. El nonce se refresca porque con cache de paginas el que
  // viene impreso en el HTML puede estar vencido.
  let nonce = datos.nonce || '';
  document.addEventListener('gudy-chat-nonce', (e) => {
    if (e.detail) nonce = e.detail;
  });
  // La dirección de admin-ajax.php se completa en iniciarChat() con el atributo
  // data-gudy-ajaxurl de #gudy-chat-box (lo que llegue en window.gudyChatCaja es
  // solo el respaldo).
  let ajaxurl = datos.ajaxurl || '';

  // Nombre que el visitante escribe en el chat. Se guarda en el navegador
  // (localStorage) para que no se pierda al cambiar de pagina: cada navegacion
  // a otra pagina del sitio es una recarga completa y el campo nace vacio.
  // Si localStorage falla (modo privado estricto, cuota llena), el chat sigue
  // funcionando y solo se pierde esa memoria entre paginas.
  const CLAVE_NOMBRE = 'gudy_chat_nombre';
  const LARGO_MAXIMO_NOMBRE = 100;

  function leerNombreGuardado() {
    try {
      return localStorage.getItem(CLAVE_NOMBRE) || '';
    } catch (e) {
      return '';
    }
  }

  function guardarNombre(valor) {
    try {
      const limpio = String(valor || '').trim().slice(0, LARGO_MAXIMO_NOMBRE);
      if (limpio) {
        localStorage.setItem(CLAVE_NOMBRE, limpio);
      } else {
        localStorage.removeItem(CLAVE_NOMBRE);
      }
    } catch (e) {
      // Se ignora: solo se pierde la memoria del nombre entre paginas.
    }
  }

  // Genera el identificador de sesion del visitante con una fuente aleatoria
  // criptografica. Los IDs que ya estan guardados en el navegador siguen
  // funcionando.
  function generarIdSesion() {
    var bytes = new Uint8Array(12);
    if (window.crypto && window.crypto.getRandomValues) {
      window.crypto.getRandomValues(bytes);
    } else {
      for (var i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
    }
    return 'anon_' + Array.from(bytes, function (b) {
      return ('0' + b.toString(16)).slice(-2);
    }).join('');
  }

  // Hace la peticion POST a admin-ajax.php y devuelve el JSON ya leido. Cuando
  // falla, rechaza con un objeto { tipo } que distingue tres casos:
  //  - 'sin_url': el chat no recibio la direccion de admin-ajax.php. No se envia
  //    nada (sin direccion, la peticion iria a la propia pagina y volveria HTML).
  //  - 'red': el fetch fallo (sin conexion, bloqueo del navegador, CORS).
  //  - 'respuesta': el servidor contesto, pero no con JSON (una pagina HTML o un
  //    aviso de PHP antes del JSON).
  // El detalle tecnico va a la consola del navegador (F12).
  function pedirJson(form) {
    if (!ajaxurl) {
      console.warn('LCE Chat: falta la dirección de admin-ajax.php; no se envió la petición.');
      return Promise.reject({ tipo: 'sin_url' });
    }
    return fetch(ajaxurl, { method: 'POST', body: form })
      .catch(function (e) {
        console.warn('LCE Chat: falló la conexión con el servidor.', e);
        throw { tipo: 'red' };
      })
      .then(function (res) {
        return res.text().then(function (texto) {
          try {
            return JSON.parse(texto);
          } catch (e) {
            console.warn(
              'LCE Chat: el servidor no devolvió JSON (estado ' + res.status + '). Inicio de la respuesta:',
              texto.slice(0, 120)
            );
            throw { tipo: 'respuesta', estado: res.status };
          }
        });
      });
  }

  // Texto para el visitante segun el tipo de fallo de pedirJson().
  function textoErrorEnvio(e) {
    if (e && e.tipo === 'sin_url') {
      return 'El chat no terminó de cargar. Recarga la página y prueba de nuevo.';
    }
    if (e && e.tipo === 'respuesta') {
      return 'El servidor respondió algo inesperado. Recarga la página y prueba de nuevo.';
    }
    return 'Error de red al enviar el mensaje.';
  }

  function iniciarChat() {
    const chatButton = document.getElementById('gudy-chat-button');
    const chatBox = document.getElementById('gudy-chat-box');
    // Si la plantilla no se imprimio en esta pagina, no hay nada que iniciar.
    if (!chatButton || !chatBox) return;

    // Datos de conexion impresos en el HTML por templates/chat-box.php. La
    // direccion del atributo manda; el nonce del atributo solo se usa si todavia
    // no hay uno (ni de window.gudyChatCaja ni del evento 'gudy-chat-nonce').
    if (chatBox.dataset.gudyAjaxurl) {
      ajaxurl = chatBox.dataset.gudyAjaxurl;
    }
    if (!nonce && chatBox.dataset.gudyNonce) {
      nonce = chatBox.dataset.gudyNonce;
    }

    const chatClose = document.querySelector('.gudy-chat-close');
    const historial = document.getElementById('gudy-chat-historial');
    const nombreInput = document.getElementById('gudy-chat-nombre');
    const mensajeInput = document.getElementById('gudy-chat-mensaje');
    const enviarBtn = document.getElementById('gudy-chat-enviar');
    const estado = document.getElementById('gudy-chat-estado');
    const estadoAdmin = document.getElementById('gudy-chat-estado-admin');
    const escribiendoIndicador = document.getElementById('gudy-chat-escribiendo');
    const alerta = document.getElementById('gudy-alerta-audio');
    const volumenSlider = document.getElementById('gudy-chat-volumen');
    const muteBtn = document.getElementById('gudy-chat-mute-btn');

    // Recupera el nombre guardado y lo mantiene al dia mientras el visitante
    // escribe. Solo se rellena si el campo esta vacio.
    if (nombreInput) {
      if (!nombreInput.value) {
        nombreInput.value = leerNombreGuardado();
      }
      nombreInput.addEventListener('input', () => {
        guardarNombre(nombreInput.value);
      });
    }

    // Volumen y mute persistentes entre visitas
    let volumenGuardado = parseFloat(localStorage.getItem('gudy_chat_volumen'));
    if (isNaN(volumenGuardado)) volumenGuardado = 1;
    let silenciado = localStorage.getItem('gudy_chat_muted') === 'true';

    alerta.volume = volumenGuardado;
    volumenSlider.value = volumenGuardado;
    muteBtn.textContent = silenciado ? '🔇' : '🔊';

    volumenSlider.addEventListener('input', () => {
      volumenGuardado = parseFloat(volumenSlider.value);
      alerta.volume = volumenGuardado;
      localStorage.setItem('gudy_chat_volumen', volumenGuardado);
      // Si mueve el volumen manualmente, se des-silencia solo
      if (silenciado && volumenGuardado > 0) {
        silenciado = false;
        localStorage.setItem('gudy_chat_muted', 'false');
        muteBtn.textContent = '🔊';
      }
    });

    muteBtn.addEventListener('click', () => {
      silenciado = !silenciado;
      localStorage.setItem('gudy_chat_muted', silenciado);
      muteBtn.textContent = silenciado ? '🔇' : '🔊';
    });

    function reproducirAlerta() {
      if (silenciado) return;
      alerta.play().catch(() => {});
    }

    // Desbloqueo del audio: por la politica de autoplay del navegador,
    // alerta.play() puede quedar bloqueado en silencio si todavia no hubo una
    // interaccion real en la pagina.
    let audioDesbloqueado = false;
    function desbloquearAudio() {
      if (audioDesbloqueado) return;
      const volumenOriginal = alerta.volume;
      alerta.volume = 0;
      alerta.play()
        .then(() => {
          alerta.pause();
          alerta.currentTime = 0;
          alerta.volume = volumenOriginal;
          audioDesbloqueado = true;
        })
        .catch(() => {
          alerta.volume = volumenOriginal;
        });
    }
    document.addEventListener('click', desbloquearAudio, { once: true });
    document.addEventListener('keydown', desbloquearAudio, { once: true });
    document.addEventListener('touchstart', desbloquearAudio, { once: true });

    // Pinta el indicador de estado en linea del admin. Fuera de horario el div
    // ni siquiera se imprime en el PHP, asi que se chequea null antes de tocarlo.
    function actualizarEstadoAdmin(enLinea) {
      if (!estadoAdmin) return;
      if (enLinea) {
        estadoAdmin.textContent = '🟢 En línea';
        estadoAdmin.classList.remove('gudy-chat-fuera-linea');
        estadoAdmin.classList.add('gudy-chat-en-linea');
      } else {
        estadoAdmin.textContent = '⚪ Fuera de línea';
        estadoAdmin.classList.remove('gudy-chat-en-linea');
        estadoAdmin.classList.add('gudy-chat-fuera-linea');
      }
    }

    let originalTitle = document.title;
    let parpadeo = null;

    let chatID = localStorage.getItem('gudy_chat_id');
    if (!chatID) {
      chatID = generarIdSesion();
      localStorage.setItem('gudy_chat_id', chatID);
    }

    // Punto de conexion para otros scripts. Le da acceso a lo que cambia con el
    // tiempo (el nonce y el id del chat) sin exponer las variables internas.
    window.gudyChatCajaContexto = {
      ajaxurl: ajaxurl,
      obtenerNonce: function () { return nonce; },
      obtenerChatId: function () { return chatID; },
      fijarChatId: function (nuevoId) {
        chatID = nuevoId;
        localStorage.setItem('gudy_chat_id', chatID);
      },
      obtenerEstado: function () { return estado.textContent; },
      mostrarEstado: function (texto) { estado.textContent = texto; }
    };

    // ==========================================================
    // Formulario de "fuera de horario": solo se ve (via CSS) cuando no hay
    // conversacion previa y esta fuera del horario configurado. Todos los
    // campos son opcionales, pero se exige al menos uno con contenido.
    // ==========================================================
    const formFueraHorarioBoton = document.getElementById('gudy-fuera-horario-enviar');
    const formFueraHorarioEstado = document.getElementById('gudy-fuera-horario-estado');

    if (formFueraHorarioBoton) {
      formFueraHorarioBoton.addEventListener('click', () => {
        const nombre = document.getElementById('gudy-fuera-horario-nombre').value.trim();
        const whatsapp = document.getElementById('gudy-fuera-horario-whatsapp').value.trim();
        const correo = document.getElementById('gudy-fuera-horario-correo').value.trim();
        const mensaje = document.getElementById('gudy-fuera-horario-mensaje').value.trim();

        if (!nombre && !whatsapp && !correo && !mensaje) {
          formFueraHorarioEstado.textContent = 'Completa al menos un dato para poder contactarte.';
          return;
        }

        formFueraHorarioBoton.disabled = true;
        formFueraHorarioEstado.textContent = 'Enviando...';

        const form = new FormData();
        form.append('action', 'gudy_enviar_formulario_fuera_horario');
        form.append('nonce', nonce);
        form.append('session_id', chatID);
        form.append('nombre', nombre);
        form.append('whatsapp', whatsapp);
        form.append('correo', correo);
        form.append('mensaje', mensaje);

        pedirJson(form)
          .then(res => {
            formFueraHorarioBoton.disabled = false;
            if (res.success) {
              formFueraHorarioEstado.textContent = '¡Gracias! Te vamos a contactar apenas volvamos.';
              if (res.data && res.data.session_id) {
                chatID = res.data.session_id;
                localStorage.setItem('gudy_chat_id', chatID);
              }
              document.getElementById('gudy-fuera-horario-nombre').value = '';
              document.getElementById('gudy-fuera-horario-whatsapp').value = '';
              document.getElementById('gudy-fuera-horario-correo').value = '';
              document.getElementById('gudy-fuera-horario-mensaje').value = '';
            } else {
              formFueraHorarioEstado.textContent = res.data || 'No se pudo enviar. Prueba de nuevo.';
            }
          })
          .catch((e) => {
            formFueraHorarioBoton.disabled = false;
            formFueraHorarioEstado.textContent = textoErrorEnvio(e);
          });
      });

      // ----------------------------------------------------------
      // Enter en el formulario de fuera de horario.
      //  - Nombre, WhatsApp y Correo: Enter pasa al campo siguiente (no envia;
      //    todos son opcionales y enviar con solo el nombre seria accidental).
      //  - Mensaje: Enter envia, Shift+Enter hace salto de linea.
      // Se envia con un clic sobre el mismo boton, asi se reusa la validacion.
      // ----------------------------------------------------------
      const formCampoNombre = document.getElementById('gudy-fuera-horario-nombre');
      const formCampoWhatsapp = document.getElementById('gudy-fuera-horario-whatsapp');
      const formCampoCorreo = document.getElementById('gudy-fuera-horario-correo');
      const formCampoMensaje = document.getElementById('gudy-fuera-horario-mensaje');

      // El nombre de este formulario usa la misma memoria que el del chat normal.
      if (formCampoNombre) {
        if (!formCampoNombre.value) {
          formCampoNombre.value = leerNombreGuardado();
        }
        formCampoNombre.addEventListener('input', () => {
          guardarNombre(formCampoNombre.value);
        });
      }

      const formCampoSiguiente = new Map([
        [formCampoNombre, formCampoWhatsapp],
        [formCampoWhatsapp, formCampoCorreo],
        [formCampoCorreo, formCampoMensaje]
      ]);

      // Se recuerda si Shift estaba presionado en el ultimo keydown:
      // 'beforeinput' (mas abajo) no informa de Shift.
      let formShiftPresionado = false;

      function formEnviarConEnter() {
        if (!formFueraHorarioBoton.disabled) {
          formFueraHorarioBoton.click();
        }
      }

      [formCampoNombre, formCampoWhatsapp, formCampoCorreo, formCampoMensaje].forEach(campo => {
        if (!campo) return;

        campo.addEventListener('keydown', (e) => {
          formShiftPresionado = !!e.shiftKey;

          // Teclado con composicion (IME / autocorrector): no se interrumpe.
          if (e.isComposing || e.keyCode === 229) return;

          const esEnter = (e.key === 'Enter' || e.keyCode === 13);
          if (!esEnter || e.shiftKey) return;

          e.preventDefault();

          if (campo === formCampoMensaje) {
            formEnviarConEnter();
            return;
          }

          const siguiente = formCampoSiguiente.get(campo);
          if (siguiente) siguiente.focus();
        });
      });

      // Respaldo para telefonos: algunos teclados virtuales no mandan un keydown
      // "Enter" legible, pero si avisan del salto de linea antes de escribirlo.
      if (formCampoMensaje) {
        formCampoMensaje.addEventListener('beforeinput', (e) => {
          if (e.inputType !== 'insertLineBreak' || formShiftPresionado) return;
          e.preventDefault();
          formEnviarConEnter();
        });
      }
    }

    function parpadearTitulo() {
      if (parpadeo) return;
      parpadeo = setInterval(() => {
        document.title = document.title === '🔔' ? originalTitle : '🔔';
      }, 1000);
    }

    function detenerParpadeo() {
      clearInterval(parpadeo);
      parpadeo = null;
      document.title = originalTitle;
    }

    // El texto del popup es fijo y lo define este script; se arma con nodos de
    // DOM y textContent, sin innerHTML para el texto.
    function mostrarPopupPersonalizado(texto) {
      const existente = document.getElementById('gudy-popup-mensaje');
      if (existente) return;

      const popup = document.createElement('div');
      popup.id = 'gudy-popup-mensaje';

      const filaTexto = document.createElement('div');
      filaTexto.className = 'gudy-popup-fila-texto';
      filaTexto.innerHTML = `
          <svg class="gudy-popup-icono" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true">
            <path fill="#f5a623" d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.89 2 2 2zm6-6v-5c0-3.07-1.63-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5S10.5 3.17 10.5 4v.68C7.63 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z"/>
          </svg>`;
      const textoEl = document.createElement('div');
      textoEl.className = 'gudy-popup-texto';
      textoEl.textContent = texto;
      filaTexto.appendChild(textoEl);

      const botones = document.createElement('div');
      botones.className = 'gudy-popup-botones';
      const btnVer = document.createElement('button');
      btnVer.className = 'gudy-btn-ver';
      btnVer.textContent = 'Ver';
      const btnDescartar = document.createElement('button');
      btnDescartar.className = 'gudy-btn-descartar';
      btnDescartar.textContent = 'Descartar';
      botones.appendChild(btnVer);
      botones.appendChild(btnDescartar);

      popup.appendChild(filaTexto);
      popup.appendChild(botones);
      document.body.appendChild(popup);

      btnVer.addEventListener('click', () => {
        chatBox.classList.remove('gudy-chat-oculto');
        detenerParpadeo();
        cargarMensajes();
        popup.remove();
      });

      btnDescartar.addEventListener('click', () => {
        popup.remove();
      });
    }

    window.addEventListener('focus', detenerParpadeo);

    // Guarda el ultimo HTML que ARMAMOS NOSOTROS (no lo que devuelve
    // historial.innerHTML, que el navegador reformatea y por eso nunca coincide
    // con el string original). Comparar contra esto evita reconstruir el DOM, y
    // recargar las imagenes ya cargadas, en cada sondeo de 5s cuando no cambio
    // nada. Se guarda en localStorage (por chatID) y no solo en una variable,
    // porque cada navegacion a otra pagina del sitio es una recarga completa.
    const CLAVE_ULTIMO_HISTORIAL = 'gudy_chat_ultimo_html_' + chatID;
    let ultimoHtmlRenderizado = localStorage.getItem(CLAVE_ULTIMO_HISTORIAL);

    // Cuantas respuestas del moderador se vieron en el ultimo sondeo. La alerta
    // (sonido + parpadeo + popup) solo suena cuando ese numero SUBE, es decir,
    // cuando llega una respuesta nueva del moderador; un mensaje propio del
    // visitante cambia el historial pero no sube este numero. Tambien se guarda
    // en localStorage (por chatID).
    const CLAVE_ULTIMO_TOTAL_RESPUESTAS = 'gudy_chat_ultimo_total_respuestas_' + chatID;
    let ultimoTotalRespuestas = parseInt(localStorage.getItem(CLAVE_ULTIMO_TOTAL_RESPUESTAS), 10);
    if (isNaN(ultimoTotalRespuestas)) ultimoTotalRespuestas = null;

    // El historial arranca SIEMPRE con el placeholder "Esperando mensajes..." en
    // cada recarga, pero ultimoHtmlRenderizado se recupera de localStorage. Si no
    // se pinta aqui de entrada, el primer sondeo que traiga los mismos mensajes
    // veria el HTML identico, haria el "return" de mas abajo y dejaria el
    // placeholder pegado en pantalla.
    if (ultimoHtmlRenderizado) {
      historial.classList.remove('gudy-chat-historial-vacio');
      historial.innerHTML = ultimoHtmlRenderizado;
    }

    // Escapa texto antes de meterlo en innerHTML: el historial es un div con
    // HTML real, asi que todo texto del usuario/moderador pasa por aqui para
    // evitar XSS. Escapa tambien las comillas, porque el resultado se usa dentro
    // de atributos.
    function escaparHtml(texto) {
      return String(texto === null || texto === undefined ? '' : texto)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    }

    function cargarMensajes() {
      // Sin direccion de admin-ajax.php la peticion iria a la propia pagina;
      // pedirJson() ya avisa en la consola cuando se intenta enviar.
      if (!ajaxurl) return;

      const form = new FormData();
      form.append('action', 'gudy_obtener_mensajes');
      form.append('nonce', nonce);
      form.append('chat_id', chatID);

      fetch(ajaxurl, { method: 'POST', body: form })
        .then(res => res.json())
        .then(res => {
          if (!res.success || !res.data) return;

          // res.data es { mensajes, admin_en_linea, moderador_escribiendo }
          // (ver gudy_obtener_mensajes() en chat-handler.php).
          actualizarEstadoAdmin(!!res.data.admin_en_linea);

          // Muestra/oculta "El asesor esta escribiendo..."
          if (res.data.moderador_escribiendo) {
            escribiendoIndicador.classList.remove('gudy-chat-oculto');
          } else {
            escribiendoIndicador.classList.add('gudy-chat-oculto');
          }

          const mensajes = res.data.mensajes;
          if (!Array.isArray(mensajes)) return;

          // Se arma HTML para innerHTML del div, asi se pueden mostrar
          // imagenes/links de adjunto y no solo texto.
          let html = '';
          let totalRespuestas = 0;

          // Se consulta en cada sondeo (no al iniciar) por si otro script cargo
          // despues de este.
          const ganchos = window.gudyChatCajaGanchos || {};

          mensajes.forEach(msg => {
            // Cuando el moderador escribe una nota propia, esa fila se guarda
            // con 'mensaje' vacio; no se imprime una linea "Tu:" vacia.
            if (msg.mensaje) {
              html += `<div class="gudy-chat-linea-usuario"><strong>${escaparHtml(msg.nombre_usuario || 'Tú')}:</strong> ${escaparHtml(msg.mensaje)}</div>`;
            }
            if (typeof ganchos.renderizarAdjunto === 'function') {
              html += ganchos.renderizarAdjunto(msg);
            }
            if (msg.respuesta) {
              html += `<div class="gudy-chat-linea-moderador"><strong>Moderador:</strong> ${escaparHtml(msg.respuesta)}</div>`;
              totalRespuestas++;
            }
          });

          // La primera vez que se ve este chat en este navegador no hay con que
          // comparar: se toma el total actual como punto de partida, sin sonar.
          // Va ANTES del "return" de mas abajo para que tambien se inicialice
          // cuando el historial no cambio.
          if (ultimoTotalRespuestas === null) {
            ultimoTotalRespuestas = totalRespuestas;
            try {
              localStorage.setItem(CLAVE_ULTIMO_TOTAL_RESPUESTAS, String(totalRespuestas));
            } catch (e) {
              // Si localStorage falla, solo se pierde la memoria entre paginas.
            }
          }

          // Se compara contra ultimoHtmlRenderizado (el string que ARMAMOS la
          // vez anterior), no contra historial.innerHTML, que el navegador
          // normaliza y casi siempre daria "distinto".
          if (html === ultimoHtmlRenderizado) {
            return; // nada cambio - no se toca el DOM ni el scroll
          }

          // Llego una respuesta del moderador que antes no estaba? Solo en ese
          // caso suena la alerta.
          const hayRespuestaNueva = totalRespuestas > ultimoTotalRespuestas;
          ultimoTotalRespuestas = totalRespuestas;
          try {
            localStorage.setItem(CLAVE_ULTIMO_TOTAL_RESPUESTAS, String(totalRespuestas));
          } catch (e) {
            // Si localStorage falla, solo se pierde la memoria entre paginas.
          }

          if (hayRespuestaNueva) {
            reproducirAlerta();
            if (chatBox.classList.contains('gudy-chat-oculto')) {
              parpadearTitulo();
              mostrarPopupPersonalizado("¡Nuevo mensaje del moderador!");
            }
          }

          // Si ya estaba cerca del fondo, sigue el mensaje nuevo hasta abajo
          // (como WhatsApp/Slack); si habia scrolleado arriba a proposito, se
          // respeta esa posicion sin moverlo.
          const margenAlFondo = historial.scrollHeight - historial.scrollTop - historial.clientHeight;
          const yaEstabaCercaDelFondo = margenAlFondo < 40; // px de margen

          historial.classList.remove('gudy-chat-historial-vacio');
          historial.innerHTML = html;
          ultimoHtmlRenderizado = html;
          // Se persiste tambien en localStorage (ver CLAVE_ULTIMO_HISTORIAL).
          try {
            localStorage.setItem(CLAVE_ULTIMO_HISTORIAL, html);
          } catch (e) {
            // localStorage puede fallar (modo privado estricto, cuota llena,
            // etc.); si pasa, solo puede repetirse la alerta al navegar, pero
            // no se rompe el envio/recepcion de mensajes.
          }

          if (yaEstabaCercaDelFondo) {
            historial.scrollTop = historial.scrollHeight;
          }
        })
        .catch(() => {
          // Error de red o respuesta que no es JSON: se ignora y se reintenta en
          // el proximo sondeo.
        });
    }

    // Envia el texto (si hay) contra 'gudy_enviar_mensaje'. Devuelve una
    // Promise<boolean>. Si falla, el texto vuelve al cuadro para no perderlo.
    function enviarTextoSiHay(nombre, mensaje) {
      if (mensaje.length === 0) return Promise.resolve(true);

      mensajeInput.value = '';
      avisarDetenerEscribiendo();

      function devolverTexto() {
        if (!mensajeInput.value) mensajeInput.value = mensaje;
      }

      const form = new FormData();
      // La accion es 'gudy_enviar_mensaje' y el campo de sesion se llama
      // 'session_id'. 'chat_id' se usa solo para gudy_obtener_mensajes
      // (cargarMensajes), que es un handler distinto.
      form.append('action', 'gudy_enviar_mensaje');
      form.append('nonce', nonce);
      form.append('session_id', chatID);
      form.append('nombre', nombre);
      form.append('mensaje', mensaje);

      return pedirJson(form)
        .then(res => {
          if (res.success) {
            // El backend puede devolver un session_id nuevo si no habia
            // ninguno; se guarda para mantener sincronizada la sesion.
            if (res.data && res.data.session_id) {
              chatID = res.data.session_id;
              localStorage.setItem('gudy_chat_id', chatID);
            }
            return true;
          }
          devolverTexto();
          if (res.data && res.data.codigo === 'nonce') {
            estado.textContent = 'La página estuvo abierta mucho tiempo. Recárgala y prueba de nuevo.';
          } else if (typeof res.data === 'string' && res.data !== '') {
            estado.textContent = res.data;
          } else {
            estado.textContent = 'Error al enviar.';
          }
          return false;
        })
        .catch((e) => {
          devolverTexto();
          estado.textContent = textoErrorEnvio(e);
          return false;
        });
    }

    enviarBtn.addEventListener('click', () => {
      const nombre = nombreInput.value.trim();
      const mensaje = mensajeInput.value.trim();

      // Otro script (si esta cargado) dice si hay un archivo elegido y lo sube.
      // Se consulta aqui, en el momento de enviar.
      const ganchos = window.gudyChatCajaGanchos || {};
      const hayArchivo = (typeof ganchos.hayArchivo === 'function') ? !!ganchos.hayArchivo() : false;

      if (mensaje.length === 0 && !hayArchivo) return;

      // Se guarda el nombre tambien al enviar, por si el navegador lo relleno
      // solo (autocompletar) sin disparar el evento 'input'.
      guardarNombre(nombre);

      estado.textContent = 'Enviando...';
      enviarBtn.disabled = true;

      // Primero se sube el archivo (si hay), y solo si salio bien se envia el
      // texto (si hay). Cada uno queda como su propia fila/mensaje en la base,
      // en el orden en que se mandan.
      const subida = (typeof ganchos.subirArchivo === 'function')
        ? ganchos.subirArchivo(nombre)
        : Promise.resolve(true);

      subida
        .then(archivoOk => archivoOk ? enviarTextoSiHay(nombre, mensaje) : false)
        .then(() => {
          cargarMensajes();
        })
        .finally(() => {
          enviarBtn.disabled = false;
          estado.textContent = estado.textContent === 'Enviando...' ? '¡Enviado!' : estado.textContent;
          setTimeout(() => estado.textContent = '', 3000);
        });
    });

    mensajeInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        enviarBtn.click();
      }
    });

    // Avisa que el cliente esta escribiendo, como maximo cada 2s mientras haya
    // tecleo activo (el backend expira el aviso solo a los 6s).
    let ultimoAvisoEscribiendo = 0;
    mensajeInput.addEventListener('input', () => {
      const ahora = Date.now();
      if (ahora - ultimoAvisoEscribiendo < 2000) return;
      ultimoAvisoEscribiendo = ahora;

      const form = new FormData();
      form.append('action', 'gudy_marcar_escribiendo');
      form.append('nonce', nonce);
      form.append('session_id', chatID);
      form.append('rol', 'cliente');
      fetch(ajaxurl, { method: 'POST', body: form }).catch(() => {});
    });

    // Apaga el aviso de inmediato al perder el foco el campo de texto o la
    // ventana/pestana, en vez de esperar a que expire solo a los 6s.
    function avisarDetenerEscribiendo() {
      const form = new FormData();
      form.append('action', 'gudy_detener_escribiendo');
      form.append('nonce', nonce);
      form.append('session_id', chatID);
      form.append('rol', 'cliente');
      fetch(ajaxurl, { method: 'POST', body: form }).catch(() => {});
    }
    mensajeInput.addEventListener('blur', avisarDetenerEscribiendo);
    window.addEventListener('blur', avisarDetenerEscribiendo);

    chatButton.addEventListener('click', () => {
      chatBox.classList.toggle('gudy-chat-oculto');
      if (!chatBox.classList.contains('gudy-chat-oculto')) {
        detenerParpadeo();
        cargarMensajes();
        // Si quedo un popup de "Nuevo mensaje" pegado de cuando el chat estaba
        // cerrado, y se abre el chat con el boton redondo (no con el "Ver" del
        // popup), se saca para que no quede encima del chat abierto.
        const popupExistente = document.getElementById('gudy-popup-mensaje');
        if (popupExistente) popupExistente.remove();
      }
    });

    chatClose.addEventListener('click', () => {
      chatBox.classList.add('gudy-chat-oculto');
    });

    setInterval(() => cargarMensajes(), 5000);

    // Consulta inmediata al volver a la pestana o a la app. Con la pestana
    // oculta el navegador frena el setInterval de arriba, asi que al volver la
    // respuesta tardaba varios segundos en aparecer y sonar.
    //  - 'visibilitychange': cambiar de pestana o de app, o desbloquear la
    //    pantalla del telefono.
    //  - 'pageshow' con persisted: volver con el boton "atras" cuando el
    //    navegador restaura la pagina desde su memoria sin recargarla.
    // No hay riesgo de sonido doble si coincide con el sondeo normal: la segunda
    // consulta ve el mismo HTML y sale sin tocar nada.
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') {
        cargarMensajes();
      }
    });
    window.addEventListener('pageshow', (e) => {
      if (e.persisted) {
        cargarMensajes();
      }
    });
  }

  // Si el script corre despues de DOMContentLoaded (por ejemplo, si un plugin de
  // cache lo retrasa), se inicia de inmediato en vez de esperar un evento que ya
  // paso.
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciarChat);
  } else {
    iniciarChat();
  }
})();