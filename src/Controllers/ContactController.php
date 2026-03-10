<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Mailer;

class ContactController extends Controller
{
    public function sendMessage()
    {
        $data = $this->getJsonInput();

        if (empty($data['name']) || empty($data['email']) || empty($data['subject']) || empty($data['message'])) {
            return $this->jsonResponse(['message' => 'Todos los campos son obligatorios'], 400);
        }

        $mailer = new Mailer();
        $body = "<h1>Nuevo mensaje de contacto</h1>
                 <p><strong>Nombre:</strong> {$data['name']}</p>
                 <p><strong>Email:</strong> {$data['email']}</p>
                 <p><strong>Asunto:</strong> {$data['subject']}</p>
                 <p><strong>Mensaje:</strong><br>{$data['message']}</p>";

        // Send to admin email (from settings or env)
        $adminEmail = $_ENV['ADMIN_EMAIL'] ?? 'admin@example.com'; // Should be in settings too
        
        if ($mailer->send($adminEmail, "Contacto: " . $data['subject'], $body)) {
            return $this->jsonResponse(['message' => 'Mensaje enviado correctamente. Nos pondremos en contacto contigo pronto.']);
        } else {
            return $this->jsonResponse(['message' => 'Error al enviar el mensaje. Por favor intenta más tarde.'], 500);
        }
    }
}
