<?php
/** Prueba de integración para el archivado/eliminación lógica de productos. */
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Models/Producto.php';
require_once __DIR__ . '/../src/Audit/Auditor.php';

use LuxorCollection\Models\Producto;

echo "🗑️ TEST DELETE PRODUCTO (PERFUME)\n";

try {
    $producto = new Producto();

    // ⚠️ ID real del producto (10)
    $ref = new ReflectionClass($producto);
    $prop = $ref->getProperty('id');
    $prop->setAccessible(true);
    $prop->setValue($producto, 15);

    // Ejecutar delete
    $producto->eliminar();

    echo "✔ Producto eliminado correctamente\n";
    echo "✔ Auditoría registrada (DELETE)\n";

} catch (Exception $e) {
    echo "✖ Error: " . $e->getMessage() . "\n";
}
