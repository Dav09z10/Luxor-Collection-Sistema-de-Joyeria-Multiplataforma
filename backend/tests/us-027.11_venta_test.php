<?php
/** Prueba de integración del flujo de venta y persistencia de una orden. */

use LuxorCollection\Models\Orden;
use LuxorCollection\Database;

require_once __DIR__ . '/../vendor/autoload.php';

echo "🧪 TEST US-027.11 - Venta descuenta packaging\n\n";

$db = Database::getInstance();

try {

    // ==========================
    // 1. STOCK ANTES
    // ==========================
    $antes = $db->select("
        SELECT insumo, stock 
        FROM inventario_packaging 
        WHERE insumo IN ('estuche', 'certificado')
    ");

    echo "📦 Stock ANTES:\n";
    print_r($antes);

    // ==========================
    // 2. CREAR ORDEN (VENTA)
    // ==========================
    $orden = new Orden();

    $orden_id = $orden
        ->setProductoId(11) // 🔥 Anillo
        ->setCantidad(1)
        ->setPrecioUnitario(1000000)
        ->procesarPago();

    echo "✔ Orden creada ID: $orden_id\n";

    // ==========================
    // 3. STOCK DESPUÉS
    // ==========================
    $despues = $db->select("
        SELECT insumo, stock 
        FROM inventario_packaging 
        WHERE insumo IN ('estuche', 'certificado')
    ");

    echo "\n📦 Stock DESPUÉS:\n";
    print_r($despues);

    // ==========================
    // 4. VALIDACIÓN
    // ==========================
    $ok = true;

    foreach ($antes as $index => $item) {
        $stockAntes = $item['stock'];
        $stockDespues = $despues[$index]['stock'];

        if ($stockAntes - 1 != $stockDespues) {
            $ok = false;
        }
    }

    if (!$ok) {
        throw new Exception("El stock no se descontó correctamente");
    }

    echo "\n🎉 TEST US-027.11 OK\n";

} catch (Exception $e) {
    echo "\n❌ ERROR: " . $e->getMessage() . "\n";
}