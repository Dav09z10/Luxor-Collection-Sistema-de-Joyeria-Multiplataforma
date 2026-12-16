<?php
/** Prueba manual de concurrencia y consistencia al reservar unidades de inventario. */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Models/Orden.php';

use LuxorCollection\Models\Orden;

$orden = new Orden();

try {
    $orden->procesarPago(11, 1); // usa un producto real
    echo "✔ Compra exitosa\n";
} catch (Exception $e) {
    echo "✖ Error: " . $e->getMessage() . "\n";
}
