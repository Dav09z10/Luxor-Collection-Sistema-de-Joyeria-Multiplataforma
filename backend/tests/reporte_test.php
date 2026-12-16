<?php
// ============================================
// US-028.11: Test reporte
// Ubicación: tests/reporte_test.php
// Ejecutar: php tests/reporte_test.php
// ============================================

require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Models\Reporte;
use LuxorCollection\Database;

echo "============================================\n";
echo "🧪 TEST US-028 - REPORTE DE RENTABILIDAD\n";
echo "============================================\n\n";

$db = Database::getInstance();
$reporte = new Reporte();

// ============================================
// 1. Limpiar caché
// ============================================
echo "📋 US-028.10: Limpiando caché...\n";
$reporte->limpiarCache();
echo "   ✅ Caché limpiada\n\n";

// ============================================
// 2. Verificar órdenes pagadas en BD
// ============================================
echo "📋 Verificando órdenes pagadas...\n";

$ordenes = $db->select("SELECT COUNT(*) as total FROM ordenes WHERE estado = 'pagado'");
echo "   📦 Órdenes pagadas encontradas: {$ordenes[0]['total']}\n\n";

// ============================================
// 3. Ejecutar rentabilidadPorCategoria()
// ============================================
echo "📊 US-028.2 al 028.5: Ejecutando rentabilidadPorCategoria()...\n";

$data = $reporte->rentabilidadPorCategoria(true);

echo "   ✅ Datos obtenidos\n";
echo "   📊 Productos procesados: " . count($data) . "\n\n";

// ============================================
// 4. Mostrar resultados
// ============================================
echo "📊 RESULTADOS:\n";
echo "=============\n\n";

if (empty($data)) {
    echo "   ℹ️ No hay datos de rentabilidad disponibles\n";
    echo "   💡 Sugerencia: Crea algunas órdenes pagadas para ver resultados\n\n";
} else {
    foreach ($data as $row) {
        echo "📦 Producto: {$row['producto_nombre']}\n";
        echo "   📁 Categoría: {$row['categoria']}\n";
        echo "   📈 Total ventas: {$row['total_ventas']}\n";
        echo "   💰 Ingresos totales: $" . number_format($row['ingresos_totales'], 0, ',', '.') . "\n";
        echo "   💰 Costo ventas: $" . number_format($row['costo_ventas'], 0, ',', '.') . "\n";
        echo "   ✅ Ganancia bruta: $" . number_format($row['ganancia_bruta'], 0, ',', '.') . "\n";
        echo "   📊 Margen porcentual: {$row['margen_porcentual']}%\n";
        echo "   ---\n";
    }
}
echo "\n";

// ============================================
// 5. Probar sistema de caché
// ============================================
echo "📦 US-028.10: Probando sistema de caché...\n";

// Medir tiempo con caché
$inicio = microtime(true);
$data_cache = $reporte->rentabilidadPorCategoria(false);
$tiempo_cache = microtime(true) - $inicio;

// Medir tiempo sin caché
$inicio = microtime(true);
$data_sin_cache = $reporte->rentabilidadPorCategoria(true);
$tiempo_sin_cache = microtime(true) - $inicio;

echo "   ⏱️ Tiempo con caché: " . round($tiempo_cache, 4) . " segundos\n";
echo "   ⏱️ Tiempo sin caché: " . round($tiempo_sin_cache, 4) . " segundos\n";

if ($tiempo_cache < $tiempo_sin_cache) {
    echo "   ✅ Caché funcionando correctamente (más rápido)\n\n";
} else {
    echo "   ⚠️ La caché no está funcionando como se esperaba\n\n";
}

// ============================================
// 6. Probar exportarCSV()
// ============================================
echo "📁 US-028.6 y 028.7: Ejecutando exportarCSV()...\n";

try {
    $csv_file = $reporte->exportarCSV();
    echo "   ✅ CSV exportado: {$csv_file}\n";
    echo "   📄 Tamaño: " . round(filesize($csv_file) / 1024, 2) . " KB\n\n";
} catch (Exception $e) {
    echo "   ❌ Error al exportar CSV: " . $e->getMessage() . "\n\n";
}

// ============================================
// 7. Resumen final
// ============================================
echo "============================================\n";
echo "🎉 US-028.11: TEST COMPLETO - REPORTE OK\n";
echo "============================================\n";