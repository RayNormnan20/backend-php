<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Role;
use App\Models\Permission;
use App\Models\User;

class RoleController extends Controller
{
    private $roleModel;
    private static $columnsCache = [];

    private function tableHasColumn(string $table, string $column): bool
    {
        return Database::tableHasColumn($table, $column);
    }

    public function __construct()
    {
        $this->roleModel = new Role();
    }

    public function index()
    {
        $this->requirePermission('LEER_ROLES');
        $roles = $this->roleModel->findAllWithDetails();
        return $this->jsonResponse($roles);
    }

    public function create()
    {
        $this->requirePermission('CREAR_ROLES');
        $data = $this->getJsonInput();

        if (empty($data['nombre'])) {
            return $this->jsonResponse(['message' => 'El nombre es requerido'], 400);
        }

        if ($this->roleModel->findOne('nombre', $data['nombre'])) {
            return $this->jsonResponse(['message' => 'El rol ya existe'], 400);
        }

        try {
            $insert = [
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null
            ];

            $now = date('Y-m-d H:i:s');
            if ($this->tableHasColumn('roles', 'created_at')) {
                $insert['created_at'] = $now;
            }
            if ($this->tableHasColumn('roles', 'updated_at')) {
                $insert['updated_at'] = $now;
            }

            $roleId = $this->roleModel->create($insert);

            if (!empty($data['permissions']) && is_array($data['permissions'])) {
                // Ensure permissions are IDs
                $this->roleModel->setPermissions($roleId, $data['permissions']);
            }

            // Fetch created role with details
            $role = $this->roleModel->find($roleId);
            $role['permissions'] = $this->roleModel->getPermissions($roleId);

            return $this->jsonResponse(['message' => 'Rol creado exitosamente', 'role' => $role], 201);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al crear rol: ' . $e->getMessage()], 500);
        }
    }

    public function update($params)
    {
        $this->requirePermission('EDITAR_ROLES');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $role = $this->roleModel->find($id);
        if (!$role) return $this->jsonResponse(['message' => 'Rol no encontrado'], 404);

        $data = $this->getJsonInput();

        try {
            $updateData = [
                'nombre' => $data['nombre'] ?? $role['nombre'],
                'descripcion' => $data['descripcion'] ?? $role['descripcion']
            ];

            if ($this->tableHasColumn('roles', 'updated_at')) {
                $updateData['updated_at'] = date('Y-m-d H:i:s');
            }

            $this->roleModel->update($id, $updateData);

            if (isset($data['permissions']) && is_array($data['permissions'])) {
                $this->roleModel->setPermissions($id, $data['permissions']);
            }

            return $this->jsonResponse(['message' => 'Rol actualizado correctamente', 'role' => $role]); // Frontend expects updated role sometimes
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al actualizar rol'], 500);
        }
    }

    public function delete($params)
    {
        $this->requirePermission('ELIMINAR_ROLES');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        // Check users
        $userModel = new User();
        $user = $userModel->findOne('rol_id', $id);
        if ($user) {
            return $this->jsonResponse(['message' => 'No se puede eliminar un rol que tiene usuarios asignados'], 400);
        }

        try {
            // Remove permissions first (though FK constraints might handle or block)
            // Assuming ON DELETE CASCADE on pivot or manual cleanup
            // Manual cleanup:
            $db = \App\Core\Database::getConnection();
            $stmt = $db->prepare("DELETE FROM role_permissions WHERE role_id = ?");
            $stmt->execute([$id]);

            $this->roleModel->delete($id);
            return $this->jsonResponse(['message' => 'Rol eliminado correctamente']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al eliminar rol'], 500);
        }
    }
}
