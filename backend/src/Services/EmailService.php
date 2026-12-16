<?php
/**
 * Construye y envía correos transaccionales usando el transporte SMTP configurado.
 * Lo consumen los flujos de pedidos, pagos y notificaciones del backend.
 */

namespace LuxorCollection\Services;

use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;

class EmailService
{
    private $mailer;
    private $fromEmail;
    private $fromName;
    private $frontendUrl;

    /** Configura el transporte SMTP y las direcciones de origen desde el entorno. */
    public function __construct()
    {
        // Configuración SMTP desde .env con soporte para MailPit (sin auth)
        $host = $_ENV['SMTP_HOST'] ?? 'localhost';
        $port = $_ENV['SMTP_PORT'] ?? '1025';
        $user = $_ENV['SMTP_USER'] ?? '';
        $pass = $_ENV['SMTP_PASS'] ?? '';

        if (!empty($_ENV['MAIL_DSN'])) {
            $dsn = $_ENV['MAIL_DSN'];
        } elseif ($user !== '' || $pass !== '') {
            $dsn = sprintf('smtp://%s:%s@%s:%s', $user, $pass, $host, $port);
        } else {
            $dsn = sprintf('smtp://%s:%s', $host, $port);
        }
        
        $transport = Transport::fromDsn($dsn);
        $this->mailer = new Mailer($transport);
        
        $this->fromEmail = $_ENV['SMTP_FROM_EMAIL'] ?? $_ENV['MAIL_FROM'] ?? 'noreply@luxorcollection.com';
        $this->fromName = $_ENV['SMTP_FROM_NAME'] ?? $_ENV['MAIL_FROM_NAME'] ?? 'Luxor Collection';
        $this->frontendUrl = rtrim((string)($_ENV['FRONTEND_URL'] ?? 'http://localhost:5173'), '/');
    }

    /**
     * Enviar confirmación de pedido al cliente
     */
    public function enviarConfirmacionPedido($email, $nombreCliente, $numeroPedido, $monto, $items, $orderId = null)
    {
        $html = $this->generarHTMLConfirmacionPedido($nombreCliente, $numeroPedido, $monto, $items, $orderId);

        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($email)
            ->subject("Confirmación de Pedido #{$numeroPedido} - Luxor Collection")
            ->html($html);

        $this->mailer->send($email);
        
        // \LuxorCollection\Models\Auditoria::registrar(
        //     'EMAIL_ENVIADO',
        //     'confirmacion_pedido',
        //     "Confirmación de pedido enviada. Pedido: {$numeroPedido}, Email: {$email}"
        // );
    }

    /**
     * Notificar al admin de nuevo pedido
     */
    public function notificarAdminNuevoPedido($numeroPedido, $cliente, $monto, $metodo, $estadoPago = 'Pagado', $orderId = null)
    {
        $adminEmail = $_ENV['ADMIN_EMAIL'] ?? 'admin@example.com';
        $adminLink = htmlspecialchars($this->frontendUrl . '/admin/ordenes', ENT_QUOTES, 'UTF-8');
        $orderNumber = htmlspecialchars((string)$numeroPedido, ENT_QUOTES, 'UTF-8');
        $customerName = htmlspecialchars((string)$cliente, ENT_QUOTES, 'UTF-8');
        $paymentMethod = htmlspecialchars((string)$metodo, ENT_QUOTES, 'UTF-8');
        $paymentState = htmlspecialchars((string)$estadoPago, ENT_QUOTES, 'UTF-8');
        $formattedAmount = '$' . number_format((float)$monto, 0, ',', '.') . ' COP';
        $html = <<<HTML
        <h2>Nuevo pedido recibido</h2>
        <p><strong>Número de pedido:</strong> {$orderNumber}</p>
        <p><strong>Cliente:</strong> {$customerName}</p>
        <p><strong>Monto total:</strong> {$formattedAmount}</p>
        <p><strong>Método de pago:</strong> {$paymentMethod}</p>
        <p><strong>Estado del pago:</strong> {$paymentState}</p>
        <p><a href="{$adminLink}" style="background:#e94560;color:white;padding:10px 20px;text-decoration:none;border-radius:5px;display:inline-block;">Ver pedidos en el panel</a></p>
        HTML;

        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($adminEmail)
            ->subject("⚠️ Nuevo Pedido #{$numeroPedido}")
            ->html($html);

        $this->mailer->send($email);

        // \LuxorCollection\Models\Auditoria::registrar(
        //     'EMAIL_ENVIADO',
        //     'notificacion_admin',
        //     "Notificación de nuevo pedido enviada al admin. Pedido: {$numeroPedido}"
        // );
    }

    /**
     * Enviar rastreo de envío al cliente
     */
    public function enviarRastreoEnvio($email, $nombreCliente, $numeroPedido, $numeroGuia, $transportista)
    {
        $html = <<<HTML
        <h2>📦 Tu Pedido Está en Camino</h2>
        <p>Hola {$nombreCliente},</p>
        <p>Tu pedido <strong>#{$numeroPedido}</strong> ha sido entregado a <strong>{$transportista}</strong>.</p>
        
        <div style="background:#f0f0f0;padding:15px;border-radius:5px;margin:20px 0;">
            <p><strong>Número de Guía:</strong> {$numeroGuia}</p>
            <p><a href="{$this->frontendUrl}/rastrear/{$numeroGuia}" style="color:#e94560;text-decoration:none;font-weight:bold;">→ Rastrear tu pedido aquí</a></p>
        </div>
        
        <p>Gracias por tu compra en <strong>Luxor Collection</strong>.</p>
        HTML;

        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($email)
            ->subject("📦 Tu pedido está en camino - Guía #{$numeroGuia}")
            ->html($html);

        $this->mailer->send($email);

        // \LuxorCollection\Models\Auditoria::registrar(
        //     'EMAIL_ENVIADO',
        //     'rastreo_envio',
        //     "Email de rastreo enviado. Pedido: {$numeroPedido}, Guía: {$numeroGuia}"
        // );
    }

    /**
     * Enviar confirmación de entrega al cliente
     */
    public function enviarConfirmacionEntrega($email, $nombreCliente, $numeroPedido)
    {
        $html = <<<HTML
        <h2>✅ Pedido Entregado</h2>
        <p>Hola {$nombreCliente},</p>
        <p>¡Tu pedido <strong>#{$numeroPedido}</strong> ha sido entregado exitosamente!</p>
        
        <div style="background:#f0f0f0;padding:15px;border-radius:5px;margin:20px 0;text-align:center;">
            <p style="font-size:24px;margin:0;">🎉</p>
            <p style="font-weight:bold;">Gracias por tu compra en Luxor Collection</p>
        </div>
        
        <p>Si tienes alguna pregunta o inconveniente, no dudes en contactarnos.</p>
        <p>¡Esperamos verte pronto!</p>
        HTML;

        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($email)
            ->subject("✅ Pedido #{$numeroPedido} entregado - Luxor Collection")
            ->html($html);

        $this->mailer->send($email);
    }

    /**
     * Notificar cambio de estado KYC
     */
    public function notificarEstadoKYC($email, $nombreCliente, $estado, $razon = null)
    {
        $estadoTexto = match($estado) {
            'APROBADO' => '✅ APROBADO',
            'RECHAZADO' => '❌ RECHAZADO',
            'PENDIENTE' => '⏳ PENDIENTE DE REVISIÓN',
            default => $estado
        };

        $razonTexto = $razon ? "<p><strong>Motivo:</strong> {$razon}</p>" : '';

        $html = <<<HTML
        <h2>Actualización de Verificación KYC</h2>
        <p>Hola {$nombreCliente},</p>
        <p>El estado de tu verificación es: <strong>{$estadoTexto}</strong></p>
        {$razonTexto}
        <p>Para más información, inicia sesión en tu cuenta.</p>
        HTML;

        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($email)
            ->subject("Actualización de Verificación KYC - {$estadoTexto}")
            ->html($html);

        $this->mailer->send($email);

        // \LuxorCollection\Models\Auditoria::registrar(
        //     'EMAIL_ENVIADO',
        //     'estado_kyc',
        //     "Notificación de KYC enviada. Estado: {$estado}"
        // );
    }

    /**
     * Generar HTML para confirmación de pedido
     */
    private function generarHTMLConfirmacionPedido($nombreCliente, $numeroPedido, $monto, $items, $orderId = null)
    {
        $totalFormateado = '$' . number_format($monto, 0, ',', '.');
        $itemsHTML = '';
        foreach ($items as $item) {
            $precioUnitario = (float)($item['precio'] ?? $item['precio_unitario'] ?? 0);
            $cantidad = max(1, (int)($item['cantidad'] ?? 1));
            $nombreProducto = htmlspecialchars((string)($item['nombre'] ?? 'Producto'), ENT_QUOTES, 'UTF-8');
            $precio = '$' . number_format($precioUnitario, 0, ',', '.');
            $subtotal = '$' . number_format($cantidad * $precioUnitario, 0, ',', '.');
            $itemsHTML .= <<<HTML
            <tr>
                <td>{$nombreProducto}</td>
                <td>{$cantidad}</td>
                <td>{$precio}</td>
                <td>{$subtotal}</td>
            </tr>
            HTML;
        }
        $trackingPath = $orderId ? '/rastrear/GUA-' . rawurlencode((string)$orderId) : '/rastrear';
        $trackingUrl = htmlspecialchars($this->frontendUrl . $trackingPath, ENT_QUOTES, 'UTF-8');
        $safeName = htmlspecialchars((string)$nombreCliente, ENT_QUOTES, 'UTF-8');
        $safeOrderNumber = htmlspecialchars((string)$numeroPedido, ENT_QUOTES, 'UTF-8');

        return <<<HTML
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <style>
                body { font-family: Arial, sans-serif; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #1a1a2e; color: white; padding: 20px; border-radius: 5px; text-align: center; }
                .header h1 { margin: 0; }
                .content { padding: 20px; background: #f9f9f9; border-radius: 5px; margin: 20px 0; }
                table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                table th { background: #16213e; color: white; padding: 10px; text-align: left; }
                table td { padding: 10px; border-bottom: 1px solid #ddd; }
                .total { font-weight: bold; font-size: 18px; color: #e94560; }
                .button { background: #e94560; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; display: inline-block; margin: 20px 0; }
                .footer { text-align: center; color: #999; font-size: 12px; margin-top: 30px; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>✨ Luxor Collection</h1>
                    <p>Confirmación de Pedido</p>
                </div>
                
                <div class="content">
                    <p>Hola <strong>{$safeName}</strong>,</p>
                    <p>¡Gracias por tu compra! Tu pedido ha sido confirmado.</p>
                    
                    <p><strong>Número de Pedido:</strong> #{$safeOrderNumber}</p>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th>Cantidad</th>
                                <th>Precio</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            {$itemsHTML}
                        </tbody>
                    </table>
                    
                    <p style="text-align: right; font-size: 18px;">
                        <strong>Total:</strong> <span class="total">{$totalFormateado}</span>
                    </p>
                    
                    <p>Pronto recibirás un email con el número de seguimiento de tu envío.</p>
                    
                    <a href="{$trackingUrl}" class="button">Ver detalles y rastrear pedido</a>
                </div>
                
                <div class="footer">
                    <p>Luxor Collection © 2026 | support@luxorcollection.com</p>
                </div>
            </div>
        </body>
        </html>
        HTML;
    }
}
