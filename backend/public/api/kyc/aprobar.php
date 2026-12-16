<?php
/**
 * Respuesta de compatibilidad para clientes antiguos: la aprobación KYC manual está deshabilitada.
 * Remite al flujo OCR autenticado del API central.
 */

header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'ok' => false,
    'error' => 'La aprobación manual de documentos fue deshabilitada. La verificación vigente se realiza mediante el flujo OCR autenticado.',
    'endpoint' => '/api/index.php?action=kyc/upload',
], JSON_UNESCAPED_UNICODE);
