<?php

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Jobs/ActualizarPreciosTRM.php';

use LuxorCollection\Jobs\ActualizarPreciosTRM;

// ✅ US-013.12 → Script ejecutable
echo "🔄 Actualizando precios...\n";

$job = new ActualizarPreciosTRM();
$job->ejecutar();

// ✅ US-013.13 → Output en consola
echo "✅ Proceso terminado\n";
