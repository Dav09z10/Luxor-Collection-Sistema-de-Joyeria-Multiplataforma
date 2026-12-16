<?php
/**
 * TEST CIFRADO CON PDF - US-024
 * 
 * ✔ US-024.11 → String
 * ✔ US-024.12 → Archivo PDF + validación MD5
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Utils/Cifrador.php';
require_once __DIR__ . '/../vendor/autoload.php';


use LuxorCollection\Utils\Cifrador;

// Colores
const GREEN = "\033[32m";
const RED = "\033[31m";
const YELLOW = "\033[33m";
const RESET = "\033[0m";

echo YELLOW . "🔐 TEST CIFRADO CON PDF\n\n" . RESET;

$cifrador = new Cifrador();


// ═══════════════════════════════
// ✅ TEST 1 → STRING (US-024.11)
// ═══════════════════════════════

echo YELLOW . "TEST 1: String\n" . RESET;

try {
    $original = "Hola Mundo mi nombre es matheo lopez y este es un test de cifrado para poder verificar si se hizo correctamente el cifrado y descifrado de un string usando AES-256-GCM en PHP, esto es parte de la US-024 del proyecto LuxorCollection";

    $cifrado = $cifrador->encriptar($original);
    $descifrado = $cifrador->desencriptar($cifrado);

    if ($original === $descifrado) {
        echo GREEN . "✔ String OK\n\n";
    } else {
        throw new Exception("No coincide");
    }

} catch (Exception $e) {
    echo RED . "❌ " . $e->getMessage() . "\n\n";
}


// ═══════════════════════════════
// ✅ TEST 2 → PDF REAL (US-024.12)
// ═══════════════════════════════

echo YELLOW . "TEST 2: PDF real\n" . RESET;

try {

    // 📂 Rutas
    $ruta_original = __DIR__ . '/../storage/app/temp/practica.pdf';
    $ruta_cifrado = __DIR__ . '/../storage/app/kyc/practica.enc';
    $ruta_descifrado = __DIR__ . '/../storage/app/temp/practica_descifrada.pdf';

    // ⚠️ VALIDAR QUE EXISTA EL PDF
    if (!file_exists($ruta_original)) {
        throw new Exception("No existe practica.pdf en /temp");
    }

    // 🔐 CIFRAR
    $cifrador->cifrarArchivo($ruta_original, $ruta_cifrado);

    // 🔓 DESCIFRAR
    $cifrador->descifrarArchivo($ruta_cifrado, $ruta_descifrado);

    // 🔍 VALIDAR INTEGRIDAD
    $hash1 = md5_file($ruta_original);
    $hash2 = md5_file($ruta_descifrado);

    if ($hash1 === $hash2) {
        echo GREEN . "✔ PDF cifrado y recuperado correctamente\n";
        echo "MD5 original: $hash1\n";
        echo "MD5 descifrado: $hash2\n\n";
    } else {
        throw new Exception("El PDF fue alterado");
    }

} catch (Exception $e) {
    echo RED . "❌ " . $e->getMessage() . "\n\n";
}

echo YELLOW . "🎉 FIN TEST\n" . RESET;
