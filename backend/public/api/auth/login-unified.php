<?php
/**
 * Wrapper unificado para login
 * Delega al hub central con manejo de sesión
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Origin: *');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../../vendor/autoload.php';

use LuxorCollection\Auth\Auth;
use LuxorCollection\Exceptions\InvalidArgumentException;

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new InvalidArgumentException("Método no permitido. Use POST");
    }

    $input = json_decode(file_get_contents('php://input'), true);

    if (empty($input['email']) || empty($input['password'])) {
        throw new InvalidArgumentException('email y password son requeridos');
    }

    $auth = new Auth();
    $resultado = $auth->login($input['email'], $input['password']);

    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'usuario_id' => $resultado['usuario_id'],
        'email' => $resultado['email'],
        'nombre' => $resultado['nombre'],
        'rol' => $resultado['rol'],
        'mensaje' => 'Autenticado correctamente',
    ]);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error interno del servidor']);
}
