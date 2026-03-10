<?php

namespace App\Models;

use App\Core\Model;

class Session extends Model
{
    protected $table = 'sesiones';
    protected $primaryKey = 'id_sesion';
    protected $fillable = [
        'usuario_id',
        'refresh_token',
        'ip_address',
        'user_agent',
        'expires_at',
        'is_revoked'
    ];
}