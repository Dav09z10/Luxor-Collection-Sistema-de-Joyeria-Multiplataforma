<?php
/** Pruebas aisladas de interpretación contextual y filtros del conserje de compras. */
require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Services\ConciergeService;

$inicial = ConciergeService::interpretarSolicitud('Quiero un anillo plateado con presupuesto de 300 mil');
$seguimiento = ConciergeService::interpretarSolicitud(
    'Dije uno con precio mayor a 200 pero menor a 300',
    $inicial
);
$rango = ConciergeService::interpretarSolicitud('Busco cadenas entre 1 y 2 millones');
$masCaros = ConciergeService::interpretarSolicitud(
    'más caro que 200 mil',
    ConciergeService::interpretarSolicitud('anillo de plata')
);
$masBaratos = ConciergeService::interpretarSolicitud(
    'más barato que 300 mil',
    ConciergeService::interpretarSolicitud('anillo de plata')
);
$rangoInvalido = ConciergeService::interpretarSolicitud('anillo desde 300 hasta 100 mil');
$categoriaNueva = ConciergeService::interpretarSolicitud(
    'ahora busco una cadena',
    ConciergeService::interpretarSolicitud('anillos de plata hasta 500 mil')
);
$contextoInvalido = ConciergeService::interpretarSolicitud('otra opción', [
    'categoria' => 'tabla',
    'material' => 'plata',
    'minimo' => 999999999,
]);

$casos = [
    'interpreta presupuesto y material colombianos' =>
        $inicial['categoria'] === 'anillo' && $inicial['material'] === 'plata' && $inicial['maximo'] === 300000,
    'mantiene categoría y convierte rangos relativos' =>
        $seguimiento['categoria'] === 'anillo'
        && $seguimiento['minimo'] === 200000
        && $seguimiento['maximo'] === 300000,
    'interpreta rango con unidad compartida' =>
        $rango['minimo'] === 1000000 && $rango['maximo'] === 2000000,
    'ordena correctamente productos más costosos' => $masCaros['orden'] === 'precio-desc'
        && $masCaros['minimo'] === 200000,
    'interpreta el límite de precio más barato' => $masBaratos['orden'] === 'precio-asc'
        && $masBaratos['maximo'] === 300000,
    'detecta un rango invertido' => $rangoInvalido['rangoInvalido'] === true,
    'una categoría nueva limpia el rango anterior' =>
        $categoriaNueva['categoria'] === 'cadena' && $categoriaNueva['maximo'] === null,
    'sanitiza categorías externas no permitidas' =>
        $contextoInvalido !== null && $contextoInvalido['categoria'] === null,
    'no convierte una consulta no relacionada en búsqueda de catálogo' =>
        ConciergeService::interpretarSolicitud('otra cosa, ¿hacen envíos?', $inicial) === null,
];

$fallidos = [];
foreach ($casos as $caso => $aprobado) {
    echo ($aprobado ? 'PASS' : 'FAIL') . ' ' . $caso . PHP_EOL;
    if (!$aprobado) {
        $fallidos[] = $caso;
    }
}

exit($fallidos ? 1 : 0);
