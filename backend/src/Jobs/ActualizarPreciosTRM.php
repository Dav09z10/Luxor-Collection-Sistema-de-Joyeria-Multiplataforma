<?php

namespace LuxorCollection\Jobs;

use LuxorCollection\Services\PrecioMercadoService;

class ActualizarPreciosTRM {

    private PrecioMercadoService $servicio;

    /** Construye el job con el servicio que consulta y guarda precios de mercado. */
    public function __construct() {
        $this->servicio = new PrecioMercadoService();
    }

    /**
     * Ejecuta la actualización de precios y emite el resultado para el scheduler/CLI.
     *
     * @throws \Exception Reenvía los errores del servicio para que el job figure como fallido.
     */
    public function ejecutar() {

        try {
            $resultado = $this->servicio->actualizarPreciosOro();

            echo "✔ Precios actualizados correctamente\n";
            echo json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

        } catch (\Exception $e) {
            throw $e;
        }
    }
}
