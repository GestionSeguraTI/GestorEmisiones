<?php

namespace App\Models\CrediVehiculos;

use App\Models\General\Agency;
use App\Models\Client;
use App\Models\General\GenCity;
use App\Models\General\GenPaymentMethod;
use App\Models\General\GenProvince;
use App\Models\Product\InsuranceType;
use App\Models\Product\Plan;
use App\Models\Product\Product;
use App\Models\User;
use App\Services\Cotizador\CotizadorConnectionResolver;
use App\Models\Vehicles\VehConcessionaire;
use App\Models\Vehicles\VehVehicle;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Quotation extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $quotation): void {
            $quotation->public_id ??= (string) Str::ulid();
        });
    }

    protected function newRelatedInstance($class)
    {
        $instance = parent::newRelatedInstance($class);
        if ($class === User::class || is_a($class, Product::class, true) || is_a($class, Plan::class, true) || is_a($class, InsuranceType::class, true)) {
            $instance->setConnection('core');
        }

        return $instance;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if (request()->routeIs('cotizadores.history.*', 'cotizadores.credivehiculos.history.*')) {
            $connection = app(CotizadorConnectionResolver::class)->fromRequest(request());

            return static::on($connection)
                ->where($field ?? $this->getRouteKeyName(), $value)
                ->first();
        }

        return parent::resolveRouteBinding($value, $field);
    }

    use HasFactory, SoftDeletes;

    protected $connection = 'mysql';

    protected $table = 'cot_quotations';

    protected $fillable = [
        'public_id',
        'pro_product_id',
        'owner_id',
        'payer_id',
        'status_id',
        'agency_id',
        'payment_method_id',
        'payment_account_type',
        'payment_account_number',
        'payment_financial_entity',
        'vehicle_id',
        'vehicle_state_id',
        'insurance_type_id',
        'plan_id', 'insured_amount_range_id', 'initial_insured_amount', 'net_rate',
        'farmer_insurance_rate', 'superintendency_rate', 'vat_rate', 'loss_of_profit_amount',
        'calculation_mode', 'calculated_at',
        'credit_term_years',
        'requires_inspection',
        'credit_province_id',
        'credit_city_id',
        'includes_insurance',
        'includes_loss_of_profit',
        'credit_date',
        'first_payment_date',
        'operation_number',
        'concessionaire_id',
        'credit_end_date',
        'has_insurability_conditions',
        'created_by',
        'created_by_user_uuid',
        'cancelled_by',
        'cancelled_by_user_uuid',
        'cancelled_at',
        'cancellation_reason_id',
        'cancellation_note',
        'last_activity_at',
    ];

    protected $casts = [
        'pro_product_id'          => 'integer',
        'insurance_type_id'       => 'integer',
        'credit_term_years'       => 'integer',
        'requires_inspection'     => 'boolean',
        'has_insurability_conditions' => 'boolean',
        'credit_province_id'      => 'integer',
        'credit_city_id'          => 'integer',
        'concessionaire_id'       => 'integer',
        'includes_insurance'      => 'boolean',
        'includes_loss_of_profit' => 'boolean',
        'credit_date'             => 'date:Y-m-d',
        'first_payment_date'      => 'date:Y-m-d',
        'credit_end_date'         => 'date:Y-m-d',
        'cancelled_at'            => 'datetime',
        'last_activity_at'        => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'pro_product_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'owner_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(QuotationStatus::class, 'status_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'payer_id');
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(GenPaymentMethod::class, 'payment_method_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(VehVehicle::class, 'vehicle_id');
    }

    public function concessionaire(): BelongsTo
    {
        return $this->belongsTo(VehConcessionaire::class, 'concessionaire_id');
    }

    public function vehicleState(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Vehicles\VehVehicleState::class, 'vehicle_state_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Product\Plan::class, 'plan_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(QuotationFile::class, 'quotation_id')->latest('id');
    }

    public function amortizations(): HasMany
    {
        return $this->hasMany(QuotationAmortization::class, 'quotation_id')->orderBy('installment_number');
    }

    public function beneficiaries(): HasMany
    {
        return $this->hasMany(QuotationBeneficiary::class, 'cot_quotation_id');
    }

    public function insurabilityDetails(): HasMany
    {
        return $this->hasMany(QuotationInsurabilityDetail::class, 'cot_quotation_id');
    }


    public function insuranceType(): BelongsTo
    {
        return $this->belongsTo(InsuranceType::class, 'insurance_type_id');
    }

    public function creditProvince(): BelongsTo
    {
        return $this->belongsTo(GenProvince::class, 'credit_province_id');
    }

    public function creditCity(): BelongsTo
    {
        return $this->belongsTo(GenCity::class, 'credit_city_id');
    }

    public function creator(): BelongsTo
    {
        return $this->getConnectionName() === 'mysql'
            ? $this->belongsTo(User::class, 'created_by_user_uuid', 'uuid')
            : $this->belongsTo(User::class, 'created_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->getConnectionName() === 'mysql'
            ? $this->belongsTo(User::class, 'cancelled_by_user_uuid', 'uuid')
            : $this->belongsTo(User::class, 'cancelled_by');
    }

    public function cancellationReason(): BelongsTo
    {
        return $this->belongsTo(QuotationCancellationReason::class, 'cancellation_reason_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(QuotationLog::class)->latest('id');
    }

    public function collectionPayments(): HasMany
    {
        return $this->hasMany(QuotationPayment::class, 'quotation_id')->latest('due_date');
    }
}
