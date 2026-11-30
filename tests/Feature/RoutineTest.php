<?php

namespace Tests\Feature;

use App\Models\ClassLevel;
use App\Models\ClassPeriod;
use App\Models\FacultyProfile;
use App\Models\GroupMember;
use App\Models\GroupSubject;
use App\Models\RoutineSlot;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Database\Seeders\SchoolStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoutineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private StudentGroup $a;
    private StudentGroup $b;
    private User $teacher;
    private Subject $bangla;
    private Subject $math;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.institution_type' => 'school']);
        $this->seed(RolesPermissionsSeeder::class);
        $this->seed(SchoolStructureSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        Sanctum::actingAs($this->admin);

        $this->teacher = User::factory()->create()->assignRole('faculty');
        FacultyProfile::create(['user_id' => $this->teacher->id, 'employee_id' => 'T-1', 'designation' => 'Teacher']);

        $c6 = ClassLevel::where('code', 'C6')->first();
        $this->bangla = Subject::where('class_level_id', $c6->id)->where('name', 'like', 'Bangla%')->first();
        $this->math = Subject::where('class_level_id', $c6->id)->where('name', 'like', 'Math%')->first();
        $this->a = $this->section($c6, 'A', 'morning');
        $this->b = $this->section($c6, 'B', 'morning');

        $this->putJson('/api/class-periods', ['days' => ['sunday', 'monday', 'saturday'], 'periods' => [
            ['name' => '1st period', 'start_time' => '08:00', 'end_time' => '08:40'],
            ['name' => 'Tiffin', 'start_time' => '08:40', 'end_time' => '09:00', 'is_break' => true],
            ['name' => '2nd period', 'start_time' => '09:00', 'end_time' => '09:40'],
            ['name' => 'Day 1st', 'shift' => 'day', 'start_time' => '12:30', 'end_time' => '13:10'],
        ]])->assertOk();
    }

    private function section(ClassLevel $level, string $name, string $shift, string $year = '2026'): StudentGroup
    {
        $group = StudentGroup::create(['kind' => 'section', 'name' => $name, 'class_level_id' => $level->id, 'academic_year' => $year, 'shift' => $shift]);
        foreach ([$this->bangla, $this->math] as $subject) {
            GroupSubject::create(['student_group_id' => $group->id, 'subject_id' => $subject->id, 'faculty_profile_id' => $this->teacher->facultyProfile->id]);
        }

        return $group;
    }

    private function period(string $name): int
    {
        return ClassPeriod::where('name', $name)->value('id');
    }

    private function slot(string $day, string $period, ?Subject $subject = null, ?string $room = null): array
    {
        return ['day' => $day, 'class_period_id' => $this->period($period), 'subject_id' => ($subject ?? $this->bangla)->id,
            'faculty_profile_id' => $this->teacher->facultyProfile->id, 'room' => $room];
    }

    public function test_bell_schedule_keeps_days_in_week_order_and_rejects_overlaps(): void
    {
        $data = $this->getJson('/api/class-periods')->assertOk()->json('data');
        $this->assertSame(['saturday', 'sunday', 'monday'], $data['days']);
        $this->assertSame(['08:00', '08:40'], [$data['periods'][0]['start_time'], $data['periods'][0]['end_time']]);

        $this->putJson('/api/class-periods', ['days' => ['sunday'], 'periods' => [
            ['name' => 'One', 'start_time' => '08:00', 'end_time' => '08:45'],
            ['name' => 'Two', 'start_time' => '08:40', 'end_time' => '09:20'],
        ]])->assertJsonValidationErrors('periods.1.start_time');

        $this->putJson('/api/class-periods', ['days' => ['sunday'], 'periods' => [
            ['name' => 'Backwards', 'start_time' => '09:00', 'end_time' => '08:00'],
        ]])->assertJsonValidationErrors('periods.0.end_time');
    }

    public function test_a_section_routine_is_saved_and_shows_only_its_shifts_periods(): void
    {
        $this->putJson("/api/student-groups/{$this->a->id}/routine", ['slots' => [
            $this->slot('sunday', '1st period', room: '101'),
            $this->slot('sunday', '2nd period', $this->math),
            ['day' => 'monday', 'class_period_id' => $this->period('2nd period')],   // empty cell is dropped
        ]])->assertOk();

        $data = $this->getJson("/api/student-groups/{$this->a->id}/routine")->assertOk()->json('data');
        $this->assertSame(['1st period', 'Tiffin', '2nd period'], array_column($data['periods'], 'name'));
        $this->assertCount(2, $data['slots']);
        $this->assertSame('101', collect($data['slots'])->firstWhere('class_period_id', $this->period('1st period'))['room']);
        $this->assertCount(2, $data['subjects']);
    }

    public function test_cells_must_fit_the_schedule_and_the_section(): void
    {
        $url = "/api/student-groups/{$this->a->id}/routine";
        $this->putJson($url, ['slots' => [$this->slot('friday', '1st period')]])->assertJsonValidationErrors('slots.0.day');
        $this->putJson($url, ['slots' => [$this->slot('sunday', 'Tiffin')]])->assertJsonValidationErrors('slots.0.class_period_id');
        $this->putJson($url, ['slots' => [$this->slot('sunday', 'Day 1st')]])->assertJsonValidationErrors('slots.0.class_period_id');
        $english = Subject::where('name', 'like', 'English%')->first();
        $this->putJson($url, ['slots' => [$this->slot('sunday', '1st period', $english)]])->assertJsonValidationErrors('slots.0.subject_id');
        $this->putJson($url, ['slots' => [$this->slot('sunday', '1st period'), $this->slot('sunday', '1st period', $this->math)]])->assertJsonValidationErrors('slots');
    }

    public function test_a_teacher_or_room_cannot_be_in_two_sections_at_once(): void
    {
        $this->putJson("/api/student-groups/{$this->a->id}/routine", ['slots' => [$this->slot('sunday', '1st period', room: 'Lab')]])->assertOk();

        $this->putJson("/api/student-groups/{$this->b->id}/routine", ['slots' => [$this->slot('sunday', '1st period')]])
            ->assertJsonValidationErrors(['slots.0.faculty_profile_id' => 'already teaches Class 6 – A (Morning) on Sunday 08:00–08:40.']);

        $free = ['day' => 'sunday', 'class_period_id' => $this->period('1st period'), 'subject_id' => $this->math->id, 'room' => 'lab'];
        $this->putJson("/api/student-groups/{$this->b->id}/routine", ['slots' => [$free]])->assertJsonValidationErrors('slots.0.room');

        // Another day, or last year's section, is fine
        $this->putJson("/api/student-groups/{$this->b->id}/routine", ['slots' => [$this->slot('monday', '1st period', room: 'Lab')]])->assertOk();
        $old = $this->section(ClassLevel::where('code', 'C7')->first(), 'A', 'morning', '2025');
        $this->putJson("/api/student-groups/{$old->id}/routine", ['slots' => [$this->slot('sunday', '1st period', room: 'Lab')]])->assertOk();
    }

    public function test_teacher_and_student_see_their_routines(): void
    {
        $this->putJson("/api/student-groups/{$this->a->id}/routine", ['slots' => [$this->slot('sunday', '2nd period'), $this->slot('saturday', '1st period', $this->math)]])->assertOk();
        $this->putJson("/api/student-groups/{$this->b->id}/routine", ['slots' => [$this->slot('sunday', '1st period')]])->assertOk();

        $fid = $this->teacher->facultyProfile->id;
        $admin = $this->getJson("/api/routines/teachers/{$fid}")->assertOk()->json('data');
        $this->assertSame('2026', $admin['academic_year']);

        Sanctum::actingAs($this->teacher);
        $mine = $this->getJson('/api/me/teaching-routine')->assertOk()->json('data');
        // Week order (Saturday first), then time
        $this->assertSame([['saturday', '08:00', 'Class 6 – A (Morning)'], ['sunday', '08:00', 'Class 6 – B (Morning)'], ['sunday', '09:00', 'Class 6 – A (Morning)']],
            collect($mine['slots'])->map(fn ($s) => [$s['day'], $s['period']['start_time'], $s['group']['display_name']])->all());
        $this->getJson("/api/routines/teachers/{$fid}")->assertForbidden();
        $this->putJson("/api/student-groups/{$this->a->id}/routine", ['slots' => []])->assertForbidden();

        $student = User::factory()->create()->assignRole('student');
        $profile = StudentProfile::create(['user_id' => $student->id, 'student_id' => 'S-1']);
        GroupMember::create(['student_group_id' => $this->a->id, 'student_profile_id' => $profile->id, 'roll_number' => 1]);
        Sanctum::actingAs($student);
        $routine = $this->getJson('/api/me/student/routine')->assertOk()->json('data');
        $this->assertCount(1, $routine);
        $this->assertCount(2, $routine[0]['slots']);
    }

    public function test_removing_a_period_or_a_day_clears_those_cells(): void
    {
        $this->putJson("/api/student-groups/{$this->a->id}/routine", ['slots' => [$this->slot('sunday', '1st period'), $this->slot('monday', '2nd period')]])->assertOk();
        $periods = $this->getJson('/api/class-periods')->json('data.periods');
        $keep = collect($periods)->reject(fn ($p) => $p['name'] === '1st period')->map(fn ($p) => $p + ['is_break' => $p['is_break']])->values()->all();

        $this->putJson('/api/class-periods', ['days' => ['sunday', 'saturday'], 'periods' => $keep])->assertOk();

        $this->assertSame(0, RoutineSlot::count());
        $this->assertSame(['saturday', 'sunday'], $this->getJson('/api/class-periods')->json('data.days'));
    }
}
