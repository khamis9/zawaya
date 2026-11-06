<?php

namespace Database\Seeders;

use App\Models\Area;
use Illuminate\Database\Seeder;

class AreaSeeder extends Seeder
{
    /**
     * A starter list of common Lebanese areas. Admins can rename, merge or delete
     * them in Settings, and staff can add new ones while entering customers.
     *
     * @var list<string>
     */
    public const array AREAS = [
        'Beirut', 'Achrafieh', 'Hamra', 'Ras Beirut', 'Verdun', 'Mazraa', 'Tariq El Jdideh',
        'Dahieh', 'Haret Hreik', 'Ghobeiry', 'Chiyah', 'Hadath', 'Baabda', 'Hazmieh',
        'Furn El Chebbak', 'Ain El Remmaneh', 'Sin El Fil', 'Dekwaneh', 'Jdeideh', 'Bourj Hammoud',
        'Antelias', 'Dbayeh', 'Jal El Dib', 'Zalka', 'Jounieh', 'Kaslik', 'Byblos', 'Batroun',
        'Tripoli', 'Zgharta', 'Aley', 'Bchamoun', 'Choueifat', 'Khaldeh', 'Damour', 'Saida',
        'Tyre', 'Nabatieh', 'Zahle', 'Chtaura', 'Baalbek', 'Broummana', 'Beit Mery',
    ];

    /**
     * Add any starter area that doesn't exist yet. Safe to re-run in production:
     * existing (possibly renamed) areas are left alone.
     */
    public function run(): void
    {
        foreach (self::AREAS as $name) {
            if (Area::findByName($name) === null) {
                Area::query()->create(['name' => $name]);
            }
        }
    }
}
