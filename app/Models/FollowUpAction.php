<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FollowUpAction extends Model
{
    protected $fillable = ['name', 'slug', 'is_active'];

    protected $casts = ['is_active' => 'bool'];
}
