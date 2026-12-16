<?php
/**
 * Adaptador heredado para listar solicitudes KYC.
 *
 * Valida la sesión/rol mediante AuthMiddleware, registra el acceso y reenvía
 * la consulta al router central para conservar un único contrato de respuesta.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../vendor/autoload.php';

use LuxorCollection\Middleware\AuthMiddleware;

try {
    $middleware = new AuthMiddleware();
    $validacion = $middleware->validar('kyc', $_SERVER['REQUEST_METHOD']);

    if ($validacion['error']) {
        http_response_code($validacion['autenticado'] ? 403 : 401);
        echo json_encode(['ok' => false, 'error' => $validacion['error']]);
        exit;
    }

    // Deja trazabilidad de la consulta administrativa/de cliente antes de delegar.
    AuthMiddleware::registrarAuditoria('kyc/listar', 'acceso', null, $validacion['usuario']['id'] ?? null);

    // La autorización de la acción y la consulta de datos pertenecen al hub central.
    $url = 'http://localhost/public/api/index.php?action=kyc/listar';
    $respuesta = file_get_contents($url);
    
    echo $respuesta;

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error interno']);
}
