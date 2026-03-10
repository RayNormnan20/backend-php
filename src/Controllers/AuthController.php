<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\User;
use App\Models\Role;
use App\Models\AccessLog;
use App\Models\Session;
use App\Core\Database;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use App\Core\EmailService;

class AuthController extends Controller
{
    private $userModel;

    public function __construct()
    {
        $this->userModel = new User();
    }

    public function login()
    {
        $data = $this->getJsonInput();

        if (!isset($data['email']) || !isset($data['password'])) {
            return $this->jsonResponse(['message' => 'Email y contraseña requeridos'], 400);
        }

        $user = $this->userModel->findOne('email', $data['email']);

        if (!$user) {
            return $this->jsonResponse(['message' => 'Credenciales inválidas'], 401);
        }

        if (!password_verify($data['password'], $user['password_hash'])) {
            return $this->jsonResponse(['message' => 'Credenciales inválidas'], 401);
        }

        if ($user['estado'] !== 'activo') {
            return $this->jsonResponse(['message' => 'Su cuenta no está activa. Contacte al administrador.'], 403);
        }

        // Update last access
        $this->userModel->update($user['id_usuario'], ['ultimo_acceso' => date('Y-m-d H:i:s')]);

        // Get Role and Permissions
        $roleModel = new Role();
        $role = $roleModel->find($user['rol_id']);
        $roleName = $role ? $role['nombre'] : 'user';

        $permissions = [];
        if ($role) {
            $perms = $roleModel->getPermissions($role['id_rol']);
            $permissions = array_column($perms, 'nombre');
        }
        $permissions = array_values(array_unique(array_map(function ($p) {
            return $this->normalizePermissionName($p);
        }, array_filter($permissions, 'is_string'))));

        $payload = [
            'id' => $user['id_usuario'],
            'nombre' => $user['nombre'],
            'email' => $user['email'],
            'role' => $roleName,
            'permissions' => $permissions
        ];

        // Tokens
        $jwtSecret = $_ENV['JWT_SECRET'] ?? 'secret_key_change_me';

        $accessPayload = $payload;
        $accessPayload['exp'] = time() + (60 * 60 * 24); // 24 hours
        $accessPayload['iat'] = time();
        $accessToken = JWT::encode($accessPayload, $jwtSecret, 'HS256');

        $refreshPayload = $payload;
        $refreshPayload['exp'] = time() + (60 * 60 * 24 * 7); // 7 days
        $refreshPayload['iat'] = time();
        $refreshToken = JWT::encode($refreshPayload, $jwtSecret, 'HS256');

        // Create Session
        try {
            $sessionModel = new Session();
            $sessionModel->create([
                'usuario_id' => $user['id_usuario'],
                'refresh_token' => $refreshToken,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'expires_at' => date('Y-m-d H:i:s', $refreshPayload['exp'])
            ]);
        } catch (\Exception $e) {
            // Log session error but continue
            error_log("Error creating session: " . $e->getMessage());
        }

        // Log Access
        try {
            $accessLog = new AccessLog();
            $accessLog->create([
                'usuario_id' => $user['id_usuario'],
                'accion' => 'LOGIN',
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'fecha' => date('Y-m-d H:i:s')
            ]);
        } catch (\Exception $e) {
            // Ignore log error
        }

        return $this->jsonResponse([
            'user' => $payload,
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken
        ]);
    }

    public function register()
    {
        $data = $this->getJsonInput();

        if (!isset($data['email']) || !isset($data['password']) || !isset($data['nombre']) || !isset($data['apellidos'])) {
            return $this->jsonResponse(['message' => 'Faltan datos requeridos'], 400);
        }

        // Check existing
        if ($this->userModel->findOne('email', $data['email'])) {
            return $this->jsonResponse(['message' => 'El usuario ya existe con ese correo electrónico'], 400);
        }

        // Hash password
        $hashedPassword = password_hash($data['password'], PASSWORD_BCRYPT);

        // Assign role
        $roleModel = new Role();
        $role = $roleModel->findOne('nombre', 'usuario');
        if (!$role) {
            $role = $roleModel->findOne('nombre', 'cliente');
        }
        $roleId = $role ? $role['id_rol'] : null;

        // Create user
        try {
            $userData = [
                'nombre' => $data['nombre'],
                'apellidos' => $data['apellidos'],
                'email' => $data['email'],
                'password_hash' => $hashedPassword,
                'telefono' => $data['telefono'] ?? null,
                'direccion' => $data['direccion'] ?? null,
                'rol_id' => $roleId,
                'estado' => 'activo'
            ];

            $userId = $this->userModel->create($userData);

            // Send welcome email
            try {
                EmailService::sendWelcomeEmail($userData);
            } catch (\Exception $e) {
                // Log email error but don't fail registration
            }

            return $this->jsonResponse([
                'message' => 'Usuario registrado exitosamente',
                'user' => [
                    'id' => $userId,
                    'email' => $data['email'],
                    'nombre' => $data['nombre']
                ]
            ], 201);
        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Error al registrar usuario: ' . $e->getMessage()], 500);
        }
    }

    public function refreshToken()
    {
        $data = $this->getJsonInput();
        $refreshToken = $data['refreshToken'] ?? null;

        if (!$refreshToken) {
            return $this->jsonResponse(['message' => 'Refresh Token requerido'], 400);
        }

        try {
            // Check session
            $sessionModel = new Session();
            $session = $sessionModel->findOne('refresh_token', $refreshToken);

            if ($session && !empty($session['is_revoked'])) {
                return $this->jsonResponse(['message' => 'Sesión revocada. Por favor inicie sesión nuevamente.'], 401);
            }

            // Verify Token
            $jwtSecret = $_ENV['JWT_SECRET'] ?? 'secret_key_change_me';
            $decoded = JWT::decode($refreshToken, new Key($jwtSecret, 'HS256'));

            // Get User
            $user = $this->userModel->find($decoded->id);
            if (!$user) {
                return $this->jsonResponse(['message' => 'Usuario no encontrado'], 404);
            }

            // Generate new Access Token
            $roleModel = new Role();
            $role = $roleModel->find($user['rol_id']);
            $roleName = $role ? $role['nombre'] : 'user';

            $permissions = [];
            if ($role) {
                $perms = $roleModel->getPermissions($role['id_rol']);
                $permissions = array_column($perms, 'nombre');
            }
            $permissions = array_values(array_unique(array_map(function ($p) {
                return $this->normalizePermissionName($p);
            }, array_filter($permissions, 'is_string'))));

            $payload = [
                'id' => $user['id_usuario'],
                'nombre' => $user['nombre'],
                'email' => $user['email'],
                'role' => $roleName,
                'permissions' => $permissions
            ];

            $accessPayload = $payload;
            $accessPayload['exp'] = time() + (60 * 60 * 24); // 24 hours
            $accessPayload['iat'] = time();
            $accessToken = JWT::encode($accessPayload, $jwtSecret, 'HS256');

            return $this->jsonResponse(['accessToken' => $accessToken]);

        } catch (\Exception $e) {
            return $this->jsonResponse(['message' => 'Token inválido o expirado'], 403);
        }
    }

    public function logout()
    {
        $data = $this->getJsonInput();
        $refreshToken = $data['refreshToken'] ?? null;

        if ($refreshToken) {
            try {
                $sessionModel = new Session();
                $session = $sessionModel->findOne('refresh_token', $refreshToken);

                if ($session) {
                    $sessionModel->update($session['id_sesion'], ['is_revoked' => 1]);

                    // Log Logout
                    $accessLog = new AccessLog();
                    $accessLog->create([
                        'usuario_id' => $session['usuario_id'],
                        'accion' => 'LOGOUT',
                        'detalles' => 'Cierre de sesión exitoso',
                        'fecha' => date('Y-m-d H:i:s')
                    ]);
                }
            } catch (\Exception $e) {
                // Ignore error
            }
        }

        return $this->jsonResponse(['message' => 'Sesión cerrada correctamente']);
    }

    public function getProfile()
    {
        $userData = $this->requireAuth();
        $userId = $userData['id'];

        $user = $this->userModel->find($userId);
        if (!$user) {
            return $this->jsonResponse(['message' => 'Usuario no encontrado'], 404);
        }

        // Get Role and Permissions
        $roleModel = new Role();
        $role = $roleModel->find($user['rol_id']);
        $roleName = $role ? $role['nombre'] : 'user';

        $permissions = [];
        if ($role) {
            $perms = $roleModel->getPermissions($role['id_rol']);
            $permissions = array_column($perms, 'nombre');
        }
        $permissions = array_values(array_unique(array_map(function ($p) {
            return $this->normalizePermissionName($p);
        }, array_filter($permissions, 'is_string'))));

        return $this->jsonResponse([
            'id' => $user['id_usuario'],
            'email' => $user['email'],
            'nombre' => $user['nombre'],
            'role' => $roleName,
            'permissions' => $permissions
        ]);
    }
}
