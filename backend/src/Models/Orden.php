<?php
/**
 * Modelo Orden - Gestión de órdenes de compra
 * 
 * US-014: Integración de seguro de transporte
 */

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use LuxorCollection\Utils\CalculadoraEnvio;
use LuxorCollection\Exceptions\InvalidArgumentException;
use Exception;
use LuxorCollection\Models\InventarioPackaging;

class Orden
{
    private Database $db;
    private ?int $id = null;
    private int $producto_id;
    private int $cantidad;
    private float $precio_unitario;
    private float $subtotal;
    
    // HT-138: Nuevas columnas para seguro y flete
    private float $seguro_transporte = 0;
    private float $flete = 0;
    private float $total;
    private string $estado = 'pendiente';

    /** Inicializa el acceso a datos utilizado por el ciclo de vida de una orden. */
    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════════
    // SETTERS
    // ═══════════════════════════════════════════════════════════════

    /** Associates the order with the product whose inventory and price it represents. */
    public function setProductoId(int $producto_id): self
    {
        $this->producto_id = $producto_id;
        return $this;
    }

    /** Define unidades solicitadas y rechaza valores que no pueden facturarse. */
    public function setCantidad(int $cantidad): self
    {
        if ($cantidad <= 0) {
            throw new InvalidArgumentException("Cantidad debe ser mayor a 0");
        }
        $this->cantidad = $cantidad;
        return $this;
    }

    /** Define el precio base antes de calcular subtotal, seguro, flete y total. */
    public function setPrecioUnitario(float $precio): self
    {
        if ($precio < 0) {
            throw new InvalidArgumentException("Precio no puede ser negativo");
        }
        $this->precio_unitario = $precio;
        return $this;
    }

    // ═══════════════════════════════════════════════════════════════
    // GETTERS
    // ═══════════════════════════════════════════════════════════════

    public function getId(): ?int { return $this->id; }
    public function getProductoId(): int { return $this->producto_id; }
    public function getCantidad(): int { return $this->cantidad; }
    public function getPrecioUnitario(): float { return $this->precio_unitario; }
    public function getSubtotal(): float { return $this->subtotal; }
    
    // HT-138: Getters para seguro y flete
    public function getSeguroTransporte(): float { return $this->seguro_transporte; }
    public function getFlete(): float { return $this->flete; }
    public function getTotal(): float { return $this->total; }
    public function getEstado(): string { return $this->estado; }

    // ═══════════════════════════════════════════════════════════════
    // LÓGICA DE CÁLCULO
    // ═══════════════════════════════════════════════════════════════

    /**
     * Calcula el subtotal (cantidad * precio_unitario)
     */
    private function calcularSubtotal(): void
    {
        $this->subtotal = $this->cantidad * $this->precio_unitario;
    }

    /**
     * HT-135, HT-137: Calcula seguro y total
     * 
     * 1. Calcula subtotal
     * 2. Calcula seguro (1% del subtotal)
     * 3. Calcula flete
     * 4. Suma todo para obtener total
     */
    private function calcularMontos(): void
    {
        // Paso 1: Subtotal
        $this->calcularSubtotal();

        // Paso 2: HT-135 → Seguro del 1%
        $this->seguro_transporte = (float)CalculadoraEnvio::calcularSeguro($this->subtotal);

        // Paso 3: Flete (3% o gratis si > 100K)
        $this->flete = (float)CalculadoraEnvio::calcularFlete($this->subtotal);

        // Paso 4: HT-137 → Total con todo incluido
        $this->total = (float)CalculadoraEnvio::calcularTotal(
            $this->subtotal,
            $this->seguro_transporte,
            $this->flete
        );

        error_log("[Orden] Montos calculados - Subtotal: {$this->subtotal}, Seguro: {$this->seguro_transporte}, Total: {$this->total}");
    }

    /**
     * HT-139: Procesar pago e insertar en BD
     * 
     * HT-138: Agrega columnas seguro_transporte y flete a ordenes
     */
 public function procesarPago(): int
{
    try {
        $this->db->beginTransaction();

        if (empty($this->producto_id) || empty($this->cantidad)) {
            throw new InvalidArgumentException("Datos incompletos");
        }

        // 🔹 1. Calcular montos
        $this->calcularMontos();

        // 🔹 2. SQL INSERT
        $sql = "INSERT INTO ordenes (
            producto_id,
            cantidad,
            precio_unitario,
            subtotal,
            seguro_transporte,
            flete,
            total,
            estado,
            creado_en
        ) VALUES (
            :producto_id,
            :cantidad,
            :precio_unitario,
            :subtotal,
            :seguro_transporte,
            :flete,
            :total,
            :estado,
            NOW()
        )";

        $params = [
            ':producto_id' => $this->producto_id,
            ':cantidad' => $this->cantidad,
            ':precio_unitario' => $this->precio_unitario,
            ':subtotal' => $this->subtotal,
            ':seguro_transporte' => $this->seguro_transporte,
            ':flete' => $this->flete,
            ':total' => $this->total,
            ':estado' => 'pagado'
        ];

        // 🔹 3. Insertar orden
        $this->db->execute($sql, $params);
        $this->id = (int)$this->db->lastInsertId();

        // ============================================
        // 🔥 4. US-027.10 → Descontar packaging
        // US-029.9 → Integrar alertas de stock crítico
        // ============================================
        $resultadoPackaging = InventarioPackaging::descontarPorVenta($this->producto_id);

        if (!$resultadoPackaging['ok']) {
            throw new Exception($resultadoPackaging['mensaje']);
        }

        // Registrar alertas generadas (si las hay)
        if (!empty($resultadoPackaging['alertas_generadas'])) {
            error_log("[Orden] Alertas de stock crítico generadas para producto {$this->producto_id}: " . json_encode($resultadoPackaging['alertas_generadas']));
        }

        // 🔹 5. Confirmar todo
        $this->db->commit();

        return $this->id;

    } catch (Exception $e) {
        // 🔥 US-027.12 → rollback si falla packaging
        $this->db->rollback();

        error_log("[Orden] Rollback ejecutado: " . $e->getMessage());

        throw $e;
    }
}
    /**
     * Obtiene una orden por ID
     */
    public static function obtenerPorId(int $id): ?array
    {
        $db = Database::getInstance();
        $sql = "SELECT * FROM ordenes WHERE id = :id";
        $resultado = $db->select($sql, [':id' => $id]);
        return $resultado[0] ?? null;
    }
}