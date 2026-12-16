<?php
/**
 * Test de Autenticación - SPRINT 3
 * 
 * Prueba todas las funcionalidades de Auth:
 * - Registro de usuarios
 * - Login con password_verify
 * - Rate limiting (bloqueo tras 5 intentos)
 * - Roles (cliente, admin, sistema)
 * - Logout
 * 
 * Ejecutar: php tests/auth_test.php
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth/Auth.php';
require_once __DIR__ . '/../src/Auth/RateLimiter.php';
require_once __DIR__ . '/../src/Exceptions/InvalidArgumentException.php';

use LuxorCollection\Auth\Auth;
use LuxorCollection\Auth\RateLimiter;
use LuxorCollection\Exceptions\InvalidArgumentException;

// Colores
const COLOR_RESET = "\033[0m";
const COLOR_GREEN = "\033[32m";
const COLOR_RED = "\033[31m";
const COLOR_YELLOW = "\033[33m";
const COLOR_BLUE = "\033[34m";
const COLOR_CYAN = "\033[36m";

echo COLOR_CYAN . "╔════════════════════════════════════════════════════════════════╗\n";
echo "║  TEST DE AUTENTICACIÓN - LUXOR COLLECTION (SPRINT 3)           ║\n";
echo "╚════════════════════════════════════════════════════════════════╝\n" . COLOR_RESET;

$testsPasados = 0;
$testsFallidos = 0;

$testPassword = 'T-' . bin2hex(random_bytes(16)) . '9!';
$adminTestPassword = 'T-' . bin2hex(random_bytes(16)) . '9!';
$wrongPassword = bin2hex(random_bytes(16));
$weakPassword = '123';
$weakTestEmail = 'luxor-weak-' . bin2hex(random_bytes(8)) . '@example.invalid';

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 1: Registro de usuario con contraseña segura
// ═══════════════════════════════════════════════════════════════════════════════

echo "\n" . COLOR_YELLOW . "TEST 1: Registro de usuario (HT-50, HT-51)\n" . COLOR_RESET;

try {
    $auth = new Auth();
    $email_test = 'luxor-auth-' . bin2hex(random_bytes(8)) . '@example.invalid';
    $user_id = $auth->registrar(
        email: $email_test,
        nombre: 'Juan Cliente',
        password: $testPassword,
        rol: 'cliente'
    );

    if ($user_id > 0) {
        echo COLOR_GREEN . "✓ Usuario registrado exitosamente\n";
        echo "  - Email: {$email_test}\n";
        echo "  - ID: {$user_id}\n";
        echo "  - Rol: cliente\n";
        echo "  - Password hasheado con bcrypt (cost 12)\n\n";
        $testsPasados++;
    } else {
        throw new Exception("ID inválido");
    }
} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 2: Email duplicado
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 2: Validación de email único (HT-50)\n" . COLOR_RESET;

try {
    $auth = new Auth();
    $auth->registrar(
        email: $email_test, // Ya existe
        nombre: 'Otro Usuario',
        password: $testPassword
    );

    echo COLOR_RED . "✗ Debería haber fallado\n\n";
    $testsFallidos++;

} catch (InvalidArgumentException $e) {
    echo COLOR_GREEN . "✓ Email duplicado rechazado correctamente\n";
    echo "  - Error: " . $e->getMessage() . "\n\n";
    $testsPasados++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 3: Contraseña débil
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 3: Validación de contraseña fuerte\n" . COLOR_RESET;

try {
    $auth = new Auth();
    $auth->registrar(
        email: $weakTestEmail,
        nombre: 'Usuario Débil',
        password: $weakPassword // Muy débil
    );

    echo COLOR_RED . "✗ Debería haber fallado\n\n";
    $testsFallidos++;

} catch (InvalidArgumentException $e) {
    echo COLOR_GREEN . "✓ Contraseña débil rechazada\n";
    echo "  - Error: " . $e->getMessage() . "\n\n";
    $testsPasados++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 4: Login exitoso (HT-52, HT-56)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 4: Login exitoso con password_verify (HT-52, HT-56)\n" . COLOR_RESET;

try {
    $auth = new Auth();
    $usuario = $auth->login($email_test, $testPassword);

    if (isset($_SESSION['usuario_id'])) {
        echo COLOR_GREEN . "✓ Login exitoso\n";
        echo "  - Usuario ID: " . $usuario['usuario_id'] . "\n";
        echo "  - Email: " . $usuario['email'] . "\n";
        echo "  - Rol: " . $usuario['rol'] . "\n";
        echo "  - Sesión PHP creada\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Sesión no creada");
    }
} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 5: Password incorrecto
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 5: Rechazo de password incorrecto (HT-54)\n" . COLOR_RESET;

try {
    $auth = new Auth();
    $auth->login($email_test, $wrongPassword);

    echo COLOR_RED . "✗ Debería haber fallado\n\n";
    $testsFallidos++;

} catch (InvalidArgumentException $e) {
    echo COLOR_GREEN . "✓ Password incorrecto rechazado\n";
    echo "  - Error: " . $e->getMessage() . "\n\n";
    $testsPasados++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 6: Rate limiting - 5 intentos bloquean 30 minutos (HT-53, HT-55)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 6: Rate limiting - Bloqueo tras 5 intentos (HT-53, HT-55)\n" . COLOR_RESET;

try {
    $auth = new Auth();
    $adminTestEmail = 'luxor-admin-' . bin2hex(random_bytes(8)) . '@example.invalid';

    // Registrar un admin
    $user_id = $auth->registrar(
        email: $adminTestEmail,
        nombre: 'Admin Test',
        password: $adminTestPassword,
        rol: 'admin'
    );

    // Intentar 5 veces con password incorrecto
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    for ($i = 1; $i <= 5; $i++) {
        try {
            $auth->login($adminTestEmail, $wrongPassword);
        } catch (InvalidArgumentException $e) {
            echo COLOR_YELLOW . "  - Intento {$i}/5 fallido\n";
        }
    }

    // El 6to intento debería ser bloqueado
    try {
        $auth->login($adminTestEmail, $wrongPassword);
        echo COLOR_RED . "✗ Debería estar bloqueado después de 5 intentos\n\n";
        $testsFallidos++;
    } catch (InvalidArgumentException $e) {
        if (strpos($e->getMessage(), 'bloqueada temporalmente') !== false) {
            echo COLOR_GREEN . "✓ Cuenta bloqueada correctamente después de 5 intentos\n";
            echo "  - Error: " . $e->getMessage() . "\n\n";
            $testsPasados++;
        } else {
            throw $e;
        }
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 7: Logout (HT-57)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 7: Logout y destrucción de sesión (HT-57)\n" . COLOR_RESET;

try {
    $auth = new Auth();
    
    // Login primero
    $auth->login($email_test, $testPassword);
    $usuario_id_antes = $_SESSION['usuario_id'] ?? null;

    // Logout
    $auth->logout();
    $usuario_id_despues = $_SESSION['usuario_id'] ?? null;

    if ($usuario_id_antes !== null && $usuario_id_despues === null) {
        echo COLOR_GREEN . "✓ Sesión destruida correctamente\n";
        echo "  - Usuario ID antes: {$usuario_id_antes}\n";
        echo "  - Usuario ID después: null\n\n";
        $testsPasados++;
    } else {
        throw new Exception("Sesión no fue destruida");
    }

} catch (Exception $e) {
    echo COLOR_RED . "✗ Error: " . $e->getMessage() . "\n\n";
    $testsFallidos++;
}

// ═══════════════════════════════════════════════════════════════════════════════
// TEST 8: Requerimiento de Rol (HT-58)
// ═══════════════════════════════════════════════════════════════════════════════

echo COLOR_YELLOW . "TEST 8: Control de acceso por rol (HT-58)\n" . COLOR_RESET;

try {
    $auth = new Auth();
    
    // Login como cliente
    $auth->login($email_test, $testPassword);

    // Intentar acceder a ruta de admin
    try {
        Auth::requerirRol('admin');
        echo COLOR_RED . "✗ Cliente no debería poder acceder a admin\n\n";
        $testsFallidos++;
    } catch (InvalidArgumentException $e) {
        echo COLOR_GREEN . "✓ Acceso a admin denegado para cliente\n";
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
$porcentaje = ($testsPasados / $total) * 100;

echo "\n" . COLOR_BLUE . "Progreso: {$testsPasados}/{$total} ({$porcentaje}%)\n" . COLOR_RESET;

if ($testsFallidos === 0) {
    echo "\n" . COLOR_GREEN . "🎉 ¡Todos los tests pasaron exitosamente!\n" . COLOR_RESET;
} else {
    echo "\n" . COLOR_RED . "⚠️  Hay tests fallidos que revisar\n" . COLOR_RESET;
}

echo "\n" . COLOR_CYAN . "════════════════════════════════════════════════════════════════\n\n" . COLOR_RESET;



