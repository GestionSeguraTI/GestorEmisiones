<?php

namespace App\Http\Controllers\General;

use App\Http\Controllers\Controller;
use App\Http\Requests\General\SaveClientRequest;
use App\Models\Client;
use App\Services\ClientProfileService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function __construct(
        private readonly ClientProfileService $clients
    ) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->get('q', ''));

        $items = Client::query()
            ->with(['personType:id,description,unidos_id', 'identificationType:id,description,unidos_id', 'residenceCity:id,description', 'residenceProvince:id,description'])
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $where) use ($search) {
                    $where->where('name', 'like', "%{$search}%")
                        ->orWhere('identification', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('middle_name', 'like', "%{$search}%")
                        ->orWhere('first_surname', 'like', "%{$search}%")
                        ->orWhere('second_surname', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('General/Clients/Index', [
            'filters' => ['q' => $search],
            'items'   => $items->through(fn (Client $client) => [
                ...$this->clients->serialize($client),
                'residence_province' => $client->residenceProvince?->description,
                'residence_city'     => $client->residenceCity?->description,
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('General/Clients/Form', [
            'client'   => null,
            'catalogs' => $this->formCatalogs(),
        ]);
    }

    public function store(SaveClientRequest $request)
    {
        $this->clients->upsert($request->validated());

        return redirect()
            ->route('general.clients.index')
            ->with('success', 'Cliente creado correctamente.');
    }

    public function edit(Client $client): Response
    {
        return Inertia::render('General/Clients/Form', [
            'client'   => [
                ...$this->clients->serialize($client),
                'registered_at' => optional($client->created_at)->format('Y-m-d'),
            ],
            'catalogs' => $this->formCatalogs(),
        ]);
    }

    public function update(SaveClientRequest $request, Client $client)
    {
        $this->clients->upsert($request->validated(), $client);

        return redirect()
            ->route('general.clients.index')
            ->with('success', 'Cliente actualizado correctamente.');
    }

    private function formCatalogs(): array
    {
        return [
            'identificationTypes' => config('crm.identification_types', []),
            ...$this->clients->locationCatalogs(),
        ];
    }
}
