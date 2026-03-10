<?php

namespace App\Core;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class Controller
{
    protected function normalizePermissionName($name)
    {
        if (!is_string($name) || $name === '') return $name;

        $map = [
            'LEER_USUARIOS' => 'VER_USUARIOS',
            'CREAR_USUARIOS' => 'CREAR_USUARIO',
            'EDITAR_USUARIOS' => 'EDITAR_USUARIO',
            'ELIMINAR_USUARIOS' => 'ELIMINAR_USUARIO',
            'LEER_ROLES' => 'VER_ROLES',
            'CREAR_ROLES' => 'CREAR_ROL',
            'EDITAR_ROLES' => 'EDITAR_ROL',
            'ELIMINAR_ROLES' => 'ELIMINAR_ROL',
            'REENVIAR_EMAILS' => 'REENVIAR_EMAIL'
        ];

        return $map[$name] ?? $name;
    }

    protected function getJsonInput()
    {
        return json_decode(file_get_contents('php://input'), true);
    }
    
    protected function jsonResponse($data, $status = 200)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        if ($status >= 400) {
            $requestId = $_SERVER['REQUEST_ID'] ?? null;
            file_put_contents('php://stderr', json_encode([
                'level' => 'WARN',
                'requestId' => $requestId,
                'method' => $_SERVER['REQUEST_METHOD'] ?? null,
                'path' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH),
                'status' => $status,
                'message' => is_array($data) ? ($data['message'] ?? null) : null
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        }
        echo json_encode($data);
        exit;
    }

    protected function getAuthUser()
    {
        $headers = null;
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        } else {
            // Nginx fallback
            $headers = [];
            foreach ($_SERVER as $name => $value) {
                if (substr($name, 0, 5) == 'HTTP_') {
                    $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
                }
            }
        }
        
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        
        if (!preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            return null;
        }
        
        $token = $matches[1];
        $key = $_ENV['JWT_SECRET'] ?? 'secret_key_change_me';
        
        try {
            $decoded = JWT::decode($token, new Key($key, 'HS256'));
            return (array) $decoded;
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function requireAuth()
    {
        $user = $this->getAuthUser();
        if (!$user) {
            $this->jsonResponse(['message' => 'Token no proporcionado o inválido'], 401);
        }
        return $user;
    }

    protected function requirePermission($permissionName)
    {
        $user = $this->requireAuth();

        $permissions = $user['permissions'] ?? [];
        if ($permissions instanceof \stdClass) $permissions = (array) $permissions;
        if (!is_array($permissions)) $permissions = [];

        $normalizedPermissions = [];
        foreach ($permissions as $p) {
            if (!is_string($p)) continue;
            $normalizedPermissions[] = $this->normalizePermissionName($p);
            $normalizedPermissions[] = $p;
        }

        if (is_array($permissionName)) {
            $requested = [];
            foreach ($permissionName as $p) {
                if (!is_string($p)) continue;
                $requested[] = $this->normalizePermissionName($p);
                $requested[] = $p;
            }
            foreach ($requested as $req) {
                if (in_array($req, $normalizedPermissions, true)) {
                    return $user;
                }
            }
            $this->jsonResponse(['message' => 'No tienes permisos para realizar esta acción'], 403);
        }

        $permissionName = $this->normalizePermissionName((string) $permissionName);
        
        if (!in_array($permissionName, $normalizedPermissions, true)) {
            $this->jsonResponse(['message' => 'No tienes permisos para realizar esta acción'], 403);
        }
        
        return $user;
    }
}
