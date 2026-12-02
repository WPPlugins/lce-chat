<?php

/**
 * Plugin Name: LCE Chat
 * Plugin URI:  https://lineacomercialestrategica.com/lce-chat/
 * Description: Chat en vivo que no deja escapar ningún cliente: el aviso persistente te recuerda cada conversación hasta que la abres. Tus datos se quedan en tu sitio.
 * Version:     1.0.17
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author:      LÍNEA COMERCIAL ESTRATÉGICA
 * Author URI:  https://lineacomercialestrategica.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lce-chat
 */
// Los prefijos internos (gudy_chat_*, opciones, tablas, acciones AJAX) y el slug del
// menú ('gudy-chat') se mantienen para no romper instalaciones ni referencias en
// otros archivos. El nombre visible del plugin es "LCE Chat" y su slug "lce-chat".
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// ============================================================
// Freemius SDK.
// Todo el plugin va dentro del 'else' de abajo (patrón oficial de Freemius):
// evita errores de "Cannot redeclare" cuando dos versiones del plugin están
// instaladas a la vez durante una actualización.
// La Secret Key NUNCA va en este archivo.
// ============================================================
if ( function_exists( 'gudy_chat_fs' ) ) {
    gudy_chat_fs()->set_basename( false, __FILE__ );
} else {
    // NO QUITAR este if: es necesario para que el function_exists de arriba funcione.
    if ( !function_exists( 'gudy_chat_fs' ) ) {
        // Función auxiliar para acceder fácil al SDK.
        function gudy_chat_fs() {
            global $gudy_chat_fs;
            if ( !isset( $gudy_chat_fs ) ) {
                // Incluir el SDK de Freemius (vendor/freemius).
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $gudy_chat_fs = fs_dynamic_init( array(
                    'id'               => '42045',
                    'slug'             => 'lce-chat',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_4bdb5d18325cf9fda7e3d17ac2462',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'trial'            => array(
                        'days'               => 14,
                        'is_require_payment' => false,
                    ),
                    'is_org_compliant' => true,
                    'menu'             => array(
                        'slug' => 'gudy-chat',
                    ),
                    'is_live'          => true,
                ) );
            }
            return $gudy_chat_fs;
        }

        // Iniciar Freemius.
        gudy_chat_fs();
        // Avisar que el SDK ya se inició.
        do_action( 'gudy_chat_fs_loaded' );
    }
    // Definir rutas
    define( 'GUDY_CHAT_PATH', plugin_dir_path( __FILE__ ) );
    define( 'GUDY_CHAT_URL', plugin_dir_url( __FILE__ ) );
    // ============================================================
    // Resolutor de rutas de archivos.
    // Devuelve la ruta de un archivo: primero tal cual y, si no existe, la misma
    // sin el sufijo del nombre. El sufijo va partido a propósito para que
    // Freemius no lo toque.
    // ============================================================
    if ( !function_exists( 'gudy_chat_resolver_ruta' ) ) {
        function gudy_chat_resolver_ruta(  $relativa  ) {
            $ruta = GUDY_CHAT_PATH . $relativa;
            if ( file_exists( $ruta ) ) {
                return $ruta;
            }
            $sufijo = '__premium' . '_only';
            $sin_sufijo = str_replace( $sufijo, '', $relativa );
            if ( $sin_sufijo !== $relativa && file_exists( GUDY_CHAT_PATH . $sin_sufijo ) ) {
                return GUDY_CHAT_PATH . $sin_sufijo;
            }
            return false;
        }

    }
    // ============================================================
    // Archivos del plugin.
    // Las variables llevan el prefijo gudy_chat_ para no ser globales sin prefijo.
    // ============================================================
    $gudy_chat_includes = [
        'includes/functions/database.php',
        'includes/functions/product-snapshot.php',
        // Detector de visitante humano (lado navegador) para el snapshot.
        'includes/functions/gudy-humano-js.php',
        'includes/functions/leido-mensajes.php',
    ];
    $gudy_chat_includes = array_merge( $gudy_chat_includes, [
        'includes/functions/gudy-panel-sincronizar.php',
        'includes/functions/gudy-chat-asesor-en-linea.php',
        'includes/install.php',
        'includes/chat-handler.php',
        'includes/ajax.php',
        'includes/conversaciones.php',
        'includes/libreria-chat.php',
        'includes/functions/assets.php',
        'includes/functions/gudy-estado-horario.php',
        // Purga automática de LiteSpeed al cambiar posición, visibilidad o colores del botón.
        'includes/functions/gudy-purgar-cache.php',
        // Posición "Centro" como barra inferior fija.
        'includes/functions/gudy-boton-centro.php',
        // Encolado del CSS y el JS de la caja del chat del visitante.
        'includes/functions/gudy-chat-caja-assets.php',
        // Convivencia con plugins de optimización (LiteSpeed, WP Rocket, Autoptimize, Cloudflare).
        'includes/functions/gudy-optimizadores.php',
    ] );
    $gudy_chat_includes = array_merge( $gudy_chat_includes, [
        'includes/functions/geolocalizacion.php',
        'includes/functions/perfil-asesor.php',
        'includes/functions/gudy-asesores.php',
        'includes/functions/gudy-asesores-admin.php',
        // Limpieza al desinstalar (acción after_uninstall de Freemius; con
        // Freemius NO se usa un uninstall.php).
        'includes/functions/gudy-desinstalar.php',
        // Respuestas rápidas.
        'includes/functions/gudy-respuestas-rapidas.php',
        'includes/functions/gudy-respuestas-rapidas-admin.php',
        'admin/admin-menu.php',
        'admin/admin-notifier.php',
        'includes/functions/horario-atencion.php',
    ] );
    // Avisos informativos descartables y botones de prueba de 14 días (solo Free
    // o Pro sin licencia; con licencia o prueba activa no se cargan).
    if ( !defined( 'GUDY_CHAT_ESTADISTICAS_ACTIVAS' ) ) {
        $gudy_chat_includes = array_merge( $gudy_chat_includes, ['includes/functions/gudy-pro-avisos.php', 'includes/functions/gudy-pro-tarjeta.php', 'includes/functions/lce-prueba-avanzado.php'] );
    }
    foreach ( $gudy_chat_includes as $gudy_chat_archivo ) {
        $gudy_chat_ruta = gudy_chat_resolver_ruta( $gudy_chat_archivo );
        if ( $gudy_chat_ruta ) {
            require_once $gudy_chat_ruta;
        }
    }
    // Insertar chat box en el footer (solo en frontend).
    add_action( 'wp_footer', function () {
        if ( !is_admin() ) {
            $template = GUDY_CHAT_PATH . 'templates/chat-box.php';
            if ( file_exists( $template ) ) {
                include $template;
            }
        }
    } );
    // Hook de activación.
    register_activation_hook( __FILE__, 'gudy_chat_instalar' );
}
// Fin del else de Freemius