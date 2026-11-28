<?php

namespace App\Models;

use App\Enums\PersonKind;
use App\Models\General\GenCity;
use App\Models\General\GenCountry;
use App\Models\General\GenDocumentType;
use App\Models\General\GenGender;
use App\Models\General\GenMaritalStatus;
use App\Models\General\GenOccupation;
use App\Models\General\GenPersonType;
use App\Models\General\GenProvince;
use App\Models\Integrations\ClientInsurerReference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use HasFactory;

    protected $fillable = [
        'identification_type_id',
        'person_type_id',
        'identification',
        'name',
        'first_name',
        'middle_name',
        'first_surname',
        'second_surname',
        'account',
        'email',
        'phone',
        'birth_date',
        'gender_id',
        'marital_status_id',
        'occupation_id',
        'income',
        'residence_phone',
        'residence_address',
        'office_phone',
        'office_address',
        'residence_province_id',
        'residence_city_id',
        'nationality',
        'birth_country_id',
        'birth_province_id',
        'birth_city_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'income'     => 'decimal:2',
            'status'     => 'boolean',
        ];
    }

    public static function findByCedula(string $cedula): ?self
    {
        return self::where('identification', $cedula)->first();
    }

    public function identificationType(): BelongsTo
    {
        return $this->belongsTo(GenDocumentType::class, 'identification_type_id');
    }

    public function personType(): BelongsTo
    {
        return $this->belongsTo(GenPersonType::class, 'person_type_id');
    }

    public function personKind(): PersonKind
    {
        if ($this->personType?->isJuridica()) {
            return PersonKind::Juridica;
        }

        return PersonKind::Natural;
    }

    public function isLegalEntity(): bool
    {
        return $this->personKind() === PersonKind::Juridica;
    }

    public function gender(): BelongsTo
    {
        return $this->belongsTo(GenGender::class);
    }

    public function maritalStatus(): BelongsTo
    {
        return $this->belongsTo(GenMaritalStatus::class);
    }

    public function occupation(): BelongsTo
    {
        return $this->belongsTo(GenOccupation::class);
    }

    public function residenceProvince(): BelongsTo
    {
        return $this->belongsTo(GenProvince::class, 'residence_province_id');
    }

    public function residenceCity(): BelongsTo
    {
        return $this->belongsTo(GenCity::class, 'residence_city_id');
    }

    public function birthCountry(): BelongsTo
    {
        return $this->belongsTo(GenCountry::class, 'birth_country_id');
    }

    public function birthProvince(): BelongsTo
    {
        return $this->belongsTo(GenProvince::class, 'birth_province_id');
    }

    public function birthCity(): BelongsTo
    {
        return $this->belongsTo(GenCity::class, 'birth_city_id');
    }

    public function insurerReferences(): HasMany
    {
        return $this->hasMany(ClientInsurerReference::class);
    }
}
