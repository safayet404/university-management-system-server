<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\ClassLevel;
use App\Models\User;
use App\Support\Institution;
use App\Support\InstitutionSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Parents apply from the institution's public link */
class OnlineAdmissionTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useInstitutionType('school');
        InstitutionSetup::provision($this->institution);
        $this->officer = User::factory()->create()->assignRole('admin');
    }

    private function open(bool $open = true): void
    {
        Sanctum::actingAs($this->officer);
        $this->putJson('/api/admissions/online-form', ['open' => $open, 'note' => 'Admission test on 5 January.'])->assertOk();
        Institution::set(null);
        $this->app['auth']->forgetGuards();
    }

    private function application(array $extra = []): array
    {
        return $extra + [
            'institution' => 'test', 'first_name' => 'Rafi', 'last_name' => 'Hasan', 'gender' => 'male',
            'date_of_birth' => '2015-03-01', 'present_address' => 'Mirpur, Dhaka', 'father_name' => 'Karim Hasan',
            'mother_name' => 'Ayesha Begum', 'guardian_phone' => '01712-345678',
            'class_level_id' => ClassLevel::where('code', 'C6')->value('id'),
        ];
    }

    public function test_the_form_is_closed_until_the_school_opens_it(): void
    {
        $this->getJson('/api/public/admission-form?institution=test')->assertOk()->assertJsonPath('data.open', false);
        $this->postJson('/api/public/admissions', $this->application())->assertUnprocessable();

        $this->open();
        $form = $this->getJson('/api/public/admission-form?institution=test')->assertOk()
            ->assertJsonPath('data.open', true)
            ->assertJsonPath('data.note', 'Admission test on 5 January.')
            ->json('data');
        $this->assertCount(15, $form['options']['class_levels']);
    }

    public function test_a_parent_applies_and_the_office_sees_it(): void
    {
        $this->open();
        $number = $this->postJson('/api/public/admissions', $this->application())->assertCreated()->json('data.application_number');

        $admission = Admission::withoutGlobalScopes()->where('application_number', $number)->sole();
        $this->assertSame('online', $admission->source);
        $this->assertSame('01712345678', $admission->guardian_phone);
        $this->assertSame($this->institution->id, $admission->institution_id);
        $this->assertNull($admission->email);

        // Status check with the number and the phone, in any form
        $this->getJson("/api/public/admissions/status?institution=test&application_number={$number}&phone=+8801712345678")
            ->assertOk()->assertJsonPath('data.status', 'applied')->assertJsonPath('data.class_level', 'Class 6');
        $this->getJson("/api/public/admissions/status?institution=test&application_number={$number}&phone=01800000000")->assertNotFound();

        Institution::set($this->institution);
        Sanctum::actingAs($this->officer);
        $this->getJson('/api/admissions?source=online')->assertOk()->assertJsonPath('data.0.class_level.name', 'Class 6');
    }

    public function test_an_accepted_school_applicant_without_email_becomes_a_student(): void
    {
        $this->open();
        $number = $this->postJson('/api/public/admissions', $this->application())->json('data.application_number');
        // Another student without email must not block this one
        Institution::run($this->institution, fn () => User::factory()->create(['email' => null]));

        Institution::set($this->institution);
        Sanctum::actingAs($this->officer);
        $id = Admission::where('application_number', $number)->value('id');
        $this->patchJson("/api/admissions/{$id}/accept")->assertOk();
        $this->postJson("/api/admissions/{$id}/enroll")->assertOk()->assertJsonPath('credentials.email', null);
    }

    public function test_bad_phones_bots_and_unknown_institutions_are_refused(): void
    {
        $this->open();
        $this->postJson('/api/public/admissions', $this->application(['guardian_phone' => '12345']))->assertUnprocessable()->assertJsonValidationErrors('guardian_phone');
        $this->postJson('/api/public/admissions', $this->application(['website' => 'http://spam.example']))->assertUnprocessable();
        $this->postJson('/api/public/admissions', $this->application(['institution' => 'nowhere']))->assertNotFound();
        $this->assertSame(0, Admission::withoutGlobalScopes()->count());
    }
}
