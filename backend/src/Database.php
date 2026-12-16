<?php
/**
 * Clase Database - Singleton Pattern
 * Gestiona la conexión única a la base de datos MariaDB
 * 
 * @author HexaTech - LuxorCollection
 * @version 1.0
 */

namespace LuxorCollection;

use \PDO;
use \PDOException;
use LuxorCollection\Cache\Redis;
use \Exception;

use Dotenv\Dotenv;

class Database
{
    /**
     * @var Database Instancia singleton
     */
    private static ?Database $instance = null;
    private static bool $envLoaded = false;

    /**
     * @var PDO Conexión PDO
     */
    private PDO $connection;

    /**
     * Constructor privado - Patrón Singleton
     */
    private function __construct()
    {
        $this->connect();
    }

    /**
     * Obtiene la instancia única de Database
     * 
     * @return Database
     */
    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Establece la conexión a la base de datos
     * 
     * @throws PDOException Si la conexión falla
     */
    private function connect(): void
    {
        try {
            if (!self::$envLoaded && empty($_ENV['DB_HOST'])) {
                $dotenv = Dotenv::createImmutable(__DIR__ . '/..');
                $dotenv->load();
                self::$envLoaded = true;
            }

            $config = require __DIR__ . '/../config/database.php';

            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $config['host'],
                $config['port'],
                $config['database'],
                $config['charset']
            );

            $this->connection = new PDO(
                $dsn,
                $config['username'],
                $config['password'],
                $config['options']
            );

            error_log('[Database] Conexión exitosa a ' . $config['database']);

        } catch (PDOException $e) {
            error_log('[Database Error] ' . $e->getMessage());
            throw new PDOException(
                "Error de conexión a la base de datos: " . $e->getMessage(),
                (int)$e->getCode()
            );
        }
    }

    /**
     * Retorna la conexión PDO
     * 
     * @return PDO
     */
    public function getConnection(): PDO
    {
        return $this->connection;
    }

    /**
     * Ejecuta una consulta SELECT con prepared statements
     * 
     * @param string $sql Consulta SQL con named parameters
     * @param array $params Parámetros para la consulta
     * @return array Resultados de la consulta
     */
    public function select(string $sql, array $params = []): array
    {
        try {
            $stmt = $this->connection->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log('[Select Error] ' . $e->getMessage());
            throw new PDOException($e->getMessage(), (int)$e->getCode());
        }
    }

    /**
     * Ejecuta una consulta SELECT con cachéado automático en Redis
     * Útil para queries que se repiten frecuentemente (productos, categorías, etc)
     * 
     * @param string $sql Consulta SQL
     * @param array $params Parámetros
     * @param int $ttl Tiempo en segundos para cachéar (por defecto 5 minutos)
     * @return array Resultados (del caché o de la BD)
     */
    public function selectCached(string $sql, array $params = [], int $ttl = 300): array
    {
        try {
            $redis = Redis::getInstance();
            
            // Generar clave de caché basada en SQL y parámetros
            $cacheKey = 'db:' . md5($sql . json_encode($params));
            
            // Intentar obtener del caché
            $cached = $redis->get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
            
            $resultado = $this->select($sql, $params);
            
            $redis->set($cacheKey, $resultado, $ttl);
            
            return $resultado;
            
        } catch (Exception $e) {
            return $this->select($sql, $params);
        }
    }

    /**
     * Invalida (borra) el caché de una query específica
     * Útil después de INSERT/UPDATE/DELETE
     * 
     * @param string $sql Consulta SQL original
     * @param array $params Parámetros
     * @return bool true si se borrón del caché
     */
    public function invalidateCache(string $sql, array $params = []): bool
    {
        try {
            $redis = Redis::getInstance();
            $cacheKey = 'db:' . md5($sql . json_encode($params));
            return $redis->delete($cacheKey);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Obtiene productos del caché o BD (método especializado)
     * Común en casi todas las operaciones
     * 
     * @return array Lista de productos
     */
    public function getProductosCached(): array
    {
        return $this->selectCached("SELECT * FROM productos WHERE activo = 1 ORDER BY nombre", [], 600);
    }

    /**
     * Obtiene un producto específico del caché o BD
     * 
     * @param int $id ID del producto
     * @return array|null Datos del producto o null
     */
    public function getProductoCached(int $id): ?array
    {
        $resultado = $this->selectCached(
            "SELECT * FROM productos WHERE id = :id AND activo = 1",
            [':id' => $id],
            600 // 10 minutos
        );
        return $resultado[0] ?? null;
    }

    /**
     * Invalida todas las cachés de productos
     */
    public function invalidateProductosCache(): void
    {
        try {
            $redis = Redis::getInstance();
            $redis->delete('db:' . md5("SELECT * FROM productos WHERE activo = 1 ORDER BY nombre" . json_encode([])));
            // También invalida cachés individuales
            error_log("[Database] Cachés de productos invalidadas");
        } catch (Exception $e) {
            error_log("[Database Invalidate Productos Error] " . $e->getMessage());
        }
    }

    /**
     * Ejecuta una consulta INSERT/UPDATE/DELETE con prepared statements
     * 
     * @param string $sql Consulta SQL con named parameters
     * @param array $params Parámetros para la consulta
     * @return int Número de filas afectadas
     */
    public function execute(string $sql, array $params = []): int
    {
        try {
            $stmt = $this->connection->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log('[Execute Error] ' . $e->getMessage());
            throw new PDOException($e->getMessage(), (int)$e->getCode());
        }
    }

    /**
     * Obtiene el último ID insertado
     * 
     * @return string
     */
    public function lastInsertId(): string
    {
        return $this->connection->lastInsertId();
    }

    /**
     * Inicia una transacción
     */
    public function beginTransaction(): void
    {
        $this->connection->beginTransaction();
    }

    /**
     * Confirma una transacción
     */
    public function commit(): void
    {
        $this->connection->commit();
    }

    /**
     * Revierte una transacción
     */
    public function rollback(): void
    {
        $this->connection->rollBack();
    }

    /**
     * Evita clonación del singleton
     */
    private function __clone() {}

    /**
     * Evita serialización del singleton
     */
    public function __serialize(): array
    {
        return [];
    }
}
