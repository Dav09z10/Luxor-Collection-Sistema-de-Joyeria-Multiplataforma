<?php
/** Prueba de integración de creación y gestión de solicitudes de devolución. */

use LuxorCollection\Models\Devolucion;
use LuxorCollection\Database;

require_once __DIR__ . '/../vendor/autoload.php';

echo "🧪 TEST US-020 - DEVOLUCIONES\n";
echo "============================================\n\n";

$db = Database::getInstance();

// ============================================
// Preparación: Limpiar datos de prueba
// ============================================
echo "📋 PREPARACIÓN:\n";
$db->execute("DELETE FROM solicitudes_devolucion WHERE orden_id IN (999, 998, 997, 996, 995)");
$db->execute("DELETE FROM ordenes WHERE id IN (999, 998, 997, 996, 995)");
echo "   ✅ Datos de prueba limpiados\n";

// Obtener productos REALES de tu BD
$producto_normal = $db->select("SELECT id, precio, nombre FROM productos WHERE id = 13");
$producto_grabado = $db->select("SELECT id, precio, nombre FROM productos WHERE id = 11");
$producto_personalizado = $db->select("SELECT id, precio, nombre FROM productos WHERE id = 12");

$precio_normal = $producto_normal[0]['precio'];
$precio_grabado = $producto_grabado[0]['precio'];
$precio_personalizado = $producto_personalizado[0]['precio'];

echo "   ✅ Producto normal (ID 13): {$producto_normal[0]['nombre']} - \$" . number_format($precio_normal, 0, ',', '.') . "\n";
echo "   ✅ Producto grabado (ID 11): {$producto_grabado[0]['nombre']} - \$" . number_format($precio_grabado, 0, ',', '.') . "\n";
echo "   ✅ Producto personalizado (ID 12): {$producto_personalizado[0]['nombre']} - \$" . number_format($precio_personalizado, 0, ',', '.') . "\n\n";

// ============================================
// Escenario 1: Producto normal, SIN defecto (Orden 999)
// ============================================
echo "📦 ESCENARIO 1: Producto normal, sin defecto\n";
echo "--------------------------------------------\n";

$db->execute("
    INSERT INTO ordenes (id, producto_id, cantidad, precio_unitario, subtotal, total, estado)
    VALUES (999, 13, 1, {$precio_normal}, {$precio_normal}, {$precio_normal}, 'pagado')
");

$resultado = Devolucion::solicitar(999, "Cambio de opinión, no me gustó", false);

if ($resultado['ok']) {
    echo "✅ Solicitud creada correctamente (Orden 999)\n";
    echo "   Mensaje: " . $resultado['mensaje'] . "\n";
} else {
    echo "❌ FALLÓ: " . ($resultado['mensaje'] ?? 'error') . "\n";
}
echo "\n";

// ============================================
// Escenario 2: Producto grabado SIN defecto (Orden 998) - Debe rechazar
// ============================================
echo "📦 ESCENARIO 2: Producto grabado, sin defecto\n";
echo "--------------------------------------------\n";

$db->execute("
    INSERT INTO ordenes (id, producto_id, cantidad, precio_unitario, subtotal, total, estado)
    VALUES (998, 11, 1, {$precio_grabado}, {$precio_grabado}, {$precio_grabado}, 'pagado')
");

$resultado = Devolucion::solicitar(998, "No me gustó el diseño", false);

if (!$resultado['ok']) {
    echo "✅ RECHAZADO automáticamente (correcto)\n";
    echo "   Mensaje: " . $resultado['mensaje'] . "\n";
} else {
    echo "❌ FALLÓ: Debió rechazar\n";
}
echo "\n";

// ============================================
// Escenario 3: Producto grabado CON defecto (Orden 997)
// ============================================
echo "📦 ESCENARIO 3: Producto grabado, con defecto\n";
echo "--------------------------------------------\n";

$db->execute("
    INSERT INTO ordenes (id, producto_id, cantidad, precio_unitario, subtotal, total, estado)
    VALUES (997, 11, 1, {$precio_grabado}, {$precio_grabado}, {$precio_grabado}, 'pagado')
");

$resultado = Devolucion::solicitar(997, "El producto llegó rayado y con golpes", true);

if ($resultado['ok']) {
    echo "✅ Solicitud creada como PENDIENTE (correcto)\n";
    echo "   Mensaje: " . $resultado['mensaje'] . "\n";
} else {
    echo "❌ FALLÓ: " . ($resultado['mensaje'] ?? 'error') . "\n";
}
echo "\n";

// ============================================
// Escenario 4: Producto personalizado SIN defecto (Orden 996) - Debe rechazar
// ============================================
echo "📦 ESCENARIO 4: Producto personalizado, sin defecto\n";
echo "------------------------------------------------\n";

$db->execute("
    INSERT INTO ordenes (id, producto_id, cantidad, precio_unitario, subtotal, total, estado)
    VALUES (996, 12, 1, {$precio_personalizado}, {$precio_personalizado}, {$precio_personalizado}, 'pagado')
");

$resultado = Devolucion::solicitar(996, "Cambio de talla", false);

if (!$resultado['ok']) {
    echo "✅ RECHAZADO automáticamente (correcto)\n";
    echo "   Mensaje: " . $resultado['mensaje'] . "\n";
} else {
    echo "❌ FALLÓ: Debió rechazar\n";
}
echo "\n";

// ============================================
// Escenario 5: Producto personalizado CON defecto (Orden 995)
// ============================================
echo "📦 ESCENARIO 5: Producto personalizado, con defecto\n";
echo "------------------------------------------------\n";

$db->execute("
    INSERT INTO ordenes (id, producto_id, cantidad, precio_unitario, subtotal, total, estado)
    VALUES (995, 12, 1, {$precio_personalizado}, {$precio_personalizado}, {$precio_personalizado}, 'pagado')
");

$resultado = Devolucion::solicitar(995, "El grabado está mal hecho, tiene errores", true);

if ($resultado['ok']) {
    echo "✅ Solicitud creada como PENDIENTE (correcto)\n";
    echo "   Mensaje: " . $resultado['mensaje'] . "\n";
} else {
    echo "❌ FALLÓ: " . ($resultado['mensaje'] ?? 'error') . "\n";
}
echo "\n";

// ============================================
// Escenario 6: Orden no existe
// ============================================
echo "📦 ESCENARIO 6: Orden no existe\n";
echo "--------------------------------\n";

$resultado = Devolucion::solicitar(888888, "Motivo cualquiera", false);

if (!$resultado['ok'] && strpos($resultado['mensaje'], 'no encontrada') !== false) {
    echo "✅ Error correcto: Orden no encontrada\n";
    echo "   Mensaje: " . $resultado['mensaje'] . "\n";
} else {
    echo "❌ FALLÓ\n";
}
echo "\n";

// ============================================
// Verificación final en BD
// ============================================
echo "📊 VERIFICACIÓN FINAL EN BASE DE DATOS\n";
echo "============================================\n";

$solicitudes = $db->select("
    SELECT id, orden_id, estado, es_defecto, motivo 
    FROM solicitudes_devolucion 
    WHERE orden_id IN (999, 998, 997, 996, 995)
    ORDER BY orden_id DESC
");

if (empty($solicitudes)) {
    echo "❌ No se encontraron solicitudes\n";
} else {
    echo "✅ Solicitudes encontradas: " . count($solicitudes) . "\n\n";
    foreach ($solicitudes as $s) {
        $defecto = $s['es_defecto'] ? 'CON defecto' : 'SIN defecto';
        echo "   Orden: {$s['orden_id']} | Estado: {$s['estado']} | {$defecto}\n";
        echo "   Motivo: {$s['motivo']}\n\n";
    }
}

// ============================================
// Limpiar datos de prueba (opcional)
// ============================================
echo "🧹 ¿LIMPIAR DATOS DE PRUEBA? (s/n): ";
$handle = fopen("php://stdin", "r");
$respuesta = trim(fgets($handle));

if ($respuesta === 's' || $respuesta === 'S') {
    $db->execute("DELETE FROM solicitudes_devolucion WHERE orden_id IN (999, 998, 997, 996, 995)");
    $db->execute("DELETE FROM ordenes WHERE id IN (999, 998, 997, 996, 995)");
    echo "   ✅ Datos de prueba eliminados\n\n";
} else {
    echo "   📦 Datos de prueba conservados en BD\n\n";
}

// ============================================
// Resumen final
// ============================================
echo "============================================\n";
echo "🎉 TEST DEVOLUCIONES COMPLETO\n";
echo "============================================\n";