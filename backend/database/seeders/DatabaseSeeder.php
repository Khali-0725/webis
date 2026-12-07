<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Supplies database records when Laravel runs the database seeder.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Order matters: foreign keys require parent tables to be seeded first.
     * Reference data must exist before the demo provider profile is created.
     * DemoDataSeeder then creates the realistic demo dataset.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Demo accounts and synthetic verification documents must not be seeded in production.');
        }

        $this->call([
            // Phase 1: reference data
            CaviteBarangaySeeder::class,
            ServiceCategorySeeder::class,

            // Phase 2: demo accounts and providers
            DemoAccountSeeder::class,

            // Phase 3: clients, services, bookings, reviews, etc.
            DemoDataSeeder::class,
        ]);
    }
}
