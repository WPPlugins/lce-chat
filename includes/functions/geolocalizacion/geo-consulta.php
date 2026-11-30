<?php
defined('ABSPATH') || exit;

// ============================================================
// País del visitante — consulta principal
// ============================================================
// Pieza de includes/functions/geolocalizacion.php (ver ese archivo).
// ============================================================

// Devuelve ['pais' => , 'codigo' => , 'region' => null, 'ciudad' => null]
// o null si no hay dato. Mantiene la misma forma que antes para no
// romper a quien la use (región y ciudad ya no se calculan).
function gudy_chat_obtener_pais($ip) {
    $ip = trim((string) $ip);

    if ($ip === '' || $ip === 'Desconocida') {
        return null;
    }

    // IPs privadas/locales nunca tienen ubicación real.
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return null;
    }

    // Un sitio con su propia base GeoIP puede aportar el código.
    $codigo = gudy_chat_codigo_pais_valido(apply_filters('gudy_chat_codigo_pais_ip', '', $ip));

    if ($codigo === '') {
        $codigo = gudy_chat_codigo_pais_de_base($ip);
    }

    if ($codigo === '') {
        return null;
    }

    return array(
        'pais'   => gudy_chat_nombre_pais($codigo),
        'codigo' => $codigo,
        'region' => null,
        'ciudad' => null,
    );
}