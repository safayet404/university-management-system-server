<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploads_work_without_a_writable_disk(): void
    {
        // Photos go to the database, so a read-only host (Vercel) takes them too
        config(['app.avatar_uploads' => false]);
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/auth/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 100, 100)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('avatar_url', fn ($url) => str_contains($url, '/api/media/'));
    }

    /** Photos from before the database store, on a server that has the old disk files or not */
    public function test_generated_avatar_is_used_when_uploads_are_disabled(): void
    {
        $user = User::factory()->create(['name' => 'Ada Lovelace', 'avatar' => 'avatars/old.png']);

        $this->assertStringContainsString('storage/avatars/old.png', $user->avatar_url);

        config(['app.avatar_uploads' => false]);
        $this->assertStringStartsWith('https://ui-avatars.com/api/?name=Ada+Lovelace', $user->avatar_url);
    }
}
