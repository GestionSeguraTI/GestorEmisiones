<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrganizationSeeder extends Seeder
{
    private const ZONES = ['EEUU', 'ESPANA'];

    private const AGENCIES = [
        ['EEUU', 'Quuens'], ['EEUU', 'Manhattan'], ['EEUU', 'Brooklyn'],
        ['EEUU', 'Patchogue'], ['EEUU', 'Ossining'], ['EEUU', 'Peekskill'],
        ['EEUU', 'Newark'], ['EEUU', 'West New York'], ['EEUU', 'Hackensack'],
        ['EEUU', 'New Haven'], ['EEUU', 'Danbury'], ['EEUU', 'Chicago'],
        ['EEUU', 'Miami'], ['ESPANA', 'Madrid'], ['ESPANA', 'Lorca'],
        ['ESPANA', 'Murcia'], ['ESPANA', 'Barcelona'],
    ];

    /**
     * Cedulas 9999999001..9999999041 son temporales. Deben reemplazarse
     * por los identificadores confirmados. El correo de Juan Falconi tambien
     * es provisional, pues el archivo fuente no contiene ese dato.
     *
     * Formato: cedula|nombre|email|agencia
     */
    private const EXECUTIVES = <<<'DATA'
0104270012|Angel Octavio Solis Mora|asolis@us-afs.com|Quuens
9999999002|Carlos Vanegas Abad|carlos.vamegas@us-afs.com|Quuens
9999999003|Marcela Beatriz Ordoñez Peñaherra|mordonez@us-afs.com|Quuens
9999999004|Katherine Cristina Flores Astudillo|kflores@us-afs.com|Quuens
9999999005|Mireya Del Rocio Palacios Sobrevilla|mpalacios@us-afs.com|Quuens
9999999006|Mirian Carolina Vite Cox|mvite@us-afs.com|Quuens
9999999007|Miriam Carmita Tello|mtello@us-afs.com|Quuens
9999999008|Matilde Elizabeth Moran Cassagne|emoran@us-afs.com|Quuens
9999999009|Diana Crisitina Sempertegui Jara|dsempertegui@us-afs.com|Quuens
9999999010|Diego Fernando Guerra Bermeo|dguerra@us-afs.com|Quuens
9999999011|Lourdes Fabiola Martinez Carvallo|lmartinez@us-afs.com|Quuens
9999999012|Edith Genoveva Sandoval Tualombo|esandoval@us-afs.com|Manhattan
9999999013|Sonia Paulina Abad Mancheno|pabad@us-afs.com|Manhattan
9999999014|Maria Gabriela Durán Peralta|gduran@us-afs.com|Brooklyn
9999999015|Doris Fernanda Alvarez Balseca|dalvarez@us-afs.com|Patchogue
9999999016|Paola Ines Cevalos|pcevallos@us-afs.com|Ossining
9999999017|Gisella María Muñoz Morante|gmunoz@us-afs.com|Ossining
9999999018|Graciela Margot Balarezo Coronel|gbalarezo@us-afs.com|Peekskill
9999999019|América Maria Gonzalez Roderiguez|agonzalez@us-afs.com|Newark
9999999020|Marjorie Elizabeth Maridueña Barcia|mmariduena@us-afs.com|Newark
9999999021|Jessica Jennifer Cruz Ramirez|jcruz@us-afs.com|Newark
9999999022|Andrea Carolina Gomez Zambrano|agomez@us-afs.com|Newark
9999999023|Nancy Janneth Moscoso Vasquez|jmoscoso@us-afs.com|West New York
9999999024|Gloria Isabel Paz Torres|gpaz@us-afs.com|West New York
9999999025|Paola Estefanía Encalada Quituisaca|eencalada@us-afs.com|West New York
9999999026|Vanesa Geraldine Ona Silva|VOna@us-afs.com|Hackensack
9999999027|Nefri Yolanda Lugo Alvarez|nlugo@us-afs.com|New Haven
9999999028|Ximena Magali Malitasig Mejia|xmalitasig@us-afs.com|New Haven
9999999029|Rosa Estefanía Peláez Alvarracin|epelaez@us-afs.com|Danbury
9999999030|Diana Estela Galarza Peñaranda|dgalarza@us-afs.com|Danbury
9999999031|Kathleen Cecilia Calderón Lopez|kcalderon@us-afs.com|Chicago
9999999032|Carlos Guillermo Yunda Guerero|cyunda@us-afs.com|Chicago
9999999033|Freddy Giovanni Yunda Guerrero|fyunda@us-afs.com|Chicago
9999999034|Pamela Maria Blum Munoz|pblum@us-afs.com|Miami
9999999035|Lorena Munoz|lorena.munoz@spainafs.com|Madrid
9999999036|Fabiana Palacios|fabiana.palacios@spainafs.com|Madrid
9999999037|Juan Diego Falconi|juan.falconi@spainafs.com|Madrid
9999999038|Felix Lopez|felix.lopez@spainafs.com|Madrid
9999999039|Tatiana Siguenza|tatiana.siguenza@spainafs.com|Lorca
9999999040|Eddye Cuenca|eddye.cuenca@spainafs.com|Murcia
9999999041|Valentina Carrasco|valentina.carrasco@spainafs.com|Barcelona
DATA;

    public function run(): void
    {
        $connection = DB::connection('mysql');

        $connection->transaction(function () use ($connection): void {
            $now = now();
            $zoneIds = [];

            foreach (self::ZONES as $zone) {
                $connection->table('agencies')->updateOrInsert(
                    ['name' => $zone, 'parent_agency_id' => null],
                    ['bank_code' => null, 'created_at' => $now, 'updated_at' => $now],
                );
                $zoneIds[$zone] = $connection->table('agencies')
                    ->where('name', $zone)->whereNull('parent_agency_id')->value('id');
            }

            $agencyIds = [];
            foreach (self::AGENCIES as [$zone, $name]) {
                $parentId = $zoneIds[$zone];
                $connection->table('agencies')->updateOrInsert(
                    ['name' => $name, 'parent_agency_id' => $parentId],
                    ['bank_code' => null, 'created_at' => $now, 'updated_at' => $now],
                );
                $agencyIds[$name] = $connection->table('agencies')
                    ->where('name', $name)->where('parent_agency_id', $parentId)->value('id');
            }

            foreach (explode("\n", trim(self::EXECUTIVES)) as $line) {
                [$cedula, $name, $email, $agencyName] = explode('|', $line);
                $connection->table('executives')->updateOrInsert(
                    ['cedula' => $cedula],
                    ['name' => $name, 'email' => $email, 'created_at' => $now, 'updated_at' => $now],
                );
                $executiveId = $connection->table('executives')
                    ->where('cedula', $cedula)->value('id');

                $connection->table('agency_executive_assignments')->updateOrInsert(
                    ['executive_id' => $executiveId, 'valid_from' => null, 'valid_to' => null],
                    ['agency_id' => $agencyIds[$agencyName], 'created_at' => $now, 'updated_at' => $now],
                );
            }
        });
    }
}
