<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = \App\Support\InstitutionSetup::DEFAULT_SETTINGS;

        foreach ($settings as $s) {
            Setting::updateOrCreate(['key' => $s['key']], array_merge($s, ['is_public' => $s['is_public'] ?? false]));
        }
        Setting::set('university_name', \App\Support\Institution::name());

        $this->command?->info('✅ SettingsSeeder: ' . count($settings) . ' settings created');
    }
}
