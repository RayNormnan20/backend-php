<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Brand;

class BrandController extends Controller
{
    private $brandModel;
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
        $this->brandModel = new Brand();
    }

    public function index()
    {
        $brands = $this->brandModel->findAll();
        return $this->jsonResponse($brands);
    }

    public function show($params)
    {
        $id = $params['id'] ?? null;
        if (!$id) {
            return $this->jsonResponse(['message' => 'ID required'], 400);
        }

        $brand = $this->brandModel->find($id);

        if (!$brand) {
            return $this->jsonResponse(['message' => 'Marca no encontrada'], 404);
        }

        return $this->jsonResponse($brand);
    }

    public function create()
    {
        $this->requirePermission('CREAR_MARCA');
        $data = $this->getJsonInput();

        if (empty($data['nombre'])) {
            return $this->jsonResponse(['message' => 'El nombre es obligatorio'], 400);
        }

        try {
            $insert = [
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null,
            ];

            if ($this->tableHasColumn('marcas', 'estado')) {
                $insert['estado'] = $data['estado'] ?? 'activo';
            } elseif ($this->tableHasColumn('marcas', 'activo')) {
                $insert['activo'] = isset($data['activo']) ? $this->toBoolInt($data['activo']) : 1;
            }

            $now = date('Y-m-d H:i:s');
            if ($this->tableHasColumn('marcas', 'created_at')) {
                $insert['created_at'] = $now;
            }
            if ($this->tableHasColumn('marcas', 'updated_at')) {
                $insert['updated_at'] = $now;
            }

            $id = $this->brandModel->create($insert);

            $brand = $this->brandModel->find($id);
            return $this->jsonResponse($brand, 201);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al crear marca: ' . $e->getMessage()], 500);
        }
    }

    public function update($params)
    {
        $this->requirePermission('EDITAR_MARCA');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $brand = $this->brandModel->find($id);
        if (!$brand) return $this->jsonResponse(['message' => 'Marca no encontrada'], 404);

        $data = $this->getJsonInput();

        try {
            $updateData = [];
            if (isset($data['nombre'])) $updateData['nombre'] = $data['nombre'];
            if (isset($data['descripcion'])) $updateData['descripcion'] = $data['descripcion'];
            if (isset($data['estado']) && $this->tableHasColumn('marcas', 'estado')) {
                $updateData['estado'] = $data['estado'];
            }
            if (isset($data['activo']) && $this->tableHasColumn('marcas', 'activo')) {
                $updateData['activo'] = $this->toBoolInt($data['activo']);
            }

            if (!empty($updateData)) {
                if ($this->tableHasColumn('marcas', 'updated_at')) {
                    $updateData['updated_at'] = date('Y-m-d H:i:s');
                }
                $this->brandModel->update($id, $updateData);
            }

            $brand = $this->brandModel->find($id);
            return $this->jsonResponse($brand);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al actualizar marca: ' . $e->getMessage()], 500);
        }
    }

    public function delete($params)
    {
        $this->requirePermission('ELIMINAR_MARCA');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $brand = $this->brandModel->find($id);
        if (!$brand) return $this->jsonResponse(['message' => 'Marca no encontrada'], 404);

        try {
            $this->brandModel->delete($id);
            return $this->jsonResponse(['message' => 'Marca eliminada']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al eliminar marca: ' . $e->getMessage()], 500);
        }
    }
}
