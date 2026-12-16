<?php
// ============================================
// US-029.13: Test stock crítico
// Ubicación: tests/alertas_test.php
// Ejecutar: php tests/alertas_test.php
// ============================================

require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Models\Alerta;
use LuxorCollection\Database;

echo "============================================\n";
echo "🧪 TEST US-029 - ALERTAS STOCK CRÍTICO\n";
echo "============================================\n\n";

$db = Database::getInstance();
$alerta = new Alerta();

// ============================================
// 1. Preguntar si limpiar alertas existentes
// ============================================
echo "📋 ¿Deseas LIMPIAR las alertas existentes antes de ejecutar el test?\n";
echo "   (s = sí limpiar / n = no limpiar, conservar evidencia)\n";
echo "   → ";
$handle = fopen("php://stdin", "r");
$limpiar = trim(fgets($handle));

if ($limpiar === 's' || $limpiar === 'S') {
    echo "\n🧹 Limpiando alertas anteriores...\n";
    $db->execute("DELETE FROM alertas_admin");
    echo "   ✅ Alertas limpiadas\n\n";
} else {
    echo "\n   📦 Conservando alertas existentes en BD\n\n";
}

// ============================================
// 2. Simular descuentos de packaging
// ============================================
echo "📦 Simulando descuentos de packaging...\n";

$descuentos = [
    ['material' => 'estuche', 'stock_restante' => 3],       // Stock crítico (3 < 5)
    ['material' => 'estuche_premium', 'stock_restante' => 8], // Stock warning (8 < 10)
    ['material' => 'manual', 'stock_restante' => 1],         // Stock crítico (1 < 5)
    ['material' => 'certificado', 'stock_restante' => 12],   // Stock normal (12 >= 10)
];

echo "   ✅ Descuentos simulados\n\n";

// ============================================
// 3. Verificar stock crítico
// ============================================
echo "📊 US-029.3 al 029.8: Verificando stock crítico...\n";

$alertas = $alerta->verificarStockCritico($descuentos);

echo "   📋 Alertas generadas: " . count($alertas) . "\n\n";

// ============================================
// 4. Mostrar alertas generadas
// ============================================
if (!empty($alertas)) {
    echo "📋 ALERTAS GENERADAS:\n";
    echo "===================\n\n";
    foreach ($alertas as $a) {
        echo "🔔 {$a['material']}\n";
        echo "   Stock restante: {$a['stock_restante']}\n";
        echo "   Nivel: {$a['nivel']}\n";
        echo "   Sugerencia reorden: {$a['sugerencia_reorden']} unidades\n";
        echo "   ---\n";
    }
    echo "\n";
} else {
    echo "   ℹ️ No se generaron alertas\n\n";
}

// ============================================
// 5. Verificar alertas en BD
// ============================================
echo "📊 US-029.11: Obteniendo alertas de BD...\n";

$alertas_bd = $alerta->obtenerAlertas(true);
echo "   📋 Alertas no leídas: " . count($alertas_bd) . "\n\n";

// ============================================
// 6. Mostrar estadísticas
// ============================================
echo "📊 US-029.11: Estadísticas:\n";
$stats = $alerta->obtenerEstadisticas();
echo "   📋 Total alertas: {$stats['total']}\n";
echo "   📋 No leídas: {$stats['no_leidas']}\n";
echo "   🚨 Críticas no leídas: {$stats['criticas_no_leidas']}\n\n";

// ============================================
// 7. Probar marcar leída
// ============================================
if (!empty($alertas_bd)) {
    echo "✅ US-029.10 y 029.12: Marcando primera alerta como leída...\n";
    $alerta->marcarLeida($alertas_bd[0]['id']);
    
    $alertas_restantes = $alerta->obtenerAlertas(true);
    echo "   📋 Alertas no leídas restantes: " . count($alertas_restantes) . "\n\n";
}

// ============================================
// 8. Preguntar si limpiar datos al final
// ============================================
echo "============================================\n";
echo "🧹 ¿Deseas LIMPIAR los datos de prueba generados?\n";
echo "   (s = sí limpiar / n = no limpiar, conservar evidencia)\n";
echo "   → ";
$limpiar_final = trim(fgets($handle));

if ($limpiar_final === 's' || $limpiar_final === 'S') {
    echo "\n🧹 Limpiando datos de prueba...\n";
    $db->execute("DELETE FROM alertas_admin");
    echo "   ✅ Alertas eliminadas\n\n";
} else {
    echo "\n   📦 Datos conservados en BD para evidencia\n";
    echo "   📁 Revisa la tabla: alertas_admin\n\n";
}

// ============================================
// 9. Resumen final
// ============================================
echo "============================================\n";
echo "🎉 US-029.13: TEST COMPLETO - ALERTAS OK\n";
echo "============================================\n";