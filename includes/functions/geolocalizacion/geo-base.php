<?php
defined('ABSPATH') || exit;

// ============================================================
// País del visitante — búsqueda en la base incluida en el plugin
// ============================================================
// Pieza de includes/functions/geolocalizacion.php (ver ese archivo).
// Busca la IP en los archivos de texto assets/geo/paises-ip-v4.txt y
// assets/geo/paises-ip-v6.txt con búsqueda binaria directamente sobre el
// archivo (no se cargan enteros en memoria).
//
// Los datos son texto plano de ANCHO FIJO, una línea por rango (solo se guarda el
// inicio del rango, ordenado de menor a mayor):
//   paises-ip-v4.txt -> 8 hex (IPv4) + 2 letras de país + "\n"            = 11 bytes
//   paises-ip-v6.txt -> 16 hex (primeros 64 bits IPv6) + país + "\n"      = 19 bytes
// Al ser de ancho fijo, fseek() salta directo a la línea N sin recorrer el archivo.
// ============================================================

// Devuelve el código de país de 2 letras, o '' si no hay dato.
function gudy_chat_codigo_pais_de_base($ip) {
    static $memo = array();

    if (isset($memo[$ip])) {
        return $memo[$ip];
    }
    $memo[$ip] = '';

    $binario = inet_pton($ip); // la IP ya se validó con filter_var() en el llamador
    if ($binario === false) {
        return '';
    }

    // IPv6 que en realidad es IPv4 (::ffff:a.b.c.d): se busca como IPv4.
    if (strlen($binario) === 16 && substr($binario, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
        $binario = substr($binario, 12);
    }

    if (strlen($binario) === 4) {
        $archivo   = 'paises-ip-v4.txt';
        $clave     = strtoupper(bin2hex($binario));
        $largo_clv = 8;
        $tamano    = 11; // 8 hex + 2 país + salto de línea
    } else {
        $archivo   = 'paises-ip-v6.txt';
        $clave     = strtoupper(bin2hex(substr($binario, 0, 8)));
        $largo_clv = 16;
        $tamano    = 19; // 16 hex + 2 país + salto de línea
    }

    $ruta = gudy_chat_geo_ruta_datos($archivo);
    if (!is_readable($ruta)) {
        return '';
    }

    $total = (int) floor(filesize($ruta) / $tamano);
    if ($total < 1) {
        return '';
    }

    // Lectura de un archivo de datos propio del plugin, con acceso aleatorio.
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $f = fopen($ruta, 'rb');
    if (!$f) {
        return '';
    }

    $codigo = '';

    // Se busca el último registro cuyo inicio sea menor o igual a la IP.
    $bajo = 0;
    $alto = $total - 1;
    while ($bajo <= $alto) {
        $medio = ($bajo + $alto) >> 1;
        fseek($f, $medio * $tamano);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Lectura de líneas de longitud fija durante la búsqueda binaria.
        $registro = fread($f, $tamano);
        if (strlen($registro) < $largo_clv + 2) {
            break;
        }

        // Claves en hexadecimal mayúscula y de igual largo: strcmp ordena igual que el número.
        if (strcmp(substr($registro, 0, $largo_clv), $clave) <= 0) {
            $codigo = substr($registro, $largo_clv, 2);
            $bajo   = $medio + 1;
        } else {
            $alto = $medio - 1;
        }
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    fclose($f);

    $memo[$ip] = gudy_chat_codigo_pais_valido($codigo);
    return $memo[$ip];
}