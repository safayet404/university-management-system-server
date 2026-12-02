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
    }

    /** The seeder fills its own demo institution */
    private function useSeededDemo(): void
    {
        \App\Support\Institution::set(\App\Models\Institution::where('slug', 'demo')->firstOrFail());
    }
}
