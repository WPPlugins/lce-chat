<?php
defined('ABSPATH') || exit;

// ============================================================
// Detección de visitante humano (lado navegador)
// ============================================================
// Encola includes/js/gudy-chat-humano.js y lo agrega como dependencia de
// gudy-chat-product-snapshot.js, sin tocar assets.php, para que siempre cargue
// antes: el script del snapshot no envía ninguna visita hasta que este detector
// confirma una interacción real del visitante.
//
// Prioridad 20: corre DESPUÉS de gudy_chat_enqueue_assets() (assets.php,
// prioridad 10), que es quien registra gudy-chat-product-snapshot.
// ============================================================

function gudy_chat_encolar_js_humano() {
	$ruta = plugin_dir_path( __FILE__ ) . '../js/gudy-chat-humano.js';
	$ver  = file_exists( $ruta ) ? filemtime( $ruta ) : '1.0';

	wp_enqueue_script(
		'gudy-chat-humano',
		plugin_dir_url( __FILE__ ) . '../js/gudy-chat-humano.js',
		array(),
		$ver,
		true
	);

	$scripts = wp_scripts();
	if ( isset( $scripts->registered['gudy-chat-product-snapshot'] ) ) {
		$deps = $scripts->registered['gudy-chat-product-snapshot']->deps;
		if ( ! in_array( 'gudy-chat-humano', $deps, true ) ) {
			$scripts->registered['gudy-chat-product-snapshot']->deps[] = 'gudy-chat-humano';
		}
	}
}
add_action( 'wp_enqueue_scripts', 'gudy_chat_encolar_js_humano', 20 );