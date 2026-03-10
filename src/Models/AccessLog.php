<?php

namespace App\Models;

use App\Core\Model;

class AccessLog extends Model
{
    protected $table = 'logs_acceso';
    protected $primaryKey = 'id_log';
}
