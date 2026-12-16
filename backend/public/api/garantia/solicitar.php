<?php
/**
 * Endpoint heredado para registrar una solicitud de garantía asociada a una orden.
 * Recibe orden y motivo por POST y responde el resultado del modelo Garantia.
 */

use LuxorCollection\Models\Garantia;

require_once __DIR__ . '/../../../vendor/autoload.php';

header('Content-Type: application/json');

$orden_id = $_POST['orden_id'] ?? null;
$motivo = $_POST['motivo'] ?? '';

if (!$orden_id) {
    echo json_encode(['ok' => false, 'error' => 'orden_id requerido']);
    exit;
}

$garantia = new Garantia();
$result = $garantia->solicitarReparacion((int)$orden_id, $motivo);

echo json_encode($result);
