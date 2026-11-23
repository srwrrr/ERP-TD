<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AclSeeder::class,
            CatalogInventorySeeder::class,
            SalesPurchaseSeeder::class,
            QualityRuleSeeder::class,
        ]);

        app(\App\Quality\QualityChecker::class)->checkAll();
    }
}
