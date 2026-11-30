<?php
defined('ABSPATH') || exit;

// ============================================================
// País del visitante — base incluida en el plugin, SIN servicios externos
// ============================================================
// El país sale de archivos de datos que viajan DENTRO del plugin (carpeta
// assets/geo/): la búsqueda se hace en el propio servidor, sin conexión a nadie
// y sin que el dueño del sitio tenga que configurar nada (ni Cloudflare ni
// cabeceras ni claves). Como se consulta al mostrar el chat en el panel, también
// aparece el país de las conversaciones antiguas.
//
// Este archivo es la ENTRADA del módulo (está en $gudy_chat_includes de
// lce-chat.php). Las piezas viven en includes/functions/geolocalizacion/:
//   geo-validar.php   valida códigos de país
//   geo-base.php      búsqueda de la IP en la base incluida
//   geo-nombres.php   nombre del país en español y bandera
//   geo-consulta.php  gudy_chat_obtener_pais(): une las piezas
// Y aquí abajo: gudy_chat_renderizar_pais_html(), que usa el panel.
//
// Los datos son "user-country" del proyecto ip-location-db, publicados bajo
// Public Domain Dedication and License v1.0 (PDDL): uso libre, sin atribución.
// Los nombres de los países (assets/geo/paises-es.php) vienen de CLDR.
//
// Solo se muestra el país: la región y la ciudad que se pueden deducir de una IP
// no son confiables (suelen ser el punto de salida del proveedor). La precisión
// por país es alta pero no perfecta (VPN, proxys, datos móviles).
//
// Para sitios con su propia base GeoIP:
//  - filtro 'gudy_chat_codigo_pais_ip': recibe ('', $ip) y devuelve el código de
//    país de 2 letras (ej. 'CO'); si devuelve uno válido se usa en vez de la base
//    incluida.
// ============================================================

// Ruta de un archivo de datos de assets/geo/ (la usan las piezas).
function gudy_chat_geo_ruta_datos($archivo) {
    return dirname(__DIR__, 2) . '/assets/geo/' . $archivo;
}

// Carga de las piezas del módulo.
$gudy_geo_piezas = array(
    'geo-validar.php',
    'geo-base.php',
    'geo-nombres.php',
    'geo-consulta.php',
);

foreach ($gudy_geo_piezas as $gudy_geo_pieza) {
    $gudy_geo_ruta = __DIR__ . '/geolocalizacion/' . $gudy_geo_pieza;
    if (file_exists($gudy_geo_ruta)) {
        require_once $gudy_geo_ruta;
    }
}
unset($gudy_geo_piezas, $gudy_geo_pieza, $gudy_geo_ruta);

// ============================================================
// Render para el panel del admin
// ============================================================
// Se llama desde includes/functions/render-conversacion.php, con el mismo patrón
// de function_exists() + una línea que usan el snapshot y el indicador de leído.
// Devuelve '' si no hay dato de país (o si falta alguna pieza), y en ese caso no
// cambia nada de lo que ya se ve.
// ============================================================

function gudy_chat_renderizar_pais_html($ip) {
    if (!function_exists('gudy_chat_obtener_pais') || !function_exists('gudy_chat_bandera_emoji')) {
        return '';
    }

    $info = gudy_chat_obtener_pais($ip);

    if (!$info) {
        return '';
    }

    $bandera = gudy_chat_bandera_emoji($info['codigo']);
    $pais    = esc_html($info['pais']);

    return ' | ' . $bandera . ' ' . $pais;
}