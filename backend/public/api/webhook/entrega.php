<?php
/**
 * Endpoint heredado para registrar la confirmación de entrega de una orden.
 * Recibe el identificador de orden por POST y delega al modelo Garantia.
 */

use LuxorCollection\Models\Garantia;

require_once __DIR__ . '/../../../vendor/autoload.php';

header('Content-Type: application/json');

$orden_id = $_POST['orden_id'] ?? null;

if (!$orden_id) {
    echo json_encode(['ok' => false, 'error' => 'orden_id requerido']);
    exit;
}

$garantia = new Garantia();
$result = $garantia->registrarEntrega((int)$orden_id);

echo json_encode([
    'ok' => $result
]);
