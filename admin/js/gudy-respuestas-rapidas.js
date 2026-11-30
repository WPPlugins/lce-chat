/**
 * LCE Chat — Respuestas rápidas (panel de conversaciones)
 *
 * Se engancha al formulario de respuesta que ya existe (.gudy-chat-form,
 * textarea[name="respuesta"]) sin tocar render-conversacion.php:
 *  - Al poner el foco en el cuadro de respuesta, agrega una barra de botones
 *    con las respuestas guardadas. Un clic pega el texto en el cursor.
 *  - Al escribir "/" al inicio, muestra una lista para buscar por título;
 *    flechas arriba/abajo para moverse, Enter o Tab para elegir, Esc para cerrar.
 *  - Si otro módulo define window.gudyRespuestasRapidasGanchos.resolver($ta, texto)
 *    (debe devolver una promesa con el texto final), el texto que trae {variables}
 *    pasa por esa función antes de pegarse. Sin ese módulo, se pega tal cual.
 *
 * Usa eventos delegados en document porque el formulario se vuelve a dibujar
 * por AJAX (al enviar, al llegar un mensaje nuevo, en el panel flotante).
 *
 * CAMBIO (9 nov 2026): la llamada al servidor que resolvía las variables salió de
 * este archivo; ahora la aporta el módulo que define el gancho de arriba. La función
 * se consulta en el momento de usarla, así que no importa el orden de carga.
 */
jQuery(function ($) {
    'use strict';

    var cfg = window.gudyRespuestasRapidas;
    if (!cfg || !Array.isArray(cfg.respuestas) || !cfg.respuestas.length) { return; }

    var respuestas = cfg.respuestas;

    function normalizar(s) {
        s = String(s || '').toLowerCase();
        return s.normalize ? s.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : s;
    }

    function recortar(s, n) {
        s = String(s || '').replace(/\s+/g, ' ');
        return s.length > n ? s.slice(0, n - 1) + '…' : s;
    }

    // ---------- barra de botones ----------
    function asegurarBarra($ta) {
        var $form = $ta.closest('.gudy-chat-form');
        if (!$form.length || $form.find('.gudy-rr-barra').length) { return; }

        var $barra = $('<div class="gudy-rr-barra" role="group" aria-label="Respuestas rápidas"></div>');
        $barra.append($('<span class="gudy-rr-etiqueta"></span>').text('⚡ Respuestas rápidas:'));

        respuestas.forEach(function (r, i) {
            $barra.append(
                $('<button type="button" class="button button-small gudy-rr-chip"></button>')
                    .text(r.titulo)
                    .attr('title', r.texto)
                    .attr('data-i', i)
            );
        });

        $barra.append($('<span class="gudy-rr-ayuda"></span>').text('Escribe / para buscar'));
        $ta.before($barra);
    }

    // ---------- pegar texto ----------
    function insertarTexto($ta, texto) {
        var el = $ta[0];
        var valor = el.value;
        var ini = (typeof el.selectionStart === 'number') ? el.selectionStart : valor.length;
        var fin = (typeof el.selectionEnd === 'number') ? el.selectionEnd : valor.length;

        // Si va después de algo ya escrito, deja un espacio de separación.
        var previo = valor.slice(0, ini);
        var separador = (previo.length && !/\s$/.test(previo)) ? ' ' : '';

        el.value = previo + separador + texto + valor.slice(fin);

        var pos = (previo + separador + texto).length;
        if (el.setSelectionRange) { el.setSelectionRange(pos, pos); }
        el.focus();

        // Avisa a los demás escuchas del formulario (por ejemplo "está escribiendo...").
        $ta.trigger('input');
    }

    function colocarRespuesta($ta, texto) {
        // COMENTADO (no borrado): versión anterior, que llamaba al servidor desde
        // aquí cuando cfg.variables valía 1. Ahora lo hace el módulo que define el
        // gancho resolver.
        var ganchos = window.gudyRespuestasRapidasGanchos || {};
        if (typeof ganchos.resolver === 'function' && texto.indexOf('{') !== -1) {
            ganchos.resolver($ta, texto).then(function (resuelto) {
                insertarTexto($ta, typeof resuelto === 'string' ? resuelto : texto);
            }, function () {
                insertarTexto($ta, texto);
            });
            return;
        }
        insertarTexto($ta, texto);
    }

    // ---------- lista del atajo "/" ----------
    function cerrarLista($ta) {
        $ta.next('.gudy-rr-lista').remove();
    }

    function actualizarLista($ta) {
        var valor = $ta.val() || '';
        cerrarLista($ta);

        if (valor.charAt(0) !== '/' || valor.indexOf('\n') !== -1) { return; }

        var termino = normalizar(valor.slice(1).trim());
        var coincidencias = [];

        respuestas.forEach(function (r, i) {
            if (!termino || normalizar(r.titulo).indexOf(termino) !== -1 || normalizar(r.texto).indexOf(termino) !== -1) {
                coincidencias.push(i);
            }
        });
        coincidencias = coincidencias.slice(0, 8);
        if (!coincidencias.length) { return; }

        var $lista = $('<div class="gudy-rr-lista" role="listbox"></div>');
        coincidencias.forEach(function (i, pos) {
            var r = respuestas[i];
            var $item = $('<div class="gudy-rr-item" role="option"></div>')
                .attr('data-i', i)
                .toggleClass('gudy-rr-activo', pos === 0);
            $item.append($('<strong></strong>').text(r.titulo));
            $item.append($('<span></span>').text(' — ' + recortar(r.texto, 70)));
            $lista.append($item);
        });

        $ta.after($lista);
    }

    function elegir($ta, i) {
        var r = respuestas[i];
        if (!r) { return; }
        cerrarLista($ta);
        $ta.val(''); // quita el "/término" que se había escrito
        colocarRespuesta($ta, r.texto);
    }

    // ---------- eventos ----------
    $(document).on('focusin', '.gudy-chat-form textarea[name="respuesta"]', function () {
        asegurarBarra($(this));
    });

    // Los botones no le quitan el foco al cuadro de respuesta.
    $(document).on('mousedown', '.gudy-rr-chip, .gudy-rr-item', function (e) {
        e.preventDefault();
    });

    $(document).on('click', '.gudy-rr-chip', function () {
        var $ta = $(this).closest('.gudy-chat-form').find('textarea[name="respuesta"]');
        var r = respuestas[parseInt($(this).attr('data-i'), 10)];
        if ($ta.length && r) { colocarRespuesta($ta, r.texto); }
    });

    $(document).on('click', '.gudy-rr-item', function () {
        var $ta = $(this).closest('.gudy-chat-form').find('textarea[name="respuesta"]');
        if ($ta.length) { elegir($ta, parseInt($(this).attr('data-i'), 10)); }
    });

    $(document).on('input', '.gudy-chat-form textarea[name="respuesta"]', function () {
        actualizarLista($(this));
    });

    $(document).on('blur', '.gudy-chat-form textarea[name="respuesta"]', function () {
        var $ta = $(this);
        setTimeout(function () { cerrarLista($ta); }, 150);
    });

    // Teclado: se registra en la fase de captura para que Enter elija la
    // respuesta ANTES de que el manejador del panel envíe el formulario.
    document.addEventListener('keydown', function (e) {
        var ta = e.target;
        if (!ta || ta.tagName !== 'TEXTAREA') { return; }

        var lista = ta.nextElementSibling;
        if (!lista || !lista.classList.contains('gudy-rr-lista')) { return; }

        var items = lista.querySelectorAll('.gudy-rr-item');
        if (!items.length) { return; }

        var actual = 0;
        for (var k = 0; k < items.length; k++) {
            if (items[k].classList.contains('gudy-rr-activo')) { actual = k; break; }
        }

        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            e.stopPropagation();
            items[actual].classList.remove('gudy-rr-activo');
            var nuevo = (e.key === 'ArrowDown') ? (actual + 1) % items.length : (actual - 1 + items.length) % items.length;
            items[nuevo].classList.add('gudy-rr-activo');
        } else if ((e.key === 'Enter' && !e.shiftKey) || e.key === 'Tab') {
            e.preventDefault();
            e.stopPropagation();
            elegir($(ta), parseInt(items[actual].getAttribute('data-i'), 10));
        } else if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            cerrarLista($(ta));
        }
    }, true);
});