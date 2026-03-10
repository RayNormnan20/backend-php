<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\EmailLog;
use App\Models\Order;
use App\Models\User;
use App\Models\PaymentMethod;
use App\Models\OrderItem;
use App\Models\Product;
use App\Core\EmailService;

class EmailLogController extends Controller
{
    private $emailLogModel;

    public function __construct()
    {
        $this->emailLogModel = new EmailLog();
    }

    public function index()
    {
        $this->requirePermission('VER_LOGS_EMAIL');
        // Assuming admin only

        try {
            // Find all with sorting
            $logs = $this->emailLogModel->findAll();

            // Sort manually or use query if model supports it (findAll in Core/Model is basic)
            // Let's sort in PHP for now as findAll doesn't support order by yet
            usort($logs, function($a, $b) {
                return strtotime($b['fecha_envio']) - strtotime($a['fecha_envio']);
            });

            // Limit to 100
            $logs = array_slice($logs, 0, 100);

            return $this->jsonResponse($logs);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al obtener historial de correos', 'error' => $e->getMessage()], 500);
        }
    }

    public function resend($params)
    {
        $this->requirePermission('REENVIAR_EMAIL');
        $id = $params['id'] ?? null;

        if (!$id) {
            return $this->jsonResponse(['message' => 'ID requerido'], 400);
        }

        try {
            $log = $this->emailLogModel->find($id);
            if (!$log) {
                return $this->jsonResponse(['message' => 'Registro de correo no encontrado'], 404);
            }

            $asunto = (string) ($log['asunto'] ?? '');
            $destinatario = (string) ($log['destinatario'] ?? '');
            $referenciaId = $log['referencia_id'] ?? null;
            $tipo = (string) ($log['tipo'] ?? '');
            $contenido = (string) ($log['contenido'] ?? '');

            // Deduce type and reference if missing
            $needsInfer = (empty($tipo) || $tipo === 'otro' || empty($referenciaId));
            if ($needsInfer) {
                $parsedOrderId = null;
                if (stripos($asunto, 'pedido') !== false || stripos($asunto, 'orden') !== false) {
                    if (preg_match('/#\s*(\d+)/', $asunto, $m)) {
                        $parsedOrderId = (int) $m[1];
                    } elseif (preg_match('/\b(\d+)\b/', $asunto, $m)) {
                        $parsedOrderId = (int) $m[1];
                    }
                }

                if ($parsedOrderId === null && $contenido !== '') {
                    if (preg_match('/Pedido\s*ID:\s*(\d+)/i', $contenido, $m)) {
                        $parsedOrderId = (int) $m[1];
                    }
                }

                if ($parsedOrderId !== null && $parsedOrderId > 0) {
                    $tipo = 'orden';
                    $referenciaId = $parsedOrderId;
                } elseif (stripos($asunto, 'bienvenid') !== false) {
                    $tipo = 'bienvenida';
                    if (empty($referenciaId) && $destinatario !== '') {
                        $userModel = new User();
                        $user = $userModel->findOne('email', $destinatario);
                        if ($user) {
                            $referenciaId = $user['id_usuario'];
                        }
                    }
                }

                $updates = [];
                if (!empty($tipo) && ($log['tipo'] ?? '') !== $tipo) $updates['tipo'] = $tipo;
                if (!empty($referenciaId) && ($log['referencia_id'] ?? null) != $referenciaId) $updates['referencia_id'] = $referenciaId;
                if (!empty($updates)) {
                    $this->emailLogModel->update($id, $updates);
                    $log['tipo'] = $tipo;
                    $log['referencia_id'] = $referenciaId;
                }
            }

            if ($log['tipo'] === 'orden' && !empty($log['referencia_id'])) {
                // Resend Order Email
                $orderModel = new Order();

                // We need findWithDetails but ensure it returns array
                // The method in Order model returns fetched array
                $order = $orderModel->findWithDetails($log['referencia_id']);

                if (!$order) {
                    return $this->jsonResponse(['message' => 'Orden original no encontrada'], 404);
                }

                // Need User and PaymentMethod and Items (already in findWithDetails?)
                // Let's check Order::findWithDetails again.
                // It fetches items and user.
                // It fetches paymentMethod if exists.

                // Ensure User is present
                if (!isset($order['user']) || !$order['user']) {
                    // Try to fetch user manually if not in order details (e.g. if findWithDetails failed partially)
                    $userModel = new User();
                    $order['user'] = $userModel->find($order['usuario_id']);
                }

                if (!$order['user']) {
                     return $this->jsonResponse(['message' => 'Usuario de la orden no encontrado'], 404);
                }

                // Send email
                // Note: PDF attachment is skipped for now as per plan, or handled if EmailService supports it.
                // EmailService::sendOrderConfirmation expects ($order, $user, $items)

                EmailService::sendOrderConfirmation($order, $order['user'], $order['items']);

                return $this->jsonResponse(['message' => 'Correo de orden reenviado correctamente']);

            } elseif ($log['tipo'] === 'bienvenida' && !empty($log['referencia_id'])) {
                // Resend Welcome Email
                $userModel = new User();
                $user = $userModel->find($log['referencia_id']);

                if (!$user) {
                    return $this->jsonResponse(['message' => 'Usuario no encontrado'], 404);
                }

                EmailService::sendWelcomeEmail($user);

                return $this->jsonResponse(['message' => 'Correo de bienvenida reenviado correctamente']);

            } else {
                return $this->jsonResponse(['message' => 'No se puede reenviar este tipo de correo (falta referencia o tipo no soportado)'], 400);
            }

        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al reenviar el correo', 'error' => $e->getMessage()], 500);
        }
    }
}
