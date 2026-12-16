<?php
/** Pruebas unitarias de las reglas que aprueban o retienen una inspección de calidad. */
require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Models\ChecklistCalidad;

$validos = ['broches' => true, 'limpieza' => true, 'engaste' => true, 'sellado' => true];
$fallo = $validos;
$fallo['engaste'] = false;

$casos = [
    'aprueba solo con todos los controles verdaderos' => ChecklistCalidad::todosAprobados($validos),
    'bloquea si un control falla' => !ChecklistCalidad::todosAprobados($fallo),
    'bloquea si falta un control' => !ChecklistCalidad::todosAprobados(['broches' => true]),
    'bloquea valores no booleanos' => !ChecklistCalidad::todosAprobados([
        'broches' => 'true',
        'limpieza' => true,
        'engaste' => true,
        'sellado' => true,
    ]),
];

$fallidos = [];
foreach ($casos as $caso => $aprobado) {
    echo ($aprobado ? 'PASS' : 'FAIL') . ' ' . $caso . PHP_EOL;
    if (!$aprobado) {
        $fallidos[] = $caso;
    }
}

exit($fallidos ? 1 : 0);
