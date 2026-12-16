<?php
/** Prueba que una falla durante la venta revierta las escrituras de la transacción. */

use LuxorCollection\Models\Orden;
use LuxorCollection\Database;

require_once __DIR__ . '/../vendor/autoload.php';

echo "🧪 TEST US-027.12 - Rollback por falta de packaging\n\n";

$db = Database::getInstance();

try {

    // ==========================
    // 1. FORZAR STOCK EN 0
    // ==========================
    $db->execute("
        UPDATE inventario_packaging 
        SET stock = 0 
        WHERE insumo = 'estuche'
    ");

    echo "⚠️ Stock de estuche puesto en 0\n";

    // ==========================
    // 2. CONTAR ÓRDENES ANTES
    // ==========================
    $antes = $db->select("SELECT COUNT(*) as total FROM ordenes")[0]['total'];

    // ==========================
    // 3. INTENTAR VENTA
    // ==========================
    $orden = new Orden();

    $orden
        ->setProductoId(11) // Anillo
        ->setCantidad(1)
        ->setPrecioUnitario(1000000)
        ->procesarPago();

    echo "❌ ERROR: La orden NO debía crearse\n";

} catch (Exception $e) {

    echo "✔ Error capturado correctamente: " . $e->getMessage() . "\n";

    // ==========================
    // 4. VALIDAR ROLLBACK
    // ==========================
    $despues = $db->select("SELECT COUNT(*) as total FROM ordenes")[0]['total'];

    if ($antes != $despues) {
        echo "❌ ERROR: Se creó la orden (no hubo rollback)\n";
        exit;
    }

    // ==========================
    // 5. VALIDAR STOCK NO CAMBIÓ
    // ==========================
    $stock = $db->select("
        SELECT stock FROM inventario_packaging 
        WHERE insumo = 'estuche'
    ")[0]['stock'];

    if ($stock != 0) {
        echo "❌ ERROR: El stock cambió\n";
        exit;
    }

    echo "\n🎉 TEST US-027.12 OK (rollback funcionando)\n";
}