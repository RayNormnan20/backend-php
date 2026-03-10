<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Category;
use App\Core\Uploader;

class CategoryController extends Controller
{
    private $categoryModel;
    private static $columnsCache = [];

    private function tableHasColumn(string $table, string $column): bool
    {
        return Database::tableHasColumn($table, $column);
    }

    public function __construct()
    {
        $this->categoryModel = new Category();
    }

    public function index()
    {
        $categories = $this->categoryModel->findAll();
        return $this->jsonResponse($categories);
    }

    public function show($params)
    {
        $id = $params['id'] ?? null;
        if (!$id) {
            return $this->jsonResponse(['message' => 'ID required'], 400);
        }

        $category = $this->categoryModel->find($id);

        if (!$category) {
            return $this->jsonResponse(['message' => 'Categoría no encontrada'], 404);
        }

        return $this->jsonResponse($category);
    }

    public function create()
    {
        $this->requirePermission('CREAR_CATEGORIA');

        $data = $this->getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        if (empty($data['nombre'])) {
            return $this->jsonResponse(['message' => 'El nombre es obligatorio'], 400);
        }

        try {
            $imageUrl = $data['imagen'] ?? null;

            if (isset($_FILES['image'])) {
                $imageUrl = Uploader::upload($_FILES['image'], 'categories');
            }

            $insert = [
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null,
                'imagen' => $imageUrl,
                'estado' => $data['estado'] ?? 'activo'
            ];

            $now = date('Y-m-d H:i:s');
            if ($this->tableHasColumn('categorias', 'created_at')) {
                $insert['created_at'] = $now;
            }
            if ($this->tableHasColumn('categorias', 'updated_at')) {
                $insert['updated_at'] = $now;
            }

            $id = $this->categoryModel->create($insert);

            $category = $this->categoryModel->find($id);
            return $this->jsonResponse($category, 201);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al crear categoría: ' . $e->getMessage()], 500);
        }
    }

    public function update($params)
    {
        $this->requirePermission('EDITAR_CATEGORIA');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $category = $this->categoryModel->find($id);
        if (!$category) return $this->jsonResponse(['message' => 'Categoría no encontrada'], 404);

        $data = $this->getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        try {
            $updateData = [];
            if (isset($data['nombre'])) $updateData['nombre'] = $data['nombre'];
            if (isset($data['descripcion'])) $updateData['descripcion'] = $data['descripcion'];
            if (isset($data['estado'])) $updateData['estado'] = $data['estado'];

            if (isset($_FILES['image'])) {
                $imageUrl = Uploader::upload($_FILES['image'], 'categories');
                if ($imageUrl) {
                    $updateData['imagen'] = $imageUrl;
                    // Delete old image if exists
                    if (!empty($category['imagen'])) {
                        Uploader::delete($category['imagen']);
                    }
                }
            }

            if (!empty($updateData)) {
                if ($this->tableHasColumn('categorias', 'updated_at')) {
                    $updateData['updated_at'] = date('Y-m-d H:i:s');
                }
                $this->categoryModel->update($id, $updateData);
            }

            $category = $this->categoryModel->find($id);
            return $this->jsonResponse($category);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al actualizar categoría: ' . $e->getMessage()], 500);
        }
    }

    public function delete($params)
    {
        $this->requirePermission('ELIMINAR_CATEGORIA');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $category = $this->categoryModel->find($id);
        if (!$category) return $this->jsonResponse(['message' => 'Categoría no encontrada'], 404);

        try {
            // Delete image if exists
            if (!empty($category['imagen'])) {
                Uploader::delete($category['imagen']);
            }

            $this->categoryModel->delete($id);
            return $this->jsonResponse(['message' => 'Categoría eliminada correctamente']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al eliminar categoría: ' . $e->getMessage()], 500);
        }
    }
}
