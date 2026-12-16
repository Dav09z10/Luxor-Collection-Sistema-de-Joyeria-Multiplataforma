<?php
/**
 * Respuesta de compatibilidad para el listado KYC público retirado.
 * El panel administrativo consulta solicitudes por medio del API autenticado.
 */

header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'ok' => false,
    'error' => 'Este endpoint público fue deshabilitado. Consulta solicitudes KYC mediante el panel autenticado.',
    'endpoint' => '/api/index.php?action=kyc/listar',
], JSON_UNESCAPED_UNICODE);
