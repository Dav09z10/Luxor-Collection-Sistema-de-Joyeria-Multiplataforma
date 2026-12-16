<?php

use LuxorCollection\Database;

require_once __DIR__ . '/../../../vendor/autoload.php';

header('Content-Type: application/json');

try {
    $db = Database::getInstance();

    // Consulta simple SIN JOIN a usuarios
    $sql = "
        SELECT 
            d.id,
            d.orden_id,
            d.motivo,
            d.es_defecto,
            d.estado,
            d.razon_rechazo,
            d.creado_en,
            p.id as producto_id,
            p.nombre as producto_nombre
        FROM solicitudes_devolucion d
        JOIN ordenes o ON d.orden_id = o.id
        JOIN productos p ON o.producto_id = p.id
        ORDER BY d.creado_en DESC
    ";

    $resultados = $db->select($sql);

    echo json_encode($resultados);

} catch (Exception $e) {
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage()
    ]);
}