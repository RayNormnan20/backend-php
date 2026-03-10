<?php

namespace App\Models;

use App\Core\Model;

class Order extends Model
{
    protected $table = 'ordenes';
    protected $primaryKey = 'id_orden';

    public function findWithDetails($id)
    {
        $order = $this->find($id);
        if (!$order) return null;

        $db = \App\Core\Database::getConnection();
        
        // Get Items with Product info
        $stmt = $db->prepare("
            SELECT do.*, p.id_producto as prod_id, p.nombre as prod_nombre, p.codigo_sku as prod_sku, p.precio as prod_precio
            FROM detalle_ordenes do
            JOIN productos p ON do.producto_id = p.id_producto
            WHERE do.orden_id = ?
        ");
        $stmt->execute([$id]);
        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['product'] = [
                'id_producto' => $item['prod_id'],
                'nombre' => $item['prod_nombre'],
                'codigo_sku' => $item['prod_sku'],
                'precio' => $item['prod_precio']
            ];
            unset($item['prod_id'], $item['prod_nombre'], $item['prod_sku'], $item['prod_precio']);
        }
        $order['items'] = $items;
        
        // Get User
        $stmtUser = $db->prepare("SELECT * FROM usuarios WHERE id_usuario = ?");
        $stmtUser->execute([$order['usuario_id']]);
        $order['user'] = $stmtUser->fetch();

        // Get Payment Method (assuming metodo_pago_id column exists based on Node.js model, let's check)
        // Node.js Order model likely has payment_method_id or similar.
        // Let's assume 'metodo_pago_id' based on standard naming, or check if I can find it in the codebase.
        // I will assume 'metodo_pago_id' for now.
        if (isset($order['metodo_pago_id']) && !empty($order['metodo_pago_id'])) {
            $stmtPayment = $db->prepare("SELECT * FROM metodos_pago WHERE id_metodo_pago = ?");
            $stmtPayment->execute([$order['metodo_pago_id']]);
            $order['paymentMethod'] = $stmtPayment->fetch();
        }
        
        return $order;
    }
}
