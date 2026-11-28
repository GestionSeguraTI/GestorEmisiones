<?php

namespace App\Services\CrediVehiculos;

use App\Models\CrediVehiculos\Quotation;
use App\Models\Product\Product;
use App\Models\User;
use App\Services\ClientDisplayNameService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class QuotationHistoryService
{
    public function __construct(
        private readonly ClientDisplayNameService $clientNames,
    ) {}

    public function paginate(User $user, array $filters, string $connectionName = 'mysql'): LengthAwarePaginator
    {
        abort_unless($connectionName === 'mysql', 404);
        $creatorColumn = 'created_by_user_uuid';
        $currentUserCreatorValue = $user->uuid;
        $creatorColumns = 'creator:uuid,name';
        $productIdsForIdentifier = filled($filters['product_identifier'])
            ? Product::on('core')->where('identifier', $filters['product_identifier'])->pluck('id')->all()
            : null;
        $productIdsForSearch = filled($filters['search'])
            ? Product::on('core')->where(fn ($product) => $product
                ->where('name', 'like', '%'.$filters['search'].'%')
                ->orWhere('identifier', 'like', '%'.$filters['search'].'%'))
                ->pluck('id')->all()
            : [];

        $query = Quotation::on($connectionName)
            ->with([
                'owner.identificationType:id,description',
                'status:id,description,slug',
                'product:id,identifier,name',
                $creatorColumns,
                'agency:id,name',
            ])
            ->when(! $user->can('cotizador.view.all'), fn (Builder $q) => $q->where($creatorColumn, $currentUserCreatorValue))
            ->when($filters['date'], fn (Builder $q, string $date) => $q->whereDate('created_at', $date))
            ->when($filters['product_identifier'], fn (Builder $q) => $q->whereIn('pro_product_id', $productIdsForIdentifier ?? []))
            ->when($filters['id'], fn (Builder $q, string $id) => $q->whereKey($id))
            ->when($filters['identification'], fn (Builder $q, string $value) => $q->whereHas('owner', fn (Builder $owner) => $owner->where('identification', 'like', "%{$value}%")))
            ->when($filters['document_type_id'], fn (Builder $q, array $values) => $q->whereHas('owner', fn (Builder $owner) => $owner->whereIn('identification_type_id', $values)))
            ->when($filters['names'], fn (Builder $q, string $value) => $q->whereHas('owner', fn (Builder $owner) => $owner->where(fn (Builder $name) => $name->where('first_name', 'like', "%{$value}%")->orWhere('middle_name', 'like', "%{$value}%"))))
            ->when($filters['surnames'], fn (Builder $q, string $value) => $q->whereHas('owner', fn (Builder $owner) => $owner->where(fn (Builder $name) => $name->where('first_surname', 'like', "%{$value}%")->orWhere('second_surname', 'like', "%{$value}%"))))
            ->when($filters['birth_date'], fn (Builder $q, string $value) => $q->whereHas('owner', fn (Builder $owner) => $owner->whereDate('birth_date', $value)))
            ->when($filters['email'], fn (Builder $q, string $value) => $q->whereHas('owner', fn (Builder $owner) => $owner->where('email', 'like', "%{$value}%")))
            ->when($filters['phone'], fn (Builder $q, string $value) => $q->whereHas('owner', fn (Builder $owner) => $owner->where('phone', 'like', "%{$value}%")))
            ->when($filters['residence_address'], fn (Builder $q, string $value) => $q->whereHas('owner', fn (Builder $owner) => $owner->where('residence_address', 'like', "%{$value}%")))
            ->when($filters['residence_phone'], fn (Builder $q, string $value) => $q->whereHas('owner', fn (Builder $owner) => $owner->where('residence_phone', 'like', "%{$value}%")))
            ->when($filters['status'], fn (Builder $q, array $values) => $q->whereIn('status_id', $values))
            ->when($filters['seller_id'], fn (Builder $q, array $values) => $q->whereIn($creatorColumn, $values))
            ->when($filters['agency_id'], fn (Builder $q, array $values) => $q->whereIn('agency_id', $values))
            ->when($filters['operation_number'], fn (Builder $q, string $value) => $q->where('operation_number', 'like', "%{$value}%"))
            ->when($filters['search'], function (Builder $q, string $search) use ($productIdsForSearch): void {
                $q->where(function (Builder $searchQuery) use ($search, $productIdsForSearch): void {
                    $like = "%{$search}%";
                    $searchQuery
                        ->whereKey(is_numeric($search) ? $search : 0)
                        ->orWhere('operation_number', 'like', $like)
                        ->orWhereIn('pro_product_id', $productIdsForSearch)
                        ->orWhereHas('owner', fn (Builder $owner) => $owner->where('identification', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('middle_name', 'like', $like)->orWhere('first_surname', 'like', $like)->orWhere('second_surname', 'like', $like));
                });
            });

        $sortable = [
            'id' => 'cot_quotations.id',
            'created_at' => 'cot_quotations.created_at',
            'date' => 'cot_quotations.created_at',
            'product_identifier' => 'cot_quotations.pro_product_id',
            'names' => 'clients.first_name',
            'surnames' => 'clients.first_surname',
            'birth_date' => 'clients.birth_date',
            'email' => 'clients.email',
            'phone' => 'clients.phone',
            'residence_address' => 'clients.residence_address',
            'residence_phone' => 'clients.residence_phone',
            'identification' => 'clients.identification',
            'status' => 'cot_quotations.status_id',
            'seller' => "cot_quotations.{$creatorColumn}",
            'seller_id' => "cot_quotations.{$creatorColumn}",
            'agency' => 'cot_quotations.agency_id',
            'agency_id' => 'cot_quotations.agency_id',
            'document_type_id' => 'clients.identification_type_id',
            'operation_number' => 'cot_quotations.operation_number',
        ];
        $column = $sortable[$filters['sort_by']] ?? $sortable['id'];
        $direction = $filters['sort_direction'];

        if (str_starts_with($column, 'clients.')) {
            $query->join('clients', 'clients.id', '=', 'cot_quotations.owner_id')->select('cot_quotations.*');
        }

        return $query->orderBy($column, $direction)->orderBy('cot_quotations.id', 'desc')
            ->paginate($filters['per_page'])->withQueryString()
            ->through(fn (Quotation $quotation) => $this->serialize($quotation));
    }

    private function serialize(Quotation $quotation): array
    {
        $owner = $quotation->owner;

        return [
            'id' => (string) $quotation->id,
            'created_at' => $quotation->created_at?->toISOString(),
            'product' => $quotation->product?->name,
            'product_identifier' => $quotation->product?->identifier,
            'document_type' => $owner?->identificationType?->description,
            'identification' => $owner?->identification,
            'status' => $quotation->status?->only(['id', 'description', 'slug']),
            'names' => $owner ? $this->clientNames->names($owner) : null,
            'surnames' => $owner ? $this->clientNames->surnames($owner) : null,
            'birth_date' => $owner?->birth_date,
            'email' => $owner?->email,
            'phone' => $owner?->phone,
            'residence_address' => $owner?->residence_address,
            'residence_phone' => $owner?->residence_phone,
            'seller' => $quotation->creator?->name,
            'agency' => $quotation->agency?->name,
            'operation_number' => $quotation->operation_number,
        ];
    }
}
