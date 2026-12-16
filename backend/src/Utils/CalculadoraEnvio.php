<?php
/**
 * US-014 - Cálculo de Seguro de Transporte
 * 
 * Calcula automáticamente el seguro del 1% sobre valor declarado
 * con precisión en 2 decimales usando bcmath
 * 
 * @author David09z10 - LuxorCollection
 * @version 1.0
 * @since 2026-04-18
 */

namespace LuxorCollection\Utils;

use Exception;

class CalculadoraEnvio
{
    /**
     * HT-135: Implementar calcularSeguro() con bcmul()
     * 
     * Calcula el seguro del 1% sobre el valor declarado
     * Usa bcmul() para precisión en punto flotante
     * 
     * Fórmula: valor * 0.01
     * Ejemplo: 1000000 * 0.01 = 10000.00
     * 
     * @param float|string $valor_declarado Valor total de la orden
     * @return string Seguro en formato decimal con 2 decimales
     * @throws Exception Si el valor es negativo
     */
    public static function calcularSeguro($valor_declarado): string
    {
        // Validar que el valor sea positivo
        if ($valor_declarado < 0) {
            throw new Exception("El valor declarado no puede ser negativo");
        }

        // Convertir a string para bcmath
        $valor = (string)$valor_declarado;
        
        // HT-135: Usar bcmul() para precisión
        // bcmul(operando1, operando2, escala)
        // Escala = 2 decimales
        $seguro = bcmul($valor, '0.01', 2);

        error_log("[CalculadoraEnvio] Seguro calculado: {$valor} * 0.01 = {$seguro}");

        return $seguro;
    }

    /**
     * HT-137: Implementar calcularTotal()
     * 
     * Suma el subtotal + seguro + flete
     * Con precisión en 2 decimales
     * 
     * @param float|string $subtotal Suma de productos
     * @param float|string $seguro Seguro de transporte (1%)
     * @param float|string $flete Costo de envío (opcional)
     * @return string Total con 2 decimales
     */
    public static function calcularTotal($subtotal, $seguro, $flete = 0): string
    {
        // Convertir a strings para bcmath
        $sub = (string)$subtotal;
        $seg = (string)$seguro;
        $fl = (string)$flete;

        // Sumar: subtotal + seguro + flete
        $total = bcadd($sub, $seg, 2);
        $total = bcadd($total, $fl, 2);

        error_log("[CalculadoraEnvio] Total calculado: {$sub} + {$seg} + {$fl} = {$total}");

        return $total;
    }

    /**
     * Calcula envío (descuento si es > a 100K)
     * 
     * @param float|string $valor_orden Valor de la orden
     * @return string Costo de flete
     */
    public static function calcularFlete($valor_orden): string
    {
        $valor = (float)$valor_orden;

        // Envío gratis si orden > 100K
        if ($valor >= 100000) {
            return '0.00';
        }

        // 3% del valor si es menor
        return bcmul((string)$valor, '0.03', 2);
    }
}