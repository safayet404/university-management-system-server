<?php

namespace Tests\Feature;

use App\Models\GroupMember;
use App\Models\GuardianStudent;
use App\Models\Institution as InstitutionModel;
use App\Models\StudentGroup;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\Institution;
use App\Support\InstitutionSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Guardians sign in with their mobile number and see each of their children's portal */
class GuardianAccountTest extends TestCase
{
    use RefreshDatabase, SchoolSectionFixture;

    /** Rolls 1 and 2 are siblings (same guardian number, written differently); roll 3 has no number */
    private function prepareGuardians(): void
    {
        StudentProfile::find($this->ids[1])->update(['guardian_name' => 'Abdul Karim', 'guardian_relation' => 'Father', 'guardian_phone' => '01711-222333']);
        StudentProfile::find($this->ids[2])->update(['guardian_name' => 'Abdul Karim', 'guardian_relation' => 'Father', 'guardian_phone' => '+8801711222333']);
        StudentProfile::find($this->ids[3])->update(['guardian_phone' => null]);
    }

    private function makeLogins(): array
    {
        $this->prepareGuardians();
        Sanctum::actingAs($this->admin);

        return $this->postJson("/api/student-groups/{$this->section->id}/guardians")->assertOk()->json();
    }

    private function signIn(string $login, string $password): array
    {
        return $this->postJson('/api/auth/login', ['login' => $login, 'password' => $password])->assertOk()->json();
    }

    public function test_siblings_share_one_guardian_login(): void
    {
        $res = $this->makeLogins();

        $this->assertSame(1, $res['count']);
        $this->assertSame('01711222333', $res['credentials'][0]['login']);
        $this->assertSame(['Student 1', 'Student 2'], $res['credentials'][0]['children']);

        $guardian = User::where('phone', '01711222333')->sole();
        $this->assertTrue($guardian->hasRole('guardian'));
        $this->assertTrue($guardian->must_change_password);
        $this->assertSame(2, GuardianStudent::where('guardian_user_id', $guardian->id)->count());

        $rows = collect($res['data'])->keyBy('roll_number');
        $this->assertSame($guardian->id, $rows[1]['account']['id']);
        $this->assertSame($guardian->id, $rows[2]['account']['id']);
        $this->assertNull($rows[3]['account']);

        // Running it again makes nothing new
        $this->postJson("/api/student-groups/{$this->section->id}/guardians")->assertOk()->assertJsonPath('count', 0);
        $this->assertSame(1, User::role('guardian')->count());
    }

    public function test_guardian_signs_in_with_the_mobile_number_in_any_form(): void
    {
        $password = $this->makeLogins()['credentials'][0]['temporary_password'];

        $user = $this->signIn('+880 1711-222333', $password)['user'];
        $this->assertSame(['guardian'], $user['roles']);
        $this->assertTrue($user['must_change_password']);
        $this->assertSame(['Student 1', 'Student 2'], array_column($user['children'], 'name'));
        $this->assertStringEndsWith('6 – A', $user['children'][0]['group']);

        $this->postJson('/api/auth/login', ['login' => '01711222333', 'password' => 'wrong-password1'])->assertUnprocessable();
    }

    public function test_guardian_sees_the_chosen_childs_portal_only(): void
    {
        $this->makeLogins();
        $guardian = User::where('phone', '01711222333')->sole();
        $guardian->update(['must_change_password' => false]);
        Sanctum::actingAs($guardian);
        $outsider = StudentProfile::create(['user_id' => User::factory()->create()->id, 'student_id' => 'X-1']);

        // The first child unless another is chosen
        $this->getJson('/api/me/student/class')->assertOk();
        $first  = $this->getJson('/api/me/student/overview-school')->assertOk()->json('data');
        $second = $this->getJson('/api/me/student/overview-school', ['X-Student' => $this->ids[2]])->assertOk()->json('data');
        $this->assertNotEquals($first, $second);

        $this->getJson('/api/me/student/overview-school', ['X-Student' => $outsider->id])->assertNotFound();
        $this->getJson('/api/me/student/overview-school?student=' . $this->ids[3])->assertNotFound();

        // Pages that take a student id: own children only
        $this->getJson("/api/fees/student/{$this->ids[2]}")->assertOk();
        $this->getJson("/api/fees/student/{$this->ids[3]}")->assertForbidden();

        // Nothing of the staff side
        $this->getJson('/api/students')->assertForbidden();
        $this->getJson("/api/student-groups/{$this->section->id}/guardians")->assertForbidden();
    }

    public function test_school_can_give_a_guardian_a_new_temporary_password(): void
    {
        $old      = $this->makeLogins()['credentials'][0]['temporary_password'];
        $guardian = User::where('phone', '01711222333')->sole();

        $new = $this->postJson("/api/student-groups/{$this->section->id}/guardians/{$guardian->id}/password")
            ->assertOk()->json('credentials.temporary_password');

        $this->assertNotSame($old, $new);
        $this->signIn('01711222333', $new);

        // Only guardians of this section's students
        Sanctum::actingAs($this->admin);
        $other = StudentGroup::create(['kind' => 'section', 'name' => 'B', 'class_level_id' => $this->section->class_level_id, 'academic_year' => '2026']);
        $this->postJson("/api/student-groups/{$other->id}/guardians/{$guardian->id}/password")->assertNotFound();
    }

    public function test_wrong_numbers_are_reported_not_turned_into_logins(): void
    {
        StudentProfile::find($this->ids[1])->update(['guardian_phone' => '12345']);
        Sanctum::actingAs($this->admin);

        $rows = collect($this->getJson("/api/student-groups/{$this->section->id}/guardians")->assertOk()->json('data'))->keyBy('roll_number');
        $this->assertFalse($rows[1]['phone_ok']);
        $this->assertTrue($rows[2]['phone_ok']);

        $this->postJson("/api/student-groups/{$this->section->id}/guardians")->assertOk()->assertJsonPath('count', 2);
        $this->assertFalse(User::where('phone', '12345')->exists());
    }

    public function test_guardian_logins_stay_inside_their_institution(): void
    {
        $password = $this->makeLogins()['credentials'][0]['temporary_password'];

        $other = InstitutionModel::create(['name' => 'Other School', 'slug' => 'other', 'type' => 'school']);
        InstitutionSetup::provision($other);
        Institution::set(null);

        $this->postJson('/api/auth/login', ['login' => '01711222333', 'password' => $password, 'institution' => 'other'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['login' => '01711222333', 'password' => $password, 'institution' => 'test'])->assertOk();
    }

    public function test_older_institutions_get_the_guardian_role_when_first_needed(): void
    {
        \Spatie\Permission\Models\Role::where('name', 'guardian')->delete();

        $this->makeLogins();
        $this->assertTrue(User::where('phone', '01711222333')->sole()->can('grades.own'));
    }

    public function test_removed_child_is_no_longer_visible(): void
    {
        $this->makeLogins();
        $guardian = User::where('phone', '01711222333')->sole();
        GroupMember::where('student_profile_id', $this->ids[2])->delete();
        StudentProfile::find($this->ids[2])->delete();
        $guardian->update(['must_change_password' => false]);

        Sanctum::actingAs($guardian);
        $this->getJson('/api/me/student/overview-school', ['X-Student' => $this->ids[2]])->assertNotFound();
    }
}
