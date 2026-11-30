<?php

namespace Tests\Feature;

use App\Models\ClassLevel;
use App\Models\GroupMember;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Database\Seeders\SchoolStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    private StudentGroup $section;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.institution_type' => 'school']);
        $this->seed(RolesPermissionsSeeder::class);
        $this->seed(SchoolStructureSeeder::class);
        Sanctum::actingAs(User::factory()->create()->assignRole('admin'));

        $this->section = $this->makeSection('C9', 'A', ['stream' => 'science']);
    }

    private function makeSection(string $level, string $name, array $extra = []): StudentGroup
    {
        $id = $this->postJson('/api/student-groups', array_merge([
            'kind' => 'section', 'name' => $name, 'class_level_id' => ClassLevel::where('code', $level)->value('id'),
            'academic_year' => '2026', 'shift' => 'morning',
        ], $extra))->assertCreated()->json('data.id');

        return StudentGroup::find($id);
    }

    private function csv(array $lines, string $name = 'students.csv'): UploadedFile
    {
        $text = collect($lines)->map(fn ($l) => collect($l)->map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"')->implode(','))->implode("\n");

        return UploadedFile::fake()->createWithContent($name, $text);
    }

    private function preview(UploadedFile $file, ?StudentGroup $group = null)
    {
        return $this->post('/api/student-groups/' . ($group ?? $this->section)->id . '/import/preview', ['file' => $file], ['Accept' => 'application/json']);
    }

    private function import(array $rows, ?StudentGroup $group = null)
    {
        return $this->postJson('/api/student-groups/' . ($group ?? $this->section)->id . '/import', ['rows' => $rows]);
    }

    public function test_template_downloads_with_the_fourth_subject_column(): void
    {
        $response = $this->get("/api/student-groups/{$this->section->id}/import/template")->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl') . '.xlsx';
        file_put_contents($path, $response->streamedContent() ?: $response->getFile()->getContent());

        $sheets = Excel::toArray(new \stdClass(), $path);
        $this->assertSame('Roll', $sheets[0][0][0]);
        $this->assertContains('4th subject', $sheets[0][0]);
        $this->assertStringContainsString('Higher Mathematics', collect($sheets[1])->flatten()->implode(' '));
    }

    public function test_preview_then_import_creates_accounts_rolls_and_guardian_details(): void
    {
        $file = $this->csv([
            ['Students of Class 9'],                      // a title row above the header is fine
            ['Roll', 'Name', 'Gender', 'Date of birth', "Father's name", 'Guardian phone', 'Guardian email', '4th subject', 'Blood group'],
            ['3', 'Rahim Uddin', 'Male', '05/03/2011', 'Karim Uddin', '1712345678', 'karim@example.com', 'Higher Mathematics', 'b+ve'],
            ['', 'Ayesha Akter', 'F', '2011-07-21', '', '01812345678', '', '', 'O-'],
            ['', '', '', '', '', '', '', '', ''],          // blank lines are skipped
        ]);

        $data = $this->preview($file)->assertOk()->json('data');

        $this->assertSame(['total' => 2, 'new' => 2, 'existing' => 0, 'invalid' => 0], $data['summary']);
        $this->assertSame(3, $data['rows'][0]['data']['roll']);
        $this->assertSame(4, $data['rows'][1]['data']['roll']);   // after the highest roll in the file
        $this->assertSame('01712345678', $data['rows'][0]['data']['guardian_phone']);
        $this->assertSame('2011-03-05', $data['rows'][0]['data']['date_of_birth']);
        $this->assertSame('B+', $data['rows'][0]['data']['blood_group']);
        $this->assertSame(3, $data['rows'][0]['row']);
        $this->assertNull($this->section->members()->first());   // preview writes nothing

        $students = $this->import($data['rows'])->assertOk()->json('students');

        $this->assertCount(2, $students);
        $this->assertSame(['260001', '260002'], array_column($students, 'login'));

        $rahim = User::where('student_id', '260001')->first();
        $this->assertNull($rahim->email);
        $this->assertTrue($rahim->must_change_password);
        $this->assertTrue($rahim->hasRole('student'));
        $this->assertTrue(Hash::check($students[0]['temporary_password'], $rahim->password));
        $this->assertSame('Karim Uddin', $rahim->studentProfile->father_name);
        $this->assertSame('karim@example.com', $rahim->studentProfile->guardian_email);

        $member = GroupMember::where('student_profile_id', $rahim->studentProfile->id)->first();
        $this->assertSame(3, $member->roll_number);
        $this->assertSame('Higher Mathematics', $member->optionalSubject->name);

        // They sign in with the student ID
        $this->postJson('/api/auth/login', ['login' => '260001', 'password' => $students[0]['temporary_password']])->assertOk();
    }

    public function test_problems_are_reported_per_row_and_block_the_import(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        GroupMember::create(['student_group_id' => $this->section->id, 'student_profile_id' => StudentProfile::create([
            'user_id' => User::factory()->create()->id, 'student_id' => 'OLD-1',
        ])->id, 'roll_number' => 1]);

        $rows = $this->preview($this->csv([
            ['Roll', 'Name', 'Email', 'Gender', 'Date of birth', '4th subject', 'Guardian phone'],
            ['1', 'Taken Roll', '', '', '', '', ''],
            ['2', '', 'taken@example.com', 'robot', '31/02/2011', 'Painting', 'call me'],
            ['2', 'Same Roll', '', '', '', '', ''],
        ]))->assertOk()->json('data.rows');

        $this->assertStringContainsString('Roll 1 is already taken', implode(' ', $rows[0]['errors']));
        $errors = implode(' ', $rows[1]['errors']);
        foreach (['Name is required', 'already has an account', 'Gender', 'Date of birth', '4th subject Painting', 'not a phone number'] as $part) {
            $this->assertStringContainsString($part, $errors);
        }
        $this->assertStringContainsString('appears twice', implode(' ', $rows[2]['errors']));

        // Sending the rows anyway is refused and writes nothing
        $this->import($rows)->assertStatus(422)->assertJsonCount(3, 'rows');
        $this->assertFalse(User::where('name', 'Same Roll')->exists());
        $this->assertSame(1, $this->section->members()->count());
    }

    public function test_existing_students_are_only_placed_in_the_group(): void
    {
        $existing = StudentProfile::create(['user_id' => User::factory()->create(['name' => 'Old Student'])->id, 'student_id' => 'C8-0042']);
        $other = $this->makeSection('C9', 'B', ['stream' => 'science']);
        $inB = StudentProfile::create(['user_id' => User::factory()->create(['name' => 'In B'])->id, 'student_id' => 'C9-B-1']);
        GroupMember::create(['student_group_id' => $other->id, 'student_profile_id' => $inB->id, 'roll_number' => 1]);

        $rows = $this->preview($this->csv([
            ['Student ID', 'Name'],
            ['C8-0042', 'ignored name'],
            ['C9-B-1', ''],
        ]))->assertOk()->json('data.rows');

        $this->assertSame('Old Student', $rows[0]['existing']['name']);
        $this->assertSame([], $rows[0]['errors']);
        $this->assertStringContainsString('already in', $rows[1]['errors'][0]);

        $students = $this->import([$rows[0]])->assertOk()->json('students');
        $this->assertTrue($students[0]['existing']);
        $this->assertNull($students[0]['temporary_password']);
        $this->assertSame(1, StudentProfile::where('student_id', 'C8-0042')->count());
        $this->assertTrue($this->section->members()->where('student_profile_id', $existing->id)->exists());
    }

    public function test_generated_ids_and_rolls_continue_across_chunks(): void
    {
        $first = $this->preview($this->csv([['Name'], ['One'], ['Two']]))->json('data.rows');
        $this->import($first)->assertOk();

        $second = $this->preview($this->csv([['Name', 'Student ID'], ['Three', ''], ['Four', 'MY-ID-4']]))->json('data.rows');
        $this->assertSame([3, 4], array_column(array_column($second, 'data'), 'roll'));
        $students = $this->import($second)->assertOk()->json('students');

        $this->assertSame(['260003', 'MY-ID-4'], array_column($students, 'login'));
    }

    public function test_capacity_is_respected(): void
    {
        $this->section->update(['capacity' => 1]);

        $data = $this->preview($this->csv([['Name'], ['One'], ['Two']]))->assertOk()->json('data');
        $this->assertStringContainsString('Only 1 seats', $data['capacity_error']);
        $this->import($data['rows'])->assertStatus(422);
        $this->assertSame(0, $this->section->members()->count());
    }

    public function test_unreadable_or_headerless_files_are_rejected(): void
    {
        $this->preview($this->csv([['Foo', 'Bar'], ['1', '2']]))->assertStatus(422)->assertJsonPath('message', 'No header row with a "Name" column was found. Use the template.');
        $this->preview(UploadedFile::fake()->createWithContent('x.pdf', '%PDF'))->assertStatus(422);
    }

    public function test_only_staff_who_may_create_students_and_manage_classes_can_import(): void
    {
        Sanctum::actingAs(User::factory()->create()->assignRole('faculty'));
        $this->get("/api/student-groups/{$this->section->id}/import/template", ['Accept' => 'application/json'])->assertForbidden();
        $this->import([['row' => 2, 'data' => ['name' => 'X']]])->assertForbidden();
    }

    public function test_school_students_can_be_created_without_email(): void
    {
        $this->postJson('/api/students', ['name' => 'No Mail', 'student_id' => 'NM-1'])->assertCreated();
        $this->assertNull(User::where('student_id', 'NM-1')->value('email'));

        config(['app.institution_type' => 'university']);
        $this->postJson('/api/students', ['name' => 'Uni', 'student_id' => 'U-1', 'department_id' => null])->assertJsonValidationErrors('email');
    }
}
