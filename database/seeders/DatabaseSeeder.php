<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $users = [
            [
                'email' => 'zeffali7@gmail.com',
                'name' => 'Zeff Ali',
                'password' => bcrypt('secret123'),
                'role' => 'admin',
                'phone' => '9999999999',
            ],
            [
                'email' => 'rishal@123',
                'name' => 'Rishal',
                'password' => bcrypt('secret123'),
                'role' => 'vehicle_admin',
                'phone' => '8888888888',
            ],
            [
                'email' => 'raj@123',
                'name' => 'Raj',
                'password' => bcrypt('secret123'),
                'role' => 'hotel_admin',
                'phone' => '7777777777',
            ],
        ];

        foreach ($users as $data) {
            $exists = User::where('email', $data['email'])
                ->orWhere('phone', $data['phone'])
                ->exists();

            if (!$exists) {
                User::create($data);
            }
        }

        // Optional production admin seeded from .env (ADMIN_SEED_EMAIL / ADMIN_SEED_PASSWORD)
        $prodAdminEmail = env('ADMIN_SEED_EMAIL', 'admin@koysii.online');
        $prodAdminPassword = env('ADMIN_SEED_PASSWORD');
        if ($prodAdminPassword) {
            User::updateOrCreate(
                ['email' => $prodAdminEmail],
                [
                    'name' => 'Main Admin',
                    'password' => bcrypt($prodAdminPassword),
                    'role' => 'admin',
                    'phone' => env('ADMIN_SEED_PHONE', '9854080052'),
                ]
            );
        }

        $this->call([
            LocationSeeder::class,
            Inventory\Data\GuwahatiCitySeeder::class,
        ]);
    }
}
