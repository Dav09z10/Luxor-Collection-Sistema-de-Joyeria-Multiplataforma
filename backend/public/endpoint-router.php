<?php
/**
 * Router unificado para endpoints
 * Mapea endpoints dispersos al hub central
 * Uso: /public/endpoint.php?endpoint=ruta&method=GET
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';

// Mapeos de endpoints antiguos al nuevo hub
$mapeos = [
    // Auth
    'auth/login' => ['hub_action' => 'auth/login', 'requires_auth' => false],
    'auth/logout' => ['hub_action' => 'auth/logout', 'requires_auth' => true],
    'auth/registro' => ['hub_action' => 'auth/registro', 'requires_auth' => false],
    
    // Productos
    'productos' => ['hub_action' => 'productos', 'requires_auth' => false],
    'productos/crear' => ['hub_action' => 'productos/crear', 'requires_auth' => true, 'require_role' => 'admin'],
    'productos/actualizar' => ['hub_action' => 'productos/actualizar', 'requires_auth' => true, 'require_role' => 'admin'],
    'productos/eliminar' => ['hub_action' => 'productos/eliminar', 'requires_auth' => true, 'require_role' => 'admin'],
    'productos/archivados' => ['hub_action' => 'productos/archivados', 'requires_auth' => true, 'require_role' => 'admin'],
    'productos/restaurar' => ['hub_action' => 'productos/restaurar', 'requires_auth' => true, 'require_role' => 'admin'],
    'administradores/crear' => ['hub_action' => 'administradores/crear', 'requires_auth' => true, 'require_role' => 'admin'],
    
    // Precios
    'precios/actualizar' => ['hub_action' => 'precios/actualizar', 'requires_auth' => true, 'require_role' => 'admin'],
    'precios/estado' => ['hub_action' => 'precios/estado', 'requires_auth' => false],
    'precios/historial' => ['hub_action' => 'precios/historial-proveedores', 'requires_auth' => true, 'require_role' => 'admin'],
    
    // KYC
    'kyc/listar' => ['hub_action' => 'kyc/listar', 'requires_auth' => true, 'require_role' => 'admin'],
    'kyc/evaluar-necesidad' => ['hub_action' => 'kyc/evaluar', 'requires_auth' => true, 'require_role' => 'admin'],
    'kyc/estado' => ['hub_action' => 'kyc/estado', 'requires_auth' => true],
    
    // Alertas
    'alertas' => ['hub_action' => 'alertas', 'requires_auth' => true, 'require_role' => 'admin'],
    'alertas/marcar-leida' => ['hub_action' => 'alertas/marcar-leida', 'requires_auth' => true, 'require_role' => 'admin'],
    
    // Conciliación
    'conciliacion/reporte' => ['hub_action' => 'conciliacion/reporte', 'requires_auth' => true, 'require_role' => 'contable'],
    
    // Reportes
    'reportes/rentabilidad' => ['hub_action' => 'reportes/rentabilidad', 'requires_auth' => true, 'require_role' => 'admin'],
    
    // Validaciones (público)
    'validaciones/cod' => ['hub_action' => 'validaciones/cod', 'requires_auth' => false],
    
    // Health
    'health' => ['hub_action' => 'health', 'requires_auth' => false],
];

/** Envía una respuesta JSON del adaptador de rutas y detiene su ejecución. */
function responder(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $endpoint = $_GET['endpoint'] ?? $_POST['endpoint'] ?? null;

    if (!$endpoint) {
        responder([
            'ok' => false,
            'error' => 'Parámetro "endpoint" es requerido',
            'ejemplo' => '?endpoint=auth/login&action=POST',
        ], 400);
    }

    if (!isset($mapeos[$endpoint])) {
        responder([
            'ok' => false,
            'error' => 'Endpoint no encontrado: ' . $endpoint,
            'disponibles' => array_keys($mapeos),
        ], 404);
    }

    $config = $mapeos[$endpoint];
    $metodo = $_SERVER['REQUEST_METHOD'];
    $hubAction = $config['hub_action'];

    // Construir URL del hub central
    $parametrosHub = ['action' => $hubAction];
    
    // Pasar parámetros GET
    foreach ($_GET as $key => $value) {
        if ($key !== 'endpoint') {
            $parametrosHub[$key] = $value;
        }
    }

    $urlHub = '/public/api/index.php?' . http_build_query($parametrosHub);

    // Realizar llamada interna al hub
    $contexto = stream_context_create([
        'http' => [
            'method' => $metodo,
            'header' => "Content-Type: application/json\r\n",
            'content' => $metodo === 'POST' || $metodo === 'PUT' ? file_get_contents('php://input') : null,
        ],
    ]);

    $respuesta = @file_get_contents('http://localhost' . $urlHub, false, $contexto);

    if ($respuesta === false) {
        responder([
            'ok' => false,
            'error' => 'No se pudo conectar al hub central',
        ], 503);
    }

    echo $respuesta;

} catch (Throwable $e) {
    responder([
        'ok' => false,
        'error' => 'Error interno',
        'detalle' => $e->getMessage(),
    ], 500);
}
