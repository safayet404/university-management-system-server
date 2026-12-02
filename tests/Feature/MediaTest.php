<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use App\Support\InstitutionSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Logos and photos are kept in the database (Vercel has no disk) */
class MediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        InstitutionSetup::provision($this->institution);
    }

    private function fetch(string $url)
    {
        return $this->get(parse_url($url, PHP_URL_PATH));
    }

    public function test_a_photo_is_made_small_and_served_by_its_link(): void
    {
        $user = User::factory()->create()->assignRole('student');
        Sanctum::actingAs($user);

        $url = $this->post('/api/auth/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 2000, 1500)], ['Accept' => 'application/json'])
            ->assertOk()->json('avatar_url');
        $this->assertStringContainsString('/api/media/', $url);
        $this->assertStringStartsWith('media:', $user->fresh()->avatar);

        $res = $this->fetch($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        [$w, $h] = getimagesizefromstring($res->getContent());
        $this->assertSame(480, max($w, $h));

        // A new photo replaces the old one
        $this->post('/api/auth/avatar', ['avatar' => UploadedFile::fake()->image('new.png', 300, 300)], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, Media::where('kind', 'avatar')->count());
        $this->fetch($url)->assertNotFound();
    }

    public function test_the_institution_logo_shows_on_the_sign_in_page_and_in_pdfs(): void
    {
        $admin = User::factory()->create()->assignRole('super-admin');
        Sanctum::actingAs($admin);

        $url = $this->post('/api/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png', 900, 300)], ['Accept' => 'application/json'])
            ->assertOk()->json('logo_url');
        $this->fetch($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->getJson('/api/app-config')->assertJsonPath('data.institution.logo_url', $url);

        $this->assertStringStartsWith('data:image/png;base64,', $this->institution->fresh()->logo->dataUri());

        $this->deleteJson('/api/settings/logo')->assertOk();
        $this->getJson('/api/app-config')->assertJsonPath('data.institution.logo_url', null);
        $this->fetch($url)->assertNotFound();
    }

    public function test_only_settings_editors_change_the_logo(): void
    {
        Sanctum::actingAs(User::factory()->create()->assignRole('faculty'));

        $this->post('/api/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_the_platform_admin_can_set_an_institutions_logo(): void
    {
        \App\Support\Institution::set(null);
        Sanctum::actingAs(User::forceCreate(['name' => 'Owner', 'email' => 'o@example.com', 'password' => 'secret123', 'is_platform_admin' => true]));

        $this->post("/api/platform/institutions/{$this->institution->id}/logo", ['logo' => UploadedFile::fake()->image('logo.jpg', 200, 200)], ['Accept' => 'application/json'])
            ->assertOk();
        $this->assertSame($this->institution->id, Media::withoutGlobalScopes()->sole()->institution_id);
    }

    public function test_notice_files_are_not_public(): void
    {
        $media = \App\Support\MediaStore::put('secret', 'notice', 'a.pdf', 'application/pdf');

        $this->get('/api/media/' . $media->token)->assertNotFound();
    }
}
