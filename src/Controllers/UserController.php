<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\User;

class UserController extends Controller
{
    private $userModel;
    private static $columnsCache = [];

    private function tableHasColumn(string $table, string $column): bool
    {
        return Database::tableHasColumn($table, $column);
    }

    public function __construct()
    {
        $this->userModel = new User();
    }

    public function index()
    {
        $this->requirePermission('LEER_USUARIOS');
        $users = $this->userModel->findAllWithRole();
        return $this->jsonResponse($users);
    }

    public function create()
    {
        $this->requirePermission('CREAR_USUARIOS');
        $data = $this->getJsonInput();

        if (!isset($data['email']) || !isset($data['password']) || !isset($data['nombre'])) {
            return $this->jsonResponse(['message' => 'Faltan datos requeridos'], 400);
        }

        if ($this->userModel->findOne('email', $data['email'])) {
            return $this->jsonResponse(['message' => 'El correo electrónico ya está registrado'], 400);
        }

        $hashedPassword = password_hash($data['password'], PASSWORD_BCRYPT);

        try {
            $insert = [
                'nombre' => $data['nombre'],
                'apellidos' => $data['apellidos'] ?? '',
                'email' => $data['email'],
                'password_hash' => $hashedPassword,
                'telefono' => $data['telefono'] ?? null,
                'direccion' => $data['direccion'] ?? null,
                'rol_id' => $data['rol_id'] ?? null,
                'estado' => $data['estado'] ?? 'activo'
            ];

            $now = date('Y-m-d H:i:s');
            if ($this->tableHasColumn('usuarios', 'created_at')) {
                $insert['created_at'] = $now;
            }
            if ($this->tableHasColumn('usuarios', 'updated_at')) {
                $insert['updated_at'] = $now;
            }

            $userId = $this->userModel->create($insert);

            return $this->jsonResponse(['message' => 'Usuario creado exitosamente', 'id' => $userId], 201);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al crear usuario: ' . $e->getMessage()], 500);
        }
    }

    public function update($params)
    {
        $this->requirePermission('EDITAR_USUARIOS');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $user = $this->userModel->find($id);
        if (!$user) return $this->jsonResponse(['message' => 'Usuario no encontrado'], 404);

        $data = $this->getJsonInput();
        $updateData = [];

        // Whitelist fields
        $fields = ['nombre', 'apellidos', 'email', 'telefono', 'direccion', 'estado', 'rol_id'];
        foreach ($fields as $field) {
            if (isset($data[$field])) {
                $updateData[$field] = $data[$field];
            }
        }

        // Handle password update separately if needed, though usually separate endpoint
        if (!empty($data['password'])) {
            $updateData['password_hash'] = password_hash($data['password'], PASSWORD_BCRYPT);
        }

        try {
            if ($this->tableHasColumn('usuarios', 'updated_at')) {
                $updateData['updated_at'] = date('Y-m-d H:i:s');
            }
            $this->userModel->update($id, $updateData);
            return $this->jsonResponse(['message' => 'Usuario actualizado correctamente']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al actualizar usuario'], 500);
        }
    }

    public function delete($params)
    {
        $this->requirePermission('ELIMINAR_USUARIOS');
        $id = $params['id'] ?? null;
        if (!$id) return $this->jsonResponse(['message' => 'ID requerido'], 400);

        $user = $this->userModel->find($id);
        if (!$user) return $this->jsonResponse(['message' => 'Usuario no encontrado'], 404);

        try {
            $this->userModel->delete($id);
            return $this->jsonResponse(['message' => 'Usuario eliminado correctamente']);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al eliminar usuario'], 500);
        }
    }
}
