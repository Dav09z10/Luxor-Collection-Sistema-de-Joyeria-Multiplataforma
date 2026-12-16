<?php
/**
 * Deshabilita el rechazo KYC manual y conserva una respuesta explícita para rutas antiguas.
 * La verificación vigente se ejecuta por OCR durante el registro.
 */

header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'ok' => false,
    'error' => 'La revisión manual de documentos fue deshabilitada. Usa el flujo OCR autenticado.',
    'endpoint' => '/api/index.php?action=kyc/upload',
], JSON_UNESCAPED_UNICODE);
