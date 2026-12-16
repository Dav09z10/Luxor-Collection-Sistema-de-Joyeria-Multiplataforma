<?php

namespace LuxorCollection\Services;

use DateTimeImmutable;
use LuxorCollection\Database;

class SimuladorEnvios
{
    /**
     * Avanza pedidos vencidos al siguiente hito simulado y registra correos/tracking.
     * El API lo invoca al consultar operaciones para reflejar el paso del tiempo.
     */
    public static function actualizar(Database $db, ?int $orderId = null): void
    {
        $tables = $db->select(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name IN ('correos_envio', 'rastreo_ordenes')"
        );
        if (count($tables) !== 2) {
            return;
        }

        $columns = array_column($db->select('SHOW COLUMNS FROM ordenes'), 'Field');
        foreach ([
            'prioridad_envio', 'dias_entrega', 'fecha_entrega_estimada', 'estado_pago',
            'repartidor_id', 'departamento_envio',
        ] as $required) {
            if (!in_array($required, $columns, true)) {
                return;
            }
        }

        $tables = $db->select(
            "SELECT table_name FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'repartidor_departamentos'"
        );
        if (count($tables) !== 1) {
            return;
        }

        self::asignarPendientes($db, $orderId);
        $whereId = $orderId !== null ? ' AND o.id = :orden_id' : '';
        $params = $orderId !== null ? [':orden_id' => $orderId] : [];
        $orders = $db->select(
            "SELECT o.id, o.usuario_id, o.metodo_pago, o.estado, o.estado_pago, o.dias_entrega,
                    o.fecha_entrega_estimada, o.fecha_creacion, o.creado_en, o.repartidor_id,
                    u.email, u.nombre
             FROM ordenes o
             LEFT JOIN usuarios u ON u.id = o.usuario_id
             WHERE o.fecha_entrega_estimada IS NOT NULL
               AND COALESCE(o.fecha_creacion, o.creado_en) <= DATE_SUB(NOW(), INTERVAL 1 DAY)
               AND o.estado NOT IN ('entregado', 'cancelado')
               AND NOT EXISTS (
                   SELECT 1 FROM rastreo_ordenes r
                   WHERE r.orden_id = o.id AND r.estado IN ('entrega_programada', 'entregado')
               )
               {$whereId}
             ORDER BY o.id ASC
             LIMIT 500",
            $params
        );

        $databaseNow = $db->select('SELECT NOW() AS ahora');
        $now = new DateTimeImmutable((string)$databaseNow[0]['ahora']);
        foreach ($orders as $order) {
            self::procesarOrden($db, $order, $now);
        }
    }

    /** Asigna pedidos sin repartidor al menos cargado que cubra su departamento. */
    private static function asignarPendientes(Database $db, ?int $orderId): void
    {
        $whereId = $orderId !== null ? ' AND id = :orden_id' : '';
        $params = $orderId !== null ? [':orden_id' => $orderId] : [];
        $pending = $db->select(
            "SELECT id, departamento_envio FROM ordenes
             WHERE repartidor_id IS NULL
               AND departamento_envio IS NOT NULL AND TRIM(departamento_envio) <> ''
               AND fecha_entrega_estimada IS NOT NULL
               AND estado NOT IN ('entregado', 'cancelado')
               {$whereId}
             ORDER BY id ASC LIMIT 500",
            $params
        );
        $couriersByDepartment = [];
        foreach ($pending as $order) {
            $department = self::normalizarDepartamento((string)$order['departamento_envio']);
            if ($department === '') {
                continue;
            }
            if (!array_key_exists($department, $couriersByDepartment)) {
                $couriersByDepartment[$department] = $db->select(
                    "SELECT u.id, COUNT(o.id) AS carga
                     FROM usuarios u
                     INNER JOIN repartidor_departamentos rd
                        ON rd.repartidor_id = u.id AND rd.departamento_normalizado = :departamento
                     LEFT JOIN ordenes o
                        ON o.repartidor_id = u.id AND o.estado NOT IN ('entregado', 'cancelado')
                     WHERE u.rol = 'repartidor' AND u.activo = 1
                     GROUP BY u.id
                     ORDER BY carga ASC, u.id ASC",
                    [':departamento' => $department]
                );
            }
            if (empty($couriersByDepartment[$department])) {
                continue;
            }
            $bestIndex = 0;
            foreach ($couriersByDepartment[$department] as $index => $courier) {
                if ((int)$courier['carga'] < (int)$couriersByDepartment[$department][$bestIndex]['carga']) {
                    $bestIndex = $index;
                }
            }
            $courierId = (int)$couriersByDepartment[$department][$bestIndex]['id'];
            $updated = $db->execute(
                'UPDATE ordenes SET repartidor_id = :repartidor_id WHERE id = :id AND repartidor_id IS NULL',
                [':repartidor_id' => $courierId, ':id' => (int)$order['id']]
            );
            if ($updated === 1) {
                $couriersByDepartment[$department][$bestIndex]['carga'] =
                    (int)$couriersByDepartment[$department][$bestIndex]['carga'] + 1;
            }
        }
    }

    /** Normaliza acentos y separadores para comparar zonas de envío de forma consistente. */
    private static function normalizarDepartamento(string $department): string
    {
        $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', trim($department)) : false;
        $normalized = strtolower($ascii === false ? $department : $ascii);
        return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $normalized));
    }

    /** Aplica en orden los hitos ya vencidos y evita retroceder un estado de entrega. */
    private static function procesarOrden(Database $db, array $order, DateTimeImmutable $now): void
    {
        $createdValue = $order['fecha_creacion'] ?: $order['creado_en'];
        $created = new DateTimeImmutable((string)$createdValue);
        $days = max(3, (int)$order['dias_entrega']);
        $shipDay = max(2, $days - 1);
        $stages = [
            ['procesado', 'en_preparacion', 1, 'Pedido procesado y en preparación.'],
            ['empacado', 'en_preparacion', 2, 'Pedido empacado y listo para despacho.'],
            ['en_transito', 'en_transito', $shipDay, 'Pedido entregado al repartidor y en camino.'],
            ['entrega_programada', null, $days,
                'Llegó la fecha estimada de entrega. El repartidor confirmará la entrega con evidencia.'],
        ];

        foreach ($stages as [$event, $orderState, $offset, $description]) {
            $scheduledAt = $created->modify('+' . $offset . ' days');
            if ($now < $scheduledAt || self::eventoExiste($db, (int)$order['id'], $event)) {
                continue;
            }

            $stateRank = ['confirmado' => 0, 'en_preparacion' => 1, 'en_transito' => 2, 'entregado' => 3];
            $currentRank = $stateRank[(string)$order['estado']] ?? 0;
            $targetRank = $orderState !== null ? ($stateRank[$orderState] ?? 0) : -1;
            if ($orderState !== null && $targetRank > $currentRank) {
                $setEntrega = $orderState === 'entregado' ? ', fecha_entrega_confirmada = :fecha_entrega' : '';
                $params = [':estado' => $orderState, ':id' => (int)$order['id']];
                if ($orderState === 'entregado') {
                    $params[':fecha_entrega'] = $scheduledAt->format('Y-m-d H:i:s');
                }
                $db->execute("UPDATE ordenes SET estado = :estado{$setEntrega} WHERE id = :id", $params);
                $order['estado'] = $orderState;
            }

            self::registrarEvento($db, $order, $event, $description, $scheduledAt);
        }
    }

    /** Evita duplicar el mismo hito de rastreo al ejecutar repetidamente el simulador. */
    private static function eventoExiste(Database $db, int $orderId, string $event): bool
    {
        $rows = $db->select(
            'SELECT id FROM rastreo_ordenes WHERE orden_id = :orden_id AND estado = :evento LIMIT 1',
            [':orden_id' => $orderId, ':evento' => $event]
        );
        return !empty($rows);
    }

    /** Persiste el hito de seguimiento y encola el correo simulado para el cliente. */
    private static function registrarEvento(
        Database $db,
        array $order,
        string $event,
        string $description,
        DateTimeImmutable $eventAt
    ): void {
        $db->execute(
            'INSERT INTO rastreo_ordenes (orden_id, estado, descripcion, fecha)
             VALUES (:orden_id, :estado, :descripcion, :fecha)',
            [
                ':orden_id' => (int)$order['id'],
                ':estado' => $event,
                ':descripcion' => $description,
                ':fecha' => $eventAt->format('Y-m-d H:i:s'),
            ]
        );

        if (empty($order['usuario_id']) || empty($order['email'])) {
            return;
        }

        $subject = 'Actualización del pedido #' . (int)$order['id'];
        $content = '<p>Hola ' . htmlspecialchars((string)$order['nombre'], ENT_QUOTES, 'UTF-8') . ',</p>'
            . '<p>' . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p>Este aviso queda registrado como simulación local. Para recibir correos reales debes configurar un proveedor SMTP.</p>';
        $db->execute(
            "INSERT IGNORE INTO correos_envio
             (orden_id, usuario_id, destinatario, evento, asunto, contenido, estado, creado_en)
             VALUES (:orden_id, :usuario_id, :destinatario, :evento, :asunto, :contenido, 'simulado', :creado_en)",
            [
                ':orden_id' => (int)$order['id'],
                ':usuario_id' => (int)$order['usuario_id'],
                ':destinatario' => (string)$order['email'],
                ':evento' => $event,
                ':asunto' => $subject,
                ':contenido' => $content,
                ':creado_en' => $eventAt->format('Y-m-d H:i:s'),
            ]
        );
    }
}
