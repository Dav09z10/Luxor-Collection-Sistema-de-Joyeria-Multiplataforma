<?php
/**
 * Endpoint: POST /api/auth/logout
 * Descripción: Cierra la sesión del usuario
 * 
 * Cumple: HT-59
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/Auth/Auth.php';

use LuxorCollection\Auth\Auth;

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido. Use POST");
    }

    $auth = new Auth();
    $auth->logout();

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Logout exitoso'
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
