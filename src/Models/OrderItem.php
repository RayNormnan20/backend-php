<?php

namespace App\Models;

use App\Core\Model;

class OrderItem extends Model
{
    protected $table = 'detalle_ordenes';
    protected $primaryKey = 'id_detalle';
}
