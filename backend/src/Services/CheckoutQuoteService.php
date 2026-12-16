<?php

namespace LuxorCollection\Services;

use InvalidArgumentException;
use LuxorCollection\Database;

class CheckoutQuoteService
{
    private Database $db;

    /** Receives the shared database adapter used to read authoritative products. */
    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Validates requested lines against active products and current stock, then prices them.
     * Used by the public quote endpoint and reused during order creation.
     *
     * @param array $items Product identifiers and positive requested quantities.
     * @return array Item details plus subtotal, insurance, shipping and payable total.
     */
    public function cotizar(array $items): array
    {
        if ($items === []) {
            throw new InvalidArgumentException('Agrega al menos un producto para calcular el total.');
        }

        $lineas = [];
        $cantidadesPorProducto = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Cada artículo debe ser un objeto de producto.');
            }
            $productoId = filter_var($item['producto_id'] ?? null, FILTER_VALIDATE_INT);
            $cantidad = filter_var($item['cantidad'] ?? null, FILTER_VALIDATE_INT);
            if ($productoId === false || $productoId <= 0 || $cantidad === false || $cantidad <= 0) {
                throw new InvalidArgumentException('Cada producto debe tener un identificador y una cantidad válidos.');
            }
            $lineas[] = ['producto_id' => $productoId, 'cantidad' => $cantidad];
            $cantidadesPorProducto[$productoId] = ($cantidadesPorProducto[$productoId] ?? 0) + $cantidad;
        }

        $detalle = [];
        $subtotal = 0.0;
        $productosPorId = [];
        foreach ($lineas as $linea) {
            $productoId = $linea['producto_id'];
            $cantidad = $linea['cantidad'];
            if (!isset($productosPorId[$productoId])) {
                $productos = $this->db->select(
                    'SELECT id, sku, nombre, categoria, material, descripcion, precio, stock
                     FROM productos WHERE id = :id AND activo = 1 LIMIT 1',
                    [':id' => $productoId]
                );
                if (empty($productos)) {
                    throw new InvalidArgumentException("El producto {$productoId} ya no está disponible.");
                }
                $productosPorId[$productoId] = $productos[0];
            }

            $producto = $productosPorId[$productoId];
            if ($cantidadesPorProducto[$productoId] > (int)$producto['stock']) {
                throw new InvalidArgumentException(
                    "Solo hay {$producto['stock']} unidades disponibles de {$producto['nombre']}."
                );
            }
            $precioUnitario = (float)$producto['precio'];
            $subtotalLinea = $precioUnitario * $cantidad;
            $subtotal += $subtotalLinea;
            $detalle[] = [
                'producto_id' => (int)$producto['id'],
                'sku' => $producto['sku'],
                'nombre' => $producto['nombre'],
                'categoria' => $producto['categoria'],
                'material' => $producto['material'],
                'descripcion' => $producto['descripcion'],
                'stock' => (int)$producto['stock'],
                'cantidad' => $cantidad,
                'precio_unitario' => $precioUnitario,
                'subtotal' => $subtotalLinea,
            ];
        }

        return self::calcularTotales($detalle, $subtotal);
    }

    /**
     * Applies the selected checkout policy to a verified subtotal.
     *
     * @param array $detalle Server-resolved line items returned to the caller.
     * @param float $subtotal Sum of database prices multiplied by quantities.
     * @return array Totals using the official insurance and shipping rules.
     */
    public static function calcularTotales(array $detalle, float $subtotal): array
    {
        $seguro = (float)round($subtotal * 0.01);
        $envio = $subtotal > 500000 ? 0.0 : 15000.0;

        return [
            'detalle' => $detalle,
            'subtotal' => $subtotal,
            'seguro' => $seguro,
            'envio' => $envio,
            'total' => $subtotal + $seguro + $envio,
        ];
    }

    /**
     * Validates mobile-only promotional codes against the server's product subtotal.
     *
     * @return array{codigo: ?string, descuento: float}
     */
    public static function calcularDescuentoMovil(?string $codigo, float $subtotal): array
    {
        $codigo = strtoupper(trim((string)$codigo));
        if ($codigo === '') {
            return ['codigo' => null, 'descuento' => 0.0];
        }

        $porcentajes = [
            'BIENVENIDA' => 0.05,
            'BRILLO10' => 0.10,
        ];
        if (!isset($porcentajes[$codigo])) {
            throw new InvalidArgumentException('El cupón de descuento no es válido.');
        }

        return [
            'codigo' => $codigo,
            'descuento' => (float)round(max(0, $subtotal) * $porcentajes[$codigo]),
        ];
    }
}
