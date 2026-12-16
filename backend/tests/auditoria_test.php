<?php
/** Prueba manual de integridad y persistencia de los registros de auditoría. */

require_once __DIR__ . '/../src/Audit/Auditor.php';
require_once __DIR__ . '/../src/Database.php';

use LuxorCollection\Audit\Auditor;

try {

    Auditor::getInstance()->registrar(
        'productos',
        1,
        'INSERT',
        null,
        ['test' => 'Auditoría funcionando']
    );

    echo "✔ Auditoría registrada correctamente\n";

} catch (Exception $e) {
    echo "✖ Error: " . $e->getMessage();
}
