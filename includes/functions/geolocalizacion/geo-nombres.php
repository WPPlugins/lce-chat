<?php
defined('ABSPATH') || exit;

// ============================================================
// País del visitante — nombre y bandera
// ============================================================
// Pieza de includes/functions/geolocalizacion.php (ver ese archivo).
// ============================================================

// Nombre del país en español a partir de su código (lista incluida en
// assets/geo/paises-es.php). Si no está en la lista, se muestra el código.
function gudy_chat_nombre_pais($codigo) {
    static $nombres = null;

    $codigo = gudy_chat_codigo_pais_valido($codigo);
    if ($codigo === '') {
        return '';
    }

    if ($nombres === null) {
        $ruta    = gudy_chat_geo_ruta_datos('paises-es.php');
        $nombres = is_readable($ruta) ? include $ruta : array();
        if (!is_array($nombres)) {
            $nombres = array();
        }
    }

    return isset($nombres[$codigo]) ? $nombres[$codigo] : $codigo;
}

// Convierte un código de país ISO de 2 letras (ej. "CO") en el emoji
// de bandera correspondiente (🇨🇴), sin necesitar ninguna imagen. Usa mb_chr()
// (PHP 7.2+; el plugin pide 7.4).
function gudy_chat_bandera_emoji($codigo_pais) {
    $codigo_pais = strtoupper(trim((string) $codigo_pais));
    if (!preg_match('/^[A-Z]{2}$/', $codigo_pais)) {
        return '';
    }

    $bandera = '';
    for ($i = 0; $i < 2; $i++) {
        $punto_unicode = 127397 + ord($codigo_pais[$i]);
        if (function_exists('mb_chr')) {
            $bandera .= mb_chr($punto_unicode, 'UTF-8');
        } else {
            $bandera .= html_entity_decode('&#' . $punto_unicode . ';', ENT_NOQUOTES, 'UTF-8');
        }
    }
    return $bandera;
}