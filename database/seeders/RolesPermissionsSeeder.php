<?php

namespace Database\Seeders;

use App\Models\Institution as InstitutionModel;
use App\Support\Institution;
use App\Support\InstitutionSetup;
use Illuminate\Database\Seeder;

/**
 * Creates every permission, and the standard roles of the current
 * institution, or of every institution when none is selected. Safe to rerun
 * after new permissions are added:
 *   php artisan db:seed --class=RolesPermissionsSeeder --force
 */
class RolesPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        InstitutionSetup::permissions();
        $this->command?->info('✅ Permissions created: ' . count(InstitutionSetup::PERMISSIONS));

        $institutions = Institution::current() ? collect([Institution::current()]) : InstitutionModel::all();
        foreach ($institutions as $institution) {
            Institution::run($institution, fn () => InstitutionSetup::roles());
        }
        $this->command?->info('✅ Roles ready for ' . $institutions->count() . ' institution(s)');
    }
}
