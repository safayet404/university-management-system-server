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
        if (! \App\Support\Institution::isUniversity()) {
            // No semesters at schools and coaching centres: the year is the session
            Setting::set('university_short', \App\Support\Institution::isCoaching() ? 'PCC' : 'GVS');
            Setting::set('university_tagline', \App\Support\Institution::isCoaching() ? 'Your partner for SSC, HSC and admission tests' : 'Learning with care since 1998');
            Setting::set('university_website', '');
            Setting::set('established_year', \App\Support\Institution::isCoaching() ? '2012' : '1998');
            Setting::set('current_academic_year', (string) now()->year);
        }

        $this->command?->info('✅ SettingsSeeder: ' . count($settings) . ' settings created');
    }
}
