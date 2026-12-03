<?php

namespace Tests\Feature;

use App\Models\FeeInvoice;
use App\Models\StudentGroup;
use App\Models\TermExam;
use App\Models\User;
use Database\Seeders\SchoolDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SchoolDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_demo_gives_the_demo_accounts_a_full_record(): void
    {
        $this->useInstitutionType('school');
        $this->seed();
        $this->useSeededDemo();

        $this->assertSame(3, StudentGroup::where('kind', 'section')->count());
        $this->assertSame(2, TermExam::where('status', 'published')->count());

        Sanctum::actingAs(User::where('email', 'student@unicore.edu')->first());
        $overview = $this->getJson('/api/me/student/overview-school')->assertOk()->json('data');
        $this->assertSame('Class 6 – A (Morning)', $overview['groups'][0]['display_name']);
        $this->assertNotNull($overview['attendance']['month']['percent']);
        $this->assertSame('Half Yearly Exam', $overview['latest_result']['exam']['name']);
        $this->assertNotNull($overview['latest_result']['result']['gpa']);
        $this->get('/api/me/student/exam-results/' . $overview['latest_result']['exam']['id'] . '/report-card')->assertOk();
        // A coming class test with a routine shows up as the next paper
        $this->assertSame('Class Test', $overview['next_paper']['exam']);
        $this->assertNotEmpty($this->getJson('/api/me/student/exam-routines')->json('data.0.papers'));

        // The demo teacher is class teacher of 6 A and teaches Mathematics
        Sanctum::actingAs(User::where('email', 'faculty@unicore.edu')->first());
        $groups = $this->getJson('/api/me/teaching-groups')->assertOk()->json('data');
        $this->assertCount(3, $groups);
        $this->assertTrue(collect($groups)->firstWhere('display_name', 'Class 6 – A (Morning)')['is_class_teacher']);

        // Bell schedule and routines, with no teacher in two classes at once
        $mine = $this->getJson('/api/me/teaching-routine')->assertOk()->json('data');
        $this->assertNotEmpty($mine['slots']);
        $clashes = \App\Models\RoutineSlot::whereNotNull('faculty_profile_id')->get()
            ->groupBy(fn ($s) => "{$s->day}-{$s->class_period_id}-{$s->faculty_profile_id}")->filter(fn ($g) => $g->count() > 1);
        $this->assertCount(0, $clashes);
        Sanctum::actingAs(User::where('email', 'student@unicore.edu')->first());
        $this->assertSame(36, count($this->getJson('/api/me/student/routine')->assertOk()->json('data.0.slots')));

        // The demo guardian looks after the demo student and a sibling
        $res = $this->postJson('/api/auth/login', ['login' => '01700000009', 'password' => 'password', 'institution' => 'demo'])->assertOk();
        $this->assertSame(['guardian'], $res->json('user.roles'));
        $this->assertCount(2, $res->json('user.children'));
        $this->assertFalse($res->json('user.must_change_password'));

        // Running it again changes nothing
        $invoices = FeeInvoice::count();
        $this->seed(SchoolDemoSeeder::class);
        $this->assertSame($invoices, FeeInvoice::count());
    }

    public function test_coaching_demo_has_batches_model_tests_and_fees(): void
    {
        $this->useInstitutionType('coaching');
        $this->seed();
        $this->useSeededDemo();

        $this->assertSame(3, StudentGroup::where('kind', 'batch')->count());

        Sanctum::actingAs(User::where('email', 'student@unicore.edu')->first());
        $overview = $this->getJson('/api/me/student/overview-school')->assertOk()->json('data');
        $this->assertCount(2, $overview['groups']);
        $this->assertSame('marks', $overview['latest_result']['mode']);
        $this->assertNotNull($overview['latest_result']['result']['section_position']);
        $this->assertGreaterThanOrEqual(0, $overview['fees']['due']);

        Sanctum::actingAs(User::where('email', 'admin@unicore.edu')->first());
        $this->assertGreaterThan(0, $this->getJson('/api/fees/monthly')->assertOk()->json('data.totals.collected'));

        // No university data: departments, courses, professors, publications, semesters
        foreach (['departments', 'programs', 'courses', 'enrollments', 'timetable_slots', 'course_grades'] as $table) {
            $this->assertSame(0, \DB::table($table)->count(), "{$table} should be empty at a coaching centre");
        }
        $this->assertSame(0, \App\Models\FacultyProfile::where(fn ($q) => $q->whereNotNull('department_id')->orWhere('publications_count', '>', 0)
            ->orWhere('designation', 'like', '%Professor%')->orWhere('designation', 'like', '%Lecturer%'))->count());
        $this->assertSame(0, User::where('name', 'like', 'Dr.%')->count());
        $this->assertSame(0, \App\Models\StudentProfile::whereNotNull('semester')->orWhereNotNull('cgpa')->count());
        $this->assertSame(0, \App\Models\Admission::whereNotNull('department_id')->orWhereNull('class_level_id')->count());
        // Coaching subjects are not a class's syllabus
        $this->assertSame(0, \App\Models\Subject::whereNotNull('class_level_id')->count());

        // Teachers list says what each teacher teaches, and in which batch
        $teachers = collect($this->getJson('/api/faculty?per_page=50')->assertOk()->json('data'));
        $demo = $teachers->firstWhere('email', 'faculty@unicore.edu');
        $this->assertContains('Physics', $demo['subjects']);
        $this->assertContains("HSC " . now()->year . " Physics – Evening", $demo['groups']);

        // Reports: students by batch, fees for the year, admissions by class
        $this->assertCount(3, $this->getJson('/api/reports/students')->assertOk()->json('by_group'));
        $this->assertGreaterThan(0, $this->getJson('/api/reports/fees')->assertOk()->json('summary.total_collected'));
        $this->assertNotEmpty($this->getJson('/api/reports/admissions')->assertOk()->json('by_class'));
        $this->get('/api/reports/pdf/students')->assertOk();
    }

    public function test_demo_reset_replaces_old_demo_data(): void
    {
        $this->useInstitutionType('coaching');
        $this->seed();
        $demo = \App\Models\Institution::where('slug', 'demo')->firstOrFail();
        $this->useSeededDemo();
        // Old university-style data left by an earlier seed
        \App\Models\Department::create(['name' => 'Computer Science & Engineering', 'code' => 'CSE', 'status' => 'active']);
        $before = User::count();

        $this->artisan('demo:reset', ['institution' => 'demo', '--force' => true])->assertSuccessful();

        \App\Support\Institution::set($demo);
        $this->assertSame(0, \App\Models\Department::count());
        $this->assertSame($before, User::count());
        $this->assertSame(3, StudentGroup::count());
        $this->postJson('/api/auth/login', ['login' => 'admin@unicore.edu', 'password' => 'password', 'institution' => 'demo'])->assertOk();

        // Only demo institutions
        $demo->update(['is_demo' => false]);
        $this->artisan('demo:reset', ['institution' => 'demo', '--force' => true])->assertFailed();
    }

    /** The seeder fills its own demo institution */
    private function useSeededDemo(): void
    {
        \App\Support\Institution::set(\App\Models\Institution::where('slug', 'demo')->firstOrFail());
    }
}
