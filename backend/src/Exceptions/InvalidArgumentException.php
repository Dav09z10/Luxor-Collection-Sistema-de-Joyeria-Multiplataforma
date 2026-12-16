<?php
/**
 * Excepción personalizada para argumentos inválidos
 * Código de error 23000: Violación de constraint o datos inválidos
 */

namespace LuxorCollection\Exceptions;

class InvalidArgumentException extends \Exception
{
    /**
     * Crea un error de validación con código compatible con las restricciones de datos.
     *
     * @param string $message Descripción que puede mostrarse como error de entrada.
     * @param int $code Código de error de dominio; por defecto representa una restricción.
     * @param \Throwable|null $previous Excepción que originó este error, si existe.
     */
    public function __construct(
        string $message = "Argumento inválido",
        int $code = 23000,
        \Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
