/*
 * LCE Chat — Panel del moderador en vivo.
 * Lo encola includes/functions/gudy-panel-sincronizar.php, que también entrega
 * window.gudyPanelSyncVars = { ajaxurl, nonce }.
 */
(function ($) {
  if (!$ || typeof gudyPanelSyncVars === 'undefined') return;

  var ajaxurl = gudyPanelSyncVars.ajaxurl;
  var nonce = gudyPanelSyncVars.nonce;
  var firmas = {};      // última firma conocida de cada conversación
  var ocupado = false;  // evita sondeos encimados

  function conversacion(sid) {
    return $('.gudy-chat-conversacion').filter(function () {
      return $(this).data('session-id') === sid;
    }).first();
  }

  function refrescar(sid, firmaNueva) {
    var $conv = conversacion(sid);
    if (!$conv.length) return;

    // No tocar si se está enviando o si hay un archivo elegido sin enviar
    // (se reintenta en el próximo sondeo, porque la firma vieja se conserva).
    if ($conv.find('button[type="submit"]').prop('disabled')) return;
    var $archivo = $conv.find('.gudy-chat-adjunto-admin-input');
    if ($archivo.length && $archivo[0].files && $archivo[0].files.length) return;

    var $panel = $conv.find('.gudy-chat-panel-mensajes');
    var scrollAnterior = $panel.length ? $panel[0].scrollTop : 0;
    var cercaDelFondo = $panel.length
      ? ($panel[0].scrollHeight - $panel[0].scrollTop - $panel[0].clientHeight) < 40
      : true;

    $.post(ajaxurl, {
      action: 'gudy_panel_refrescar_conversacion',
      nonce: nonce,
      session_id: sid
    }).done(function (res) {
      if (!res || !res.success) return;

      // Estado del formulario ANTES de reemplazar (puede haber cambiado
      // mientras llegaba la respuesta, por eso se lee acá).
      var $conv2 = conversacion(sid);
      if (!$conv2.length) return;
      var $form = $conv2.find('.gudy-chat-form');
      var abierto = $form.is(':visible');
      var $ta = $form.find('textarea[name="respuesta"]');
      var texto = $ta.val() || '';
      var enfocado = $ta.length && $ta[0] === document.activeElement;
      var selIni = enfocado ? $ta[0].selectionStart : 0;
      var selFin = enfocado ? $ta[0].selectionEnd : 0;

      var $nueva = $(res.data.html);
      $conv2.replaceWith($nueva);

      var $nuevoPanel = $nueva.find('.gudy-chat-panel-mensajes');
      if ($nuevoPanel.length) {
        $nuevoPanel[0].scrollTop = cercaDelFondo ? $nuevoPanel[0].scrollHeight : scrollAnterior;
      }

      if (abierto) {
        var $f = $nueva.find('.gudy-chat-form').show();
        var $t = $f.find('textarea[name="respuesta"]').val(texto);
        if (enfocado && $t.length) {
          $t.trigger('focus');
          try { $t[0].setSelectionRange(selIni, selFin); } catch (e) {}
        }
      }

      firmas[sid] = firmaNueva;
    });
  }

  // forzarBase = true: solo memoriza las firmas actuales, sin refrescar
  // (se usa al cargar y justo después de que el propio moderador responde).
  function sondear(forzarBase) {
    if (ocupado) return;

    var ids = $('.gudy-chat-conversacion').map(function () {
      return $(this).data('session-id');
    }).get();
    if (!ids.length) return;

    ocupado = true;
    $.post(ajaxurl, {
      action: 'gudy_panel_firmas',
      nonce: nonce,
      session_ids: ids
    }).done(function (res) {
      if (!res || !res.success) return;

      var cambiadas = [];
      $.each(res.data, function (sid, firma) {
        if (forzarBase === true || firmas[sid] === undefined) {
          firmas[sid] = firma;
        } else if (firmas[sid] !== firma) {
          cambiadas.push([sid, firma]);
        }
      });

      cambiadas.forEach(function (par) { refrescar(par[0], par[1]); });
    }).always(function () {
      ocupado = false;
    });
  }

  // Cuando el propio moderador responde o sube un archivo desde el panel,
  // ese cambio ya se pintó solo: se memoriza como "ya visto" para no
  // volver a reemplazar la conversación por la misma información.
  $(document).ajaxComplete(function (e, xhr, settings) {
    var datos = settings && settings.data;
    var accion = '';
    if (typeof datos === 'string') {
      accion = datos;
    } else if (window.FormData && datos instanceof FormData) {
      accion = datos.get('action') || '';
    }
    if (accion.indexOf('gudy_responder_moderador') > -1 || accion.indexOf('gudy_moderador_enviar_archivo') > -1) {
      setTimeout(function () { sondear(true); }, 300);
    }
  });

  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) sondear(false);
  });

  setTimeout(function () { sondear(true); }, 1500);
  setInterval(function () {
    if (!document.hidden) sondear(false);
  }, 5000);
})(window.jQuery);