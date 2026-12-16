<?php
/**
 * Wrapper unificado para Alertas
 * Delega al hub central con protección de rol admin
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../vendor/autoload.php';

use LuxorCollection\Middleware\AuthMiddleware;

try {
    $middleware = new AuthMiddleware();
    $validacion = $middleware->validar('alertas', $_SERVER['REQUEST_METHOD']);

    if ($validacion['error']) {
        http_response_code($validacion['autenticado'] ? 403 : 401);
        echo json_encode(['ok' => false, 'error' => $validacion['error']]);
        exit;
    }

    // Registrar auditoría
    AuthMiddleware::registrarAuditoria('alertas', 'acceso', null, $validacion['usuario']['id'] ?? null);

    // Determinar acción sub-específica
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    
    if (strpos($path, 'marcar-leida') !== false && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $url = 'http://localhost/public/api/index.php?action=alertas/marcar-leida';
        $contexto = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => file_get_contents('php://input'),
            ],
        ]);
        $respuesta = @file_get_contents($url, false, $contexto);
    } else {
        // Listar alertas
        $url = 'http://localhost/public/api/index.php?action=alertas';
        $respuesta = @file_get_contents($url);
    }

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
