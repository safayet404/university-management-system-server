<?php

namespace Tests\Feature;

use App\Models\ClassLevel;
use App\Models\FacultyProfile;
use App\Models\FeeInvoice;
use App\Models\GroupMember;
use App\Models\GroupSubject;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TermExam;
use App\Models\User;
use App\Support\StudentCards;
use Database\Seeders\RolesPermissionsSeeder;
use Database\Seeders\SchoolStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentCardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $classTeacher;
    private StudentGroup $section;
    private TermExam $exam;
    private array $ids = [];   // student profile ids by roll

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.institution_type' => 'school']);
        $this->seed(RolesPermissionsSeeder::class);
        $this->seed(SchoolStructureSeeder::class);

        $this->admin        = User::factory()->create()->assignRole('admin');
        $this->classTeacher = $this->teacher();
        $level = ClassLevel::where('code', 'C6')->value('id');

        $this->section = StudentGroup::create([
            'kind' => 'section', 'name' => 'A', 'class_level_id' => $level, 'academic_year' => '2026',
            'class_teacher_id' => $this->classTeacher->facultyProfile->id,
        ]);
        foreach (['Bangla' => false, 'Math' => false, 'Agri' => true] as $name => $optional) {
            $subject = Subject::create(['name' => $name, 'code' => 'T-' . $name, 'class_level_id' => $level, 'full_marks' => 100, 'pass_marks' => 33, 'is_optional' => $optional]);
            GroupSubject::create(['student_group_id' => $this->section->id, 'subject_id' => $subject->id]);
        }
        foreach ([1, 2, 3] as $roll) {
            $student = StudentProfile::create([
                'user_id' => User::factory()->create(['name' => "Student {$roll}"])->id, 'student_id' => "A-{$roll}",
                'blood_group' => 'B+', 'guardian_phone' => '0171100000' . $roll,
            ]);
            GroupMember::create([
                'student_group_id' => $this->section->id, 'student_profile_id' => $student->id, 'roll_number' => $roll, 'status' => 'active',
                'optional_subject_id' => $roll === 1 ? Subject::where('name', 'Agri')->value('id') : null,
            ]);
            $this->ids[$roll] = $student->id;
        }

        $this->exam = TermExam::create([
            'name' => 'Half Yearly 2026', 'kind' => 'half_yearly', 'academic_year' => '2026', 'class_level_id' => $level,
            'starts_on' => '2026-06-01', 'ends_on' => '2026-06-10', 'status' => 'draft',
        ]);
    }

    private function teacher(): User
    {
        $user = User::factory()->create()->assignRole('faculty');
        FacultyProfile::create(['user_id' => $user->id, 'employee_id' => 'T-' . $user->id, 'designation' => 'Teacher']);

        return $user;
    }

    private function invoice(int $studentId, string $due, float $amount = 500, float $paid = 0, string $status = 'unpaid'): void
    {
        FeeInvoice::create([
            'invoice_number' => 'INV-' . uniqid(), 'student_profile_id' => $studentId, 'fee_type' => 'tuition', 'description' => 'Monthly fee',
            'amount' => $amount, 'paid_amount' => $paid, 'semester' => '-', 'academic_year' => '2026', 'due_date' => $due, 'status' => $status,
        ]);
    }

    private function pages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    private function admitPath(array $query = []): string
    {
        return "/api/term-exams/{$this->exam->id}/groups/{$this->section->id}/admit-cards" . ($query ? '?' . http_build_query($query) : '');
    }

    public function test_the_admit_card_roster_shows_only_dues_that_are_already_past_their_due_date(): void
    {
        $this->invoice($this->ids[1], today()->subDays(5)->toDateString(), 500, 200, 'partial'); // 300 overdue
        $this->invoice($this->ids[2], today()->addDays(10)->toDateString());                      // not due yet
        $this->invoice($this->ids[3], today()->subMonth()->toDateString(), 500, 500, 'paid');      // settled

        Sanctum::actingAs($this->admin);
        $rows = $this->getJson($this->admitPath() . '/roster')->assertOk()->json('data');

        $this->assertSame([1, 2, 3], array_column($rows, 'roll_number'));
        $this->assertEquals([300, 0, 0], array_column($rows, 'due'));
        $this->assertArrayNotHasKey('member', $rows[0]);
    }

    public function test_admit_cards_print_two_per_page_and_can_leave_out_students_with_dues(): void
    {
        Sanctum::actingAs($this->admin);

        $all = $this->get($this->admitPath())->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $all->getContent());
        $this->assertSame(2, $this->pages($all->getContent()));   // 3 cards → 2 pages
        $this->assertStringContainsString('admit-card-half-yearly-2026', $all->headers->get('content-disposition'));

        $this->invoice($this->ids[1], today()->subDay()->toDateString());
        $cleared = $this->get($this->admitPath(['skip_dues' => 1]))->assertOk();
        $this->assertSame(1, $this->pages($cleared->getContent()));  // rolls 2 and 3 only

        $one = $this->get($this->admitPath(['student_profile_id' => $this->ids[2], 'inline' => 1]))->assertOk();
        $this->assertSame(1, $this->pages($one->getContent()));
        $this->assertStringContainsString('inline', $one->headers->get('content-disposition'));
    }

    public function test_admit_cards_list_compulsory_subjects_plus_the_students_own_fourth_subject(): void
    {
        $rows = StudentCards::roster($this->section);
        $html = view('cards.admit-card', [
            'institution' => 'Test School', 'address' => 'Dhaka', 'phone' => '012', 'generated_at' => 'today',
            'exam' => $this->exam, 'group' => $this->section->load('classLevel'),
            'cards' => $rows->map(fn ($r) => $r + [
                'subjects' => \App\Support\ExamResults::subjectsFor(\App\Support\ExamResults::groupSubjects($this->section->load('groupSubjects.subject')), $r['member'])
                    ->map(fn ($s) => ['code' => $s->code, 'name' => $s->name, 'is_fourth' => (bool) $s->is_optional])->all(),
                'photo' => null,
            ]),
        ])->render();

        $this->assertSame(1, substr_count($html, '(4th)'));         // only roll 1 sits Agri
        $this->assertSame(3, substr_count($html, 'T-Bangla'));
        $this->assertStringContainsString('01 Jun 2026 – 10 Jun 2026', $html);
        $this->assertStringContainsString('Class 6 – A', $html);
    }

    public function test_every_student_with_dues_leaves_nothing_to_print(): void
    {
        foreach ($this->ids as $id) {
            $this->invoice($id, today()->toDateString());
        }
        Sanctum::actingAs($this->admin);
        $this->getJson($this->admitPath(['skip_dues' => 1]))->assertStatus(422);
    }

    public function test_id_cards_fit_ten_per_sheet_and_show_blood_group_and_guardian_phone(): void
    {
        Sanctum::actingAs($this->admin);
        $res = $this->get("/api/student-groups/{$this->section->id}/id-cards")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(1, $this->pages($res->getContent()));

        foreach (range(4, 11) as $roll) {
            $student = StudentProfile::create(['user_id' => User::factory()->create()->id, 'student_id' => "A-{$roll}"]);
            GroupMember::create(['student_group_id' => $this->section->id, 'student_profile_id' => $student->id, 'roll_number' => $roll, 'status' => 'active']);
        }
        $res = $this->get("/api/student-groups/{$this->section->id}/id-cards")->assertOk();
        $this->assertSame(2, $this->pages($res->getContent()));   // 11 cards

        $html = view('cards.id-card', [
            'institution' => 'Test School', 'address' => null, 'phone' => null, 'generated_at' => 'today',
            'group' => $this->section->load('classLevel'), 'valid_till' => StudentCards::validTill($this->section),
            'pages' => StudentCards::roster($this->section, $this->ids[2])->map(fn ($r) => $r + ['blood_group' => 'B+', 'guardian_phone' => '01711000002', 'photo' => null])->chunk(10),
        ])->render();
        $this->assertStringContainsString('01711000002', $html);
        $this->assertStringContainsString('Valid till December 2026', $html);

        $this->get("/api/student-groups/{$this->section->id}/id-cards?student_profile_id=999999")->assertNotFound();
    }

    public function test_coaching_batch_cards_are_valid_until_the_batch_ends(): void
    {
        $batch = StudentGroup::create(['kind' => 'batch', 'name' => 'SSC 2027 Batch', 'academic_year' => '2026', 'ends_on' => '2027-02-28']);
        $this->assertSame('February 2027', StudentCards::validTill($batch));
        $this->assertSame('December 2026', StudentCards::validTill($this->section));
        $this->assertSame('December 2025', StudentCards::validTill(new StudentGroup(['academic_year' => '2024-2025'])));
    }

    public function test_only_teachers_of_the_section_get_its_cards(): void
    {
        Sanctum::actingAs($this->teacher());
        $this->get($this->admitPath())->assertForbidden();
        $this->get($this->admitPath() . '/roster')->assertForbidden();
        $this->get("/api/student-groups/{$this->section->id}/id-cards")->assertForbidden();

        Sanctum::actingAs($this->classTeacher);
        $this->get($this->admitPath())->assertOk();
        $this->get("/api/student-groups/{$this->section->id}/id-cards")->assertOk();

        $student = User::factory()->create()->assignRole('student');
        Sanctum::actingAs($student);
        $this->get("/api/student-groups/{$this->section->id}/id-cards")->assertForbidden();
    }

    public function test_an_exam_of_another_class_has_no_admit_cards_for_this_section(): void
    {
        $other = TermExam::create(['name' => 'X', 'kind' => 'annual', 'academic_year' => '2026', 'class_level_id' => ClassLevel::where('code', 'C7')->value('id'), 'status' => 'draft']);
        Sanctum::actingAs($this->admin);
        $this->get("/api/term-exams/{$other->id}/groups/{$this->section->id}/admit-cards")->assertNotFound();
    }
}
