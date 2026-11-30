/**
 * LCE Chat — estado del horario en vivo.
 *
 * Consulta los endpoints AJAX 'gudy_estado_horario' y
 * 'gudy_estado_conversacion_previa' (ver
 * includes/functions/gudy-estado-horario.php) y corrige lo que la página trae
 * fijo en el HTML, que puede venir de una copia guardada por la caché de páginas:
 *   - si se muestra o no la fila del asesor,
 *   - el texto del horario,
 *   - si se muestra el formulario de fuera de horario o el chat normal,
 *   - los data-attributes de #gudy-chat-box,
 *   - el nonce (se avisa con el evento 'gudy-chat-nonce').
 *
 * Flujo:
 *   1) 'gudy_estado_horario' no recibe datos y devuelve el horario y un nonce nuevo.
 *   2) Solo si estamos fuera de horario, 'gudy_estado_conversacion_previa' (con ese
 *      nonce) dice si el visitante ya tiene conversación; si no la tiene, se muestra
 *      el formulario de fuera de horario.
 *
 * Se consulta al cargar la página, al hacer clic en el botón del chat
 * y cada 30 s mientras el chat está abierto.
 */
(function () {
  'use strict';

  var vars = window.gudyChatEstadoVars || {};
  if (!vars.ajaxurl) return;

  var INTERVALO_MS = 30000;
  var enCurso = false;

  function llamar(accion, campos) {
    var form = new FormData();
    form.append('action', accion);
    Object.keys(campos || {}).forEach(function (clave) {
      form.append(clave, campos[clave]);
    });
    return fetch(vars.ajaxurl, { method: 'POST', body: form, credentials: 'same-origin' })
      .then(function (res) { return res.json(); });
  }

  // Avisa el nonce recién generado: el del HTML cacheado puede estar vencido.
  function avisarNonce(nonce) {
    if (!nonce) return;
    document.dispatchEvent(new CustomEvent('gudy-chat-nonce', { detail: nonce }));
    if (window.gudyChatSnapshotVars) {
      window.gudyChatSnapshotVars.nonce = nonce;
    }
  }

  // Devuelve true/false según si el visitante ya tiene conversación, o null si
  // no se pudo saber (en ese caso no se cambia lo que trae la página).
  function consultarConversacionPrevia(nonce) {
    var id = '';
    try {
      id = localStorage.getItem('gudy_chat_id') || '';
    } catch (e) {
      // localStorage puede no estar disponible; se sigue solo con la cookie.
    }
    return llamar('gudy_estado_conversacion_previa', { nonce: nonce, session_id: id })
      .then(function (res) {
        return (res && res.success && res.data) ? !!res.data.tiene_conversacion_previa : null;
      })
      .catch(function () { return null; });
  }

  function aplicarEstado(datos) {
    var caja = document.getElementById('gudy-chat-box');
    var formulario = document.getElementById('gudy-chat-fuera-horario');
    var normal = document.getElementById('gudy-chat-normal');
    var asesor = document.getElementById('gudy-chat-asesor-contenedor');
    var textoHorario = document.getElementById('gudy-chat-texto-horario');

    if (asesor) {
      asesor.classList.toggle('gudy-chat-oculto', !datos.en_horario);
    }
    if (textoHorario) {
      textoHorario.textContent = datos.texto_horario ? '\uD83D\uDD50 ' + datos.texto_horario : '';
    }
    if (caja) {
      caja.setAttribute('data-gudy-en-horario', datos.en_horario ? '1' : '0');
    }

    // null = no se pudo saber: se deja lo que trae la página.
    if (datos.mostrar_form_fuera_horario !== null && datos.mostrar_form_fuera_horario !== undefined) {
      var mostrarForm = !!datos.mostrar_form_fuera_horario;
      if (formulario) {
        formulario.classList.toggle('gudy-chat-oculto', !mostrarForm);
      }
      if (normal) {
        normal.classList.toggle('gudy-chat-oculto', mostrarForm);
      }
      if (caja) {
        caja.setAttribute('data-gudy-mostrar-form-fuera-horario', mostrarForm ? '1' : '0');
      }
    }
  }

  function consultar() {
    if (enCurso) return;
    enCurso = true;

    var estado = null;

    llamar('gudy_estado_horario', {})
      .then(function (res) {
        if (!res || !res.success || !res.data) return null;
        estado = res.data;
        avisarNonce(estado.nonce);

        // En horario no hace falta saber si hay conversación previa.
        if (estado.en_horario) {
          estado.mostrar_form_fuera_horario = false;
          return null;
        }

        return consultarConversacionPrevia(estado.nonce).then(function (tiene) {
          estado.mostrar_form_fuera_horario = (tiene === null) ? null : !tiene;
        });
      })
      .then(function () {
        if (estado) aplicarEstado(estado);
      })
      .catch(function () {})
      .then(function () { enCurso = false; });
  }

  function iniciar() {
    consultar();

    var boton = document.getElementById('gudy-chat-button');
    if (boton) boton.addEventListener('click', consultar);

    setInterval(function () {
      var caja = document.getElementById('gudy-chat-box');
      if (caja && !caja.classList.contains('gudy-chat-oculto')) consultar();
    }, INTERVALO_MS);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciar);
  } else {
    iniciar();
  }
})();