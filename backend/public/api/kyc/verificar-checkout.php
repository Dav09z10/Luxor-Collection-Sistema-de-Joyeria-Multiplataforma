<?php
/**
 * Respuesta de compatibilidad para la antigua verificación KYC durante el checkout.
 * La autorización vigente consulta el estado OCR autenticado del usuario.
 */

header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'ok' => false,
    'error' => 'Este endpoint público fue deshabilitado. Consulta el estado KYC con una sesión autenticada.',
    'endpoint' => '/api/index.php?action=kyc/estado',
], JSON_UNESCAPED_UNICODE);
