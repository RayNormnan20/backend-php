<?php

namespace App\Models;

use App\Core\Model;

class PaymentMethod extends Model
{
    protected $table = 'metodos_pago';
    protected $primaryKey = 'id_metodo_pago';
}
