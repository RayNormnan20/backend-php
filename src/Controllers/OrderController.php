<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Core\Database;
use App\Core\EmailService;
use App\Core\Uploader;
use App\Models\PaymentMethod;

class OrderController extends Controller
{
    private $orderModel;
    private static $columnsCache = [];

    private function tableHasColumn(string $table, string $column): bool
    {
        return Database::tableHasColumn($table, $column);
    }

    public function __construct()
    {
        $this->orderModel = new Order();
    }

    public function index()
    {
        $user = $this->requireAuth();
        $db = Database::getConnection();

        $canViewAll = isset($user['permissions']) && is_array($user['permissions']) && in_array('VER_PEDIDOS', $user['permissions'], true);

        $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
        $limit = isset($_GET['limit']) ? max(1, (int) $_GET['limit']) : 10;
        $offset = ($page - 1) * $limit;

        $where = [];
        $params = [];

        if (!$canViewAll) {
            $where[] = "usuario_id = ?";
            $params[] = $user['id'];
        }

        if (!empty($_GET['status'])) {
            $where[] = "estado = ?";
            $params[] = $_GET['status'];
        }

        if (!empty($_GET['startDate'])) {
            $where[] = "fecha >= ?";
            $params[] = $_GET['startDate'] . " 00:00:00";
        }

        if (!empty($_GET['endDate'])) {
            $where[] = "fecha <= ?";
            $params[] = $_GET['endDate'] . " 23:59:59";
        }

        $whereClause = !empty($where) ? ("WHERE " . implode(" AND ", $where)) : "";

        $stmtCount = $db->prepare("SELECT COUNT(*) as total FROM ordenes $whereClause");
        $stmtCount->execute($params);
        $total = (int) ($stmtCount->fetch()['total'] ?? 0);

        $sql = "SELECT * FROM ordenes $whereClause ORDER BY fecha DESC LIMIT $limit OFFSET $offset";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $orders = [];
        foreach ($rows as $row) {
            $full = $this->orderModel->findWithDetails($row['id_orden']);
            $orders[] = $full ?: $row;
        }

        $totalPages = (int) ceil($total / $limit);

        return $this->jsonResponse([
            'orders' => $orders,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages
        ]);
    }

    public function show($params)
    {
        $user = $this->requireAuth();
        $id = $params['id'] ?? null;

        if (!$id) {
            return $this->jsonResponse(['message' => 'ID required'], 400);
        }

        $order = $this->orderModel->findWithDetails($id);

        if (!$order) {
            return $this->jsonResponse(['message' => 'Orden no encontrada'], 404);
        }

        // Security check: User can only see their own orders unless admin
        $canViewAll = isset($user['permissions']) && is_array($user['permissions']) && in_array('VER_PEDIDOS', $user['permissions'], true);

        if ($order['usuario_id'] != $user['id'] && !$canViewAll) {
             return $this->jsonResponse(['message' => 'No autorizado'], 403);
        }

        return $this->jsonResponse($order);
    }

    public function create()
    {
        $userData = $this->requireAuth();
        $data = $this->getJsonInput();

        // Handle multipart/form-data for payment proof
        if (empty($data)) {
            $data = $_POST;
        }

        // Parse items if string (from FormData)
        if (isset($data['items']) && is_string($data['items'])) {
            $data['items'] = json_decode($data['items'], true);
        }

        if (empty($data['items']) || !is_array($data['items'])) {
            return $this->jsonResponse(['message' => 'El carrito no puede estar vacío'], 400);
        }

        // Validate payment method
        $paymentMethodId = $data['metodo_pago_id'] ?? null;
        if (!$paymentMethodId) {
            return $this->jsonResponse(['message' => 'Método de pago requerido'], 400);
        }

        $paymentMethodModel = new PaymentMethod();
        $pm = $paymentMethodModel->find($paymentMethodId);
        if (!$pm || !$pm['activo']) {
            return $this->jsonResponse(['message' => 'Método de pago inválido o inactivo'], 400);
        }

        // Upload payment proof if exists
        $comprobanteUrl = null;
        $file = $_FILES['comprobante_pago'] ?? $_FILES['comprobante'] ?? null;
        if (!empty($pm['requiere_comprobante']) && !$file) {
            return $this->jsonResponse(['message' => 'Este método de pago requiere comprobante'], 400);
        }
        if ($file) {
            $comprobanteUrl = Uploader::upload($file, 'comprobantes');
        }

        $db = Database::getConnection();

        try {
            $db->beginTransaction();

            // 1. Create Order
            $total = 0;
            $now = date('Y-m-d H:i:s');
            $orderInsert = [
                'usuario_id' => $userData['id'],
                'total' => 0,
                'estado' => 'pendiente',
                'metodo_pago_id' => $paymentMethodId,
                'direccion_envio' => $data['direccion_envio'] ?? null,
                'notas' => $data['notas'] ?? null,
                'codigo_operacion' => $data['codigo_operacion'] ?? null,
                'comprobante_pago' => $comprobanteUrl,
                'fecha' => $now
            ];

            if ($this->tableHasColumn('ordenes', 'created_at')) {
                $orderInsert['created_at'] = $now;
            }
            if ($this->tableHasColumn('ordenes', 'updated_at')) {
                $orderInsert['updated_at'] = $now;
            }

            $orderId = $this->orderModel->create($orderInsert);

            // 2. Create Order Items and update stock
            $orderItemModel = new OrderItem();
            $productModel = new Product();

            foreach ($data['items'] as $item) {
                // Ensure item structure is correct
                $productId = $item['id_producto'] ?? $item['id'] ?? null;
                if (!$productId) {
                    throw new \Exception('Producto inválido en items');
                }

                $qty = (int) ($item['cantidad'] ?? 0);
                if ($qty <= 0) {
                    throw new \Exception('Cantidad inválida');
                }

                $product = $productModel->find($productId);

                if (!$product) {
                    throw new \Exception("Producto ID {$productId} no encontrado");
                }

                if ($product['stock'] < $qty) {
                    throw new \Exception("Stock insuficiente para {$product['nombre']}");
                }

                $subtotal = (float) $product['precio'] * $qty;
                $total += $subtotal;

                $orderItemInsert = [
                    'orden_id' => $orderId,
                    'producto_id' => $productId,
                    'cantidad' => $qty,
                    'precio_unitario' => $product['precio'],
                    'subtotal' => $subtotal
                ];

                if ($this->tableHasColumn('detalle_ordenes', 'created_at')) {
                    $orderItemInsert['created_at'] = $now;
                }
                if ($this->tableHasColumn('detalle_ordenes', 'updated_at')) {
                    $orderItemInsert['updated_at'] = $now;
                }

                $orderItemModel->create($orderItemInsert);

                // Update stock
                $newStock = $product['stock'] - $qty;
                $updateData = ['stock' => $newStock];

                if ($newStock === 0) {
                    $updateData['estado'] = 'agotado';
                }

                $productModel->update($productId, $updateData);
            }

            $orderUpdate = ['total' => $total];
            if ($this->tableHasColumn('ordenes', 'updated_at')) {
                $orderUpdate['updated_at'] = $now;
            }
            $this->orderModel->update($orderId, $orderUpdate);

            $db->commit();

            // Send Confirmation Email
            try {
                $orderFull = $this->orderModel->findWithDetails($orderId);
                // Ensure user data is present (already fetched in findWithDetails but let's be safe)
                if ($orderFull && isset($orderFull['user'])) {
                    EmailService::sendOrderConfirmation($orderFull, $orderFull['user'], $orderFull['items']);
                }
            } catch (\Exception $e) {
                // Log email error
            }

            $orderFull = $this->orderModel->findWithDetails($orderId);
            return $this->jsonResponse($orderFull ?: ['id' => $orderId], 201);

        } catch (\Exception $e) {
            $db->rollBack();
            if ($comprobanteUrl) {
                try {
                    Uploader::delete($comprobanteUrl);
                } catch (\Throwable $t) {}
            }
            return $this->jsonResponse(['message' => 'Error al procesar orden: ' . $e->getMessage()], 500);
        }
    }

    public function updateStatus($params)
    {
        $this->requirePermission('GESTIONAR_PEDIDOS');
        $id = $params['id'] ?? null;
        if (!$id) {
            return $this->jsonResponse(['message' => 'ID required'], 400);
        }

        $data = $this->getJsonInput();
        if (empty($data)) $data = $_POST;

        $estado = $data['estado'] ?? null;
        $allowed = ['pendiente', 'pagado', 'enviado', 'entregado', 'cancelado'];
        if (!$estado || !in_array($estado, $allowed, true)) {
            return $this->jsonResponse(['message' => 'Estado inválido'], 400);
        }

        $order = $this->orderModel->find($id);
        if (!$order) {
            return $this->jsonResponse(['message' => 'Orden no encontrada'], 404);
        }

        $update = ['estado' => $estado];
        if ($this->tableHasColumn('ordenes', 'updated_at')) {
            $update['updated_at'] = date('Y-m-d H:i:s');
        }
        $this->orderModel->update($id, $update);
        $updated = $this->orderModel->findWithDetails($id) ?: $this->orderModel->find($id);
        return $this->jsonResponse($updated);
    }

    public function downloadPdf($params)
    {
        $user = $this->requireAuth();
        $id = $params['id'] ?? null;
        if (!$id) {
            return $this->jsonResponse(['message' => 'ID required'], 400);
        }

        $order = $this->orderModel->findWithDetails($id);
        if (!$order) {
            return $this->jsonResponse(['message' => 'Orden no encontrada'], 404);
        }

        $canViewAll = isset($user['permissions']) && is_array($user['permissions']) && in_array('VER_PEDIDOS', $user['permissions'], true);

        if ($order['usuario_id'] != $user['id'] && !$canViewAll) {
            return $this->jsonResponse(['message' => 'No autorizado'], 403);
        }

        $pdf = EmailService::generateOrderPdfBuffer($order, $order['items'] ?? []);
        if (!is_string($pdf) || $pdf === '') {
            return $this->jsonResponse(['message' => 'Error al generar el PDF'], 500);
        }

        http_response_code(200);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="Orden-' . $order['id_orden'] . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
}
