<?php
// ============================================
// US-028.8: Crear endpoint rentabilidad
// Ubicación: public/api/reportes/rentabilidad.php
// Método: GET
// 
// Ejemplo: http://localhost:8000/api/reportes/rentabilidad.php
//          http://localhost:8000/api/reportes/rentabilidad.php?forzar=true
// ============================================

require_once __DIR__ . '/../../../vendor/autoload.php';

use LuxorCollection\Models\Reporte;

header('Content-Type: application/json');

try {
    $reporte = new Reporte();
    
    // Parámetro opcional: forzar=true ignora caché
    $forzar = isset($_GET['forzar']) && $_GET['forzar'] === 'true';
    
    // Obtener datos
    $data = $reporte->rentabilidadPorCategoria($forzar);
    
    echo json_encode([
        'ok' => true,
        'data' => $data,
        'cached' => !$forzar,
        'total_productos' => count($data),
        'timestamp' => date('Y-m-d H:i:s')
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage()
    ]);
}