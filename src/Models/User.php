<?php

namespace App\Models;

use App\Core\Model;

class User extends Model
{
    protected $table = 'usuarios';
    protected $primaryKey = 'id_usuario';

    public function findAllWithRole()
    {
        $sql = "SELECT u.id_usuario, u.nombre, u.apellidos, u.email, u.telefono, u.direccion, u.estado, u.created_at, u.rol_id, r.nombre as role_nombre
                FROM usuarios u
                LEFT JOIN roles r ON u.rol_id = r.id_rol";
        $stmt = $this->db->query($sql);
        $users = $stmt->fetchAll();
        
        // Format to match Node.js structure (nested role object)
        return array_map(function($user) {
            $roleName = $user['role_nombre'];
            unset($user['role_nombre']);
            
            $user['role'] = [
                'id_rol' => $user['rol_id'],
                'nombre' => $roleName
            ];
            return $user;
        }, $users);
    }
}
