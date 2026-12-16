<?php
/**
 * Deshabilita la carga documental heredada sin OCR y orienta al flujo autenticado vigente.
 * Conserva la ruta para que clientes antiguos reciban el estado HTTP 410.
 */

header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'ok' => false,
    'error' => 'La carga heredada sin validación fue deshabilitada. Usa el flujo autenticado de carga y verificación OCR.',
    'endpoint' => '/api/index.php?action=kyc/upload',
], JSON_UNESCAPED_UNICODE);
