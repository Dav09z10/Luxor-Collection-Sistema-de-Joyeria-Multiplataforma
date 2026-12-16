<?php
/**
 * Respuesta de compatibilidad para una consulta KYC pública ya retirada.
 * El estado documental se consulta ahora con autenticación en el API central.
 */

header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'ok' => false,
    'error' => 'Este endpoint público fue deshabilitado. Consulta el estado KYC usando una sesión autenticada.',
    'endpoint' => '/api/index.php?action=kyc/estado',
], JSON_UNESCAPED_UNICODE);
