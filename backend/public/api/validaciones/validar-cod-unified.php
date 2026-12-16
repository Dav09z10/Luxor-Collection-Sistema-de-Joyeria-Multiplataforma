<?php
/**
 * Wrapper unificado para Validaciones - COD
 * Delega al hub central (endpoint público, sin requiere autenticación)
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../vendor/autoload.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);

    if (empty($input['ciudad'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'ciudad es requerido']);
        exit;
    }

    // Llamar al hub central
    $url = 'http://localhost/public/api/index.php?action=validaciones/cod';
    $contexto = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => json_encode($input),
        ],
    ]);

    $respuesta = @file_get_contents($url, false, $contexto);

    if ($respuesta === false) {
        http_response_code(503);
        echo json_encode(['ok' => false, 'error' => 'No se pudo conectar al hub central']);
        exit;
    }

    echo $respuesta;

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error interno']);
}
