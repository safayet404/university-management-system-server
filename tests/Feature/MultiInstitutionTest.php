<?php

namespace Tests\Feature;

use App\Models\ClassLevel;
use App\Models\Department;
use App\Models\Institution as InstitutionModel;
use App\Models\Setting;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\Institution;
use App\Support\InstitutionSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * One deployment, many institutions: each sees, changes and signs in to
 * only its own data; the platform admin manages the institutions.
 */
class MultiInstitutionTest extends TestCase
{
    use RefreshDatabase;

    private InstitutionModel $other;
    private User $adminA;
    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        InstitutionSetup::provision($this->institution);
        $this->other = InstitutionModel::create(['name' => 'Green Valley School', 'slug' => 'green-valley', 'type' => 'school']);
        InstitutionSetup::provision($this->other);

        // The same email in both institutions: two different people
        $this->adminA = $this->makeUser($this->institution, 'admin@example.com', 'admin');
        $this->adminB = $this->makeUser($this->other, 'admin@example.com', 'admin');
    }

    private function makeUser(InstitutionModel $institution, string $email, string $role): User
    {
        return Institution::run($institution, fn () => User::factory()->create(['email' => $email, 'status' => 'active'])->assignRole($role));
    }

    private function in(InstitutionModel $institution, callable $callback): mixed
    {
        return Institution::run($institution, $callback);
    }

    public function test_sign_in_uses_the_institution_code(): void
    {
        $this->postJson('/api/auth/login', ['login' => 'admin@example.com', 'password' => 'password', 'institution' => 'green-valley'])
            ->assertOk()
            ->assertJsonPath('user.id', $this->adminB->id)
            ->assertJsonPath('user.institution.slug', 'green-valley')
            ->assertJsonPath('user.institution.type', 'school');

        $this->postJson('/api/auth/login', ['login' => 'admin@example.com', 'password' => 'password', 'institution' => 'TEST'])
            ->assertOk()->assertJsonPath('user.id', $this->adminA->id);

        // Two institutions and no code: the user has to say which
        Institution::set(null);
        $this->postJson('/api/auth/login', ['login' => 'admin@example.com', 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('institution');
        $this->postJson('/api/auth/login', ['login' => 'admin@example.com', 'password' => 'password', 'institution' => 'nowhere'])
            ->assertUnprocessable()->assertJsonPath('errors.institution.0', 'No institution has this code.');
    }

    public function test_app_config_describes_the_institution_named_by_its_code(): void
    {
        $this->getJson('/api/app-config?institution=green-valley')->assertOk()
            ->assertJsonPath('data.name', 'Green Valley School')
            ->assertJsonPath('data.institution_type', 'school')
            ->assertJsonPath('data.needs_institution', false);

        $this->getJson('/api/app-config', ['X-Institution' => 'green-valley'])->assertJsonPath('data.institution.slug', 'green-valley');

        $this->getJson('/api/app-config')->assertOk()
            ->assertJsonPath('data.needs_institution', true)
            ->assertJsonPath('data.name', 'Shikkhaloy');
        $this->getJson('/api/app-config?institution=nowhere')->assertJsonPath('data.unknown_institution', true);
    }

    public function test_lists_and_records_of_another_institution_are_invisible(): void
    {
        $deptB = $this->in($this->other, fn () => Department::create(['name' => 'Science', 'code' => 'SCI']));
        $this->in($this->institution, fn () => Department::create(['name' => 'Arts', 'code' => 'ART']));

        Sanctum::actingAs($this->adminA);
        $this->getJson('/api/departments')->assertOk()->assertJsonMissing(['code' => 'SCI'])->assertJsonFragment(['code' => 'ART']);
        $this->getJson("/api/departments/{$deptB->id}")->assertNotFound();
        $this->putJson("/api/departments/{$deptB->id}", ['name' => 'Taken over'])->assertNotFound();
        $this->deleteJson("/api/departments/{$deptB->id}")->assertNotFound();

        $this->assertSame('Science', $deptB->fresh()->name);
        $this->getJson('/api/users')->assertOk()->assertJsonMissing(['id' => $this->adminB->id]);
    }

    public function test_validation_only_sees_the_own_institution(): void
    {
        $deptB = $this->in($this->other, fn () => Department::create(['name' => 'Science', 'code' => 'SCI']));

        Sanctum::actingAs($this->adminA);

        // Pointing at another institution's record is refused
        $this->postJson('/api/programs', ['department_id' => $deptB->id, 'name' => 'BSc', 'code' => 'BSC', 'degree_type' => 'bachelor'])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');

        // ...and its codes do not block this one
        $this->postJson('/api/departments', ['name' => 'Science', 'code' => 'SCI'])->assertCreated();
        $this->assertSame(2, Department::withoutGlobalScopes()->where('code', 'SCI')->count());
    }

    public function test_new_rows_belong_to_the_signed_in_users_institution(): void
    {
        Sanctum::actingAs($this->adminB);
        $id = $this->postJson('/api/departments', ['name' => 'Science', 'code' => 'SCI'])->assertCreated()->json('data.id');

        $this->assertSame($this->other->id, Department::withoutGlobalScopes()->find($id)->institution_id);
    }

    public function test_each_institution_has_its_own_roles(): void
    {
        Sanctum::actingAs($this->adminA);
        $roles = collect($this->getJson('/api/roles')->assertOk()->json('data'));
        $this->assertSame(1, $roles->where('name', 'admin')->count());

        $staffB = $this->in($this->other, fn () => Role::findByName('staff', 'web'));
        $this->assertFalse($roles->pluck('id')->contains($staffB->id));
        $this->patchJson("/api/roles/{$staffB->id}/permissions", ['permissions' => ['students.delete' => true]])->assertNotFound();

        // Changing a role here leaves the other institution's role alone
        $staffA = Role::where('team_id', $this->institution->id)->where('name', 'staff')->first();
        $this->patchJson("/api/roles/{$staffA->id}/permissions", ['permissions' => ['students.edit' => true]])->assertOk();
        $this->assertTrue($staffA->fresh()->hasPermissionTo('students.edit'));
        $this->assertFalse($staffB->fresh()->hasPermissionTo('students.edit'));

        // A role name may exist in both
        $this->postJson('/api/roles', ['name' => 'teacher'])->assertOk();
        Sanctum::actingAs($this->adminB);
        $this->postJson('/api/roles', ['name' => 'teacher'])->assertOk();
    }

    public function test_permissions_follow_the_role_in_the_users_own_institution(): void
    {
        // A student in one institution is not an admin anywhere else
        $student = $this->makeUser($this->other, 'kid@example.com', 'student');

        Sanctum::actingAs($student);
        $this->getJson('/api/users')->assertForbidden();

        Sanctum::actingAs($this->adminB);
        $this->getJson('/api/users')->assertOk();
    }

    public function test_settings_are_kept_per_institution(): void
    {
        $this->in($this->institution, fn () => Setting::set('university_name', 'First College'));

        $this->assertSame('First College', $this->in($this->institution, fn () => Setting::get('university_name')));
        $this->assertSame('Green Valley School', $this->in($this->other, fn () => Setting::get('university_name')));
    }

    public function test_a_suspended_institution_is_locked_out(): void
    {
        $this->other->update(['status' => 'suspended']);

        Sanctum::actingAs($this->adminB);
        $this->getJson('/api/auth/me')->assertForbidden()->assertJsonPath('code', 'institution_suspended');

        $this->postJson('/api/auth/login', ['login' => 'admin@example.com', 'password' => 'password', 'institution' => 'green-valley'])
            ->assertForbidden()->assertJsonPath('code', 'institution_suspended');
        $this->getJson('/api/app-config?institution=green-valley')
            ->assertJsonPath('data.suspended', true)
            ->assertJsonPath('data.institution.slug', 'green-valley');

        Sanctum::actingAs($this->adminA);
        $this->getJson('/api/auth/me')->assertOk();
    }

    public function test_a_user_without_an_institution_who_is_not_platform_admin_gets_nothing(): void
    {
        $orphan = User::withoutEvents(fn () => User::forceCreate(['name' => 'Orphan', 'email' => 'o@example.com', 'password' => 'password']));

        Sanctum::actingAs($orphan);
        $this->getJson('/api/departments')->assertForbidden();
        $this->getJson('/api/platform/institutions')->assertForbidden();
    }

    // ── Platform admin ─────────────────────────────────────────

    private function platformAdmin(): User
    {
        Institution::set(null);

        return User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secret123', 'is_platform_admin' => true, 'status' => 'active']);
    }

    public function test_platform_admin_signs_in_without_a_code_and_sees_every_institution(): void
    {
        $owner = $this->platformAdmin();
        $this->in($this->other, fn () => StudentProfile::create(['user_id' => $this->adminB->id, 'student_id' => 'S-1']));

        $token = $this->postJson('/api/auth/login', ['login' => 'owner@example.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonPath('user.is_platform_admin', true)
            ->assertJsonPath('user.institution', null)
            ->json('token');
        $this->assertNull($owner->fresh()->institution_id);

        // ...also from a sign-in page that shows an institution
        $this->postJson('/api/auth/login', ['login' => 'owner@example.com', 'password' => 'secret123', 'institution' => 'green-valley'])
            ->assertOk()->assertJsonPath('user.is_platform_admin', true);
        Institution::set(null);

        $list = collect($this->getJson('/api/platform/institutions', ['Authorization' => "Bearer {$token}"])->assertOk()->json('data'));
        $this->assertEqualsCanonicalizing(['test', 'green-valley'], $list->pluck('slug')->all());
        $this->assertSame(1, $list->firstWhere('slug', 'green-valley')['students_count']);

        $this->getJson('/api/platform/overview', ['Authorization' => "Bearer {$token}"])->assertOk()
            ->assertJsonPath('data.institutions', 2)
            ->assertJsonPath('data.by_type.school', 1);
    }

    public function test_platform_admin_cannot_open_institution_pages(): void
    {
        Sanctum::actingAs($this->platformAdmin());

        $this->getJson('/api/departments')->assertForbidden();
        $this->getJson('/api/students')->assertForbidden();
        $this->getJson('/api/auth/me')->assertOk();
    }

    public function test_institution_users_cannot_open_platform_pages(): void
    {
        Sanctum::actingAs($this->in($this->institution, fn () => User::factory()->create()->assignRole('super-admin')));

        $this->getJson('/api/platform/institutions')->assertForbidden();
        $this->postJson('/api/platform/institutions', [])->assertForbidden();
    }

    public function test_platform_admin_opens_a_ready_to_use_institution(): void
    {
        Sanctum::actingAs($this->platformAdmin());

        $res = $this->postJson('/api/platform/institutions', [
            'name' => 'Sunrise Coaching', 'slug' => 'sunrise', 'type' => 'coaching',
            'admin_name' => 'Rahim', 'admin_email' => 'rahim@example.com',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'coaching')
            ->assertJsonPath('credentials.institution', 'sunrise')
            ->assertJsonPath('credentials.login', 'rahim@example.com');

        $sunrise = InstitutionModel::where('slug', 'sunrise')->firstOrFail();
        $this->in($sunrise, function () {
            $this->assertSame(15, ClassLevel::count());
            $this->assertSame('Sunrise Coaching', Setting::get('university_name'));
            $this->assertTrue(Role::findByName('student', 'web')->hasPermissionTo('grades.own'));
        });

        // The first admin signs in with the temporary password and must change it
        $this->postJson('/api/auth/login', ['login' => 'rahim@example.com', 'password' => $res->json('credentials.temporary_password'), 'institution' => 'sunrise'])
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true)
            ->assertJsonPath('user.roles.0', 'super-admin');

        // Codes are unique and well-formed
        $this->postJson('/api/platform/institutions', ['name' => 'X', 'slug' => 'sunrise', 'type' => 'school', 'admin_name' => 'A', 'admin_email' => 'a@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson('/api/platform/institutions', ['name' => 'X', 'slug' => 'Bad Code!', 'type' => 'school', 'admin_name' => 'A', 'admin_email' => 'a@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    public function test_platform_admin_edits_and_suspends_but_cannot_change_the_type(): void
    {
        Sanctum::actingAs($this->platformAdmin());

        $this->putJson("/api/platform/institutions/{$this->other->id}", ['type' => 'university'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');

        $this->putJson("/api/platform/institutions/{$this->other->id}", ['name' => 'Green Valley High School', 'status' => 'suspended'])
            ->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame('Green Valley High School', $this->other->fresh()->name);
        $this->assertSame('school', $this->other->fresh()->type);
    }

    public function test_platform_admin_resets_a_locked_out_institution_admin(): void
    {
        Sanctum::actingAs($this->platformAdmin());

        $admins = $this->getJson("/api/platform/institutions/{$this->other->id}")->assertOk()->json('data.admins');
        $this->assertSame([$this->adminB->id], array_column($admins, 'id'));

        $password = $this->postJson("/api/platform/institutions/{$this->other->id}/admin-password", ['user_id' => $this->adminB->id])
            ->assertOk()->json('credentials.temporary_password');

        $this->assertTrue($this->adminB->fresh()->must_change_password);
        $this->postJson('/api/auth/login', ['login' => 'admin@example.com', 'password' => $password, 'institution' => 'green-valley'])->assertOk();

        // Only that institution's admins
        $this->postJson("/api/platform/institutions/{$this->other->id}/admin-password", ['user_id' => $this->adminA->id])->assertNotFound();
    }
}
