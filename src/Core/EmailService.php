<?php

namespace App\Core;

use App\Models\Setting;

class EmailService
{
    private static function getSettingsMap(): array
    {
        try {
            $settingModel = new Setting();
            $rows = $settingModel->findAll();
            $map = [];
            foreach ($rows as $s) {
                if (isset($s['clave'])) {
                    $map[(string) $s['clave']] = $s['valor'] ?? null;
                }
            }
            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function normalizeOrderForNode(array $order, array $items): array
    {
        $user = is_array($order['user'] ?? null) ? $order['user'] : [];
        $paymentMethod = is_array($order['paymentMethod'] ?? null) ? $order['paymentMethod'] : [];

        $createdAt = $order['created_at'] ?? $order['fecha'] ?? null;

        $nodeItems = [];
        foreach ($items as $it) {
            $product = is_array($it['product'] ?? null) ? $it['product'] : [];
            $nodeItems[] = [
                'cantidad' => (int) ($it['cantidad'] ?? 0),
                'precio_unitario' => (float) ($it['precio_unitario'] ?? 0),
                'subtotal' => (float) ($it['subtotal'] ?? 0),
                'product' => [
                    'nombre' => $product['nombre'] ?? ($it['producto_nombre'] ?? 'Producto')
                ]
            ];
        }

        return [
            'order' => [
                'id_orden' => (int) ($order['id_orden'] ?? 0),
                'total' => (float) ($order['total'] ?? 0),
                'estado' => $order['estado'] ?? '',
                'direccion_envio' => $order['direccion_envio'] ?? null,
                'createdAt' => $createdAt,
                'paymentMethod' => [
                    'nombre' => $paymentMethod['nombre'] ?? null,
                    'instrucciones' => $paymentMethod['instrucciones'] ?? null,
                ],
                'user' => [
                    'nombre' => $user['nombre'] ?? null,
                ],
            ],
            'items' => $nodeItems
        ];
    }

    public static function generateOrderPdfBuffer(array $order, array $items): ?string
    {
        $payload = self::normalizeOrderForNode($order, $items);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') return null;

        $script = <<<'JS'
const { generateOrderPDF } = require(process.cwd() + '/backend/src/utils/pdf.utils.js');
let input = '';
process.stdin.on('data', (c) => input += c);
process.stdin.on('end', async () => {
  try {
    const payload = JSON.parse(input || '{}');
    const buf = await generateOrderPDF(payload.order, payload.items || []);
    process.stdout.write(buf.toString('base64'));
  } catch (e) {
    console.error(e && e.stack ? e.stack : String(e));
    process.exit(1);
  }
});
JS;

        $tmp = tempnam(sys_get_temp_dir(), 'orderpdf_');
        if ($tmp === false) return null;
        file_put_contents($tmp, $script);

        $root = dirname(__DIR__, 3);
        $descriptorspec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = proc_open('node ' . escapeshellarg($tmp), $descriptorspec, $pipes, $root);
        if (!is_resource($proc)) {
            @unlink($tmp);
            return null;
        }

        fwrite($pipes[0], $json);
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($proc);
        @unlink($tmp);

        if ($exitCode !== 0) {
            return null;
        }

        $stdout = is_string($stdout) ? trim($stdout) : '';
        if ($stdout === '') return null;

        $bin = base64_decode($stdout, true);
        if (!is_string($bin) || $bin === '') return null;

        return $bin;
    }

    private static function addEmbeddedOrUrl(?string $relativePath, string $cid, array &$embedded): ?string
    {
        if (!is_string($relativePath) || trim($relativePath) === '') return null;
        $cleanPath = ltrim($relativePath, '/\\');

        $publicDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
        $fullPath = $publicDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $cleanPath);

        if (is_file($fullPath)) {
            $embedded[] = [
                'path' => $fullPath,
                'cid' => $cid,
                'name' => basename($fullPath),
            ];
            return 'cid:' . $cid;
        }

        $origin = $_ENV['CORS_ORIGIN'] ?? 'http://localhost:3000';
        return rtrim((string) $origin, '/') . '/' . str_replace('\\', '/', $cleanPath);
    }

    public static function sendWelcomeEmail($user)
    {
        $mailer = new Mailer();
        $subject = "Bienvenido a Nova Vam 3D";
        
        $body = "
        <div style='font-family: Arial, sans-serif; color: #333;'>
            <h1>¡Bienvenido, {$user['nombre']}!</h1>
            <p>Gracias por registrarte en nuestra tienda.</p>
            <p>Ahora puedes acceder a tu cuenta y empezar a comprar.</p>
            <br>
            <p>Saludos,<br>El equipo de Nova Vam 3D</p>
        </div>";

        $meta = [
            'tipo' => 'bienvenida',
            'referencia_id' => $user['id_usuario'] ?? null
        ];
        return $mailer->send($user['email'], $subject, $body, [], [], $meta);
    }

    public static function sendOrderConfirmation($order, $user, $items)
    {
        $mailer = new Mailer();
        $orderId = $order['id_orden'] ?? '';
        $subject = "Hemos recibido tu pedido #{$orderId}";

        $settingsMap = self::getSettingsMap();
        $empresaNombre = $settingsMap['app_name'] ?? 'Nova Vam 3D';

        $paymentMethod = is_array($order['paymentMethod'] ?? null) ? $order['paymentMethod'] : [];
        $paymentMethodName = $paymentMethod['nombre'] ?? 'Método de Pago';
        $paymentInstructionsText = $paymentMethod['instrucciones'] ?? 'Sigue las instrucciones proporcionadas en el checkout.';
        $paymentImage = $paymentMethod['imagen_url'] ?? '';

        $embedded = [];
        $attachments = [];

        $pdfBuffer = self::generateOrderPdfBuffer($order, $items);
        if (is_string($pdfBuffer) && $pdfBuffer !== '') {
            $attachments[] = [
                'type' => 'string',
                'name' => "Orden-{$orderId}.pdf",
                'data' => $pdfBuffer,
                'mime' => 'application/pdf',
            ];
        }

        $paymentInstructions = '';
        if (!empty($paymentMethod['requiere_comprobante'])) {
            $paymentImageSrc = self::addEmbeddedOrUrl($paymentImage, 'payment-qr', $embedded);

            $paymentInstructions = '
      <div style="background-color: #f8f9fa; padding: 20px; border-radius: 5px; margin: 20px 0;">
        <h3 style="color: #2c3e50; margin-top: 0;">Instrucciones de Pago (' . htmlspecialchars((string) $paymentMethodName, ENT_QUOTES, 'UTF-8') . ')</h3>
        
        <div style="margin-top: 15px;">
          <p style="white-space: pre-line;">' . htmlspecialchars((string) $paymentInstructionsText, ENT_QUOTES, 'UTF-8') . '</p>
          
          ' . (!empty($paymentImage) && $paymentImageSrc ? '
            <div style="margin-top: 15px; text-align: center;">
              <img src="' . $paymentImageSrc . '" alt="QR / Imagen de Pago" style="max-width: 200px; border: 1px solid #ddd; padding: 5px; border-radius: 5px;">
            </div>
          ' : '') . '
        </div>
      </div>
     ';
        }

        $comprobanteHtml = '';
        if (!empty($order['comprobante_pago'])) {
            $comprobanteSrc = self::addEmbeddedOrUrl((string) $order['comprobante_pago'], 'payment-proof', $embedded);
            if ($comprobanteSrc) {
                $comprobanteHtml = '
    <div style="margin-top: 30px; border-top: 1px solid #eee; padding-top: 20px;">
      <h3>Comprobante de Pago Adjunto</h3>
      <div style="text-align: center; margin-top: 15px;">
        <img src="' . $comprobanteSrc . '" alt="Comprobante de Pago" style="max-width: 100%; max-height: 400px; border: 1px solid #ddd; padding: 5px;">
      </div>
    </div>
    ';
            }
        }

        $itemsHtml = '';
        foreach ($items as $item) {
            $product = is_array($item['product'] ?? null) ? $item['product'] : [];
            $name = $product['nombre'] ?? ($item['producto_nombre'] ?? 'Producto no disponible');
            $itemsHtml .= '
    <tr>
      <td style="padding: 10px; border-bottom: 1px solid #eee;">' . htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8') . '</td>
      <td style="padding: 10px; border-bottom: 1px solid #eee;">' . htmlspecialchars((string) ($item['cantidad'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>
      <td style="padding: 10px; border-bottom: 1px solid #eee;">S/ ' . htmlspecialchars((string) ($item['precio_unitario'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>
      <td style="padding: 10px; border-bottom: 1px solid #eee;">S/ ' . htmlspecialchars((string) ($item['subtotal'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>
    </tr>
  ';
        }

        $requiereComprobante = !empty($paymentMethod['requiere_comprobante']);
        $body = '
    <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
      <div style="background-color: #3498db; color: white; padding: 20px; text-align: center;">
        <h1 style="margin: 0;">Gracias por tu pedido</h1>
        <p style="margin: 5px 0 0;">' . htmlspecialchars((string) $empresaNombre, ENT_QUOTES, 'UTF-8') . '</p>
      </div>
      
      <div style="padding: 20px;">
        <p>Hola ' . htmlspecialchars((string) ($user['nombre'] ?? ''), ENT_QUOTES, 'UTF-8') . ',</p>
        <p>Gracias por tu pedido #' . htmlspecialchars((string) $orderId, ENT_QUOTES, 'UTF-8') . '. ' . ($requiereComprobante ? 'Está en espera hasta que confirmemos que se ha recibido el pago.' : 'Hemos recibido tu pedido correctamente.') . '</p>
        
        ' . $paymentInstructions . '
        
        ' . $comprobanteHtml . '

        <h3>Detalles del Pedido</h3>
        <table style="width: 100%; border-collapse: collapse;">
          <thead>
            <tr style="background-color: #f2f2f2;">
              <th style="padding: 10px; text-align: left;">Producto</th>
              <th style="padding: 10px; text-align: left;">Cant.</th>
              <th style="padding: 10px; text-align: left;">Precio</th>
              <th style="padding: 10px; text-align: left;">Total</th>
            </tr>
          </thead>
          <tbody>
            ' . $itemsHtml . '
          </tbody>
          <tfoot>
            <tr>
              <td colspan="3" style="padding: 10px; text-align: right; font-weight: bold;">Total:</td>
              <td style="padding: 10px; font-weight: bold;">S/ ' . htmlspecialchars((string) ($order['total'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>
            </tr>
          </tfoot>
        </table>
        
        <div style="margin-top: 30px; border-top: 1px solid #eee; padding-top: 20px;">
          <h3>Dirección de Facturación/Envío</h3>
          <p>' . htmlspecialchars((string) ($order['direccion_envio'] ?? 'No especificada'), ENT_QUOTES, 'UTF-8') . '</p>
        </div>
        
        <p style="margin-top: 30px; font-size: 12px; color: #7f8c8d; text-align: center;">
          ' . htmlspecialchars((string) $empresaNombre, ENT_QUOTES, 'UTF-8') . ' — Todos los derechos reservados
        </p>
      </div>
    </div>
  ';

        $meta = [
            'tipo' => 'orden',
            'referencia_id' => $orderId !== '' ? (int) $orderId : null,
            'contenido' => $orderId !== '' ? ("Pedido ID: {$orderId}, Total: " . ($order['total'] ?? '')) : null
        ];
        return $mailer->send((string) ($user['email'] ?? ''), $subject, $body, $attachments, $embedded, $meta);
    }
}
