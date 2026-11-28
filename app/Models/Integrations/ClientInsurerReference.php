<?php

namespace App\Models\Integrations;

use App\Models\Client;
use App\Models\Proveedor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientInsurerReference extends Model
{
    protected $fillable = [
        'client_id',
        'insurer_id',
        'remote_id',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'insurer_id');
    }
}
