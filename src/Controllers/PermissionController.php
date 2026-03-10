<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Permission;

class PermissionController extends Controller
{
    private $permissionModel;

    public function __construct()
    {
        $this->permissionModel = new Permission();
    }

    public function index()
    {
        $this->requirePermission('LEER_ROLES'); // Permissions are viewed when managing roles
        $permissions = $this->permissionModel->findAll();
        return $this->jsonResponse($permissions);
    }
}
