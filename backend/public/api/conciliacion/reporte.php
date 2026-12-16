<?php
// ============================================
// US-026.14: Crear endpoint reporte
// Ubicación: public/api/conciliacion/reporte.php
// Metodo: GET
// ============================================

require_once __DIR__ . '/../../../vendor/autoload.php';

use LuxorCollection\Models\Conciliacion;

header('Content-Type: application/json');

try {
    // Obtener fecha del parámetro o usar la actual
    $fecha = $_GET['fecha'] ?? date('Y-m-d');

    $conciliacion = new Conciliacion();
    $res = $conciliacion->conciliarDia($fecha);

    echo json_encode([
        'ok' => true,
        'fecha' => $fecha,
        'data' => $res
    ]);

} catch (Exception $e) {
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage()
    ]);
}