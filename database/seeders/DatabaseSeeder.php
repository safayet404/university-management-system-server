<?php

namespace Database\Seeders;

use App\Models\Institution as InstitutionModel;
use App\Support\Institution;
use App\Support\InstitutionSetup;
use Illuminate\Database\Seeder;

/**
 * Demo data. Makes one demo institution per type in SEED_INSTITUTION_TYPES
 * (comma-separated; default INSTITUTION_TYPE) and fills each one:
 *   SEED_INSTITUTION_TYPES=university,school,coaching php artisan db:seed --force
 * With one type, the institution is named APP_NAME and has the code
 * INSTITUTION_SLUG (default "demo"); with several, "demo-<type>".
 */
class DatabaseSeeder extends Seeder
{
    private const NAMES = ['university' => 'Shikkhaloy University', 'school' => 'Green Valley School', 'coaching' => 'Pathshala Coaching Centre'];

    public function run(): void
    {
        if (app()->isProduction() && config('app.seed_password') === 'password') {
            throw new \RuntimeException('Refusing to seed production with the default password. Set SEED_USER_PASSWORD.');
        }

        $types = array_values(array_intersect(
            array_map('trim', explode(',', (string) env('SEED_INSTITUTION_TYPES', config('app.institution_type')))),
            Institution::TYPES
        )) ?: ['university'];

        foreach ($types as $type) {
            $single      = count($types) === 1;
            $institution = InstitutionModel::firstOrCreate(
                ['slug' => $single ? (env('INSTITUTION_SLUG') ?: 'demo') : "demo-{$type}"],
                ['name' => $single ? config('app.name') : self::NAMES[$type], 'type' => $type, 'is_demo' => ! empty(config('app.demo_roles'))]
            );
            InstitutionSetup::provision($institution);
            $this->command?->info("🏫 {$institution->name} ({$type}, code: {$institution->slug})");

            Institution::run($institution, fn () => $this->seedInstitution());
        }
    }

    /** Demo data for the current institution (also used by `php artisan demo:reset`) */
    public function seedInstitution(): void
    {
        if (! Institution::isUniversity()) {
            // Schools and coaching centres have no departments, programs, courses,
            // enrollments, semesters or credit-based grades: their people, classes
            // or batches, attendance, exams and monthly fees come from their own
            // seeders (class levels and subjects came with InstitutionSetup::provision)
            $this->call([
                AdminSeeder::class,
                UserSeeder::class,           // office staff
                SchoolPeopleSeeder::class,   // teachers and students
                SettingsSeeder::class,
                AdmissionSeeder::class,
                LibrarySeeder::class,
                NotificationSeeder::class,
                SchoolDemoSeeder::class,     // sections or batches, attendance, exams, fees, notices
            ]);

            return;
        }

        $this->call([
            AdminSeeder::class,             // 1. admin users
            UserSeeder::class,              // 2. other users
            DepartmentSeeder::class,        // 3. departments
            ProgramSeeder::class,           // 4. programs (needs departments)
            StudentSeeder::class,           // 5. students (needs dept/program)
            FacultySeeder::class,           // 6. faculty (needs dept)
            CourseSeeder::class,            // 7. courses (needs dept/faculty)
            EnrollmentSeeder::class,        // 8. enrollments (needs students/courses)
            AttendanceSeeder::class,        // 9. attendance (needs enrollments)
            ExamSeeder::class,              // 10. exams (needs courses/enrollments)
            GradeSeeder::class,             // 11. grades (needs exams/enrollments)
            FeeSeeder::class,               // 12. fees (needs students)
            AdmissionSeeder::class,         // 13. admissions (needs dept/programs)
            LibrarySeeder::class,           // 14. library
            TimetableSeeder::class,         // 15. timetable (needs courses/faculty)
            NotificationSeeder::class,      // 16. notifications (needs users)
            SettingsSeeder::class,
            DemoAccountsSeeder::class,      // 17. full records for the demo student/faculty
        ]);
    }
}
