<?php
namespace LuxorCollection\Models;

use LuxorCollection\Database;

class ChecklistCalidad
{
    public const ITEMS_REQUERIDOS = ['broches', 'limpieza', 'engaste', 'sellado'];

    private $db;

    /** Prepara el acceso a la persistencia de inspecciones de entrega. */
    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Returns true only when every required quality check is explicitly passed. */
    public static function todosAprobados(array $items): bool
    {
        foreach (self::ITEMS_REQUERIDOS as $item) {
            if (($items[$item] ?? null) !== true) {
                return false;
            }
        }

        return true;
    }

    /**
     * Persists a quality inspection using the authenticated inspector's ID.
     * A failed check is recorded for administrative review and must not be discarded.
     */
    public function crear(int $orden_id, int $inspector_id, array $items, string $comentarios = ''): int
    {
        $aprobado = self::todosAprobados($items) ? 1 : 0;
        $sql = 'INSERT INTO checklist_calidad
                (orden_id, inspector_id, items_verificacion, comentarios, aprobado)
                VALUES (:orden_id, :inspector_id, :items, :comentarios, :aprobado)';
        $this->db->execute($sql, [
            ':orden_id' => $orden_id,
            ':inspector_id' => $inspector_id,
            ':items' => json_encode($items, JSON_UNESCAPED_UNICODE),
            ':comentarios' => $comentarios,
            ':aprobado' => $aprobado
        ]);

        return (int)$this->db->lastInsertId();
    }

    /** Returns the result of the most recently recorded inspection for an order. */
    public static function estaAprobado(int $orden_id): bool
    {
        $db = Database::getInstance();
        $sql = "SELECT aprobado FROM checklist_calidad WHERE orden_id = :id ORDER BY creado_en DESC, id DESC LIMIT 1";
        $res = $db->select($sql, [':id' => $orden_id]);
        return !empty($res) && (int)$res[0]['aprobado'] === 1;
    }
}