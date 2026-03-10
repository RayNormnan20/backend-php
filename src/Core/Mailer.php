<?php

namespace App\Core;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use App\Models\Setting;
use App\Models\EmailLog;

class Mailer
{
    private $settings;
    private $mail;

    public function __construct()
    {
        $settingModel = new Setting();
        $allSettings = $settingModel->findAll();
        $this->settings = [];
        foreach ($allSettings as $s) {
            $this->settings[$s['clave']] = $s['valor'];
        }

        $this->mail = new PHPMailer(true);
    }

    public function send($to, $subject, $body, $attachments = [], $embedded = [], $meta = [])
    {
        try {
            $this->mail->clearAllRecipients();
            $this->mail->clearAttachments();

            // Server settings
            $this->mail->isSMTP();
            $this->mail->Host = $this->settings['email_host'] ?? ($_ENV['EMAIL_HOST'] ?? 'smtp.gmail.com');
            $this->mail->SMTPAuth = true;
            $this->mail->Username = $this->settings['email_user'] ?? ($_ENV['EMAIL_USER'] ?? null);
            $this->mail->Password = $this->settings['email_pass'] ?? ($_ENV['EMAIL_PASS'] ?? null);
            $port = $this->settings['email_port'] ?? ($_ENV['EMAIL_PORT'] ?? 587);
            $this->mail->Port = $port;

            if ($port == 465) {
                $this->mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $this->mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }

            // Recipients
            $fromEmail = $this->settings['email_user'] ?? ($_ENV['EMAIL_USER'] ?? '');
            $fromName = $this->settings['app_name'] ?? 'Nova Vam 3D';

            $this->mail->setFrom($fromEmail, $fromName);
            $this->mail->addAddress($to);

            // Content
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body = $body;

            // Attachments
            foreach ($attachments as $attachment) {
                if (is_string($attachment)) {
                    if (file_exists($attachment)) {
                        $this->mail->addAttachment($attachment);
                    }
                    continue;
                }
                if (is_array($attachment)) {
                    $type = $attachment['type'] ?? 'path';
                    if ($type === 'string') {
                        $data = $attachment['data'] ?? null;
                        $name = $attachment['name'] ?? 'attachment.bin';
                        $mime = $attachment['mime'] ?? 'application/octet-stream';
                        if (is_string($data) && $data !== '') {
                            $this->mail->addStringAttachment($data, (string) $name, 'base64', (string) $mime);
                        }
                    } else {
                        $path = $attachment['path'] ?? null;
                        $name = $attachment['name'] ?? null;
                        if (is_string($path) && file_exists($path)) {
                            if (is_string($name) && $name !== '') {
                                $this->mail->addAttachment($path, $name);
                            } else {
                                $this->mail->addAttachment($path);
                            }
                        }
                    }
                }
            }

            foreach ($embedded as $img) {
                if (!is_array($img)) continue;
                $path = $img['path'] ?? null;
                $cid = $img['cid'] ?? null;
                $name = $img['name'] ?? null;
                if (is_string($path) && is_string($cid) && $cid !== '' && file_exists($path)) {
                    $this->mail->addEmbeddedImage($path, $cid, is_string($name) ? $name : basename($path));
                }
            }

            $this->mail->send();

            // Log success (do not fail request if logging fails)
            $this->safeLog($to, $subject, 'enviado', null, $meta);
            return true;
        } catch (\Throwable $e) {
            // Log failure (best-effort)
            $error = $this->mail->ErrorInfo ?: $e->getMessage();
            $this->safeLog($to, $subject, 'fallido', $error, $meta);
            return false;
        }
    }

    private function safeLog($to, $subject, $status, $error = null, $meta = []): void
    {
        try {
            $logModel = new EmailLog();
            $tipo = 'otro';
            $referenciaId = null;
            $contenido = null;
            if (is_array($meta)) {
                if (!empty($meta['tipo']) && is_string($meta['tipo'])) $tipo = $meta['tipo'];
                if (array_key_exists('referencia_id', $meta)) $referenciaId = $meta['referencia_id'];
                if (array_key_exists('contenido', $meta)) $contenido = $meta['contenido'];
            }
            $logModel->create([
                'destinatario' => $to,
                'asunto' => $subject,
                'contenido' => $contenido,
                'estado' => $status,
                'error_mensaje' => $error,
                'fecha_envio' => date('Y-m-d H:i:s'),
                'tipo' => $tipo,
                'referencia_id' => $referenciaId
            ]);
        } catch (\Throwable $e) {
            // Ignore logging errors
        }
    }
}
