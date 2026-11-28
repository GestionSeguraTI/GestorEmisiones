<?php

namespace App\Models\Crm;

use App\Models\Client;
use App\Models\Proveedor;
use App\Models\Ramo;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CrmOpportunity extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $opportunity): void {
            if (! $opportunity->public_id) {
                $opportunity->public_id = (string) Str::ulid();
            }
        });
    }

    protected $fillable = [
        'public_id',
        'registered_at',
        'executive_id',
        'regional_id',
        'client_id',
        'client_name',
        'client_identification',
        'client_identification_type',
        'client_phone',
        'client_email',
        'opportunity_type_id',
        'opportunity_movement_id',
        'business_category_id',
        'campaign_name',
        'ramo_id',
        'insurer_id',
        'insured_name',
        'expected_close_date',
        'payment_method_id',
        'status_id',
        'lost_reason',
        'valid_from',
        'valid_to',
        'client_payment_date',
        'accounting_document_type',
        'accounting_document_number',
        'policy_issued_at',
        'policy_number',
        'endorsement_number',
        'application_number',
        'actual_completed_at',
        'payment_document_file_id',
        'net_premium',
        'commission_percentage',
        'gross_premium',
        'calculated_commission',
    ];

    protected $casts = [
        'registered_at'         => 'date',
        'expected_close_date'   => 'date',
        'valid_from'            => 'date',
        'valid_to'              => 'date',
        'client_payment_date'   => 'date',
        'policy_issued_at'      => 'date',
        'actual_completed_at'   => 'date',
        'net_premium'           => 'decimal:2',
        'commission_percentage' => 'decimal:4',
        'gross_premium'         => 'decimal:2',
        'calculated_commission' => 'decimal:2',
    ];

    public function executive(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executive_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunityType::class, 'opportunity_type_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunityStatus::class, 'status_id');
    }

    public function businessCategory(): BelongsTo
    {
        return $this->belongsTo(CrmBusinessCategory::class, 'business_category_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(CrmPaymentMethod::class, 'payment_method_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunityMovement::class, 'opportunity_movement_id');
    }

    public function ramo(): BelongsTo
    {
        return $this->belongsTo(Ramo::class);
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'insurer_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(CrmOpportunityLog::class, 'opportunity_id')->latest('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(CrmOpportunityFile::class, 'opportunity_id')->latest('id');
    }

    public function paymentDocumentFile(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunityFile::class, 'payment_document_file_id');
    }

    public function displayCode(): string
    {
        return 'OP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
