<?php
// 1. Limpieza absoluta para garantizar que el JSON no se rompa
ob_start();
header('Content-Type: application/json; charset=utf-8');

try {
    // 2. Recibir los datos de la petición
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        throw new Exception("JSON inválido o vacío.");
    }

    $orden_id = $input['orden_id'] ?? null;
    $nuevo_estado = $input['estado'] ?? 1;

    if (!$orden_id) {
        throw new Exception("Error crítico: Falta el ID de la orden.");
    }

    // 3. Conexión nativa e independiente a XAMPP
    $dsn = "mysql:host=localhost;dbname=luxor_collection;charset=utf8mb4";
    $usuario_db = "root";
    $password_db = "";
    
    $pdo = new PDO($dsn, $usuario_db, $password_db);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 4. Ejecutar la actualización (Asegúrate de que tu tabla se llame 'ordenes')
    $stmt = $pdo->prepare("UPDATE ordenes SET estado = :estado WHERE id = :id");
    $stmt->execute([
        ':estado' => $nuevo_estado,
        ':id' => $orden_id
    ]);

    // 5. Devolver respuesta de éxito
    ob_end_clean();
    echo json_encode([
        "success" => true,
        "mensaje" => "Orden #" . $orden_id . " actualizada exitosamente al estado " . $nuevo_estado
    ]);

} catch (PDOException $e) {
    ob_end_clean();
    echo json_encode(["success" => false, "error" => "Error SQL: " . $e->getMessage()]);
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode(["success" => false, "error" => $e->getMessage()]);
}
exit;