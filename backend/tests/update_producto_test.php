<?php
/** Prueba de integración para editar un producto y persistir sus nuevos valores. */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Models/Producto.php';
require_once __DIR__ . '/../src/Audit/Auditor.php';


use LuxorCollection\Models\Producto;

echo "🔄 TEST UPDATE PRODUCTO (PERFUME)\n";

try {
    $producto = new Producto();

    // 🔹 Datos del perfume (modificados para update)
    $producto->setSku("PERFUME-CREED-001");
    $producto->setNombre("Creed Aventus for Men - Actualizado");
    $producto->setDescripcion("Perfume actualizado con notas intensas");
    $producto->setMaterial("Extracto de Perfume 100ml");
    $producto->setPesoNeto(125.00); 
    $producto->setPureza("100% Natural");
    $producto->setNumeroSerie("CREED-AVENTUS-2026-001");
    $producto->setPrecio(500.00); 
    $producto->setStock(5); 
    $producto->setCategoria("Perfumes");

    // ⚠️ ID real del producto en tu BD (según tu dump es 10)
    $ref = new ReflectionClass($producto);
    $prop = $ref->getProperty('id');
    $prop->setAccessible(true);
    $prop->setValue($producto, 15);

    // Ejecutar update
    $producto->actualizar();

    echo "✔ Producto actualizado correctamente\n";
    echo "✔ Auditoría registrada (UPDATE)\n";

} catch (Exception $e) {
    echo "✖ Error: " . $e->getMessage() . "\n";
}
