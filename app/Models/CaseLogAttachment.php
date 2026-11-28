<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaseLogAttachment extends Model
{
    protected $fillable = ['case_log_id', 'disk', 'path', 'original_name', 'mime', 'size'];

    public function log()
    {
        return $this->belongsTo(CaseLog::class, 'case_log_id');
    }
}
