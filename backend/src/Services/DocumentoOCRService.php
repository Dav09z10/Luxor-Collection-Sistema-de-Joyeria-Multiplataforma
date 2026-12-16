<?php
/**
 * Valida archivos de identidad, extrae texto mediante OCR y coteja el documento declarado.
 * El flujo autenticado de registro KYC lo llama antes de aceptar la verificación.
 */

namespace LuxorCollection\Services;

use RuntimeException;
use InvalidArgumentException;

class DocumentoOCRUnavailableException extends RuntimeException
{
}

class DocumentoOCRService
{
    private const MAX_FILE_SIZE = 5242880;
    private const MAX_IMAGE_PIXELS = 30000000;

    /**
     * Valida la carga, extrae texto OCR y comprueba tipo de documento y número.
     * Lo invoca el flujo de registro KYC antes de persistir un documento.
     *
     * @return array Extensión segura y hash del archivo validado.
     */
    public function validarDocumento(array $archivo, string $numeroDocumento, string $tipoDocumento): array
    {
        if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('No se pudo recibir el documento. Selecciona el archivo nuevamente.');
        }

        $rutaTemporal = (string)($archivo['tmp_name'] ?? '');
        if ($rutaTemporal === '' || !is_uploaded_file($rutaTemporal)) {
            throw new InvalidArgumentException('El archivo recibido no es una carga válida.');
        }

        $tamano = (int)($archivo['size'] ?? 0);
        if ($tamano <= 0 || $tamano > self::MAX_FILE_SIZE) {
            throw new InvalidArgumentException('El documento debe pesar entre 1 byte y 5 MB.');
        }

        $extensionOriginal = strtolower(pathinfo((string)($archivo['name'] ?? ''), PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($rutaTemporal);
        $tiposPermitidos = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
        ];

        if (!isset($tiposPermitidos[$mime]) || !in_array($extensionOriginal, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
            throw new InvalidArgumentException('El archivo debe ser un documento PDF, JPG o PNG válido.');
        }

        $extension = $tiposPermitidos[$mime];
        if ($extensionOriginal === 'jpeg' && $extension !== 'jpg') {
            throw new InvalidArgumentException('La extensión del archivo no coincide con su contenido.');
        }
        if ($extensionOriginal !== 'jpeg' && $extensionOriginal !== $extension) {
            throw new InvalidArgumentException('La extensión del archivo no coincide con su contenido.');
        }

        if ($mime !== 'application/pdf') {
            $dimensiones = getimagesize($rutaTemporal);
            if ($dimensiones === false || $dimensiones[0] * $dimensiones[1] > self::MAX_IMAGE_PIXELS) {
                throw new InvalidArgumentException('La imagen no es válida o supera la resolución permitida.');
            }
        }

        $numeroNormalizado = self::normalizarNumero($numeroDocumento);
        if (strlen($numeroNormalizado) < 5 || strlen($numeroNormalizado) > 30) {
            throw new InvalidArgumentException('El número de documento debe tener entre 5 y 30 caracteres válidos.');
        }
        $tipoDocumento = strtoupper(trim($tipoDocumento));
        if (!in_array($tipoDocumento, ['CC', 'CE', 'PA', 'NIT'], true)) {
            throw new InvalidArgumentException('Selecciona un tipo de documento válido.');
        }

        $texto = $this->extraerTexto($rutaTemporal, $mime, $numeroDocumento, $tipoDocumento);
        if (!self::esDocumentoIdentidad($texto, $tipoDocumento)) {
            throw new InvalidArgumentException('No se reconoció un documento de identidad. Sube una imagen legible del documento completo.');
        }
        if (!self::numeroCoincide($texto, $numeroDocumento)) {
            throw new InvalidArgumentException('El número leído en el documento no coincide con el número ingresado.');
        }

        return [
            'extension' => $extension,
            'hash' => hash_file('sha256', $rutaTemporal),
        ];
    }

    /**
     * Mueve la carga ya validada a almacenamiento privado con nombre aleatorio.
     *
     * @return string Nombre relativo que puede persistirse en la solicitud KYC.
     */
    public function guardarDocumento(array $archivo, int $usuarioId, string $extension): string
    {
        $directorio = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'kyc';
        if (!is_dir($directorio) && !mkdir($directorio, 0700, true) && !is_dir($directorio)) {
            throw new RuntimeException('No fue posible preparar el almacenamiento privado de documentos.');
        }

        $nombreArchivo = 'kyc_' . $usuarioId . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $rutaDestino = $directorio . DIRECTORY_SEPARATOR . $nombreArchivo;
        if (!move_uploaded_file((string)$archivo['tmp_name'], $rutaDestino)) {
            throw new RuntimeException('No fue posible guardar el documento en el almacenamiento privado.');
        }

        if (PHP_OS_FAMILY !== 'Windows' && !chmod($rutaDestino, 0600)) {
            unlink($rutaDestino);
            throw new RuntimeException('No fue posible asegurar los permisos privados del documento.');
        }
        return $nombreArchivo;
    }

    /** Quita separadores y normaliza mayúsculas para comparar números de identidad. */
    public static function normalizarNumero(string $numero): string
    {
        return strtoupper((string)preg_replace('/[^a-zA-Z0-9]/', '', $numero));
    }

    /** Busca el identificador completo dentro del texto OCR permitiendo separadores visuales. */
    public static function numeroCoincide(string $textoOCR, string $numeroDocumento): bool
    {
        $numeroNormalizado = self::normalizarNumero($numeroDocumento);
        if ($numeroNormalizado === '') {
            return false;
        }

        $caracteres = str_split($numeroNormalizado);
        $patronNumero = implode('[\s.\-\/]*', array_map('preg_quote', $caracteres));
        return preg_match('/(?<![A-Z0-9])' . $patronNumero . '(?![A-Z0-9])/iu', $textoOCR) === 1;
    }

    /** Requiere marcadores de texto compatibles con el tipo de documento declarado. */
    public static function esDocumentoIdentidad(string $textoOCR, string $tipoDocumento = 'CC'): bool
    {
        $marcadores = [
            'CC' => ['C[EÉ]DULA', 'IDENTIDAD'],
            'CE' => ['C[EÉ]DULA', 'IDENTIDAD'],
            'PA' => ['PASAPORTE'],
            'NIT' => ['NIT'],
        ];
        $tipoDocumento = strtoupper(trim($tipoDocumento));
        if (!isset($marcadores[$tipoDocumento])) {
            return false;
        }

        foreach ($marcadores[$tipoDocumento] as $marcador) {
            if (preg_match('/\b' . $marcador . '\b/iu', $textoOCR) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Extrae texto de imagen/PDF, intentando primero las imágenes incrustadas del PDF.
     *
     * @throws DocumentoOCRUnavailableException Si faltan herramientas o expira su ejecución.
     */
    private function extraerTexto(
        string $ruta,
        string $mime,
        string $numeroDocumento,
        string $tipoDocumento
    ): string
    {
        if (!function_exists('proc_open')) {
            throw new DocumentoOCRUnavailableException('El servidor no permite ejecutar Tesseract OCR. Habilita proc_open para verificar documentos.');
        }

        $tesseract = $this->configuracion('TESSERACT_BIN', 'tesseract');
        $idioma = $this->configuracion('TESSERACT_LANG', 'spa+eng');
        $directorioDatos = trim($this->configuracion('TESSDATA_DIR', ''));
        if ($directorioDatos !== '') {
            $rutaAbsoluta = $directorioDatos[0] === '/' || $directorioDatos[0] === '\\'
                || preg_match('/^[a-zA-Z]:[\\\\\/]/', $directorioDatos) === 1;
            if (!$rutaAbsoluta) {
                $directorioDatos = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR
                    . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $directorioDatos);
            }
            if (!is_dir($directorioDatos)) {
                throw new DocumentoOCRUnavailableException('No se encontró el directorio de idiomas de Tesseract configurado.');
            }
        }
        $imagenes = [$ruta];
        $directorioTemporal = null;
        $textos = [];
        $documentoCoincidente = false;

        if ($mime === 'application/pdf') {
            $pdftoppm = $this->configuracion('PDFTOPPM_BIN', 'pdftoppm');
            $pdfimages = $this->configuracion('PDFIMAGES_BIN', '');
            if ($pdfimages === '') {
                $nombrePdfimages = PHP_OS_FAMILY === 'Windows' ? 'pdfimages.exe' : 'pdfimages';
                $pdfimagesAdyacente = dirname($pdftoppm) . DIRECTORY_SEPARATOR . $nombrePdfimages;
                $pdfimages = is_file($pdfimagesAdyacente) ? $pdfimagesAdyacente : 'pdfimages';
            }
            $directorioTemporal = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR . 'luxor_kyc_' . bin2hex(random_bytes(12));
            if (!mkdir($directorioTemporal, 0700)) {
                throw new RuntimeException('No fue posible preparar el procesamiento privado del PDF.');
            }

            $prefijo = $directorioTemporal . DIRECTORY_SEPARATOR . 'pagina';
            try {
                try {
                    $listadoImagenes = $this->ejecutar([$pdfimages, '-list', $ruta], 10);
                    $this->validarResolucionPdf($listadoImagenes);
                    $this->ejecutar([$pdfimages, '-j', '-f', '1', '-l', '2', $ruta, $prefijo], 15);
                    $imagenesExtraidas = glob($prefijo . '-*') ?: [];
                } catch (DocumentoOCRUnavailableException $error) {
                    $imagenesExtraidas = [];
                }

                foreach ($imagenesExtraidas as $imagen) {
                    if (!is_file($imagen)) {
                        continue;
                    }
                    $textoImagen = $this->reconocerTexto($imagen, $tesseract, $idioma, $directorioDatos);
                    $textos[] = $textoImagen;
                    $textoAcumulado = implode("\n", $textos);
                    if (self::esDocumentoIdentidad($textoAcumulado, $tipoDocumento)
                        && self::numeroCoincide($textoAcumulado, $numeroDocumento)) {
                        $documentoCoincidente = true;
                        break;
                    }
                }

                if (!$documentoCoincidente) {
                    $this->ejecutar([$pdftoppm, '-f', '1', '-l', '2', '-r', '200', '-gray', '-png', $ruta, $prefijo], 25);
                    $imagenes = glob($prefijo . '-*.png') ?: [];
                    if (count($imagenes) === 0) {
                        throw new RuntimeException('No fue posible leer las páginas del PDF. Sube una imagen JPG o PNG legible.');
                    }
                }
            } catch (\Throwable $error) {
                $this->limpiarDirectorioTemporal($directorioTemporal);
                throw $error;
            }
        }

        try {
            if (!$documentoCoincidente) {
                foreach ($imagenes as $imagen) {
                    $textos[] = $this->reconocerTexto($imagen, $tesseract, $idioma, $directorioDatos);
                }
            }
            return implode("\n", $textos);
        } finally {
            if ($directorioTemporal !== null) {
                $this->limpiarDirectorioTemporal($directorioTemporal);
            }
        }
    }

    /** Ejecuta Tesseract con argumentos separados para evitar interpretar rutas como comandos. */
    private function reconocerTexto(string $imagen, string $tesseract, string $idioma, string $directorioDatos): string
    {
        $comando = [$tesseract, $imagen, 'stdout', '-l', $idioma, '--psm', '11'];
        if ($directorioDatos !== '') {
            array_splice($comando, 1, 0, ['--tessdata-dir', $directorioDatos]);
        }
        return $this->ejecutar($comando, 25);
    }

    /** Impide procesar imágenes incrustadas que superen el máximo de píxeles permitido. */
    private function validarResolucionPdf(string $listadoImagenes): void
    {
        preg_match_all(
            '/^\s*\d+\s+\d+\s+image\s+(\d+)\s+(\d+)\b/m',
            $listadoImagenes,
            $imagenes,
            PREG_SET_ORDER
        );

        foreach ($imagenes as $imagen) {
            if ((int)$imagen[1] * (int)$imagen[2] > self::MAX_IMAGE_PIXELS) {
                throw new InvalidArgumentException('El PDF contiene una imagen que supera la resolución permitida.');
            }
        }
    }

    /**
     * Ejecuta un binario OCR con salida capturada y límite de tiempo.
     *
     * @throws DocumentoOCRUnavailableException Si no inicia, expira o falla el proceso.
     */
    private function ejecutar(array $comando, int $tiempoLimiteSegundos): string
    {
        $dispositivoNulo = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $proceso = proc_open(
            $comando,
            [
                0 => ['file', $dispositivoNulo, 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $tuberias
        );

        if (!is_resource($proceso)) {
            throw new DocumentoOCRUnavailableException('No se pudo iniciar el proceso OCR. Verifica la instalación de Tesseract y Poppler.');
        }

        stream_set_blocking($tuberias[1], false);
        stream_set_blocking($tuberias[2], false);
        $salida = '';
        $errorSalida = '';
        $inicio = microtime(true);
        $codigoSalida = null;

        while (true) {
            $salida .= stream_get_contents($tuberias[1]);
            $errorSalida .= stream_get_contents($tuberias[2]);
            $estado = proc_get_status($proceso);
            if (!$estado['running']) {
                $codigoSalida = $estado['exitcode'];
                break;
            }
            if (microtime(true) - $inicio > $tiempoLimiteSegundos) {
                proc_terminate($proceso);
                fclose($tuberias[1]);
                fclose($tuberias[2]);
                proc_close($proceso);
                throw new DocumentoOCRUnavailableException('El procesamiento OCR tardó demasiado. Intenta con una imagen más clara.');
            }
            usleep(100000);
        }

        $salida .= stream_get_contents($tuberias[1]);
        $errorSalida .= stream_get_contents($tuberias[2]);
        fclose($tuberias[1]);
        fclose($tuberias[2]);
        $codigoCierre = proc_close($proceso);
        if ($codigoSalida === -1 || $codigoSalida === null) {
            $codigoSalida = $codigoCierre;
        }

        if ($codigoSalida !== 0) {
            error_log('[KYC OCR] El comando OCR finalizó con error: ' . trim(substr($errorSalida, -1000)));
            if (stripos($errorSalida, 'Error opening data file') !== false
                || stripos($errorSalida, 'Failed loading language') !== false) {
                throw new DocumentoOCRUnavailableException(
                    'Falta el modelo de idioma OCR configurado. Instala los datos de Tesseract para '
                    . $idioma . ' y configura TESSDATA_DIR si no están en la carpeta de datos predeterminada.'
                );
            }
            throw new DocumentoOCRUnavailableException('No se pudo procesar el documento con OCR. Verifica que Tesseract y el paquete de idioma estén instalados.');
        }

        return $salida;
    }

    /** Elimina archivos de trabajo OCR y el directorio temporal creado para un PDF. */
    private function limpiarDirectorioTemporal(string $directorio): void
    {
        foreach (glob($directorio . DIRECTORY_SEPARATOR . '*') ?: [] as $archivo) {
            if (is_file($archivo)) {
                unlink($archivo);
            }
        }
        if (is_dir($directorio)) {
            rmdir($directorio);
        }
    }

    /** Lee una opción OCR del entorno y usa el valor indicado cuando no está configurada. */
    private function configuracion(string $clave, string $defecto): string
    {
        $valor = $_ENV[$clave] ?? getenv($clave);
        return is_string($valor) && trim($valor) !== '' ? trim($valor) : $defecto;
    }
}
