<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;


return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gen_provinces', function (Blueprint $table) {
            $table->id();

            $table->foreignId('country_id')
                ->constrained('gen_countries')
                ->restrictOnDelete();

            $table->string('description', 150);
            $table->unsignedInteger('unidos_id');
            $table->boolean('status')->default(true);
            $table->timestamps();

            $table->unique(
                ['country_id', 'unidos_id'],
                'gen_provinces_country_unidos_unique'
            );
        });

        $provinces = [
            //[0, 0, 'SIN INFORMACION'],

            [1, 1, 'PICHINCHA'],
            [1, 2, 'GUAYAS'],
            [1, 3, 'IMBABURA'],
            [1, 4, 'TUNGURAHUA'],
            [1, 5, 'COTOPAXI'],
            [1, 6, 'BOLIVAR'],
            [1, 7, 'CHIMBORAZO'],
            [1, 8, 'CAÑAR'],
            [1, 9, 'AZUAY'],
            [1, 10, 'LOJA'],
            [1, 11, 'ESMERALDAS'],
            [1, 12, 'MANABI'],
            [1, 13, 'LOS RIOS'],
            [1, 14, 'CARCHI'],
            [1, 15, 'EL ORO'],
            [1, 16, 'NAPO'],
            [1, 17, 'PASTAZA'],
            [1, 18, 'MORONA SANTIAGO'],
            [1, 19, 'ZAMORA'],
            [1, 20, 'GALAPAGOS'],
            [1, 21, 'SUCUMBIOS'],
            [1, 22, 'ORELLANA'],
            [1, 23, 'SUSCAL'],
            [1, 24, 'SANTA ELENA'],
            [1, 25, 'SANTO DOMINGO'],

            [2, 1, 'BOGOTA'],
            [2, 2, 'CUNDINAMARCA'],
            [2, 3, 'PASTO'],
            [2, 4, 'QUINDIO'],
            [2, 5, 'CALI'],
            [2, 6, 'VALLE DEL CAUCA'],
            [2, 7, 'ANTIOQUIA'],
            [2, 8, 'META'],

            [3, 2, 'CARACAS'],
            [3, 3, 'MIRANDA'],
            [3, 4, 'TRUJILLO'],
            [3, 5, 'SUCRE'],

            [4, 1, 'NEWYORK'],
            [4, 2, 'NEWYORK'],
            [4, 3, 'BOSTON'],
            [4, 4, 'PENSILVANIA'],
            [4, 5, 'CONNECTICUT'],
            [4, 6, 'MIAMI'],

            [6, 1, 'SAJONIA'],
            [6, 2, 'HANNOVER'],

            [7, 1, 'CUIDAD AUTONOMA DEB'],
            [7, 2, 'CORRIENTES'],

            [11, 1, 'BRUSELAS'],
            [12, 1, 'ORURO'],

            [13, 1, 'BRASILIA'],
            [13, 2, 'BELO HORIZONTE'],
            [13, 3, 'RIO DEJANEIRO'],

            [15, 1, 'TORONTO'],
            [16, 1, 'CONCEPCION'],

            [17, 1, 'GUANGCONG'],
            [17, 2, 'BEIJING'],

            [18, 1, 'QUEBRADILLAS'],

            [19, 1, 'LA HABANA'],
            [19, 2, 'CUBA'],
            [19, 3, 'CAMAGÜEY'],
            [19, 4, 'PUERTO PADRE'],
            [19, 5, 'SANTIAGO DE CUBA'],
            [19, 6, 'VILLA CLARA'],

            [20, 1, 'EL CAIRO'],
            [22, 1, 'KOSICE'],

            [23, 1, 'BRAVO MURILLO'],
            [23, 2, 'MADRID'],
            [23, 3, 'LORCA'],

            [26, 1, 'PARIS'],

            [30, 1, 'ATLANTIDA'],
            [30, 2, 'TEGUCIGALPA'],

            [31, 1, 'HUSSAINPUR (PUNJAB)'],
            [32, 1, 'GRANBRETANIA'],
            [35, 1, 'EMILIA-ROMAÑA'],

            [39, 1, 'DISTRITO FEDERAL'],
            [39, 2, 'MEXICO DF'],

            [40, 10, 'OCOTAL'],
            [42, 1, 'PANAMA'],
            [44, 1, 'LIMA'],
            [50, 1, 'PATLELAGARE'],
            [51, 1, 'VOLGOGRAD'],
            [52, 0, 'CAPETOWN'],
            [53, 1, 'ESTOCOLMO'],
            [56, 1, 'MONTEVIDEO'],

            [59, 1, 'NIDWALDEN'],
            [59, 2, 'ZURICH'],

            [66, 1, 'KABUL'],
            [69, 0, 'BENGUELA'],
            [105, 1, 'KOSICE'],
            [108, 1, 'DAVAO'],

            [125, 1, 'GRAND-ANSE'],
            [125, 2, 'GROS- MORNE'],

            [129, 1, 'NOWSHAHR'],
            [173, 1, 'MARRAKECH'],
            [253, 1, 'LONDRES'],
        ];

        $countryIds = DB::table('gen_countries')
            ->pluck('id', 'unidos_id');

        $missingCountryCodes = collect($provinces)
            ->pluck(0)
            ->unique()
            ->reject(fn(int $countryCode) => $countryIds->has($countryCode))
            ->values();

        if ($missingCountryCodes->isNotEmpty()) {
            throw new RuntimeException(
                'No existen países para los códigos de Seguros Unidos: '
                    . $missingCountryCodes->implode(', ')
            );
        }

        $createdAt = now();

        $records = collect($provinces)
            ->map(function (array $province) use ($countryIds, $createdAt) {
                [$countryCode, $provinceCode, $description] = $province;

                return [
                    'country_id' => $countryIds->get($countryCode),
                    'description' => $description,
                    'unidos_id' => $provinceCode,
                    'status' => 1,
                    'created_at' => $createdAt,
                ];
            })
            ->all();

        DB::table('gen_provinces')->insert($records);
    }

    public function down(): void
    {
        Schema::dropIfExists('gen_provinces');
    }
};
