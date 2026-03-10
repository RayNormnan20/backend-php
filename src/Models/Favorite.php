<?php

namespace App\Models;

use App\Core\Model;

class Favorite extends Model
{
    protected $table = 'favoritos';

    public function add($userId, $productId)
    {
        $driver = $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            $sql = "INSERT INTO {$this->table} (usuario_id, producto_id) VALUES (?, ?) ON CONFLICT DO NOTHING";
        } else {
            $sql = "INSERT IGNORE INTO {$this->table} (usuario_id, producto_id) VALUES (?, ?)";
        }
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$userId, $productId]);
    }

    public function remove($userId, $productId)
    {
        $sql = "DELETE FROM {$this->table} WHERE usuario_id = ? AND producto_id = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId, $productId]);
        return $stmt->rowCount() > 0;
    }

    public function check($userId, $productId)
    {
        $sql = "SELECT 1 FROM {$this->table} WHERE usuario_id = ? AND producto_id = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId, $productId]);
        return $stmt->fetchColumn() !== false;
    }

    public function getByUser($userId)
    {
        // This is replaced by Product::findFavoritesByUserId for better details
        // but keeping it as a simple fallback or raw method
        $sql = "SELECT p.*
                FROM productos p
                JOIN {$this->table} f ON p.id_producto = f.producto_id
                WHERE f.usuario_id = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}
