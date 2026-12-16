<?php
/** Prepara una solicitud KYC pendiente para comprobar su representación en el panel. */

use LuxorCollection\Models\KYC;
use LuxorCollection\Utils\Cifrador;
use LuxorCollection\Database;

require_once __DIR__ . '/../vendor/autoload.php';

echo "🧪 TEST KYC PENDIENTE PARA PANEL ADMIN\n\n";

$db = Database::getInstance();

// ==========================
// 1. Crear orden > umbral
// ==========================
$monto = 9590000;

$resultado = KYC::evaluarNecesidad(1, 115, $monto);

if (!$resultado['requiere_kyc']) {
    die("❌ ERROR: No activó KYC\n");
}

echo "✔ KYC requerido\n";

$solicitud_id = $resultado['solicitud_id'];

echo "🆔 Solicitud ID: {$solicitud_id}\n";

// ==========================
// 2. Crear archivo fake
// ==========================
$archivo = __DIR__ . '/../storage/app/temp/test_pendiente.pdf';

file_put_contents($archivo, "PDF TEST PENDIENTE");

echo "✔ Archivo simulado\n";

// ==========================
// 3. Cifrar archivo
// ==========================
$dest = __DIR__ . '/../storage/app/kyc/test_pendiente.enc';

Cifrador::cifrarArchivo($archivo, $dest);

echo "✔ Archivo cifrado\n";

// ==========================
// 4. Guardar en BD
// ==========================
$db->execute("
    UPDATE kyc_solicitudes
    SET documento_ruta = :ruta,
        estado = 'documento_subido'
    WHERE id = :id
", [
    ':ruta' => $dest,
    ':id' => $solicitud_id
]);

echo "✔ Documento registrado en BD\n";

// ❗ IMPORTANTE: NO aprobar
echo "\n⚠️ IMPORTANTE: Esta solicitud queda PENDIENTE\n";
echo "👉 Ahora debes aprobarla desde el HTML\n";

echo "\n🌐 Abre:\n";
echo "http://localhost:8000/admin_kyc.html\n";

echo "\n🎯 Busca la solicitud ID: {$solicitud_id}\n";

echo "\n🎉 TEST FINALIZADO (LISTO PARA FRONTEND)\n";
