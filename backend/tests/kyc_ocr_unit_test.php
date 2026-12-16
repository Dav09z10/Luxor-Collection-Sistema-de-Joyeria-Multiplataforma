<?php
/** Pruebas unitarias de validación documental y coincidencia del flujo OCR KYC. */

require_once __DIR__ . '/../vendor/autoload.php';

use LuxorCollection\Services\DocumentoOCRService;
use LuxorCollection\Models\KYC;

if (!KYC::estadoPermiteCheckout('ocr_coincide') || KYC::estadoPermiteCheckout('aprobado')) {
    fwrite(STDERR, "El checkout debe exigir un resultado OCR coincidente.\n");
    exit(1);
}

$textoDocumento = "REPUBLICA DE COLOMBIA CEDULA DE CIUDADANIA NUMERO 1.234.567.890";

if (!DocumentoOCRService::esDocumentoIdentidad($textoDocumento, 'CC')) {
    fwrite(STDERR, "No reconoció el tipo de documento.\n");
    exit(1);
}

if (!DocumentoOCRService::esDocumentoIdentidad('CÉDULA DE CIUDADANÍA DE COLOMBIA', 'CC')) {
    fwrite(STDERR, "No reconoció el encabezado acentuado de una cédula.\n");
    exit(1);
}

if (DocumentoOCRService::esDocumentoIdentidad('DOCUMENTO ESCOLAR NUMERO 1234567890', 'CC')) {
    fwrite(STDERR, "Aceptó un documento que no parece una identificación.\n");
    exit(1);
}

if (!DocumentoOCRService::esDocumentoIdentidad('REPUBLICA DE COLOMBIA PASAPORTE', 'PA')) {
    fwrite(STDERR, "No reconoció el tipo de documento pasaporte.\n");
    exit(1);
}

if (DocumentoOCRService::esDocumentoIdentidad('REPUBLICA DE COLOMBIA PASAPORTE', 'CC')) {
    fwrite(STDERR, "Aceptó un pasaporte como cédula.\n");
    exit(1);
}

if (!DocumentoOCRService::numeroCoincide($textoDocumento, '1234567890')) {
    fwrite(STDERR, "No reconoció el número con separadores.\n");
    exit(1);
}

if (DocumentoOCRService::numeroCoincide($textoDocumento, '1234567891')) {
    fwrite(STDERR, "Aceptó un número diferente al del documento.\n");
    exit(1);
}

if (DocumentoOCRService::numeroCoincide('NUMERO 91234567890', '1234567890')) {
    fwrite(STDERR, "Aceptó un número que solo coincide como subcadena.\n");
    exit(1);
}

if (DocumentoOCRService::normalizarNumero('AB-123 456') !== 'AB123456') {
    fwrite(STDERR, "No normalizó correctamente un número alfanumérico.\n");
    exit(1);
}

fwrite(STDOUT, "Pruebas OCR básicas aprobadas.\n");
