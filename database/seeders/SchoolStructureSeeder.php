<?php

namespace Database\Seeders;

use App\Support\SchoolStructure;
use Illuminate\Database\Seeder;

/**
 * Bangladeshi class levels and subjects for the current institution
 * (see App\Support\SchoolStructure). Safe to rerun.
 */
class SchoolStructureSeeder extends Seeder
{
    public function run(): void
    {
        SchoolStructure::apply();
        $this->command?->info('✅ Class levels and subjects ready');
    }
}
