<?php

namespace Database\Seeders;

use Database\Seeders\Tenant\DeliverySeeder;
use Illuminate\Database\Seeder;

class BaseTenantDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //
        $this->call([
            AdminSeeder::class,
            // DeliverySeeder::class,
            // Add more seeders as needed
        ]);
    }
}
