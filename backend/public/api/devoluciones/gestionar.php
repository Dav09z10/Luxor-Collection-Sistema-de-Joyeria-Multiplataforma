<?php
/**
 * Endpoint heredado para procesar una decisión administrativa sobre una devolución.
 * Recibe la solicitud por POST y delega la persistencia al modelo Garantía/Devolución.
 */

use LuxorCollection\Database;

require_once __DIR__ . '/../../../vendor/autoload.php';

header('Content-Type: application/json');

try {
    $db = Database::getInstance();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido");
    }

    $solicitud_id = $_POST['id'] ?? null;
    $estado = $_POST['estado'] ?? null;
    $razon_rechazo = $_POST['razon_rechazo'] ?? null;

    if (!$solicitud_id || !$estado) {
        throw new Exception("Faltan parámetros");
    }

    if (!in_array($estado, ['aprobado', 'rechazado'])) {
        throw new Exception("Estado no válido");
    }

    if ($estado === 'rechazado' && empty($razon_rechazo)) {
        throw new Exception("Debe proporcionar una razón para rechazar");
    }

    $sql = "
        UPDATE solicitudes_devolucion
        SET estado = :estado,
            razon_rechazo = :razon_rechazo
        WHERE id = :id
    ";

    $db->execute($sql, [
        ':estado' => $estado,
        ':razon_rechazo' => $razon_rechazo,
        ':id' => $solicitud_id
    ]);

    echo json_encode([
        'ok' => true,
        'mensaje' => "Solicitud {$estado}"
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage()
    ]);
}