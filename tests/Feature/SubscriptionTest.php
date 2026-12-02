<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Institution;
use App\Support\InstitutionSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** What institutions pay the platform, reminders, and the lock after the grace days */
class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00');
        InstitutionSetup::provision($this->institution);
        $this->admin = User::factory()->create()->assignRole('admin');
        Institution::set(null);
        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secret123', 'is_platform_admin' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pay(array $data)
    {
        Sanctum::actingAs($this->owner);

        return $this->postJson("/api/platform/institutions/{$this->institution->id}/payments", $data + ['amount' => 3000, 'months' => 1, 'paid_on' => '2026-12-10']);
    }

    public function test_payments_extend_the_paid_date_without_gaps(): void
    {
        $this->institution->update(['paid_until' => '2026-12-31', 'monthly_fee' => 1500, 'plan' => 'School']);

        // Paid early: the months follow on from the paid date
        $this->pay(['months' => 2, 'amount' => 3000])->assertCreated()
            ->assertJsonPath('data.period_from', '2027-01-01')
            ->assertJsonPath('data.period_to', '2027-02-28')
            ->assertJsonPath('institution.subscription.paid_until', '2027-02-28');

        // Long lapsed: a new payment starts on the day it is paid
        $this->institution->update(['paid_until' => '2026-10-31']);
        $this->pay(['months' => 1])->assertJsonPath('data.period_from', '2026-12-10')->assertJsonPath('data.period_to', '2027-01-09');

        // Undo the latest one only
        $payments = $this->getJson("/api/platform/institutions/{$this->institution->id}/payments")->assertOk()->json('data');
        $this->assertCount(2, $payments);
        $this->deleteJson("/api/platform/institutions/{$this->institution->id}/payments/{$payments[1]['id']}")->assertUnprocessable();
        $this->deleteJson("/api/platform/institutions/{$this->institution->id}/payments/{$payments[0]['id']}")->assertOk()
            ->assertJsonPath('institution.subscription.paid_until', '2026-12-09');
    }

    public function test_admins_are_reminded_and_the_institution_locks_after_the_grace_days(): void
    {
        $this->institution->update(['paid_until' => '2026-12-14']);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.subscription.state', 'due_soon');

        Carbon::setTestNow('2026-12-20');
        $this->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('user.subscription.state', 'grace')
            ->assertJsonPath('user.subscription.locks_on', '2026-12-21');

        Carbon::setTestNow('2026-12-22');
        $this->getJson('/api/auth/me')->assertForbidden()->assertJsonPath('code', 'institution_suspended')
            ->assertJsonPath('message', "This institution's subscription has ended. Please contact the platform team to renew it.");

        // Paying opens it again at once
        $this->pay(['paid_on' => '2026-12-22'])->assertCreated();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.subscription.state', 'ok');
    }

    public function test_without_auto_suspend_or_billing_nothing_locks(): void
    {
        $this->institution->update(['paid_until' => '2026-01-31', 'auto_suspend' => false]);
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.subscription.state', 'expired');

        $this->institution->update(['paid_until' => null, 'auto_suspend' => true]);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.subscription.state', 'none');
    }

    public function test_only_admins_see_the_subscription(): void
    {
        $this->institution->update(['paid_until' => '2026-12-14']);
        Sanctum::actingAs(Institution::run($this->institution, fn () => User::factory()->create()->assignRole('faculty')));

        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.subscription', null);
    }

    public function test_the_platform_sees_who_to_follow_up(): void
    {
        $this->institution->update(['paid_until' => '2026-12-05', 'plan' => 'Basic']);
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/platform/overview')->assertJsonPath('data.grace', 1)->assertJsonPath('data.due_soon', 0);
        $this->assertCount(1, $this->getJson('/api/platform/institutions?billing=grace')->json('data'));
        $this->assertCount(0, $this->getJson('/api/platform/institutions?billing=expired')->json('data'));

        $this->putJson("/api/platform/institutions/{$this->institution->id}", ['plan' => 'Premium', 'monthly_fee' => 2500, 'auto_suspend' => false])
            ->assertOk()->assertJsonPath('data.subscription.plan', 'Premium')->assertJsonPath('data.subscription.monthly_fee', 2500);
    }
}
