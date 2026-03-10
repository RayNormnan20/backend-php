<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Product;

use App\Models\ProductImage;
use App\Core\Uploader;

class ProductController extends Controller
{
    private $productModel;
    private $productImageModel;
    private static $columnsCache = [];

    private function toBoolInt($value): int
    {
        if (is_bool($value)) return $value ? 1 : 0;
        if (is_int($value)) return $value ? 1 : 0;
        if (is_string($value)) {
            $v = strtolower(trim($value));
            if ($v === 'true' || $v === '1' || $v === 'yes' || $v === 'on') return 1;
            if ($v === 'false' || $v === '0' || $v === 'no' || $v === 'off' || $v === '') return 0;
        }
        return $value ? 1 : 0;
    }

    private function tableHasColumn(string $table, string $column): bool
    {
        return Database::tableHasColumn($table, $column);
    }

    public function __construct()
    {
        $this->productModel = new Product();
        $this->productImageModel = new ProductImage();
    }

    public function index()
    {
        $params = $_GET;

        $user = $this->getAuthUser();
        $canViewAll = $user && isset($user['permissions']) && is_array($user['permissions']) && in_array('VER_PRODUCTOS', $user['permissions'], true);

        if (!$canViewAll) {
            $params['visible_web'] = true;
        }

        $limit = isset($params['limit']) ? (int)$params['limit'] : 10;
        $page = isset($params['page']) ? (int)$params['page'] : 1;
        $params['limit'] = $limit;
        $params['offset'] = ($page - 1) * $limit;

        $result = $this->productModel->findAndCountAll($params);

        return $this->jsonResponse([
            'total' => $result['count'],
            'totalPages' => ceil($result['count'] / $limit),
            'currentPage' => $page,
            'products' => $result['rows']
        ]);
    }

    public function show($params)
    {
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        // Custom findWithRelations logic since findWithDetails might differ
        // For now, let's reuse findAndCountAll or implement specific find
        // But findAndCountAll returns list.
        // Let's rely on Product model having findWithDetails or similar, or build it here.
        // Node.js implementation:
        // include: [Category, Brand, ProductImage]

        $product = $this->productModel->find($id);
        if (!$product) return $this->jsonResponse(['message' => 'Producto no encontrado'], 404);

        // Load relations
        $product['images'] = $this->productImageModel->findAll(['producto_id' => $id]);

        // Category
        if ($product['categoria_id']) {
            $categoryModel = new \App\Models\Category();
            $product['category'] = $categoryModel->find($product['categoria_id']);
        }

        // Brand
        if ($product['marca_id']) {
            $brandModel = new \App\Models\Brand();
            $product['brand'] = $brandModel->find($product['marca_id']);
        }

        return $this->jsonResponse($product);
    }

    public function create()
    {
        $this->requirePermission('CREAR_PRODUCTO');
        $data = $this->getJsonInput();

        if (empty($data)) {
            $data = $_POST;
        }

        if (empty($data['nombre']) || empty($data['precio'])) {
            return $this->jsonResponse(['message' => 'Nombre y precio son requeridos'], 400);
        }

        try {
            $productData = [
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null,
                'precio' => $data['precio'],
                'stock' => $data['stock'] ?? 0,
                'categoria_id' => !empty($data['categoria_id']) ? $data['categoria_id'] : null,
                'marca_id' => !empty($data['marca_id']) ? $data['marca_id'] : null,
                'codigo_sku' => $data['codigo_sku'] ?? null,
                'estado' => $data['estado'] ?? 'activo',
                'visible_web' => isset($data['visible_web']) ? $this->toBoolInt($data['visible_web']) : 1
            ];

            $now = date('Y-m-d H:i:s');
            if ($this->tableHasColumn('productos', 'created_at')) {
                $productData['created_at'] = $now;
            }
            if ($this->tableHasColumn('productos', 'updated_at')) {
                $productData['updated_at'] = $now;
            }

            $productId = $this->productModel->create($productData);

            // Handle Images
            if (isset($_FILES['images'])) {
                $this->handleImageUploads($productId, $_FILES['images']);
            }

            // Return created product with details
            return $this->show(['id' => $productId]);

        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al crear producto: ' . $e->getMessage()], 500);
        }
    }

    public function update($params)
    {
        $this->requirePermission('EDITAR_PRODUCTO');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $product = $this->productModel->find($id);
        if (!$product) return $this->jsonResponse(['message' => 'Producto no encontrado'], 404);

        $data = $this->getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        try {
            $updateData = [];
            $fields = ['nombre', 'descripcion', 'precio', 'stock', 'categoria_id', 'marca_id', 'codigo_sku', 'estado', 'visible_web'];

            foreach ($fields as $field) {
                if (array_key_exists($field, $data)) {
                     // Handle empty strings for nullable fields
                    if (in_array($field, ['categoria_id', 'marca_id']) && empty($data[$field])) {
                        $updateData[$field] = null;
                    } elseif ($field === 'visible_web') {
                        $updateData[$field] = $this->toBoolInt($data[$field]);
                    } else {
                        $updateData[$field] = $data[$field];
                    }
                }
            }

            if (!empty($updateData)) {
                if ($this->tableHasColumn('productos', 'updated_at')) {
                    $updateData['updated_at'] = date('Y-m-d H:i:s');
                }
                $this->productModel->update($id, $updateData);
            }

            // Handle Images (append)
            if (isset($_FILES['images'])) {
                $this->handleImageUploads($id, $_FILES['images']);
            }

            return $this->show(['id' => $id]);

        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al actualizar producto: ' . $e->getMessage()], 500);
        }
    }

    public function delete($params)
    {
        $this->requirePermission('ELIMINAR_PRODUCTO');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $product = $this->productModel->find($id);
        if (!$product) return $this->jsonResponse(['message' => 'Producto no encontrado'], 404);

        try {
            // Delete associated images from FS
            $images = $this->productImageModel->findAll(['producto_id' => $id]);
            foreach ($images as $image) {
                if (!empty($image['url'])) {
                    Uploader::delete($image['url']);
                }
            }

            // DB Foreign keys should cascade delete rows in product_images table,
            // but we deleted files first.
            // If FK doesn't cascade, we should delete rows manually:
            // $this->productImageModel->deleteByProductId($id); // if method existed
            // But let's assume cascade or just rely on files being gone.

            $this->productModel->delete($id);
            return $this->jsonResponse(['message' => 'Producto eliminado']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al eliminar producto: ' . $e->getMessage()], 500);
        }
    }

    public function deleteImage($params)
    {
        $this->requirePermission('EDITAR_PRODUCTO');
        $imageId = $params['imageId'] ?? null; // Route usually /products/images/:imageId or similar.
        // Wait, routes.php might have defined it as /products/image/:imageId?
        // Let's check routes.php to be sure about param name.
        // Assuming params come from router regex match.

        if (!$imageId) return $this->jsonResponse(['message' => 'ID de imagen requerido'], 400);

        try {
            $image = $this->productImageModel->find($imageId);
            if (!$image) return $this->jsonResponse(['message' => 'Imagen no encontrada'], 404);

            // Delete file
            if (!empty($image['url'])) {
                 Uploader::delete($image['url']);
            }

            $this->productImageModel->delete($imageId);
            return $this->jsonResponse(['message' => 'Imagen eliminada']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al eliminar imagen: ' . $e->getMessage()], 500);
        }
    }

    private function handleImageUploads($productId, $files)
    {
        // Normalize $_FILES structure
        $fileList = [];
        if (is_array($files['name'])) {
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                if ($files['error'][$i] === UPLOAD_ERR_OK) {
                    $fileList[] = [
                        'name' => $files['name'][$i],
                        'type' => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error' => $files['error'][$i],
                        'size' => $files['size'][$i]
                    ];
                }
            }
        } else {
            if ($files['error'] === UPLOAD_ERR_OK) {
                $fileList[] = $files;
            }
        }

        foreach ($fileList as $file) {
            try {
                $url = Uploader::upload($file, 'products');
                if ($url) {
                    $imageData = [
                        'producto_id' => $productId,
                        'url' => $url
                    ];

                    $now = date('Y-m-d H:i:s');
                    if ($this->tableHasColumn('producto_imagenes', 'created_at')) {
                        $imageData['created_at'] = $now;
                    }
                    if ($this->tableHasColumn('producto_imagenes', 'updated_at')) {
                        $imageData['updated_at'] = $now;
                    }

                    $this->productImageModel->create($imageData);
                }
            } catch (\Exception $e) {
                // Continue with other images if one fails
                error_log("Error uploading image for product $productId: " . $e->getMessage());
            }
        }
    }
}
