<?php
/**
 * Endpoint: POST /api/auth/login
 * Descripción: Autentica un usuario y crea sesión
 * 
 * Body JSON:
 * {
 *   "email": "usuario@example.com",
 *   "password": "Contraseña123!"
 * }
 * 
 * Response:
 * {
 *   "success": true,
 *   "usuario_id": 1,
 *   "email": "usuario@example.com",
 *   "nombre": "Juan Pérez",
 *   "rol": "cliente"
 * }
 * 
 * Cumple: HT-59
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/Auth/Auth.php';
require_once __DIR__ . '/../../src/Auth/RateLimiter.php';
require_once __DIR__ . '/../../src/Exceptions/InvalidArgumentException.php';




use LuxorCollection\Auth\Auth;
use LuxorCollection\Exceptions\InvalidArgumentException;

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new InvalidArgumentException("Método no permitido. Use POST");
    }

    $input = json_decode(file_get_contents('php://input'), true);

    if (!$input) {
        throw new InvalidArgumentException("Body JSON inválido");
    }

    $email = $input['email'] ?? null;
    $password = $input['password'] ?? null;

    if (!$email || !$password) {
        throw new InvalidArgumentException("Campos requeridos: email, password");
    }

    // Realizar login
    $auth = new Auth();
    $usuario = $auth->login($email, $password);

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Login exitoso',
        'usuario_id' => $usuario['usuario_id'],
        'email' => $usuario['email'],
        'nombre' => $usuario['nombre'],
        'rol' => $usuario['rol'],
        'token' => $usuario['token'],
    ]);

} catch (InvalidArgumentException $e) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error interno del servidor',
        'details' => $e->getMessage()
    ]);
}
