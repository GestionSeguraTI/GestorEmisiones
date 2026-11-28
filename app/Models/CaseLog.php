<?php

// app/Models/CaseLog.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaseLog extends Model
{
    protected $fillable = ['case_id', 'user_id', 'action', 'notes', 'case_status_id'];

    protected $casts = [
        'notes' => 'array', // <- para guardar/leer JSON
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function attachments()
    {
        return $this->hasMany(CaseLogAttachment::class, 'case_log_id');
    }

    public function caseStatus()
    {
        return $this->belongsTo(CaseStatus::class, 'case_status_id');
    }
}
