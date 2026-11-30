(function () {
  'use strict';

  var cont = document.getElementById('gudy-rr-filas');
  if (!cont) { return; }

  var plantilla = document.getElementById('gudy-rr-plantilla');
  var botonAnadir = document.getElementById('gudy-rr-anadir');
  var contador = document.getElementById('gudy-rr-contador');

  var max = parseInt(cont.getAttribute('data-max'), 10) || 50;
  var siguiente = parseInt(cont.getAttribute('data-siguiente'), 10) || 0;

  function total() {
    return cont.querySelectorAll('.gudy-rr-fila').length;
  }

  function refrescar() {
    var n = total();
    if (contador) { contador.textContent = n + ' de ' + max; }
    if (botonAnadir) { botonAnadir.disabled = (n >= max); }
  }

  if (botonAnadir && plantilla) {
    botonAnadir.addEventListener('click', function () {
      if (total() >= max) { return; }

      var html = plantilla.innerHTML.replace(/__I__/g, String(siguiente));
      siguiente++;

      var caja = document.createElement('div');
      caja.innerHTML = html.trim();
      var fila = caja.firstChild;
      cont.appendChild(fila);

      var campo = fila.querySelector('input[type="text"]');
      if (campo) { campo.focus(); }

      refrescar();
    });
  }

  cont.addEventListener('click', function (e) {
    var boton = e.target.closest('.gudy-rr-quitar');
    if (!boton) { return; }

    var fila = boton.closest('.gudy-rr-fila');
    if (fila && fila.parentNode) {
      fila.parentNode.removeChild(fila);
      refrescar();
    }
  });

  refrescar();
})();