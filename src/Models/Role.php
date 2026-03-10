<?php
namespace App\Models;
use App\Core\Model;
use App\Core\Database;

class Role extends Model
{
    protected $table = 'roles';
    protected $primaryKey = 'id_rol';
    private static $columnsCache = [];

    private function tableHasColumn(string $table, string $column): bool
    {
        return Database::tableHasColumn($table, $column);
    }

    public function getPermissions($roleId)
    {
        $sql = "SELECT p.* FROM permisos p
                JOIN role_permissions rp ON p.id_permiso = rp.permission_id
                WHERE rp.role_id = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$roleId]);
        return $stmt->fetchAll();
    }

    public function setPermissions($roleId, $permissionIds)
    {
        // Delete existing
        $sql = "DELETE FROM role_permissions WHERE role_id = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$roleId]);

        // Insert new
        if (empty($permissionIds)) return;

        $columns = ['role_id', 'permission_id'];
        $hasCreatedAt = $this->tableHasColumn('role_permissions', 'created_at');
        $hasUpdatedAt = $this->tableHasColumn('role_permissions', 'updated_at');
        if ($hasCreatedAt) $columns[] = 'created_at';
        if ($hasUpdatedAt) $columns[] = 'updated_at';

        $sql = "INSERT INTO role_permissions (" . implode(', ', $columns) . ") VALUES ";
        $values = [];
        $params = [];
        $now = date('Y-m-d H:i:s');

        foreach ($permissionIds as $permId) {
            $rowPlaceholders = array_fill(0, count($columns), '?');
            $values[] = "(" . implode(', ', $rowPlaceholders) . ")";
            $params[] = $roleId;
            $params[] = $permId;
            if ($hasCreatedAt) $params[] = $now;
            if ($hasUpdatedAt) $params[] = $now;
        }

        $sql .= implode(', ', $values);
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
    }

    public function findAllWithDetails()
    {
        $roles = $this->findAll();

        foreach ($roles as &$role) {
            // Count users
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM usuarios WHERE rol_id = ?");
            $stmt->execute([$role['id_rol']]);
            $role['usersCount'] = $stmt->fetchColumn();

            // Get permissions
            $role['permissions'] = $this->getPermissions($role['id_rol']);
            $role['active'] = true; // Hardcoded as in Node.js
        }

        return $roles;
    }
}
