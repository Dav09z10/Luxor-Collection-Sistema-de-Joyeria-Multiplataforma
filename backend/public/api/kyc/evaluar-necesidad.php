<?php
/**
 * Deshabilita la evaluación KYC heredada por monto y orienta al cliente al OCR de registro.
 * Se conserva temporalmente para responder con claridad a integraciones antiguas.
 */

header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'ok' => false,
    'error' => 'Este flujo heredado por monto fue deshabilitado. La verificación documental es obligatoria y se inicia al registrar la cuenta.',
    'endpoint' => '/api/index.php?action=kyc/upload',
], JSON_UNESCAPED_UNICODE);
