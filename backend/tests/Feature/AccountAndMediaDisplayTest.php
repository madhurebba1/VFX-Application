<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountAndMediaDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_profile_image_loads_and_private_image_stays_protected(): void
    {
        Storage::fake('wasabi');
        $owner = User::factory()->create();
        ProviderProfile::query()->create([
            'user_id' => $owner->id,
            'slug' => 'image-owner',
            'title' => 'Compositor',
        ]);

        $public = $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'profile_image',
            'file' => UploadedFile::fake()->image('avatar.jpg', 40, 40),
        ], ['Accept' => 'application/json'])->assertCreated();

        $private = $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'project_reference',
            'file' => UploadedFile::fake()->image('secret.jpg', 40, 40),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/providers/image-owner')
            ->assertOk()
            ->assertJsonPath('data.avatar_url', rtrim((string) config('app.url'), '/').'/api/v1/media/'.$public->json('data.id').'/access');

        $this->get('/api/v1/media/'.$public->json('data.id').'/access')->assertOk();
        $this->get('/api/v1/media/'.$private->json('data.id').'/access')->assertForbidden();
        $this->getJson('/api/v1/providers/image-owner')->assertJsonMissingPath('data.path');
    }

    public function test_account_settings_update_password_and_reject_other_users(): void
    {
        $user = User::factory()->create([
            'email' => 'settings@example.com',
            'password' => 'password123',
        ]);
        $other = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/users/me', [
            'name' => 'Updated Name',
            'location' => 'Chennai',
            'account_type' => 'admin',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.account_type', 'freelancer');

        $this->actingAs($user)->putJson('/api/v1/users/me/password', [
            'current_password' => 'wrong-password',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])->assertStatus(422);

        $this->actingAs($user)->putJson('/api/v1/users/me/password', [
            'current_password' => 'password123',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])->assertOk();

        $this->assertTrue(Hash::check('newpassword1', $user->fresh()->password));

        $kept = $user->createToken('kept')->plainTextToken;
        $revoked = $user->createToken('revoked')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$kept)
            ->putJson('/api/v1/users/me/password', [
                'current_password' => 'newpassword1',
                'password' => 'newerpass1',
                'password_confirmation' => 'newerpass1',
            ])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$kept)->getJson('/api/v1/users/me')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$revoked)->getJson('/api/v1/users/me')->assertUnauthorized();

        $this->actingAs($user)->getJson('/api/v1/users/'.$other->id)->assertForbidden();
        $this->actingAs($user)->putJson('/api/v1/users/me', [
            'email' => 'changed@example.com',
        ])->assertStatus(422);
    }

    public function test_unverified_user_can_open_account_settings_but_cannot_post(): void
    {
        $user = User::factory()->unverified()->studio()->create();

        $this->actingAs($user)->getJson('/api/v1/users/me')
            ->assertOk()
            ->assertJsonPath('data.email_verified', false);

        $this->actingAs($user)->postJson('/api/v1/projects', [
            'title' => 'Blocked',
        ])->assertForbidden();
    }
}
