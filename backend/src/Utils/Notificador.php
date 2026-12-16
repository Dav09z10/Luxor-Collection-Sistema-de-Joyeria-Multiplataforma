<?php
/**
 * Registra notificaciones en la cola y procesa su envío fuera de la solicitud web.
 * Los servicios del backend lo usan para avisos de pedidos, KYC e inventario.
 */

namespace LuxorCollection\Utils;

use LuxorCollection\Database;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as SymfonyEmail;

class Notificador {
    private $db;

    /** Comparte el adaptador de base de datos para persistir la cola de correo. */
    public function __construct() {
        $this->db = Database::getInstance();
    }

    /** Encola un mensaje sin intentar enviarlo durante la solicitud HTTP actual. */
    public function encolar(string $destinatario, string $asunto, string $cuerpo_html): int {
        $sql = "INSERT INTO cola_notificaciones (destinatario, asunto, cuerpo_html, estado) 
                VALUES (:dest, :asunto, :cuerpo, 'pendiente')";
        $this->db->execute($sql, [':dest' => $destinatario, ':asunto' => $asunto, ':cuerpo' => $cuerpo_html]);
        return (int)$this->db->lastInsertId();
    }

    /** Envía uno o hasta diez mensajes pendientes y guarda reintentos/fallos. */
    public function procesarCola(?int $notificationId = null): void {
        if ($notificationId !== null) {
            $pendientes = $this->db->select(
                "SELECT * FROM cola_notificaciones WHERE id = :id AND estado = 'pendiente' LIMIT 1",
                [':id' => $notificationId]
            );
        } else {
            $pendientes = $this->db->select(
                "SELECT * FROM cola_notificaciones WHERE estado = 'pendiente' ORDER BY id ASC LIMIT 10"
            );
        }

        foreach ($pendientes as $notificacion) {
            try {
                $this->enviarEmail($notificacion['destinatario'], $notificacion['asunto'], $notificacion['cuerpo_html']);
                
                $this->db->execute(
                    "UPDATE cola_notificaciones SET estado = 'enviado', enviado_en = NOW() WHERE id = :id",
                    [':id' => $notificacion['id']]
                );
            } catch (\Throwable $e) {
                $intentos = (int)($notificacion['intentos'] ?? 0) + 1;
                $estado = $intentos >= 3 ? 'fallido' : 'pendiente';
                $this->db->execute(
                    'UPDATE cola_notificaciones
                     SET estado = :estado, error_log = :error, intentos = :intentos
                     WHERE id = :id',
                    [
                        ':estado' => $estado,
                        ':error' => $e->getMessage(),
                        ':intentos' => $intentos,
                        ':id' => $notificacion['id'],
                    ]
                );
            }
        }
    }

    /** Renderiza la plantilla KYC y encola el resultado para el cliente. */
    public function notificarKYC(string $email, string $nombre, int $orden_id, string $estado, string $mensaje = ''): int {
        $html = file_get_contents(__DIR__ . '/../Templates/kyc.html');
        $color = ($estado === 'aprobado') ? '#28a745' : (($estado === 'rechazado') ? '#dc3545' : '#ffc107');
        
        // Aquí hacemos el truco para que el HTML sea válido en el editor
        $html = str_replace(
            ['{{nombre_cliente}}', '{{orden_id}}', 'class="estado-color-dinamico"', '{{estado_kyc}}', '{{mensaje_adicional}}'],
            [$nombre, $orden_id, 'style="color: ' . $color . ';"', strtoupper($estado), $mensaje], 
            $html
        );
        return $this->encolar($email, "Actualización de Identidad - Orden #$orden_id", $html);
    }

    /** Renderiza y encola el comprobante de recaudo vinculado a una orden. */
    public function notificarRecaudo(string $email, string $nombre, int $orden_id, float $monto): int {
        $html = file_get_contents(__DIR__ . '/../Templates/recaudo.html');
        $html = str_replace(
            ['{{nombre_cliente}}', '{{orden_id}}', '{{monto_recaudo}}'],
            [$nombre, $orden_id, number_format($monto, 2)], 
            $html
        );
        return $this->encolar($email, "Pago Confirmado - Orden #$orden_id", $html);
    }

    /** Genera la confirmación de compra, estado de pago y vínculo de seguimiento. */
    public function notificarPedido(
        string $email,
        string $nombre,
        string $numeroOrden,
        int $ordenId,
        float $monto,
        string $metodoPago,
        string $estadoPago,
        int $diasEntrega
    ): int {
        $nombreSeguro = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
        $ordenSegura = htmlspecialchars($numeroOrden, ENT_QUOTES, 'UTF-8');
        $metodoTexto = $metodoPago === 'cod' ? 'Contraentrega' : strtoupper($metodoPago);
        $pagoTexto = $estadoPago === 'pagado' ? 'Pagado' : 'Pendiente de pago al recibir';
        $totalTexto = '$' . number_format($monto, 0, ',', '.') . ' COP';
        $urlBase = rtrim((string)($_ENV['FRONTEND_URL'] ?? 'http://localhost:5173'), '/');
        $urlRastreo = htmlspecialchars($urlBase . '/rastrear/GUA-' . $ordenId, ENT_QUOTES, 'UTF-8');
        $html = '<h2>Confirmación de tu pedido</h2>'
            . '<p>Hola <strong>' . $nombreSeguro . '</strong>, recibimos tu pedido.</p>'
            . '<p><strong>Número:</strong> ' . $ordenSegura . '</p>'
            . '<p><strong>Total:</strong> ' . $totalTexto . '</p>'
            . '<p><strong>Método de pago:</strong> ' . htmlspecialchars($metodoTexto, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p><strong>Estado del pago:</strong> ' . htmlspecialchars($pagoTexto, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p>Tiempo estimado de entrega: ' . max(1, $diasEntrega) . ' días calendario.</p>'
            . '<p><a href="' . $urlRastreo . '">Consultar el estado de tu pedido</a></p>';

        return $this->encolar($email, 'Confirmación del pedido ' . $numeroOrden, $html);
    }

    /** Usa la plantilla de inventario para avisar al administrador de stock bajo. */
    public function notificarStock(string $email_admin, string $sku, string $nombre_producto, int $stock_actual): int {
        $html = file_get_contents(__DIR__ . '/../Templates/stock.html');
        $html = str_replace(
            ['{{sku_producto}}', '{{nombre_producto}}', '{{stock_actual}}'],
            [$sku, $nombre_producto, $stock_actual], 
            $html
        );
        return $this->encolar($email_admin, "ALERTA INVENTARIO: $sku", $html);
    }

    /**
     * Envía HTML mediante MAIL_DSN o SMTP configurado; no simula éxito sin transporte.
     *
     * @throws \RuntimeException Cuando el transporte no está configurado o falla el envío.
     */
    public function enviarEmail(string $destinatario, string $asunto, string $cuerpo_html): bool {
        $mailDsn = trim((string)($_ENV['MAIL_DSN'] ?? ''));
        if ($mailDsn !== '') {
            $message = (new SymfonyEmail())
                ->from(new Address(
                    (string)($_ENV['SMTP_FROM_EMAIL'] ?? $_ENV['MAIL_FROM'] ?? 'noreply@luxorcollection.com'),
                    (string)($_ENV['SMTP_FROM_NAME'] ?? $_ENV['MAIL_FROM_NAME'] ?? 'Luxor Collection')
                ))
                ->to($destinatario)
                ->subject($asunto)
                ->html($cuerpo_html);
            (new SymfonyMailer(Transport::fromDsn($mailDsn)))->send($message);
            return true;
        }

        $smtpHost = $_ENV['SMTP_HOST'] ?? 'smtp.gmail.com';
        $smtpUser = $_ENV['SMTP_USER'] ?? '';
        $smtpPass = $_ENV['SMTP_PASS'] ?? '';

        if (empty($smtpUser) || empty($smtpPass)) {
            throw new \RuntimeException('SMTP no está configurado; el correo no fue enviado.');
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = $smtpHost;
            $mail->SMTPAuth   = true;
            $mail->Username   = $smtpUser;
            $mail->Password   = $smtpPass;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = $_ENV['SMTP_PORT'] ?? 587;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom($_ENV['SMTP_FROM_EMAIL'] ?? 'noreply@luxor.com', $_ENV['SMTP_FROM_NAME'] ?? 'LuxorCollection');
            $mail->addAddress($destinatario);
            $mail->isHTML(true);
            $mail->Subject = $asunto;
            $mail->Body    = $cuerpo_html;
            $mail->send();
            return true;
        } catch (PHPMailerException $e) {
            throw new \RuntimeException($mail->ErrorInfo ?: $e->getMessage(), 0, $e);
        }
    }
}