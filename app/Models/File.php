<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class File extends Model
{
    protected $table = 'files';

    protected $fillable = [
        'uuid', 'public_id', 'domain_slug', 'owner_uuid', 'disk', 'path',
        'original_name', 'stored_name', 'mime', 'size', 'checksum_sha256',
        'metadata', 'created_by', 'created_by_user_uuid',
    ];

    protected $casts = ['metadata' => 'array'];

}
