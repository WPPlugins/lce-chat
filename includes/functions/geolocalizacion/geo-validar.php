<?php
defined('ABSPATH') || exit;

// ============================================================
// País del visitante — validación de códigos
// ============================================================
// Pieza de includes/functions/geolocalizacion.php (ver ese archivo).
// ============================================================

// Devuelve el código ISO de 2 letras en mayúsculas, o '' si no es válido.
// "ZZ" (sin país) tampoco cuenta.
function gudy_chat_codigo_pais_valido($codigo) {
    $codigo = strtoupper(trim((string) $codigo));
    if (!preg_match('/^[A-Z]{2}$/', $codigo) || $codigo === 'ZZ') {
        return '';
    }
    return $codigo;
}