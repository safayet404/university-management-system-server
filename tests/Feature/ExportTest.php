<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_excel_exports_download(): void
    {
        $this->seed(RolesPermissionsSeeder::class);
        Sanctum::actingAs(User::factory()->create()->assignRole('admin'));

        foreach (['users', 'students', 'faculty'] as $module) {
            $this->get("/api/{$module}/export")
                ->assertOk()
                ->assertHeader('content-disposition');
        }
    }

    public function test_school_student_export_speaks_bangla_and_shows_class_and_roll(): void
    {
        $this->useInstitutionType('school');
        $this->seed(RolesPermissionsSeeder::class);
        Sanctum::actingAs(User::factory()->create()->assignRole('admin'));

        $rows = function (string $lang) {
            $file = tempnam(sys_get_temp_dir(), 'x') . '.xlsx';
            file_put_contents($file, $this->get('/api/students/export', ['Accept-Language' => $lang])->assertOk()->streamedContent() ?: '');

            return \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray()[0];
        };

        $this->assertContains('Roll', $rows('en'));
        $bn = $rows('bn');
        $this->assertContains('রোল', $bn);
        $this->assertContains('শিক্ষার্থী আইডি', $bn);
    }
}
