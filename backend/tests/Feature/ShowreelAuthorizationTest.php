<?php

namespace Tests\Feature;

use App\Enums\OrganizationType;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\ProviderProfile;
use App\Models\StudioProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowreelAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private string $signingSecret = 'bunny-signing-secret';

    private string $apiKey = 'bunny-api-key-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'marketplace.bunny.api_key' => $this->apiKey,
            'marketplace.bunny.library_id' => 'library-1',
            'marketplace.bunny.token_key' => $this->signingSecret,
        ]);
    }

    public function test_playback_follows_ownership_and_profile_visibility(): void
    {
        $owner = User::factory()->create(['can_provide_services' => true]);
        $viewer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $privateOwner = User::factory()->create(['can_provide_services' => false]);

        ProviderProfile::query()->create([
            'user_id' => $owner->id,
            'slug' => 'public-artist',
            'title' => 'Compositor',
            'showreel_video_id' => 'public-reel',
        ]);
        ProviderProfile::query()->create([
            'user_id' => $privateOwner->id,
            'slug' => 'private-artist',
            'title' => 'Unlisted artist',
            'showreel_video_id' => 'private-reel',
        ]);

        $ownerResponse = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'public-reel'])
            ->assertOk()
            ->assertJsonPath('data.video_id', 'public-reel');

        $this->assertStringNotContainsString($this->signingSecret, $ownerResponse->getContent());
        $this->assertStringNotContainsString($this->apiKey, $ownerResponse->getContent());

        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'public-reel'])
            ->assertOk()
            ->assertJsonPath('data.video_id', 'public-reel');

        $this->actingAs($privateOwner, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'private-reel'])
            ->assertOk();

        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'private-reel'])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'private-reel'])
            ->assertOk();

        $suspended = User::factory()->create([
            'can_provide_services' => true,
            'status' => UserStatus::Suspended,
        ]);
        ProviderProfile::query()->create([
            'user_id' => $suspended->id,
            'slug' => 'suspended-artist',
            'title' => 'Suspended',
            'showreel_video_id' => 'suspended-reel',
        ]);

        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'suspended-reel'])
            ->assertForbidden();

        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'missing-reel'])
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        $this->postJson('/api/v1/showreels/playback', ['video_id' => 'public-reel'])
            ->assertUnauthorized();
    }

    public function test_studio_showreel_is_public_only_for_a_vfx_studio(): void
    {
        $member = User::factory()->studio()->create();
        $viewer = User::factory()->create();

        $studio = Organization::query()->create([
            'name' => 'Northline',
            'slug' => 'northline-showreel',
            'type' => OrganizationType::VfxStudio,
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $studio->id,
            'user_id' => $member->id,
            'role' => 'owner',
            'is_primary' => true,
        ]);
        StudioProfile::query()->create([
            'organization_id' => $studio->id,
            'showreel_video_id' => 'studio-reel',
        ]);

        $production = Organization::query()->create([
            'name' => 'Harbor',
            'slug' => 'harbor-showreel',
            'type' => OrganizationType::ProductionCompany,
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $production->id,
            'user_id' => $member->id,
            'role' => 'owner',
            'is_primary' => false,
        ]);
        StudioProfile::query()->create([
            'organization_id' => $production->id,
            'showreel_video_id' => 'production-reel',
        ]);

        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'studio-reel'])
            ->assertOk();

        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'production-reel'])
            ->assertForbidden();

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/v1/showreels/playback', ['video_id' => 'production-reel'])
            ->assertOk();
    }
}
