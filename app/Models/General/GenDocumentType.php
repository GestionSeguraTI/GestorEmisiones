<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Model;

class GenDocumentType extends Model
{
    protected $table = 'gen_document_types';

    protected $fillable = [
        'description',
        'unidos_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'unidos_id' => 'integer',
            'status' => 'boolean',
        ];
    }
}
