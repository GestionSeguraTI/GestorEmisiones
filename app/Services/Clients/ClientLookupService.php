<?php

namespace App\Services\Clients;

use App\Infrastructure\Datofast\DatofastClient;
use App\Models\Client;
use App\Models\DatamallConsultation;
use App\Services\ClientDisplayNameService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ClientLookupService
{
    public function __construct(
        private readonly DatofastClient $datofast,
        private readonly ClientDisplayNameService $displayName,
    ) {}


    public function findLocalByIdentification(
        string $cedula,
        array $fields = [],
        ?string $connectionName = null,
    ): ?array {
        $query = $this->clientQuery($connectionName)
            ->where('identification', $this->normalizeCedula($cedula));

        if ($fields !== []) {
            $columns = ['id', 'identification'];

            foreach ($fields as $field) {
                $columns = array_merge($columns, $this->columnsFor($field));
            }

            $query->select(array_values(array_unique($columns)));
        }

        if (in_array('birth_city', $fields, true)) {
            $query->with('birthCity:id,description');
        }

        $client = $query->first();

        if (! $client) {
            return null;
        }

        return [
            'source' => 'local',
            'client_id' => (int) $client->getKey(),
            'data' => $this->projectClient($client, $fields),
        ];
    }

    public function searchDatoFastByIdentification(string $cedula, ?string $connectionName = null): array
    {
        $cedula = $this->normalizeCedula($cedula);
        // $fixturePath = base_path('docs/preSpecs/afs/t01-3-cliente-datafast/datofastResponse.json');
        try {
           // $fixture = file_get_contents($fixturePath);

           /* if ($fixture === false) {
                throw new \RuntimeException("No se pudo leer la respuesta de prueba: {$fixturePath}");
            }*/

            // Temporal para pruebas locales; restaurar la llamada real al cerrar las pruebas.
             $response = $this->datofast->getPersona($cedula);
           // $response = json_decode($fixture, true, 512, JSON_THROW_ON_ERROR);

        } catch (\Throwable $exception) {
            $this->consultationQuery($connectionName)->create([
                'cedula' => $cedula,
                'response_json' => null,
                'ok' => false,
                'error_message' => mb_substr($exception->getMessage(), 0, 255),
                'consulted_at' => now(),
            ]);

            throw $exception;
        }

        $this->consultationQuery($connectionName)->create([
            'cedula' => $cedula,
            'response_json' => $response,
            'ok' => ! empty($response['data']) && is_array($response['data']),
            'consulted_at' => now(),
        ]);

        return $response;
    }

    public function findOrFetchByIdentification(
        string $cedula,
        array $fields = [],
        ?string $connectionName = null,
    ): ?array {
        $cedula = $this->normalizeCedula($cedula);
        $targetConnection = $connectionName ?: config('database.default');
        $local = $this->findLocalByIdentification($cedula, $fields, $targetConnection);

        if ($local) {
            return $local;
        }

        if ($targetConnection !== 'core') {
            $core = $this->findLocalByIdentification($cedula, $fields, 'core');

            if ($core) {
                $data = $this->mapCoreClientReferencesToConnection($core['data'], $targetConnection);
                unset($data['id']);

                return [
                    'source' => 'core',
                    'client_id' => null,
                    'data' => $data,
                ];
            }
        }

        $response = $this->searchDatoFastByIdentification($cedula, $targetConnection);

        if ($response === []) {
            return null;
        }

        $providerData = $this->providerData($response);
        $clientData = $this->mapProviderDataToClient($response);
        $clientData['identification'] = trim((string) ($providerData['cedula'] ?? $cedula));

        $client = $this->clientQuery($targetConnection)->firstOrCreate(
            ['identification' => $clientData['identification']],
            $clientData + ['status' => true],
        );

        return [
            'source' => 'datofast',
            'client_id' => (int) $client->getKey(),
            'data' => $this->projectClient($client, $fields),
        ];
    }

    private function mapCoreClientReferencesToConnection(array $data, string $targetConnection): array
    {
        foreach ([
            'identification_type_id' => 'gen_document_types',
            'gender_id' => 'gen_genders',
            'marital_status_id' => 'gen_marital_statuses',
            'occupation_id' => 'gen_occupations',
            'birth_country_id' => 'gen_countries',
        ] as $field => $table) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->mapCatalogReferenceId($table, $data[$field], $targetConnection);
            }
        }

        foreach ([
            'residence_province_id' => 'province',
            'birth_province_id' => 'province',
            'residence_city_id' => 'city',
            'birth_city_id' => 'city',
        ] as $field => $type) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $data[$field] = $type === 'province'
                ? $this->mapProvinceReferenceId($data[$field], $targetConnection)
                : $this->mapCityReferenceId($data[$field], $targetConnection);
        }

        return $data;
    }

    private function mapCatalogReferenceId(string $table, mixed $sourceId, string $targetConnection): ?int
    {
        if (! is_numeric($sourceId)) {
            return null;
        }

        $unidosId = DB::connection('core')->table($table)
            ->where('id', (int) $sourceId)
            ->value('unidos_id');

        if ($unidosId === null) {
            return null;
        }

        $targetId = DB::connection($targetConnection)->table($table)
            ->where('unidos_id', $unidosId)
            ->value('id');

        return $targetId === null ? null : (int) $targetId;
    }

    private function mapProvinceReferenceId(mixed $sourceId, string $targetConnection): ?int
    {
        if (! is_numeric($sourceId)) {
            return null;
        }

        $sourceProvince = DB::connection('core')->table('gen_provinces')
            ->where('id', (int) $sourceId)
            ->first(['country_id', 'unidos_id']);

        if (! $sourceProvince) {
            return null;
        }

        $targetCountryId = $this->mapCatalogReferenceId(
            'gen_countries',
            $sourceProvince->country_id,
            $targetConnection,
        );

        if ($targetCountryId === null) {
            return null;
        }

        $targetId = DB::connection($targetConnection)->table('gen_provinces')
            ->where('country_id', $targetCountryId)
            ->where('unidos_id', $sourceProvince->unidos_id)
            ->value('id');

        return $targetId === null ? null : (int) $targetId;
    }

    private function mapCityReferenceId(mixed $sourceId, string $targetConnection): ?int
    {
        if (! is_numeric($sourceId)) {
            return null;
        }

        $sourceCity = DB::connection('core')->table('gen_cities')
            ->where('id', (int) $sourceId)
            ->first(['province_id', 'unidos_id']);

        if (! $sourceCity) {
            return null;
        }

        $targetProvinceId = $this->mapProvinceReferenceId($sourceCity->province_id, $targetConnection);

        if ($targetProvinceId === null) {
            return null;
        }

        $targetId = DB::connection($targetConnection)->table('gen_cities')
            ->where('province_id', $targetProvinceId)
            ->where('unidos_id', $sourceCity->unidos_id)
            ->value('id');

        return $targetId === null ? null : (int) $targetId;
    }

    private function clientQuery(?string $connectionName)
    {
        return Client::on($connectionName ?: config('database.default'));
    }

    private function consultationQuery(?string $connectionName)
    {
        return $connectionName
            ? DatamallConsultation::on($connectionName)
            : DatamallConsultation::query();
    }

    private function columnsFor(string $field): array
    {
        return match ($field) {
            'names' => ['first_name', 'middle_name'],
            'surnames' => ['first_surname', 'second_surname'],
            'birth_city' => ['birth_city_id'],
            default => [$field],
        };
    }

    private function projectClient(Client $client, array $fields): array
    {
        if ($fields === []) {
            return $client->toArray();
        }

        $data = [];

        foreach ($fields as $field) {
            $data[$field] = match ($field) {
                'names' => $this->displayName->names($client),
                'surnames' => $this->displayName->surnames($client),
                'birth_city' => $client->birthCity?->description,
                default => $client->getAttribute($field),
            };
        }

        return $data;
    }

    private function mapProviderDataToClient(array $response): array
    {
        $data = $this->providerData($response);
        $clientData = ['identification_type_id' => 1];

        $directMappings = [
            'name' => 'nombre',
            'first_name' => 'nombre1',
            'middle_name' => 'nombre2',
            'first_surname' => 'apellido1',
            'second_surname' => 'apellido2',
            'nationality' => 'nacionalidad',
            'residence_address' => 'direcciones',
        ];

        foreach ($directMappings as $clientField => $providerField) {
            if (filled($data[$providerField] ?? null)) {
                $clientData[$clientField] = trim((string) $data[$providerField]);
            }
        }

        $birthDate = $data['fecha_nacimiento'] ?? null;
        if (filled($birthDate)) {
            try {
                $clientData['birth_date'] = Carbon::createFromFormat('d/m/Y', trim((string) $birthDate))
                    ->format('Y-m-d');
            } catch (\Throwable) {
                // Keep the usable identity and names if the provider date is malformed.
            }
        }

        $email = collect(explode(',', (string) ($data['email'] ?? '')))
            ->map(fn (string $value) => trim($value))
            ->first(fn (string $value) => $value !== '');

        if ($email !== null) {
            $clientData['email'] = $email;
        }

        $phone = $this->firstDigits($data['celulares'] ?? null);

        if ($phone !== null) {
            $clientData['phone'] = $phone;
        }

        $residencePhone = $this->firstDigits($data['telefonos'] ?? null);

        if ($residencePhone !== null) {
            $clientData['residence_phone'] = $residencePhone;
        }

        $gender = Str::upper(trim((string) ($data['genero'] ?? '')));
        $genderId = ['F' => 1, 'M' => 2][$gender] ?? null;
        if ($genderId !== null) {
            $clientData['gender_id'] = $genderId;
        }

        $maritalStatus = Str::upper(Str::ascii(trim((string) ($data['estado_civil'] ?? ''))));
        $maritalStatusId = [
            'SOLTERO' => 1,
            'CASADO' => 2,
            'UNION DE HECHO' => 3,
            'UNION LIBRE' => 3,
            'DIVORCIADO' => 4,
            'VIUDO' => 5,
        ][$maritalStatus] ?? null;
        if ($maritalStatusId !== null) {
            $clientData['marital_status_id'] = $maritalStatusId;
        }

        return $clientData;
    }

    private function firstDigits(mixed $value): ?string
    {
        $firstValue = collect(explode(',', (string) $value))
            ->map(fn (string $part) => preg_replace('/\D+/', '', $part))
            ->first(fn (?string $digits) => $digits !== null && $digits !== '');

        return $firstValue;
    }

    private function normalizeCedula(string $cedula): string
    {
        $cedula = trim($cedula);

        if ($cedula === '') {
            throw new InvalidArgumentException('La cédula es obligatoria.');
        }

        if (!ctype_digit($cedula) || strlen($cedula) !== 10) {
            throw new InvalidArgumentException('La identificación no es válida.');
        }

        return $cedula;
    }

    private function providerData(array $response): array
    {
        return isset($response['data']) && is_array($response['data'])
            ? $response['data']
            : $response;
    }
}
