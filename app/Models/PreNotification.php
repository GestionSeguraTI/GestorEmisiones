<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PreNotification extends Model
{
    protected $fillable = [
        'user_id', 'document', 'name', 'email', 'phone', 'occurred_at',
        'location', 'description', 'consent', 'channel', 'status','city_id',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function city()
    {
        return $this->belongsTo(\App\Models\City::class, 'city_id');
    }

}
