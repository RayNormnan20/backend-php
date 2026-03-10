<?php

namespace App\Core;

use App\Core\Database;

class Model
{
    protected $db;
    protected $table;
    protected $primaryKey = 'id';

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function findAll($conditions = [])
    {
        $sql = "SELECT * FROM {$this->table}";
        $params = [];
        
        if (!empty($conditions)) {
            $where = [];
            foreach ($conditions as $key => $value) {
                $where[] = "$key = ?";
                $params[] = $value;
            }
            $sql .= " WHERE " . implode(' AND ', $where);
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function find($id)
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE {$this->primaryKey} = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    }

    public function findOne($column, $value)
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE {$column} = ? LIMIT 1");
        $stmt->execute([$value]);
        return $stmt->fetch();
    }

    public function create($data)
    {
        $keys = array_keys($data);
        $fields = implode(', ', $keys);
        $placeholders = ':' . implode(', :', $keys);

        $driver = $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $sql = "INSERT INTO {$this->table} ($fields) VALUES ($placeholders)";
        if ($driver === 'pgsql' && is_string($this->primaryKey) && $this->primaryKey !== '') {
            $sql .= " RETURNING {$this->primaryKey}";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);
        if ($driver === 'pgsql' && is_string($this->primaryKey) && $this->primaryKey !== '') {
            $id = $stmt->fetchColumn();
            return $id !== false ? $id : null;
        }
        return $this->db->lastInsertId();
    }

    public function update($id, $data)
    {
        $fields = '';
        foreach ($data as $key => $value) {
            $fields .= "$key = :$key, ";
        }
        $fields = rtrim($fields, ', ');

        $data['id'] = $id;

        $sql = "UPDATE {$this->table} SET $fields WHERE {$this->primaryKey} = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($data);
    }

    public function delete($id)
    {
        $stmt = $this->db->prepare("DELETE FROM {$this->table} WHERE {$this->primaryKey} = ?");
        return $stmt->execute([$id]);
    }
}
