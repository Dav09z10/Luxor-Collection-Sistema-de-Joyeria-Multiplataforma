<?php
/**
 * Script para limpiar bloqueos de rate limiting
 * Úsalo cuando el usuario esté bloqueado por intentos fallidos
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/src/Database.php';

use LuxorCollection\Database;

$db = Database::getInstance();

try {
    // Limpiar todos los bloqueos expirados
    $sql = "DELETE FROM rate_limiting 
            WHERE bloqueado_hasta IS NOT NULL 
            AND bloqueado_hasta < NOW()";
    
    $db->execute($sql);
    
    // Mostrar estado actual
    $sql_status = "SELECT email, ip_address, intentos, bloqueado_hasta FROM rate_limiting";
    $registros = $db->select($sql_status);
    
    echo json_encode([
        'success' => true,
        'message' => 'Bloqueos expirados eliminados',
        'registros_actuales' => $registros
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
