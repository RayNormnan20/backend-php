<?php

namespace App\Models;

use App\Core\Model;

class Setting extends Model
{
    protected $table = 'configuraciones';
    protected $primaryKey = 'id_config';

    public function findByClave($clave)
    {
        return $this->findOne('clave', $clave);
    }
}
