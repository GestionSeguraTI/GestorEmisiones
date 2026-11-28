<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ZurichMissingCedula extends Model
{
    protected $fillable = [
        'batch_id',
        'cedula',
        'reason',
    ];
}
