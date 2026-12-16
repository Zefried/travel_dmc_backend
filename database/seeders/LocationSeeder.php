<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\State;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * Seed India and all Northeast India states & destinations.
     */
    public function run(): void
    {
        $india = Country::firstOrCreate(
            ['code' => 'IN'],
            [
                'name' => 'India',
                'status' => 'active',
            ]
        );

        $northeast = [
            [
                'name' => 'Assam',
                'code' => 'AS',
                'cities' => [
                    'Guwahati', 'Kaziranga', 'Jorhat', 'Majuli', 'Sivasagar',
                    'Dibrugarh', 'Tinsukia', 'Tezpur', 'Silchar', 'Haflong',
                    'Diphu', 'Nagaon', 'Bongaigaon', 'Goalpara', 'Barpeta',
                    'Nalbari', 'Dhubri', 'North Lakhimpur', 'Dhemaji', 'Karimganj',
                    'Hailakandi', 'Golaghat', 'Kokrajhar', 'Manas', 'Pobitora',
                    'Lumding', 'Digboi', 'Margherita', 'Hajo', 'Sualkuchi',
                    'Bishwanath Chariali', 'Mangaldai', 'Morigaon', 'Udalguri', 'Chirang',
                    'Baksa', 'Sonari', 'Nazira', 'Moran', 'Umrangso',
                ],
            ],
            [
                'name' => 'Meghalaya',
                'code' => 'ML',
                'cities' => [
                    'Shillong', 'Cherrapunji (Sohra)', 'Dawki', 'Mawlynnong', 'Shnongpdeng',
                    'Mawsynram', 'Nongstoin', 'Tura', 'Jowai', 'Nongpoh',
                    'Williamnagar', 'Baghmara', 'Laitlum', 'Mawphlang', 'Smit',
                    'Mairang', 'Resubelpara', 'Ampati', 'Khliehriat', 'Ranikor',
                    'Nartiang', 'Umiam', 'Bongre', 'Siju', 'Balpakram',
                ],
            ],
            [
                'name' => 'Arunachal Pradesh',
                'code' => 'AR',
                'cities' => [
                    'Itanagar', 'Naharlagun', 'Tawang', 'Bomdila', 'Dirang',
                    'Ziro', 'Pasighat', 'Aalo (Along)', 'Roing', 'Tezu',
                    'Anini', 'Mechuka', 'Bhalukpong', 'Sela Pass', 'Sangti Valley',
                    'Namsai', 'Changlang', 'Khonsa', 'Yingkiong', 'Daporijo',
                    'Seppa', 'Miao', 'Hayuliang', 'Kibithoo', 'Zemithang',
                    'Namdapha', 'Dong Valley', 'Tuting', 'Mayodia', 'Basar',
                ],
            ],
            [
                'name' => 'Sikkim',
                'code' => 'SK',
                'cities' => [
                    'Gangtok', 'Pelling', 'Lachung', 'Lachen', 'Yumthang Valley',
                    'Ravangla', 'Namchi', 'Yuksom', 'Zuluk', 'Aritar',
                    'Nathula', 'Tsomgo', 'Mangan', 'Chungthang', 'Soreng',
                    'Gyalshing', 'Singtam', 'Rangpo', 'Jorethang', 'Dzongu',
                    'Kaluk', 'Rinchenpong', 'Gurudongmar', 'Thangu', 'Pakyong',
                    'Rhenock', 'Temi', 'Borong', 'Khecheopalri', 'Hee Bermiok',
                ],
            ],
            [
                'name' => 'Nagaland',
                'code' => 'NL',
                'cities' => [
                    'Kohima', 'Dimapur', 'Mokokchung', 'Mon', 'Wokha',
                    'Zunheboto', 'Tuensang', 'Phek', 'Kiphire', 'Longleng',
                    'Peren', 'Chumoukedima', 'Dzukou Valley (Viswema)', 'Khonoma', 'Touphema',
                    'Pfutsero', 'Longwa', 'Meluri', 'Shamator', 'Noklak',
                    'Niuland', 'Tseminyu', 'Kisama', 'Benreu', 'Dzuleke',
                ],
            ],
            [
                'name' => 'Manipur',
                'code' => 'MN',
                'cities' => [
                    'Imphal', 'Loktak (Moirang)', 'Ukhrul', 'Senapati', 'Churachandpur',
                    'Thoubal', 'Bishnupur', 'Chandel', 'Tamenglong', 'Moreh',
                    'Kangpokpi', 'Kakching', 'Jiribam', 'Mao', 'Shirui',
                    'Noney', 'Tengnoupal', 'Kamjong', 'Pherzawl', 'Andro',
                    'Keibul Lamjao', 'Dzuko (Manipur)', 'Barak Waterfall', 'Thalon',
                ],
            ],
            [
                'name' => 'Mizoram',
                'code' => 'MZ',
                'cities' => [
                    'Aizawl', 'Lunglei', 'Champhai', 'Serchhip', 'Kolasib',
                    'Lawngtlai', 'Saiha (Siaha)', 'Mamit', 'Hnahthial', 'Khawzawl',
                    'Saitual', 'Reiek', 'Vangchhia', 'Phawngpui', 'Thenzawl',
                    'Zokhawthar', 'Tamdil', 'Vairengte', 'Bairabi', 'Seling',
                ],
            ],
            [
                'name' => 'Tripura',
                'code' => 'TR',
                'cities' => [
                    'Agartala', 'Udaipur', 'Unakoti (Kailashahar)', 'Dharmanagar', 'Belonia',
                    'Ambassa', 'Khowai', 'Bishramganj', 'Sonamura', 'Sabroom',
                    'Jampui Hills', 'Neermahal (Melaghar)', 'Sepahijala', 'Kamalpur', 'Teliamura',
                    'Amarpur', 'Kumarghat', 'Panisagar', 'Chabimura', 'Dumboor',
                ],
            ],
        ];

        foreach ($northeast as $stateData) {
            $state = State::firstOrCreate(
                [
                    'country_id' => $india->id,
                    'name' => $stateData['name'],
                ],
                [
                    'code' => $stateData['code'],
                    'status' => 'active',
                ]
            );

            foreach ($stateData['cities'] as $cityName) {
                City::firstOrCreate(
                    [
                        'state_id' => $state->id,
                        'name' => $cityName,
                    ],
                    [
                        'status' => 'active',
                    ]
                );
            }
        }
    }
}
