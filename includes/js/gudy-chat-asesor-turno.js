(function () {
  'use strict';

  var cfg = window.gudyAsesorTurno || {};
  var INTERVALO_MS = 15000;

  // Pinta nombre y foto en la fila del asesor, creando o quitando los
  // elementos según haga falta (el PHP no imprime la foto ni el nombre
  // si el asesor de turno no los tiene).
  function aplicarAsesor(asesor) {
    var info = document.getElementById('gudy-chat-asesor-info');
    if (!info) { return; }

    var img = document.getElementById('gudy-chat-asesor-foto');
    if (asesor.foto) {
      if (!img) {
        img = document.createElement('img');
        img.id = 'gudy-chat-asesor-foto';
        img.alt = '';
        info.insertBefore(img, info.firstChild);
      }
      if (img.getAttribute('src') !== asesor.foto) { img.src = asesor.foto; }
    } else if (img) {
      img.remove();
    }

    var nombre = document.getElementById('gudy-chat-asesor-nombre');
    if (asesor.nombre) {
      if (!nombre) {
        nombre = document.createElement('span');
        nombre.id = 'gudy-chat-asesor-nombre';
        info.appendChild(nombre);
      }
      if (nombre.textContent !== asesor.nombre) { nombre.textContent = asesor.nombre; }
    } else if (nombre) {
      nombre.remove();
    }
  }

  function consultar() {
    var caja = document.getElementById('gudy-chat-box');
    // Solo con el chat abierto, para no hacer peticiones de más.
    if (!caja || caja.classList.contains('gudy-chat-oculto') || !cfg.ajaxurl) { return; }

    var datos = new FormData();
    datos.append('action', 'gudy_asesores_obtener_turno');

    fetch(cfg.ajaxurl, { method: 'POST', body: datos })
      .then(function (res) { return res.json(); })
      .then(function (res) {
        if (res && res.success && res.data) { aplicarAsesor(res.data); }
      })
      .catch(function () { /* sin red: se reintenta en el próximo ciclo */ });
  }

  // Al abrir el chat (el handler del botón corre primero, por eso el
  // setTimeout: así ya quitó la clase de oculto cuando consultamos).
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('#gudy-chat-button')) {
      setTimeout(consultar, 0);
    }
  });

  setInterval(consultar, INTERVALO_MS);
})();