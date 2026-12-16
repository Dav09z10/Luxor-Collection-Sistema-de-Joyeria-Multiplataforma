<?php
/**
 * Modelo Producto - 
 * Gestiona la creación y validación de productos con atributos técnicos
 * 
 * Criterios de Aceptación:
 * 1. Tabla productos con constraints NOT NULL en campos obligatorios
 * 2. Validación de peso_neto > 0 con 2 decimales
 * 3. Validación numero_serie UNIQUE
 * 4. Prepared statements con named parameters
 * 5. Excepciones personalizadas
 */

namespace LuxorCollection\Models;

use LuxorCollection\Database;
use LuxorCollection\Exceptions\InvalidArgumentException;
use \PDOException;
use \Exception;
use LuxorCollection\Audit\Auditor;


class Producto
{
    /**
     * @var Database Instancia de la base de datos
     */
    private Database $db;

    /**
     * Propiedades del producto
     */
    private ?int $id = null;
    private string $nombre;
    private string $descripcion;
    private string $material;
    private float $peso_neto;
    private string $pureza;
    private string $numero_serie;
    private float $precio;
    private int $stock;
    private ?string $categoria;
    private string $sku;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Establece el SKU del producto
     */
    public function setSku(string $sku): self
    {
        $this->sku = trim($sku);
        return $this;
    }

    /**
     * Establece el nombre del producto
     */
    public function setNombre(string $nombre): self
    {
        $this->nombre = trim($nombre);
        return $this;
    }

    /**
     * Establece la descripción
     */
    public function setDescripcion(string $descripcion): self
    {
        $this->descripcion = trim($descripcion);
        return $this;
    }

    /**
     * Establece el material - OBLIGATORIO
     * Ejemplos: "Oro Blanco", "Plata Ley.925", "Acero Inoxidable"
     */
    public function setMaterial(string $material): self
    {
        $this->material = trim($material);
        return $this;
    }

    /**
     * Establece el peso neto en gramos con 2 decimales - OBLIGATORIO
     */
    public function setPesoNeto(float $peso_neto): self
    {
        $this->peso_neto = $peso_neto;
        return $this;
    }

    /**
     * Establece la pureza - OBLIGATORIO
     * Ejemplos: "750", "925", "999"
     */
    public function setPureza(string $pureza): self
    {
        $this->pureza = trim($pureza);
        return $this;
    }

    /**
     * Establece el número de serie - OBLIGATORIO Y ÚNICO
     */
    public function setNumeroSerie(string $numero_serie): self
    {
        $this->numero_serie = trim($numero_serie);
        return $this;
    }

    /**
     * Establece el precio
     */
    public function setPrecio(float $precio): self
    {
        $this->precio = $precio;
        return $this;
    }

    /**
     * Establece el stock
     */
    public function setStock(int $stock): self
    {
        $this->stock = $stock;
        return $this;
    }

    /**
     * Establece la categoría
     */
    public function setCategoria(string $categoria): self
    {
        $this->categoria = trim($categoria);
        return $this;
    }

    /**
     * Getters
     */
    public function getId(): ?int { return $this->id; }
    public function getSku(): string { return $this->sku ?? ''; }
    public function getNombre(): string { return $this->nombre ?? ''; }
    public function getDescripcion(): string { return $this->descripcion ?? ''; }
    public function getMaterial(): string { return $this->material ?? ''; }
    public function getPesoNeto(): float { return $this->peso_neto ?? 0; }
    public function getPureza(): string { return $this->pureza ?? ''; }
    public function getNumeroSerie(): string { return $this->numero_serie ?? ''; }
    public function getPrecio(): float { return $this->precio ?? 0; }
    public function getStock(): int { return $this->stock ?? 0; }
    public function getCategoria(): ?string { return $this->categoria; }

    /**
     * Valida que los campos obligatorios estén presentes y sean válidos
     * 
     * @throws InvalidArgumentException Si falta algún campo obligatorio
     */
    private function validarDatos(): void
    {
        $errores = [];

        // Validar SKU
        if (empty($this->sku)) {
            $errores[] = "El SKU es obligatorio";
        }

        // Validar material
        if (empty($this->material)) {
            $errores[] = "El material es obligatorio";
        }

        // Validar peso_neto
        if (empty($this->peso_neto)) {
            $errores[] = "El peso neto es obligatorio";
        } elseif (!is_numeric($this->peso_neto) || $this->peso_neto <= 0) {
            $errores[] = "El peso neto debe ser mayor a 0";
        } else {
            // Validar que tenga máximo 2 decimales
            $peso_redondeado = round($this->peso_neto, 2);
            if ($peso_redondeado != $this->peso_neto) {
                $this->peso_neto = $peso_redondeado;
            }
        }

        // Validar pureza
        if (empty($this->pureza)) {
            $errores[] = "La pureza es obligatoria";
        }

        // Validar número de serie
        if (empty($this->numero_serie)) {
            $errores[] = "El número de serie es obligatorio";
        }

        // Si hay errores, lanzar excepción
        if (!empty($errores)) {
            throw new InvalidArgumentException(
                "Errores de validacion: " . implode(", ", $errores)
            );
        }
    }

    /**
     * Verifica que el número de serie sea único en la base de datos
     * 
     * @throws InvalidArgumentException Si el número de serie ya existe
     */
    private function validarNumeroSerieUnico(): void
    {
        $sql = "SELECT COUNT(*) as existe FROM productos WHERE numero_serie = :numero_serie";
        $resultado = $this->db->select($sql, [':numero_serie' => $this->numero_serie]);

        if ($resultado[0]['existe'] > 0) {
            throw new InvalidArgumentException(
                "El numero de serie '{$this->numero_serie}' ya existe en la base de datos"
            );
        }
    }

    /**
     * Verifica que el SKU sea único en la base de datos
     * 
     * @throws InvalidArgumentException Si el SKU ya existe
     */
    private function validarSkuUnico(): void
    {
        $sql = "SELECT COUNT(*) as existe FROM productos WHERE sku = :sku";
        $resultado = $this->db->select($sql, [':sku' => $this->sku]);

        if ($resultado[0]['existe'] > 0) {
            throw new InvalidArgumentException(
                "El SKU '{$this->sku}' ya existe en la base de datos"
            );
        }
    }

    /**
     * Crea un nuevo producto con validación completa
     * Utiliza prepared statements con named parameters
     * 
     * @return int ID del producto creado
     * @throws InvalidArgumentException Si hay errores de validación
     * @throws PDOException Si hay error en la base de datos
     */
    public function crear(): int
    {
        try {
            // Paso 1: Validar datos requeridos
            $this->validarDatos();

            // Paso 2: Validar que numero_serie sea único
            $this->validarNumeroSerieUnico();

            // Paso 3: Validar que SKU sea único
            $this->validarSkuUnico();

            // Paso 4: Preparar SQL con named parameters
            $sql = "INSERT INTO productos (
                sku,
                nombre,
                descripcion,
                material,
                peso_neto,
                pureza,
                numero_serie,
                precio,
                stock,
                categoria
            ) VALUES (
                :sku,
                :nombre,
                :descripcion,
                :material,
                :peso_neto,
                :pureza,
                :numero_serie,
                :precio,
                :stock,
                :categoria
            )";

            // Paso 5: Preparar parámetros
            $params = [
                ':sku' => $this->sku,
                ':nombre' => $this->nombre,
                ':descripcion' => $this->descripcion,
                ':material' => $this->material,
                ':peso_neto' => round($this->peso_neto, 2),
                ':pureza' => $this->pureza,
                ':numero_serie' => $this->numero_serie,
                ':precio' => $this->precio ?? 0,
                ':stock' => $this->stock ?? 0,
                ':categoria' => $this->categoria
            ];

            // Paso 6: Ejecutar consulta
            $this->db->execute($sql, $params);
            $this->id = (int)$this->db->lastInsertId();
            Auditor::getInstance()->registrar(
                'productos',
                $this->id,
                'INSERT',
                null,
                [
                    'sku' => $this->sku,
                    'nombre' => $this->nombre,
                    'material' => $this->material,
                    'peso_neto' => $this->peso_neto,
                    'pureza' => $this->pureza,
                    'numero_serie' => $this->numero_serie,
                    'precio' => $this->precio,
                    'stock' => $this->stock,
                    'categoria' => $this->categoria
                ]   
            );

            error_log("[Producto] Producto '{$this->nombre}' creado con ID: {$this->id}");

            return $this->id;

        } catch (InvalidArgumentException $e) {
            error_log("[Validacion Error] " . $e->getMessage());
            throw $e;
        } catch (PDOException $e) {
            error_log("[PDO Error] " . $e->getMessage());
            throw new InvalidArgumentException(
                "Error al crear el producto: " . $e->getMessage(),
                $e->getCode()
            );
        }
    }

    /**
     * Obtiene un producto por ID
     */
    public static function obtenerPorId(int $id): ?array
    {
        $db = Database::getInstance();
        $sql = "SELECT * FROM productos WHERE id = :id";
        $resultado = $db->select($sql, [':id' => $id]);
        return $resultado[0] ?? null;
    }

    /**
     * Obtiene todos los productos
     */
    public static function obtenerTodos(): array
    {
        $db = Database::getInstance();
        $sql = "SELECT * FROM productos ORDER BY creado_en DESC";
        return $db->select($sql);
    }

    /**
     * Obtiene productos por material
     */
    public static function obtenerPorMaterial(string $material): array
    {
        $db = Database::getInstance();
        $sql = "SELECT * FROM productos WHERE material = :material ORDER BY creado_en DESC";
        return $db->select($sql, [':material' => $material]);
    }

    /**
     * Obtiene un producto por número de serie
     */
    public static function obtenerPorNumeroSerie(string $numero_serie): ?array
    {
        $db = Database::getInstance();
        $sql = "SELECT * FROM productos WHERE numero_serie = :numero_serie";
        $resultado = $db->select($sql, [':numero_serie' => $numero_serie]);
        return $resultado[0] ?? null;
    }

    /**
     * Obtiene un producto por SKU
     */
    public static function obtenerPorSku(string $sku): ?array
    {
        $db = Database::getInstance();
        $sql = "SELECT * FROM productos WHERE sku = :sku";
        $resultado = $db->select($sql, [':sku' => $sku]);
        return $resultado[0] ?? null;
    }


/**
 * Persiste los datos validados y registra el antes/después para auditoría.
 *
 * @return bool Indica que el producto fue actualizado.
 */
    public function actualizar(): bool
{
    try {
        // 1. Validar ID
        if (!$this->id) {
            throw new InvalidArgumentException("El ID del producto es obligatorio para actualizar");
        }

        // 2. Obtener datos ANTES (para auditoría)
        $antes = self::obtenerPorId($this->id);

        if (!$antes) {
            throw new InvalidArgumentException("Producto no encontrado");
        }

        // 3. Validar datos nuevos
        $this->validarDatos();

        // 4. SQL UPDATE
        $sql = "UPDATE productos SET
            sku = :sku,
            nombre = :nombre,
            descripcion = :descripcion,
            material = :material,
            peso_neto = :peso_neto,
            pureza = :pureza,
            numero_serie = :numero_serie,
            precio = :precio,
            stock = :stock,
            categoria = :categoria
        WHERE id = :id";

        $params = [
            ':sku' => $this->sku,
            ':nombre' => $this->nombre,
            ':descripcion' => $this->descripcion,
            ':material' => $this->material,
            ':peso_neto' => round($this->peso_neto, 2),
            ':pureza' => $this->pureza,
            ':numero_serie' => $this->numero_serie,
            ':precio' => $this->precio,
            ':stock' => $this->stock,
            ':categoria' => $this->categoria,
            ':id' => $this->id
        ];

        $this->db->execute($sql, $params);

        // 5. Obtener datos DESPUÉS
        $despues = self::obtenerPorId($this->id);

        // 6. Registrar auditoría 🔥
        \LuxorCollection\Audit\Auditor::getInstance()->registrar(
            'productos',
            $this->id,
            'UPDATE',
            $antes,
            $despues
        );

        return true;

    } catch (Exception $e) {
        throw $e;
    }
}



/**
 * Archiva el producto sin borrarlo físicamente, preservando referencias de órdenes.
 *
 * @return bool Indica que el producto fue archivado.
 */
public function eliminar(): bool
{
    try {
        if (!$this->id) {
            throw new InvalidArgumentException("El ID del producto es obligatorio para eliminar");
        }

        // 1. Obtener datos ANTES (para auditoría)
        $antes = self::obtenerPorId($this->id);

        if (!$antes) {
            throw new InvalidArgumentException("Producto no encontrado");
        }

        // Los pedidos conservan su referencia al producto archivado.
        $sql = "UPDATE productos SET activo = 0 WHERE id = :id";
        $this->db->execute($sql, [':id' => $this->id]);

        // 3. Auditoría 🔥
        \LuxorCollection\Audit\Auditor::getInstance()->registrar(
            'productos',
            $this->id,
            'ARCHIVE',
            $antes,
            null
        );

        return true;

    } catch (Exception $e) {
        throw $e;
    }
}

}
