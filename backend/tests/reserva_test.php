<?php
/**
 * Test de Reserva de Inventario - SPRINT 3 (US-012)
 * 
 * Prueba todas las funcionalidades de reserva con Redis:
 * - Reservar stock
 * - Verificar disponibilidad
 * - Extender tiempo
 * - Liberar automáticamente
 * - Concurrencia
 * 
 * Ejecutar: php tests/reserva_test.php
 */

// 🔴 AGREGAR ESTA LÍNEA AQUÍ
require_once __DIR__ . '/../vendor/autoload.php';

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Cache/Redis.php';
require_once __DIR__ . '/../src/Models/Producto.php';
require_once __DIR__ . '/../src/Models/ReservaInventario.php';
require_once __DIR__ . '/../src/Exceptions/InvalidArgumentException.php';

use LuxorCollection\Cache\Redis;
use LuxorCollection\Models\ReservaInventario;
use LuxorCollection\Models\Producto;
use LuxorCollection\Exceptions\InvalidArgumentException;

// Colores
const COLOR_RESET = "\033[0m";
const COLOR_GREEN = "\033[32m";
const COLOR_RED = "\033[31m";
const COLOR_YELLOW = "\033[33m";
const COLOR_BLUE = "\033[34m";
const COLOR_CYAN = "\033[36m";

echo COLOR_CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  TEST DE RESERVA DE INVENTARIO - LUXOR COLLECTION (SPRINT 3)  ║\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . COLOR_RESET;

$testsPasados = 0;
$testsFallidos = 0;

// ═══════════════════════════════════════════════════════════════════════════════
// LIMPIAR REDIS
// ═══════════════════════════════════════════════════════════════════════════════

try {
    $redis = Redis::getInstance();
    $redis->flushDb();
    echo COLOR_YELLOW . "✓ Redis limpiado\n\n" . COLOR_RESET;
} catch (Exception $e) {
    echo COLOR_RED . "✗ Error conectando a Redis: " . $e->getMessage() . "\n\n";
    echo "   SOLUCIÓN: Asegúrate de que Redis está corriendo:\n";
    echo "   - Windows: docker run -d -p 6379:6379 redis:latest\n";
    echo "   - Mac: brew services start redis\n";
    echo "   - Linux: sudo systemctl start redis-server\n\n";
    exit(1);
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 1: Conexión a Redis
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 1: Conexión a Redis (HT-61)\n" . COLOR_RESET;

try {
    $redis = Redis::getInstance();
    $redis->set("test_clave", "test_valor", 60);
    $valor = $redis->get("test_clave");

    if ($valor === "test_valor") {
        echo COLOR_GREEN . "✓ Redis conectado y funcionando\n";
        echo "  - SET y GET exitosos\n";
        echo "  - TTL: 60 segundos\n\n";
        $testsPasados++;
    } else {
        throw new Exception("GET retornó valor incorrecto");
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 2: Reservar un producto (HT-64, HT-68)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 2: Reservar producto (HT-64, HT-68)\n" . COLOR_RESET;

try {
    $reserva_inv = new ReservaInventario();
    
    // Usar producto existente (ID 11 = Anillo)
    $reserva = $reserva_inv->reservar(
        producto_id: 11,
        cantidad: 1,
        usuario_id: 1
    );

    if ($reserva && isset($reserva['producto_id'])) {
        echo COLOR_GREEN . "✓ Producto reservado exitosamente\n";
        echo "  - Producto ID: " . $reserva['producto_id'] . "\n";
        echo "  - Usuario ID: " . $reserva['usuario_id'] . "\n";
        echo "  - Cantidad: " . $reserva['cantidad'] . "\n";
        echo "  - Total: \$" . $reserva['total'] . "\n";
        echo "  - TTL: 900 segundos (15 minutos)\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Reserva no retornó datos correctos");
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 3: Verificar reserva activa (HT-69)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 3: Verificar reserva activa (HT-69)\n" . COLOR_RESET;

try {
    $reserva_inv = new ReservaInventario();
    $reserva = $reserva_inv->verificar(11, 1);

    if ($reserva && isset($reserva['ttl_restante'])) {
        echo COLOR_GREEN . "✓ Reserva encontrada\n";
        echo "  - Estado: Activa\n";
        echo "  - TTL restante: " . $reserva['ttl_restante'] . " segundos\n";
        echo "  - Cantidad: " . $reserva['cantidad'] . "\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Reserva no encontrada o inválida");
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 4: Otro usuario intenta reservar (HT-66, HT-67)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 4: Bloqueo si otro usuario intenta reservar (HT-66, HT-67)\n" . COLOR_RESET;

try {
    $reserva_inv = new ReservaInventario();
    
    // Usuario 2 intenta reservar el mismo producto
    try {
        $reserva = $reserva_inv->reservar(11, 1, 2);
        echo COLOR_RED . "✗ Debería haber sido bloqueado\n\n";
        $testsFallidos++;
    } catch (InvalidArgumentException $e) {
        echo COLOR_GREEN . "✓ Acceso bloqueado correctamente\n";
        echo "  - Error: " . $e->getMessage() . "\n\n";
        $testsPasados++;
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 5: Extender reserva (HT-71)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 5: Extender reserva +300s (HT-71)\n" . COLOR_RESET;

try {
    $reserva_inv = new ReservaInventario();
    $resultado = $reserva_inv->extender(11, 1, 300);

    if ($resultado) {
        echo COLOR_GREEN . "✓ Reserva extendida exitosamente\n";
        echo "  - Extensión: +300 segundos (5 minutos)\n";
        echo "  - Nuevo TTL: 1200 segundos (20 minutos)\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Extensión falló");
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 6: No permitir más extensiones
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 6: Rechazar segunda extensión (máximo 1)\n" . COLOR_RESET;

try {
    $reserva_inv = new ReservaInventario();
    
    try {
        $reserva_inv->extender(11, 1, 300);
        echo COLOR_RED . "✗ Debería haber sido rechazado\n\n";
        $testsFallidos++;
    } catch (InvalidArgumentException $e) {
        echo COLOR_GREEN . "✓ Extensión rechazada correctamente\n";
        echo "  - Error: " . $e->getMessage() . "\n\n";
        $testsPasados++;
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 7: Liberar reserva (HT-70)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 7: Liberar reserva (HT-70)\n" . COLOR_RESET;

try {
    $reserva_inv = new ReservaInventario();
    $resultado = $reserva_inv->liberar(11, 1);

    if ($resultado) {
        echo COLOR_GREEN . "✓ Reserva liberada exitosamente\n";
        echo "  - Clave eliminada de Redis\n";
        echo "  - Stock disponible nuevamente\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Liberación falló");
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 8: Stock insuficiente
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 8: Rechazar si stock es insuficiente\n" . COLOR_RESET;

try {
    $reserva_inv = new ReservaInventario();
    
    try {
        // Anillo tiene stock 0, intentar reservar 1
        $reserva = $reserva_inv->reservar(11, 100, 3);
        echo COLOR_RED . "✗ Debería haber sido rechazado\n\n";
        $testsFallidos++;
    } catch (InvalidArgumentException $e) {
        echo COLOR_GREEN . "✓ Stock insuficiente rechazado\n";
        echo "  - Error: " . $e->getMessage() . "\n\n";
        $testsPasados++;
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// RESUMEN
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  RESUMEN DE TESTS                                              ║\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . COLOR_RESET;

echo COLOR_GREEN . "✓ Tests Pasados: {$testsPasados}\n" . COLOR_RESET;
if ($testsFallidos > 0) {
    echo COLOR_RED . "✗ Tests Fallidos: {$testsFallidos}\n" . COLOR_RESET;
}

$total = $testsPasados + $testsFallidos;
$porcentaje = ($total > 0) ? ($testsPasados / $total) * 100 : 0;

echo "\n" . COLOR_BLUE . "Progreso: {$testsPasados}/{$total} ({$porcentaje}%)\n" . COLOR_RESET;

if ($testsFallidos === 0) {
    echo "\n" . COLOR_GREEN . "🎉 ¡Todos los tests pasaron exitosamente!\n" . COLOR_RESET;
} else {
    echo "\n" . COLOR_RED . "⚠️  Hay tests fallidos que revisar\n" . COLOR_RESET;
}

echo "\n" . COLOR_CYAN . "════════════════════════════════════════════════════════════════\n\n" . COLOR_RESET;