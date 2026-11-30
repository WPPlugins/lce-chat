(function () {
  'use strict';

  var cfg = window.gudyAsesores || {};
  var grid = document.getElementById('gudy-asesores-grid');
  if (!grid) { return; }

  var turnoInput = document.getElementById('gudy-asesor-turno-input');
  var estado = document.getElementById('gudy-asesores-estado');

  function mostrarEstado(texto) {
    if (estado) { estado.textContent = texto; }
  }

  // Selector de medios nativo de WordPress, uno nuevo por tarjeta
  // para que la foto elegida siempre caiga en la tarjeta correcta.
  function elegirFoto(card) {
    if (!window.wp || !wp.media) { return; }

    var marco = wp.media({
      title: 'Elegir foto del asesor',
      button: { text: 'Usar esta foto' },
      library: { type: 'image' },
      multiple: false
    });

    marco.on('select', function () {
      var adjunto = marco.state().get('selection').first().toJSON();
      var url = (adjunto.sizes && adjunto.sizes.thumbnail) ? adjunto.sizes.thumbnail.url : adjunto.url;
      var preview = card.querySelector('.gudy-asesor-foto-preview');

      card.querySelector('.gudy-asesor-foto-input').value = url;
      preview.src = url;
      preview.classList.remove('gudy-oculto');
      card.querySelector('.gudy-asesor-quitar-foto').classList.remove('gudy-oculto');
    });

    marco.open();
  }

  function quitarFoto(card) {
    card.querySelector('.gudy-asesor-foto-input').value = '';
    card.querySelector('.gudy-asesor-foto-preview').classList.add('gudy-oculto');
    card.querySelector('.gudy-asesor-quitar-foto').classList.add('gudy-oculto');
  }

  function marcarDeTurno(indice) {
    var tarjetas = grid.querySelectorAll('.gudy-asesor-card');
    for (var i = 0; i < tarjetas.length; i++) {
      var esta = tarjetas[i].getAttribute('data-indice') === String(indice);
      tarjetas[i].classList.toggle('gudy-asesor-de-turno', esta);
    }
    if (turnoInput) { turnoInput.value = indice; }
  }

  function ponerDeTurno(card) {
    var indice = card.getAttribute('data-indice');
    var nombre = card.querySelector('.gudy-asesor-nombre-input').value.trim();
    var foto = card.querySelector('.gudy-asesor-foto-input').value;

    if (!nombre && !foto) {
      mostrarEstado('Agrega un nombre o una foto a este asesor antes de ponerlo de turno.');
      return;
    }

    var datos = new FormData();
    datos.append('action', 'gudy_asesores_elegir_turno');
    datos.append('nonce', cfg.nonce);
    datos.append('turno', indice);

    mostrarEstado('Guardando turno...');

    fetch(cfg.ajaxurl, { method: 'POST', body: datos })
      .then(function (res) { return res.json(); })
      .then(function (res) {
        if (!res.success) {
          mostrarEstado('No se pudo guardar el turno.');
          return;
        }
        marcarDeTurno(indice);
        mostrarEstado('Turno guardado. Si cambiaste nombres o fotos, pulsa "Guardar asesores".');
      })
      .catch(function () {
        mostrarEstado('Error de red al guardar el turno.');
      });
  }

  grid.addEventListener('click', function (e) {
    var boton = e.target.closest('button');
    if (!boton) { return; }

    var card = boton.closest('.gudy-asesor-card');
    if (!card) { return; }

    if (boton.classList.contains('gudy-asesor-elegir-foto')) {
      e.preventDefault();
      elegirFoto(card);
    } else if (boton.classList.contains('gudy-asesor-quitar-foto')) {
      e.preventDefault();
      quitarFoto(card);
    } else if (boton.classList.contains('gudy-asesor-elegir-turno')) {
      e.preventDefault();
      ponerDeTurno(card);
    }
  });
})();