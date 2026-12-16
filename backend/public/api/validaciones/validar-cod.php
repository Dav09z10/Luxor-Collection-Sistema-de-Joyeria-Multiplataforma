<?php
/**
 * HT-149: Endpoint POST /api/validar-cod
 * 
 * Validar disponibilidad de COD en una ciudad
 * 
 * Request:
 * POST /api/validaciones/validar-cod.php
 * Content-Type: application/json
 * 
 * {
 *   "ciudad": "Bogotá"
 * }
 * 
 * Response:
 * {
 *   "disponible": true,
 *   "costo": 5000,
 *   "ciudad": "Bogotá",
 *   "departamento": "Cundinamarca",
 *   "mensaje": "COD disponible en Bogotá",
 *   "tiempo_ms": 45
 * }
 */

require_once __DIR__ . '/../../../src/Database.php';
require_once __DIR__ . '/../../../src/APIs/CoordinadoraAPI.php';
require_once __DIR__ . '/../../../vendor/autoload.php';

use LuxorCollection\APIs\CoordinadoraAPI;

// Headers
header('Content-Type: application/json; charset=utf-8');

// HT-150: Medir y lograr tiempo < 500ms
$tiempo_inicio = microtime(true);

try {
    // Solo aceptar POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Método no permitido']);
        exit;
    }

    // Leer body
    $input = json_decode(file_get_contents('php://input'), true);

    // Validar input
    if (empty($input['ciudad'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Campo "ciudad" es requerido']);
        exit;
    }

    // HT-144: Instanciar API y validar
    $coordinadora = new CoordinadoraAPI();
    $resultado = $coordinadora->validarCOD($input['ciudad']);

    // HT-150: Calcular tiempo de respuesta
    $tiempo_final = microtime(true);
    $tiempo_ms = round(($tiempo_final - $tiempo_inicio) * 1000, 2);

    // Validar < 500ms
    if ($tiempo_ms > 500) {
        error_log("[API] Advertencia: Respuesta tardó {$tiempo_ms}ms (límite 500ms)");
    }

    // Agregar tiempo a respuesta
    $resultado['tiempo_ms'] = $tiempo_ms;

    http_response_code(200);
    echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("[API Error] " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'error' => 'Error interno del servidor',
        'mensaje' => $e->getMessage()
    ]);
}