<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../../../vendor/autoload.php';
use LuxorCollection\Database;

try {
    $db = Database::getInstance();
    
    // HT-192: Buscamos órdenes pagadas que no tengan un checklist aprobado aún
    $sql = "SELECT id, creado_en FROM ordenes 
            WHERE estado = 'pagado' 
            AND id NOT IN (SELECT orden_id FROM checklist_calidad WHERE aprobado = 1)
            ORDER BY creado_en DESC";
            
    $ordenes = $db->select($sql);
    
    echo json_encode(['success' => true, 'ordenes' => $ordenes]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}