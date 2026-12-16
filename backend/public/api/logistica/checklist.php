<?php
/**
 * Endpoint heredado que guarda la inspección de calidad asociada a una orden.
 * Forma parte del panel público admin_checklist.html y no del flujo React de reparto.
 */

ob_start();
header('Content-Type: application/json; charset=utf-8');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) throw new Exception("JSON inválido.");
    
    $orden_id = $input['orden_id'] ?? null;
    if (!$orden_id) throw new Exception("Falta el ID de la orden.");

    $dsn = "mysql:host=localhost;dbname=luxor_collection;charset=utf8mb4";
    $pdo = new PDO($dsn, "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $items_array = $input['items'] ?? [];
    $items_json = json_encode($items_array);
    $comentarios = $input['comentarios'] ?? '';
    $inspector_id = $input['inspector_id'] ?? 1;

    // 🟢 NUEVO: Lógica dinámica de aprobación
    // Asumimos que pasa (1), pero si encuentra algún "false" o casilla desmarcada, reprueba (0)
    $aprobado = 1;
    foreach ($items_array as $key => $valor) {
        if ($valor === false || $valor === 0 || $valor === "") {
            $aprobado = 0;
            break; // Detiene el ciclo, un solo error es suficiente para rechazar
        }
    }

    // Buscar si existe el registro
    $stmt = $pdo->prepare("SELECT id FROM checklist_calidad WHERE orden_id = :oid LIMIT 1");
    $stmt->execute([':oid' => $orden_id]);
    $existente = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existente) {
        // ACTUALIZAR (Enviando la variable $aprobado dinámica)
        $checklist_id = $existente['id'];
        $update = $pdo->prepare("UPDATE checklist_calidad SET items_verificacion = :items, comentarios = :comentarios, aprobado = :aprobado WHERE id = :id");
        $update->execute([
            ':items' => $items_json,
            ':comentarios' => $comentarios,
            ':aprobado' => $aprobado, // Ahora es dinámico
            ':id' => $checklist_id
        ]);
    } else {
        // CREAR (Enviando la variable $aprobado dinámica)
        $insert = $pdo->prepare("INSERT INTO checklist_calidad (orden_id, inspector_id, items_verificacion, comentarios, aprobado) VALUES (:oid, :ins, :items, :com, :aprobado)");
        $insert->execute([
            ':oid' => $orden_id,
            ':ins' => $inspector_id,
            ':items' => $items_json,
            ':com' => $comentarios,
            ':aprobado' => $aprobado // Ahora es dinámico
        ]);
        $checklist_id = $pdo->lastInsertId();
    }

    ob_end_clean();
    echo json_encode([
        "success" => true, 
        "checklist_id" => (int)$checklist_id,
        "estado_final" => $aprobado === 1 ? "Aprobado" : "Rechazado"
    ]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["success" => false, "error" => "Error BD: " . $e->getMessage()]);
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode(["success" => false, "error" => $e->getMessage()]);
}
exit;