<?php
// ============================================
// US-029.12: Crear endpoint marcar leída
// Ubicación: public/api/alertas/marcar-leida.php
// Método: POST
// ============================================

require_once __DIR__ . '/../../../vendor/autoload.php';

use LuxorCollection\Models\Alerta;

header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido");
    }
    
    $alerta_id = $_POST['id'] ?? null;
    
    if (!$alerta_id) {
        throw new Exception("ID de alerta requerido");
    }
    
    $alerta = new Alerta();
    $alerta->marcarLeida($alerta_id);
    
    echo json_encode([
        'ok' => true,
        'mensaje' => 'Alerta marcada como leída'
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage()
    ]);
}