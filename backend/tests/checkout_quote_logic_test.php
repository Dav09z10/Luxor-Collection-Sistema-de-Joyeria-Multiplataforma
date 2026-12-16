<?php
/** Pruebas aisladas del cálculo de cotización y la validación del carrito. */
require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Database;
use LuxorCollection\Services\CheckoutQuoteService;

$limiteEnvio = CheckoutQuoteService::calcularTotales([], 500000);
$envioGratis = CheckoutQuoteService::calcularTotales([], 500001);
$bienvenida = CheckoutQuoteService::calcularDescuentoMovil(' bienvenida ', 100000);
$brillo = CheckoutQuoteService::calcularDescuentoMovil('BRILLO10', 100000);
$sinCupon = CheckoutQuoteService::calcularDescuentoMovil('', 100000);
$db = (new ReflectionClass(Database::class))->newInstanceWithoutConstructor();
$service = new CheckoutQuoteService($db);

$carritoVacioRechazado = false;
try {
    $service->cotizar([]);
} catch (InvalidArgumentException $error) {
    $carritoVacioRechazado = true;
}

$lineaInvalidaRechazada = false;
try {
    $service->cotizar([null]);
} catch (InvalidArgumentException $error) {
    $lineaInvalidaRechazada = true;
}

$cuponInvalidoRechazado = false;
try {
    CheckoutQuoteService::calcularDescuentoMovil('PROMO-ALEATORIA', 100000);
} catch (InvalidArgumentException $error) {
    $cuponInvalidoRechazado = true;
}

$casos = [
    'mantiene envío de 15.000 en el límite de 500.000' =>
        $limiteEnvio['subtotal'] === 500000.0 && $limiteEnvio['seguro'] === 5000.0
        && $limiteEnvio['envio'] === 15000.0 && $limiteEnvio['total'] === 520000.0,
    'aplica envío gratis por encima de 500.000' =>
        $envioGratis['envio'] === 0.0 && $envioGratis['total'] === 505001.0,
    'normaliza y aplica el descuento móvil de bienvenida' =>
        $bienvenida['codigo'] === 'BIENVENIDA' && $bienvenida['descuento'] === 5000.0,
    'aplica el cupón móvil de brillo sobre el subtotal del servidor' =>
        $brillo['codigo'] === 'BRILLO10' && $brillo['descuento'] === 10000.0,
    'no cambia totales cuando no se envía un cupón' =>
        $sinCupon['codigo'] === null && $sinCupon['descuento'] === 0.0,
    'rechaza códigos promocionales no registrados' => $cuponInvalidoRechazado,
    'rechaza carrito vacío antes de consultar productos' => $carritoVacioRechazado,
    'rechaza líneas que no sean objetos de producto' => $lineaInvalidaRechazada,
];

$fallidos = [];
foreach ($casos as $caso => $aprobado) {
    echo ($aprobado ? 'PASS' : 'FAIL') . ' ' . $caso . PHP_EOL;
    if (!$aprobado) {
        $fallidos[] = $caso;
    }
}

exit($fallidos ? 1 : 0);
