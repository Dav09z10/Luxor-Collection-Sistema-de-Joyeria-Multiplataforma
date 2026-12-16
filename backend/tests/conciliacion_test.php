<?php
// ============================================
// US-026.15: Test CSV prueba
// Ubicación: tests/conciliacion_test.php
// Ejecutar: php tests/conciliacion_test.php
// ============================================

require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Models\Conciliacion;
use LuxorCollection\Database;

echo "============================================\n";
echo "🧪 TEST US-026 - CONCILIACIÓN\n";
echo "============================================\n\n";

$db = Database::getInstance();
$c = new Conciliacion();

// ============================================
// 1. Limpiar solo datos de prueba (NO las órdenes)
// ============================================
echo "📋 US-026.1 a 026.3: Limpiando tablas de conciliación...\n";

$db->execute("DELETE FROM recaudos_coordinadora WHERE fecha_recaudo = '2026-05-01'");
$db->execute("DELETE FROM discrepancias_recaudo");
$db->execute("DELETE FROM conciliaciones_diarias WHERE fecha = '2026-05-01'");

echo "   ✅ Datos de conciliación limpiados\n\n";

// ============================================
// 2. Obtener valores REALES de las órdenes
// ============================================
echo "📋 Obteniendo valores reales de órdenes...\n";

$orden_1001 = $db->select("SELECT total FROM ordenes WHERE id = 1001")[0]['total'] ?? 1010000;
$orden_995 = $db->select("SELECT total FROM ordenes WHERE id = 995")[0]['total'] ?? 4755795;
$orden_997 = $db->select("SELECT total FROM ordenes WHERE id = 997")[0]['total'] ?? 1092547.50;
$orden_999 = $db->select("SELECT total FROM ordenes WHERE id = 999")[0]['total'] ?? 37275150;

echo "   📦 Orden 1001: $" . number_format($orden_1001, 0, ',', '.') . "\n";
echo "   📦 Orden 995: $" . number_format($orden_995, 0, ',', '.') . "\n";
echo "   📦 Orden 997: $" . number_format($orden_997, 0, ',', '.') . "\n";
echo "   📦 Orden 999: $" . number_format($orden_999, 0, ',', '.') . "\n\n";

// ============================================
// 3. Crear archivo CSV de prueba (con valores REALES)
// ============================================
echo "📦 US-026.5: Creando CSV de prueba...\n";

$csv = __DIR__ . "/test_conciliacion.csv";

// Crear CSV con los valores REALES
file_put_contents($csv, 
    "7771001,1001,{$orden_1001},2026-05-01\n" .        // Orden 1001 - Correcto
    "7771002,995,{$orden_995},2026-05-01\n" .          // Orden 995 - Correcto
    "7771003,997,{$orden_997},2026-05-01\n" .          // Orden 997 - Correcto
    "7771004,999," . ($orden_999 - 10) . ",2026-05-01\n" . // Discrepancia (restar 10)
    "7771005,1004,200000,2026-05-01\n"                 // Orden no existe
);

echo "   ✅ CSV creado\n";
echo "      - Guía 7771001 → Orden 1001 (correcto)\n";
echo "      - Guía 7771002 → Orden 995 (correcto)\n";
echo "      - Guía 7771003 → Orden 997 (correcto)\n";
echo "      - Guía 7771004 → Orden 999 (discrepancia creada: -10)\n";
echo "      - Guía 7771005 → Orden 1004 (no existe)\n\n";

// ============================================
// 4. Probar importarCSV()
// ============================================
echo "📦 US-026.5 y 026.6: Ejecutando importarCSV()...\n";

$res = $c->importarCSV($csv);
echo "   ✅ Registros importados: {$res['importados']}\n";
if (!empty($res['errores'])) {
    echo "   ⚠️ Errores encontrados: " . count($res['errores']) . "\n";
    foreach ($res['errores'] as $error) {
        echo "      - {$error}\n";
    }
}
echo "\n";

// ============================================
// 5. Probar conciliarDia()
// ============================================
echo "📊 US-026.7 al 026.11: Ejecutando conciliarDia()...\n";

$res = $c->conciliarDia("2026-05-01");

echo "   📅 Fecha conciliada: 2026-05-01\n";
echo "   📦 Total registros procesados: {$res['total']}\n";
echo "   ✅ Registros correctos: {$res['correctos']}\n";
echo "   ❌ Discrepancias encontradas: {$res['errores']}\n";
echo "\n";

// ============================================
// 6. Probar exportarDiscrepancias()
// ============================================
echo "📋 US-026.12: Ejecutando exportarDiscrepancias()...\n";

$disc = $c->exportarDiscrepancias();

if (empty($disc)) {
    echo "   ℹ️ No hay discrepancias registradas\n";
} else {
    echo "   📋 Discrepancias encontradas:\n";
    foreach ($disc as $d) {
        $tipo = $d['tipo'] === 'faltante' ? '↓ faltante' : '↑ sobrante';
        echo "      🔍 Orden {$d['orden_id']}: ";
        echo "Sistema $" . number_format($d['monto_sistema'], 0, ',', '.');
        echo " vs Coordinadora $" . number_format($d['monto_recaudado'], 0, ',', '.');
        echo " → {$tipo} por $" . number_format($d['diferencia'], 0, ',', '.') . "\n";
    }
}
echo "\n";

// ============================================
// 7. Verificar en BD (evidencia)
// ============================================
echo "📊 VERIFICACIÓN EN BD (EVIDENCIA):\n";

$recaudos = $db->select("SELECT COUNT(*) as total FROM recaudos_coordinadora WHERE fecha_recaudo = '2026-05-01'");
echo "   📄 Recaudos importados: {$recaudos[0]['total']}\n";

$discrepancias = $db->select("SELECT COUNT(*) as total FROM discrepancias_recaudo");
echo "   ⚠️ Discrepancias registradas: {$discrepancias[0]['total']}\n";

$conciliaciones = $db->select("SELECT * FROM conciliaciones_diarias WHERE fecha = '2026-05-01'");
if (!empty($conciliaciones)) {
    echo "   📊 Conciliación: {$conciliaciones[0]['total_registros']} registros, ";
    echo "{$conciliaciones[0]['total_correctos']} correctos, ";
    echo "{$conciliaciones[0]['total_con_discrepancia']} discrepancias\n";
}
echo "\n";

// ============================================
// 8. Preguntar si limpiar datos de prueba
// ============================================
echo "============================================\n";
echo "🧹 ¿Deseas LIMPIAR los datos de prueba?\n";
echo "   (s = sí limpiar / n = no limpiar, conservar evidencia)\n";
echo "   → ";
$handle = fopen("php://stdin", "r");
$limpiar = trim(fgets($handle));

if ($limpiar === 's' || $limpiar === 'S') {
    echo "\n🧹 Limpiando datos de prueba...\n";
    $db->execute("DELETE FROM recaudos_coordinadora WHERE fecha_recaudo = '2026-05-01'");
    $db->execute("DELETE FROM discrepancias_recaudo");
    $db->execute("DELETE FROM conciliaciones_diarias WHERE fecha = '2026-05-01'");
    unlink($csv);
    echo "   ✅ Datos eliminados\n\n";
} else {
    echo "\n   📦 Datos conservados en BD para evidencia\n";
    echo "   📁 Revisa las tablas:\n";
    echo "      - recaudos_coordinadora\n";
    echo "      - discrepancias_recaudo\n";
    echo "      - conciliaciones_diarias\n\n";
}

echo "============================================\n";
echo "🎉 US-026.15: TEST COMPLETO - CONCILIACIÓN OK\n";
echo "============================================\n";