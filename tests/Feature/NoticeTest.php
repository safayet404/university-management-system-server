<?php

namespace Tests\Feature;

use App\Models\GroupMember;
use App\Models\Notice;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\GuardianAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Notice board: who sees which notice */
class NoticeTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSectionFixture { setUp as sectionSetUp; }

    private User $student;       // roll 1 of the section
    private User $guardian;      // roll 1's guardian
    private User $otherStudent;  // in another section

    protected function setUp(): void
    {
        $this->sectionSetUp();
        foreach ($this->ids as $id) {
            StudentProfile::find($id)->user->assignRole('student');
        }
        $this->student = StudentProfile::find($this->ids[1])->user;
        $this->guardian = GuardianAccounts::forStudent(StudentProfile::find($this->ids[1]))['guardian'];
        $this->guardian->update(['must_change_password' => false]);

        $other = StudentGroup::create(['kind' => 'section', 'name' => 'B', 'class_level_id' => $this->section->class_level_id, 'academic_year' => '2026']);
        $this->otherStudent = User::factory()->create()->assignRole('student');
        $profile = StudentProfile::create(['user_id' => $this->otherStudent->id, 'student_id' => 'B-1']);
        GroupMember::create(['student_group_id' => $other->id, 'student_profile_id' => $profile->id, 'roll_number' => 1, 'status' => 'active']);
    }

    private function postNotice(array $data): array
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson('/api/notices', $data + ['title' => 'Notice', 'audience' => 'all'])->assertCreated()->json('data');
    }

    private function sees(User $user, int $noticeId): bool
    {
        Sanctum::actingAs($user);

        return collect($this->getJson('/api/notices/active')->assertOk()->json('data'))->pluck('id')->contains($noticeId);
    }

    public function test_a_notice_for_everyone_reaches_staff_students_and_guardians(): void
    {
        $id = $this->postNotice(['title' => 'Winter holidays', 'body' => "School is closed\nfrom 20 December."])['id'];

        foreach ([$this->classTeacher, $this->student, $this->guardian, $this->otherStudent] as $user) {
            $this->assertTrue($this->sees($user, $id), "{$user->name} sees it");
        }
    }

    public function test_a_section_notice_reaches_its_students_and_their_guardians_only(): void
    {
        $id = $this->postNotice(['title' => 'Parents meeting', 'audience' => 'some', 'targets' => ['group' => [$this->section->id]]])['id'];

        $this->assertTrue($this->sees($this->student, $id));
        $this->assertTrue($this->sees($this->guardian, $id));
        $this->assertFalse($this->sees($this->otherStudent, $id));
        $this->assertFalse($this->sees($this->classTeacher, $id));

        Sanctum::actingAs($this->admin);
        $this->assertSame(['total' => 4, 'read' => 0], $this->getJson("/api/notices/{$id}")->json('data.reach'));   // 3 students + 1 guardian
    }

    public function test_a_role_notice_reaches_that_role(): void
    {
        $faculty = Role::where('name', 'faculty')->value('id');
        $id = $this->postNotice(['title' => 'Staff meeting', 'audience' => 'some', 'targets' => ['role' => [$faculty]]])['id'];

        $this->assertTrue($this->sees($this->classTeacher, $id));
        $this->assertFalse($this->sees($this->student, $id));

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/notices', ['title' => 'x', 'audience' => 'some', 'targets' => []])->assertUnprocessable()->assertJsonValidationErrors('audience');
    }

    public function test_scheduled_expired_and_switched_off_notices(): void
    {
        $later   = $this->postNotice(['title' => 'Later', 'valid_from' => now()->addDay()->toDateTimeString()])['id'];
        $expired = $this->postNotice(['title' => 'Old', 'valid_from' => now()->subDays(5)->toDateTimeString(), 'valid_until' => now()->subDay()->toDateTimeString()])['id'];
        $off     = $this->postNotice(['title' => 'Off'])['id'];
        $this->postJson("/api/notices/{$off}/active")->assertOk()->assertJsonPath('data.status', 'off');

        $this->assertFalse($this->sees($this->student, $later));
        $this->assertFalse($this->sees($this->student, $expired));
        $this->assertFalse($this->sees($this->student, $off));

        // The old one stays on the Notices page; the others are hidden from readers
        $list = collect($this->getJson('/api/notices')->json('data'))->pluck('id');
        $this->assertTrue($list->contains($expired));
        $this->assertFalse($list->contains($later));
        $this->assertFalse($list->contains($off));
        $this->getJson("/api/notices/{$off}")->assertNotFound();

        // Those who post see all of them
        Sanctum::actingAs($this->admin);
        $statuses = collect($this->getJson('/api/notices?manage=1')->json('data'))->pluck('status', 'id');
        $this->assertSame('scheduled', $statuses[$later]);
        $this->assertSame('expired', $statuses[$expired]);
    }

    public function test_opening_marks_read_and_hiding_removes_it_from_the_bar(): void
    {
        $id = $this->postNotice(['title' => 'Exam fee', 'popup' => true, 'body' => 'Pay by Sunday'])['id'];

        Sanctum::actingAs($this->student);
        $bar = $this->getJson('/api/notices/active')->json('data.0');
        $this->assertFalse($bar['read']);
        $this->assertSame('Pay by Sunday', $bar['body']);   // a pop-up brings its text

        $this->getJson("/api/notices/{$id}")->assertOk()->assertJsonPath('data.read', true);
        $this->assertTrue($this->getJson('/api/notices/active')->json('data.0.read'));

        $this->postJson("/api/notices/{$id}/dismiss")->assertOk();
        $this->assertFalse($this->sees($this->student, $id));
        $this->assertTrue(collect($this->getJson('/api/notices')->json('data'))->pluck('id')->contains($id));

        Sanctum::actingAs($this->admin);
        $this->assertSame(2, $this->getJson('/api/notices?manage=1')->json('data.0.seen_count'));   // the student and the poster
        $this->assertTrue($this->getJson('/api/notices/active')->json('data.0.read'));
    }

    public function test_attachments_are_for_the_notices_readers_only(): void
    {
        $id = $this->postNotice(['title' => 'Routine', 'audience' => 'some', 'targets' => ['group' => [$this->section->id]]])['id'];
        $fileId = $this->post("/api/notices/{$id}/files", ['file' => UploadedFile::fake()->create('routine.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.files.0.id');

        Sanctum::actingAs($this->guardian);
        $this->get("/api/notices/{$id}/files/{$fileId}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Sanctum::actingAs($this->otherStudent);
        $this->get("/api/notices/{$id}/files/{$fileId}")->assertNotFound();

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/notices/{$id}/files/{$fileId}")->assertOk();
        $this->assertSame(0, \App\Models\Media::count());
    }

    public function test_only_notice_managers_post(): void
    {
        Sanctum::actingAs($this->classTeacher);
        $this->postJson('/api/notices', ['title' => 'x', 'audience' => 'all'])->assertForbidden();

        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/notices', ['title' => 'x', 'audience' => 'all'])->assertCreated()->json('data.id');
        $this->deleteJson("/api/notices/{$id}")->assertOk();
        $this->assertSame(0, Notice::count());
    }
}
