/**
 * LCE Chat - Detección de visitante humano (lado navegador)
 *
 * Los rastreadores (incluso los que ejecutan JavaScript) cargan la página
 * pero no mueven el mouse, no hacen clic ni tocan la pantalla, y casi
 * nunca se quedan en ella. Este script da por humano al visitante cuando
 * ocurre CUALQUIERA de estas dos señales:
 *
 *  1) Interacción real: toque, clic, tecla, rueda o varios movimientos
 *     de mouse (con eventos de confianza).
 *  2) Presencia: la pestaña lleva visible TIEMPO_PRESENCIA_MS en total
 *     (el reloj se detiene si el visitante cambia de pestaña). Así la
 *     visita se registra mientras la persona está en la página, no solo
 *     cuando hace su primer clic (que muchas veces es el de salir).
 *
 * Una vez confirmado, se recuerda en sessionStorage (solo para esa pestaña):
 * las páginas siguientes que el visitante abra en la misma pestaña se
 * reportan al instante, sin volver a esperar la interacción o los segundos
 * de presencia. Un rastreador que nunca interactúa nunca obtiene esa marca.
 *
 * Uso:
 *     window.gudyChatHumano.cuandoHumano(function () { // registrar visita });
 */
(function () {
	'use strict';

	// Milisegundos de pestaña visible para dar por humano a un visitante
	// que todavía no interactuó. Subirlo filtra más bots pero también deja
	// fuera visitas muy cortas; bajarlo hace lo contrario.
	var TIEMPO_PRESENCIA_MS = 8000;

	// Marca (solo de esta pestaña) de que ya se confirmó a una persona.
	var CLAVE_CONFIRMADO = 'gudy_humano_confirmado';

	var esHumano = false;
	var pendientes = [];
	var temporizador = null;

	function pareceAutomatizado() {
		try {
			if (navigator.webdriver) { return true; }
			var ua = navigator.userAgent || '';
			if (/headless|phantom|selenium|puppeteer|playwright|lighthouse/i.test(ua)) { return true; }
			if (!navigator.languages || navigator.languages.length === 0) { return true; }
		} catch (e) {}
		return false;
	}

	function yaConfirmadoEnEstaPestana() {
		try {
			return window.sessionStorage.getItem(CLAVE_CONFIRMADO) === '1';
		} catch (e) {
			return false;
		}
	}

	function recordarConfirmacion() {
		try {
			window.sessionStorage.setItem(CLAVE_CONFIRMADO, '1');
		} catch (e) {
			// sessionStorage puede fallar (modo privado estricto, etc.): solo se
			// pierde el atajo entre páginas.
		}
	}

	function marcarHumano(ev) {
		// Solo eventos generados por el usuario real, no por scripts.
		if (ev && ev.isTrusted === false) { return; }
		if (esHumano) { return; }
		esHumano = true;
		recordarConfirmacion();
		quitarEscuchas();
		while (pendientes.length) {
			try { pendientes.shift()(); } catch (e) {}
		}
	}

	// 'scroll' se excluye a propósito: un script o un rastreador puede hacer
	// scroll por código (para cargar imágenes diferidas) y ese evento también
	// llega como "confiable".
	var eventos = ['pointerdown', 'touchstart', 'keydown', 'wheel'];
	var movimientos = 0;

	function alMover(ev) {
		// Un solo movimiento puede ser sintético; pedimos varios.
		if (ev && ev.isTrusted === false) { return; }
		movimientos++;
		if (movimientos >= 3) { marcarHumano(ev); }
	}

	// Presencia: suma solo el tiempo con la pestaña visible.
	var acumulado = 0;
	var ultimoTick = null;

	function alTick() {
		if (esHumano) { return; }
		var ahora = Date.now();
		if (document.visibilityState === 'visible') {
			if (ultimoTick !== null) { acumulado += ahora - ultimoTick; }
			ultimoTick = ahora;
		} else {
			ultimoTick = null;
		}
		if (acumulado >= TIEMPO_PRESENCIA_MS) { marcarHumano(); }
	}

	function quitarEscuchas() {
		eventos.forEach(function (e) { window.removeEventListener(e, marcarHumano, true); });
		window.removeEventListener('mousemove', alMover, true);
		if (temporizador) { clearInterval(temporizador); temporizador = null; }
	}

	if (!pareceAutomatizado()) {
		if (yaConfirmadoEnEstaPestana()) {
			// Esta pestaña ya mostró a una persona en una página anterior.
			esHumano = true;
		} else {
			eventos.forEach(function (e) { window.addEventListener(e, marcarHumano, { capture: true, passive: true }); });
			window.addEventListener('mousemove', alMover, { capture: true, passive: true });
			temporizador = setInterval(alTick, 1000);
		}
	}

	window.gudyChatHumano = {
		esHumano: function () { return esHumano; },
		cuandoHumano: function (cb) {
			if (typeof cb !== 'function') { return; }
			if (esHumano) { cb(); } else { pendientes.push(cb); }
		}
	};
})();