<?php
// ============================================
// US-029.11: Crear endpoint alertas
// Ubicación: public/api/alertas/listar.php
// Método: GET
// ============================================

require_once __DIR__ . '/../../../vendor/autoload.php';

use LuxorCollection\Models\Alerta;

header('Content-Type: application/json');

try {
    $alerta = new Alerta();
    $solo_no_leidas = !isset($_GET['todas']) || $_GET['todas'] !== 'true';
    
    $data = $alerta->obtenerAlertas($solo_no_leidas);
    $stats = $alerta->obtenerEstadisticas();
    
    echo json_encode([
        'ok' => true,
        'data' => $data,
        'estadisticas' => $stats,
        'timestamp' => date('Y-m-d H:i:s')
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage()
    ]);
}