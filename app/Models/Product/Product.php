<?php

namespace App\Models\Product;

use App\Models\CrediVehiculos\Quotation;
use App\Models\Proveedor;
use App\Models\Ramo;
use App\Services\Products\ProductService;
use App\Services\Cotizador\CotizadorConnectionResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $connection = 'core';

    protected $table = 'pro_products';

    protected $fillable = [
        'name',
        'identifier',
        'contractor',
        'insurer_id',
        'insurer_public_id',
        'prestador_id',
        'prestador_public_id',
        'provider_branch',
        'ramo_id',
        'ramo_public_id',
        'policy_number',
        'pro_type_id',
        'pro_modality_id',
        'pro_billing_frequency_id',
        'valid_from',
        'valid_to',
        'commercialization_date',
        'contact_info',
        'channel_commission',
        'assistance_commission',
        'gs_commission',
        'gs_renewal_commission',
        'percentage_on_net_premium',
        'percentage_on_subtotal',
        'commission_input',
        'status',
        'is_masive_card',
    ];

    protected $casts = [
        'valid_from' => 'date',
        'valid_to' => 'date',
        'commercialization_date' => 'date',
        'channel_commission' => 'decimal:4',
        'assistance_commission' => 'decimal:4',
        'gs_commission' => 'decimal:4',
        'gs_renewal_commission' => 'decimal:4',
        'percentage_on_net_premium' => 'decimal:4',
        'percentage_on_subtotal' => 'decimal:4',
        'commission_input' => 'array',
        'status' => 'boolean',
        'is_masive_card' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            $product->public_id ??= (string) Str::ulid();
        });
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if (request()->routeIs('cotizadores.product.*')) {
            return static::on('core')
                ->where($field ?? $this->getRouteKeyName(), $value)
                ->first();
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProductFile::class, 'pro_product_id');
    }

    public function document(): HasOne
    {
        return $this->hasOne(ProductFile::class, 'pro_product_id')
            ->where('document_type', config('products.document_types.poliza.slug', 'poliza'));
    }

    public function insurer(): BelongsTo
    {
        return $this->masterReferenceRelation(Proveedor::class, 'insurer_id', 'insurer_public_id');
    }

    public function prestador(): BelongsTo
    {
        return $this->masterReferenceRelation(Proveedor::class, 'prestador_id', 'prestador_public_id');
    }

    public function ramo(): BelongsTo
    {
        return $this->masterReferenceRelation(Ramo::class, 'ramo_id', 'ramo_public_id');
    }

    private function masterReferenceRelation(string $related, string $localKey, string $publicKey): BelongsTo
    {
        $usesPublicReferences = app(ProductService::class)->usesPublicReferences($this->getConnectionName());

        return $this->belongsTo(
            $related,
            $usesPublicReferences ? $publicKey : $localKey,
            $usesPublicReferences ? 'public_id' : 'id',
        );
    }

    protected function newRelatedInstance($class)
    {
        $instance = parent::newRelatedInstance($class);
        if ($class === Quotation::class) {
            $instance->setConnection('mysql');
        }

        if (in_array($class, [Plan::class, Type::class, Modality::class, BillingFrequency::class, ChannelNode::class, ProductCoverage::class, ProductAssistance::class, AdmissionRight::class], true)) {
            $instance->setConnection('core');
        }

        if (in_array($class, [Proveedor::class, Ramo::class], true)
            && app(ProductService::class)->usesPublicReferences($this->getConnectionName())) {
            $instance->setConnection('core');
        }

        return $instance;
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(Type::class, 'pro_type_id');
    }

    public function channelNodes(): BelongsToMany
    {
        return $this->belongsToMany(ChannelNode::class, 'pro_product_channel', 'pro_product_id', 'pro_channel_node_id')
            ->withPivot('status')
            ->withTimestamps();
    }

    public function modality(): BelongsTo
    {
        return $this->belongsTo(Modality::class, 'pro_modality_id');
    }

    public function billingFrequency(): BelongsTo
    {
        return $this->belongsTo(BillingFrequency::class, 'pro_billing_frequency_id');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class, 'pro_product_id');
    }

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class, 'pro_product_id')->orderBy('sort_order');
    }

    public function coverages(): HasMany
    {
        return $this->hasMany(ProductCoverage::class, 'pro_product_id')->orderBy('sort_order');
    }

    public function assistances(): HasMany
    {
        return $this->hasMany(ProductAssistance::class, 'pro_product_id')->orderBy('sort_order');
    }

    public function admissionRights(): HasMany
    {
        return $this->hasMany(AdmissionRight::class, 'pro_product_id')->orderBy('minimum_net_premium');
    }
}
