<?php

namespace App\Models;

use App\Core\Model;

class Product extends Model
{
    protected $table = 'productos';
    protected $primaryKey = 'id_producto';

    public function findAllWithRelations()
    {
        $sql = "SELECT p.*, c.nombre as categoria_nombre, b.nombre as marca_nombre
                FROM productos p
                LEFT JOIN categorias c ON p.categoria_id = c.id_categoria
                LEFT JOIN marcas b ON p.marca_id = b.id_marca";
        $stmt = $this->db->query($sql);
        $products = $stmt->fetchAll();

        foreach ($products as &$product) {
            $stmtImg = $this->db->prepare("SELECT * FROM producto_imagenes WHERE producto_id = ?");
            $stmtImg->execute([$product['id_producto']]);
            $product['images'] = $stmtImg->fetchAll();

            // Map category and brand to objects if needed for frontend parity
            $product['category'] = ['id_categoria' => $product['categoria_id'], 'nombre' => $product['categoria_nombre']];
            $product['brand'] = ['id_marca' => $product['marca_id'], 'nombre' => $product['marca_nombre']];
        }

        return $products;
    }

    public function findFavoritesByUserId($userId)
    {
        $sql = "SELECT p.*, c.nombre as categoria_nombre, b.nombre as marca_nombre
                FROM productos p
                JOIN favoritos f ON p.id_producto = f.producto_id
                LEFT JOIN categorias c ON p.categoria_id = c.id_categoria
                LEFT JOIN marcas b ON p.marca_id = b.id_marca
                WHERE f.usuario_id = ?";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId]);
        $products = $stmt->fetchAll();

        foreach ($products as &$product) {
            $stmtImg = $this->db->prepare("SELECT id_imagen, url FROM producto_imagenes WHERE producto_id = ?");
            $stmtImg->execute([$product['id_producto']]);
            $product['images'] = $stmtImg->fetchAll();

            $product['brand'] = [
                'id_marca' => $product['marca_id'],
                'nombre' => $product['marca_nombre']
            ];

            $product['category'] = [
                'id_categoria' => $product['categoria_id'],
                'nombre' => $product['categoria_nombre']
            ];
        }

        return $products;
    }

    public function findAndCountAll($options = [])
    {
        $where = [];
        $params = [];

        // Search
        if (!empty($options['search'])) {
            $search = "%{$options['search']}%";
            $where[] = "(p.nombre LIKE ? OR p.descripcion LIKE ? OR p.codigo_sku LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        // Filters
        if (!empty($options['category'])) {
            $where[] = "p.categoria_id = ?";
            $params[] = $options['category'];
        }

        if (!empty($options['brand'])) {
            $where[] = "p.marca_id = ?";
            $params[] = $options['brand'];
        }

        if (!empty($options['minPrice'])) {
            $where[] = "p.precio >= ?";
            $params[] = $options['minPrice'];
        }

        if (!empty($options['maxPrice'])) {
            $where[] = "p.precio <= ?";
            $params[] = $options['maxPrice'];
        }

        // Public visibility
        if (isset($options['visible_web']) && $options['visible_web']) {
             $where[] = "p.visible_web = 1 AND p.estado = 'activo'";
        }

        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        // Count Query
        // Use alias p to match where clause
        $countSql = "SELECT COUNT(DISTINCT p.id_producto) as total FROM productos p $whereClause";
        $stmtCount = $this->db->prepare($countSql);
        $stmtCount->execute($params);
        $total = $stmtCount->fetch()['total'];

        // Sort
        $orderBy = "p.created_at DESC";
        if (!empty($options['sort'])) {
            switch ($options['sort']) {
                case 'oldest':
                    $orderBy = "p.created_at ASC";
                    break;
                case 'price_asc':
                    $orderBy = "p.precio ASC";
                    break;
                case 'price_desc':
                    $orderBy = "p.precio DESC";
                    break;
                default:
                    $orderBy = "p.created_at DESC";
            }
        }

        // Pagination
        $limit = isset($options['limit']) ? (int)$options['limit'] : 10;
        $offset = isset($options['offset']) ? (int)$options['offset'] : 0;

        // Main Query
        $sql = "SELECT p.*, c.nombre as categoria_nombre, b.nombre as marca_nombre
                FROM productos p
                LEFT JOIN categorias c ON p.categoria_id = c.id_categoria
                LEFT JOIN marcas b ON p.marca_id = b.id_marca
                $whereClause
                ORDER BY $orderBy
                LIMIT $limit OFFSET $offset";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $products = $stmt->fetchAll();

        // Hydrate images and relations objects
        foreach ($products as &$product) {
            // Images
            $stmtImg = $this->db->prepare("SELECT * FROM producto_imagenes WHERE producto_id = ?");
            $stmtImg->execute([$product['id_producto']]);
            $product['images'] = $stmtImg->fetchAll();

            // Map objects
            $product['category'] = ['id_categoria' => $product['categoria_id'], 'nombre' => $product['categoria_nombre']];
            $product['brand'] = ['id_marca' => $product['marca_id'], 'nombre' => $product['marca_nombre']];

            // Cleanup flat fields if desired, but keeping them is fine too
        }

        return ['count' => $total, 'rows' => $products];
    }

    public function findWithRelations($id)
    {
        $sql = "SELECT p.*, c.nombre as categoria_nombre, b.nombre as marca_nombre
                FROM productos p
                LEFT JOIN categorias c ON p.categoria_id = c.id_categoria
                LEFT JOIN marcas b ON p.marca_id = b.id_marca
                WHERE p.id_producto = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id]);
        $product = $stmt->fetch();

        if ($product) {
            $stmtImg = $this->db->prepare("SELECT * FROM producto_imagenes WHERE producto_id = ?");
            $stmtImg->execute([$id]);
            $product['images'] = $stmtImg->fetchAll();

            $product['category'] = ['id_categoria' => $product['categoria_id'], 'nombre' => $product['categoria_nombre']];
            $product['brand'] = ['id_marca' => $product['marca_id'], 'nombre' => $product['marca_nombre']];
        }

        return $product;
    }
}
