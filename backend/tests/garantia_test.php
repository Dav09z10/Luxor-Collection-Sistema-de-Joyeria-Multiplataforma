<?php
/** Prueba de integración para registrar y consultar solicitudes de garantía. */

use LuxorCollection\Models\Garantia;
use LuxorCollection\Database;

require_once __DIR__ . '/../vendor/autoload.php';

echo "🛠 TEST GARANTÍA\n\n";

$db = Database::getInstance();

try {

    // ============================================
    // 1. Definir el ID de orden a usar (MISMO para todo)
    // ============================================
    $orden_id = 9;  // 👈 CAMBIA ESTE ID SI QUIERES USAR OTRO
    
    echo "📌 Usando orden ID: {$orden_id}\n\n";

    // ============================================
    // 2. Obtener producto real
    // ============================================
    $producto = $db->select("SELECT id, precio FROM productos WHERE id = 14"); // 👈 CAMBIA ESTE ID SI QUIERES USAR OTRO

    if (empty($producto)) {
        die("❌ No hay productos\n");
    }

    $producto_id = $producto[0]['id'];
    $precio = $producto[0]['precio'];

    echo "✔ Producto ID: {$producto_id}\n";
    echo "💰 Precio: \${$precio}\n";

    // ============================================
    // 3. Limpiar orden anterior si existe (opcional)
    // ============================================
    $db->execute("DELETE FROM ordenes WHERE id = :id", [':id' => $orden_id]);
    echo "✔ Limpieza de orden anterior (si existía)\n";

    // ============================================
    // 4. Crear nueva orden
    // ============================================
    $db->execute("
        INSERT INTO ordenes (id, producto_id, total, cantidad, estado)
        VALUES (:id, :producto_id, :total, 1, 'pagado')
    ", [
        ':id' => $orden_id,
        ':producto_id' => $producto_id,
        ':total' => $precio
    ]);

    echo "✔ Orden #{$orden_id} creada\n";

    // ============================================
    // 5. Instanciar clase Garantia
    // ============================================
    $garantia = new Garantia();

    // ============================================
    // 6. Registrar entrega (webhook)
    // ============================================
    $garantia->registrarEntrega($orden_id);
    echo "✔ Entrega registrada\n";

    // ============================================
    // 7. Validar garantía
    // ============================================
    $validacion = $garantia->validar($orden_id);

    if (!$validacion['valida']) {
        die("❌ ERROR: Garantía debería estar vigente\n");
    }

    echo "✔ " . $validacion['mensaje'] . "\n";
    echo "✔ Vence en: " . $validacion['vence'] . "\n";

    // ============================================
    // 8. Solicitar reparación
    // ============================================
    $garantia->solicitarReparacion($orden_id, "Falla en el producto - Test automático");
    echo "✔ Reparación solicitada\n";

    // ============================================
    // 9. Verificar en BD que se guardaron las fechas
    // ============================================
    $verificacion = $db->select("
        SELECT fecha_entrega_confirmada, fecha_garantia_vencimiento 
        FROM ordenes 
        WHERE id = :id
    ", [':id' => $orden_id]);

    if (!empty($verificacion)) {
        echo "\n📊 VERIFICACIÓN EN BD:\n";
        echo "   📅 Fecha entrega: " . ($verificacion[0]['fecha_entrega_confirmada'] ?? 'NULL') . "\n";
        echo "   📅 Vencimiento garantía: " . ($verificacion[0]['fecha_garantia_vencimiento'] ?? 'NULL') . "\n";
    }

    echo "\n🎉 TEST GARANTÍA COMPLETO OK\n";

} catch (Exception $e) {
    echo "❌ ERROR: " . $e->getMessage() . "\n";
}