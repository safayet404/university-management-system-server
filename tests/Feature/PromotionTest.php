<?php

namespace Tests\Feature;

use App\Http\Controllers\PromotionController;
use App\Models\ClassLevel;
use App\Models\ExamMark;
use App\Models\GroupMember;
use App\Models\GroupSubject;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\TermExam;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Database\Seeders\SchoolStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    use RefreshDatabase;

    private ClassLevel $c6;
    private ClassLevel $c7;
    private StudentGroup $a;
    private StudentGroup $b;
    private TermExam $exam;
    /** @var array<string, int> student profile id by "A-1" */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.institution_type' => 'school']);
        $this->seed(RolesPermissionsSeeder::class);
        $this->seed(SchoolStructureSeeder::class);
        Sanctum::actingAs(User::factory()->create()->assignRole('admin'));

        $this->c6 = ClassLevel::where('code', 'C6')->first();
        $this->c7 = ClassLevel::where('code', 'C7')->first();
        $this->a = $this->section($this->c6, 'A', '2026', 3);
        $this->b = $this->section($this->c6, 'B', '2026', 2);

        $this->exam = TermExam::create(['name' => 'Annual 2026', 'kind' => 'annual', 'academic_year' => '2026', 'class_level_id' => $this->c6->id, 'status' => 'published']);
        // Total marks over every Class 6 subject; A-3 fails, B-1 tops the class, A-2 is incomplete
        $this->marks('A-1', 70);
        $this->marks('A-3', 20);
        $this->marks('B-1', 95);
        $this->marks('B-2', 60);
        $this->marks('A-2', 80, skipOne: true);
    }

    private function section(ClassLevel $level, string $name, string $year, int $size = 0, array $extra = []): StudentGroup
    {
        $group = StudentGroup::create(['kind' => 'section', 'name' => $name, 'class_level_id' => $level->id, 'academic_year' => $year] + $extra);
        Subject::where('class_level_id', $level->id)->whereNull('stream')->get()
            ->each(fn ($s) => GroupSubject::create(['student_group_id' => $group->id, 'subject_id' => $s->id]));

        for ($roll = 1; $roll <= $size; $roll++) {
            $profile = StudentProfile::create(['user_id' => User::factory()->create()->id, 'student_id' => "{$name}-{$roll}"]);
            GroupMember::create(['student_group_id' => $group->id, 'student_profile_id' => $profile->id, 'roll_number' => $roll, 'monthly_discount' => $roll === 1 ? 200 : 0]);
            $this->ids["{$name}-{$roll}"] = $profile->id;
        }

        return $group;
    }

    private function marks(string $key, int $each, bool $skipOne = false): void
    {
        $subjects = Subject::where('class_level_id', $this->c6->id)->whereNull('stream')->where('is_optional', false)->get();
        foreach ($subjects as $i => $subject) {
            if ($skipOne && $i === 0) continue;
            ExamMark::create(['term_exam_id' => $this->exam->id, 'student_profile_id' => $this->ids[$key], 'subject_id' => $subject->id, 'marks' => $each]);
        }
    }

    private function preview(array $extra = [])
    {
        return $this->getJson('/api/promotions?' . http_build_query(['class_level_id' => $this->c6->id, 'academic_year' => '2026'] + $extra));
    }

    public function test_next_year_is_worked_out_from_the_academic_year(): void
    {
        $this->assertSame('2027', PromotionController::followingYear('2026'));
        $this->assertSame('2027-28', PromotionController::followingYear('2026-27'));
        $this->assertSame('2100-00', PromotionController::followingYear('2099-99'));
        $this->assertSame('2027/2028', PromotionController::followingYear('2026/2027'));
    }

    public function test_preview_suggests_by_result_and_matches_sections_by_name(): void
    {
        $a7 = $this->section($this->c7, 'A', '2027');
        $b7 = $this->section($this->c7, 'B', '2027');
        $a6 = $this->section($this->c6, 'A', '2027');

        $data = $this->preview()->assertOk()->json('data');

        $this->assertSame('2027', $data['to_year']);
        $this->assertSame('Class 7', $data['next_level']['name']);
        $this->assertSame($this->exam->id, $data['exam']['id']);
        $byId = collect($data['students'])->keyBy('student_id');

        $this->assertSame(['promote', $a7->id], array_values($byId['A-1']['suggestion']));
        $this->assertSame(['retain', $a6->id], array_values($byId['A-3']['suggestion']));
        $this->assertNull($byId['A-2']['suggestion']['action']);            // result incomplete: admin decides
        $this->assertSame(['promote', $b7->id], array_values($byId['B-1']['suggestion']));
        $this->assertSame(1, $byId['B-1']['result']['class_position']);

        // term_exam_id=0: decide without an exam, everyone is suggested for promotion
        $none = collect($this->preview(['term_exam_id' => 0])->json('data.students'))->keyBy('student_id');
        $this->assertSame('promote', $none['A-3']['suggestion']['action']);
        $this->assertNull($none['A-3']['result']);
    }

    public function test_promotion_gives_new_rolls_by_merit_and_keeps_last_year_intact(): void
    {
        $a7 = $this->section($this->c7, 'A', '2027');
        $a6 = $this->section($this->c6, 'A', '2027');

        $this->postJson('/api/promotions', [
            'class_level_id' => $this->c6->id, 'academic_year' => '2026', 'to_year' => '2027', 'term_exam_id' => $this->exam->id,
            'students' => [
                ['student_profile_id' => $this->ids['A-1'], 'action' => 'promote', 'target_group_id' => $a7->id],
                ['student_profile_id' => $this->ids['B-1'], 'action' => 'promote', 'target_group_id' => $a7->id],
                ['student_profile_id' => $this->ids['B-2'], 'action' => 'promote', 'target_group_id' => $a7->id],
                ['student_profile_id' => $this->ids['A-3'], 'action' => 'retain', 'target_group_id' => $a6->id],
                ['student_profile_id' => $this->ids['A-2'], 'action' => 'leave'],
            ],
        ])->assertOk()->assertJsonPath('summary.promote', 3);

        // Class 7 A rolls follow last year's class position: B-1 (95), A-1 (70), B-2 (60)
        $rolls = $a7->members()->orderBy('roll_number')->get()->mapWithKeys(fn ($m) => [$m->roll_number => $m->student->student_id])->all();
        $this->assertSame([1 => 'B-1', 2 => 'A-1', 3 => 'B-2'], $rolls);
        $this->assertEquals(200, $a7->members()->where('student_profile_id', $this->ids['A-1'])->value('monthly_discount'));
        $this->assertSame(1, $a6->members()->where('student_profile_id', $this->ids['A-3'])->value('roll_number'));
        $this->assertSame('dropped', StudentProfile::find($this->ids['A-2'])->academic_status);

        // Last year's section, rolls and results stay as they were
        $this->assertSame(3, $this->a->activeMembers()->count());
        $this->assertSame(1, $this->a->members()->where('student_profile_id', $this->ids['A-1'])->value('roll_number'));
        $this->getJson("/api/term-exams/{$this->exam->id}/groups/{$this->a->id}/results")->assertOk();

        // Running it again is refused for students already placed
        $this->postJson('/api/promotions', [
            'class_level_id' => $this->c6->id, 'academic_year' => '2026', 'to_year' => '2027',
            'students' => [['student_profile_id' => $this->ids['A-1'], 'action' => 'promote', 'target_group_id' => $a7->id]],
        ])->assertJsonValidationErrors('students.0');
        $preview = collect($this->preview()->json('data.students'))->keyBy('student_id');
        $this->assertSame($a7->id, $preview['A-1']['placed_in']['id']);
    }

    public function test_targets_must_be_the_right_class_and_year_and_have_seats(): void
    {
        $a7 = $this->section($this->c7, 'A', '2027', 0, ['capacity' => 1]);
        $old7 = $this->section($this->c7, 'A2', '2026');
        $send = fn (array $students) => $this->postJson('/api/promotions', [
            'class_level_id' => $this->c6->id, 'academic_year' => '2026', 'to_year' => '2027', 'students' => $students,
        ]);

        $send([['student_profile_id' => $this->ids['A-1'], 'action' => 'promote', 'target_group_id' => $old7->id]])->assertJsonValidationErrors('students.0');
        $send([['student_profile_id' => $this->ids['A-1'], 'action' => 'retain', 'target_group_id' => $a7->id]])->assertJsonValidationErrors('students.0');
        $send([['student_profile_id' => $this->ids['A-1'], 'action' => 'promote']])->assertJsonValidationErrors('students.0');
        $send([
            ['student_profile_id' => $this->ids['A-1'], 'action' => 'promote', 'target_group_id' => $a7->id],
            ['student_profile_id' => $this->ids['B-1'], 'action' => 'promote', 'target_group_id' => $a7->id],
        ])->assertJsonValidationErrors('students');
        $this->assertSame(0, $a7->members()->count());
    }

    public function test_the_last_class_graduates(): void
    {
        $c12 = ClassLevel::where('code', 'C12')->first();
        $hsc = $this->section($c12, 'H', '2026', 1);

        $data = $this->getJson('/api/promotions?' . http_build_query(['class_level_id' => $c12->id, 'academic_year' => '2026']))->assertOk()->json('data');
        $this->assertNull($data['next_level']);
        $this->assertSame('graduate', $data['students'][0]['suggestion']['action']);

        $this->postJson('/api/promotions', [
            'class_level_id' => $c12->id, 'academic_year' => '2026', 'to_year' => '2027',
            'students' => [['student_profile_id' => $hsc->members()->value('student_profile_id'), 'action' => 'graduate']],
        ])->assertOk();
        $this->assertSame('graduated', StudentProfile::where('student_id', 'H-1')->value('academic_status'));
    }

    public function test_next_years_sections_can_be_opened_from_this_years(): void
    {
        $old = $this->section($this->c7, 'A', '2026', 0, ['capacity' => 45, 'monthly_fee' => 1200, 'shift' => 'morning']);

        $this->postJson('/api/promotions/sections', ['class_level_id' => $this->c7->id, 'from_year' => '2026', 'to_year' => '2027'])
            ->assertCreated()->assertJsonCount(1, 'data');
        $new = StudentGroup::where('class_level_id', $this->c7->id)->where('academic_year', '2027')->first();
        $this->assertSame(['A', 45, 'morning'], [$new->name, $new->capacity, $new->shift]);
        $this->assertEquals(1200, $new->monthly_fee);
        $this->assertSame($old->groupSubjects()->count(), $new->groupSubjects()->count());

        // Not twice
        $this->postJson('/api/promotions/sections', ['class_level_id' => $this->c7->id, 'from_year' => '2026', 'to_year' => '2027'])->assertJsonValidationErrors('to_year');

        // Class 8 had no sections in 2026, so it mirrors Class 7's
        $this->postJson('/api/promotions/sections', ['class_level_id' => ClassLevel::where('code', 'C8')->value('id'), 'from_year' => '2026', 'to_year' => '2027'])
            ->assertCreated()->assertJsonPath('data.0.name', 'A');
    }

    public function test_teachers_cannot_promote(): void
    {
        Sanctum::actingAs(User::factory()->create()->assignRole('faculty'));
        $this->preview()->assertForbidden();
    }
}
