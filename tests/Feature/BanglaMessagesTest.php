<?php

namespace Tests\Feature;

use App\Http\Middleware\TranslateApiMessages;
use App\Models\User;
use Database\Seeders\RolesPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BanglaMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.institution_type' => 'school']);
        $this->seed(RolesPermissionsSeeder::class);
        Sanctum::actingAs(User::factory()->create()->assignRole('admin'));
    }

    public function test_validation_errors_and_messages_come_in_bangla_when_asked(): void
    {
        $res = $this->postJson('/api/subjects', ['code' => str_repeat('x', 40)], ['Accept-Language' => 'bn'])->assertStatus(422);

        $this->assertSame('তথ্যে সমস্যা আছে।', $res->json('message'));
        $this->assertSame('নাম দিতে হবে।', $res->json('errors.name.0'));
        $this->assertSame('কোড সর্বোচ্চ 30 অক্ষর হতে পারে।', $res->json('errors.code.0'));

        $this->postJson('/api/subjects', ['name' => 'Bangla', 'code' => 'B-1', 'full_marks' => 100, 'pass_marks' => 33], ['Accept-Language' => 'bn-BD,bn;q=0.9'])
            ->assertCreated()->assertJsonPath('message', 'বিষয় যোগ হয়েছে।');
    }

    public function test_english_stays_english(): void
    {
        $this->postJson('/api/subjects', [])->assertStatus(422)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonPath('errors.name.0', 'The name field is required.');
        $this->postJson('/api/subjects', [], ['Accept-Language' => 'en-US'])->assertJsonPath('message', 'Validation failed.');
    }

    public function test_errors_from_other_layers_are_translated_too(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/term-exams', ['Accept-Language' => 'bn'])->assertStatus(401)->assertJsonPath('message', 'আবার লগইন করুন।');
    }

    public function test_messages_with_values_are_matched_by_pattern(): void
    {
        $t = fn ($s) => TranslateApiMessages::translate($s);

        $this->assertSame('12 জন শিক্ষার্থী যোগ হয়েছে (3টি নতুন অ্যাকাউন্ট)।', $t('12 students added (3 new accounts).'));
        $this->assertSame('এই শাখায় আর 2টি আসন খালি আছে।', $t('Only 2 seats are left in this section.'));
        $this->assertSame('ডিসেম্বর 2026 মাসের 5টি ইনভয়েস তৈরি হয়েছে।', $t('5 invoices created for December 2026.'));
        $this->assertSame('3 জনের শ্রেণি উত্তরণ, 2 জন সমাপ্ত।', $t('3 promoted, 2 graduated.'));
        // The more specific rule wins over "must not be greater than :max."
        $this->assertSame('নাম সর্বোচ্চ 100 অক্ষর হতে পারে।', $t('The name field must not be greater than 100 characters.'));
        $this->assertSame('শ্রেণি দিতে হবে।', $t('The class level id field is required.'));
        $this->assertSame('Something new happened.', $t('Something new happened.'));
    }
}
