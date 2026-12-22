<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\MediaAsset;
use App\Models\MediaPublication;
use App\Models\ProviderProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('wasabi');
        Storage::fake('local');
    }

    private function fakeYoutube(int $status = 200): void
    {
        Http::fake([
            'www.youtube.com/oembed*' => Http::response([
                'title' => 'Studio reel',
                'author_url' => 'https://www.youtube.com/channel/UCabcdefghijk',
            ], $status),
        ]);
    }

    public function test_media_schema_has_relationships_and_constraints(): void
    {
        $this->assertTrue(Schema::hasTable('media_assets'));
        $this->assertTrue(Schema::hasColumns('media_assets', [
            'owner_user_id', 'source_type', 'category', 'review_status', 'visibility', 'external_id',
        ]));
        $this->assertTrue(Schema::hasTable('media_review_logs'));
        $this->assertTrue(Schema::hasTable('media_publications'));
        $this->assertTrue(Schema::hasTable('media_consent_records'));

        $owner = User::factory()->create();
        $media = MediaAsset::query()->create([
            'owner_user_id' => $owner->id,
            'disk' => 'youtube',
            'path' => 'abcdefghijk',
            'kind' => 'video',
            'size' => 0,
            'source_type' => 'external_youtube',
            'category' => 'showreel',
        ]);

        $this->assertTrue($media->owner->is($owner));
        $this->assertSame('sqlite', config('database.default'));
    }

    public function test_valid_image_upload_replacement_deletion_and_private_access(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $created = $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'portfolio_image',
            'file' => UploadedFile::fake()->image('still.jpg', 40, 40),
        ], ['Accept' => 'application/json']);

        $created->assertCreated()->assertJsonPath('data.category', 'portfolio_image');
        $id = $created->json('data.id');
        $this->assertNotEmpty(Storage::disk('wasabi')->allFiles());

        $same = UploadedFile::fake()->image('again.jpg', 40, 40);
        $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'cover_image',
            'file' => $same,
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'cover_image',
            'file' => new UploadedFile($same->getRealPath(), 'again.jpg', 'image/jpeg', null, true),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'portfolio_image',
            'file' => UploadedFile::fake()->create('notes.txt', 20, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        config(['marketplace.image_max_kb' => 1]);
        $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'cover_image',
            'file' => UploadedFile::fake()->image('big.jpg', 80, 80)->size(20),
        ], ['Accept' => 'application/json'])->assertStatus(422);
        config(['marketplace.image_max_kb' => 5120]);

        $private = $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'project_reference',
            'file' => UploadedFile::fake()->image('ref.png', 20, 20),
        ], ['Accept' => 'application/json'])->assertCreated();

        $privateId = $private->json('data.id');
        $this->actingAs($other)->getJson('/api/v1/media/'.$privateId)->assertForbidden();
        $this->getJson('/api/v1/media/'.$privateId.'/access')->assertForbidden();

        $this->actingAs($owner)->post('/api/v1/media', [
            'category' => 'portfolio_image',
            'replace_id' => $id,
            'file' => UploadedFile::fake()->image('replacement.jpg', 30, 30),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($owner)->deleteJson('/api/v1/media/'.$id)->assertOk();
        $this->assertSame('deleted', MediaAsset::query()->find($id)?->upload_status);
    }

    public function test_youtube_link_review_and_public_display(): void
    {
        $this->fakeYoutube();
        $owner = User::factory()->create();
        $admin = User::factory()->admin()->create();
        ProviderProfile::query()->create([
            'user_id' => $owner->id,
            'slug' => 'asha-reel',
            'title' => 'Compositor',
        ]);

        $this->actingAs($owner)->postJson('/api/v1/media', [
            'source_type' => 'external_youtube',
            'youtube_url' => 'https://example.com/video',
        ])->assertStatus(422);

        $submitted = $this->actingAs($owner)->postJson('/api/v1/media', [
            'source_type' => 'external_youtube',
            'youtube_url' => 'https://youtu.be/abcdefghijk',
            'title' => 'My reel',
        ])->assertCreated();

        $submitted->assertJsonPath('data.external_video_id', 'abcdefghijk')
            ->assertJsonPath('data.review_status', 'pending_review')
            ->assertJsonPath('data.external_channel_id', 'UCabcdefghijk');

        $id = $submitted->json('data.id');
        $this->getJson('/api/v1/providers/asha-reel/media')->assertOk()->assertJsonCount(0, 'data');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/media/'.$id)->assertUnauthorized();

        $this->actingAs($owner)->postJson('/api/v1/admin/media/'.$id.'/approve')->assertForbidden();
        $this->actingAs($owner)->postJson('/api/v1/admin/media/'.$id.'/publish', [
            'video_id' => 'abcdefghijk',
            'channel_id' => 'UCofficialchannel',
            'visibility' => 'public',
        ])->assertForbidden();

        $this->actingAs($admin)->postJson('/api/v1/admin/media/'.$id.'/approve')->assertOk()
            ->assertJsonPath('data.review_status', 'approved');

        $this->getJson('/api/v1/providers/asha-reel/media')
            ->assertOk()
            ->assertJsonPath('data.0.external_video_id', 'abcdefghijk');

        $rejected = $this->actingAs($owner)->postJson('/api/v1/media', [
            'source_type' => 'external_youtube',
            'youtube_url' => 'https://www.youtube.com/watch?v=lmnopqrstuv',
        ])->assertCreated();

        $this->actingAs($admin)->postJson('/api/v1/admin/media/'.$rejected->json('data.id').'/reject', [])
            ->assertStatus(422);
        $this->actingAs($admin)->postJson('/api/v1/admin/media/'.$rejected->json('data.id').'/reject', [
            'reason' => 'Not a VFX reel.',
        ])->assertOk()->assertJsonPath('data.review_status', 'rejected');
    }

    public function test_inaccessible_youtube_video_is_rejected(): void
    {
        $this->fakeYoutube(404);

        $owner = User::factory()->create();
        $this->actingAs($owner)->postJson('/api/v1/media', [
            'source_type' => 'external_youtube',
            'youtube_url' => 'https://www.youtube.com/watch?v=abcdefghijk',
        ])->assertStatus(422)
            ->assertJsonPath('errors.youtube_url.0', 'This YouTube video is not accessible or cannot be embedded.');
    }

    public function test_youtube_transport_failure_hides_the_transport_error(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 60: SSL certificate problem');
        });

        $owner = User::factory()->create();
        $response = $this->actingAs($owner)->postJson('/api/v1/media', [
            'source_type' => 'external_youtube',
            'youtube_url' => 'https://www.youtube.com/watch?v=abcdefghijk',
        ]);

        $response->assertStatus(422);
        $this->assertStringNotContainsString('cURL', (string) $response->json('errors.youtube_url.0'));
        $this->assertSame('YouTube could not be reached to confirm this video. Try again in a moment.', $response->json('errors.youtube_url.0'));
    }

    public function test_rebba_upload_review_publication_and_removal(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([
            User::factory()->create(),
            User::factory()->create(['account_type' => AccountType::IndependentTeam]),
            User::factory()->studio()->create(),
        ] as $owner) {
            $this->actingAs($owner)->post('/api/v1/media', [
                'source_type' => 'rebba_youtube',
                'file' => $this->videoFile(),
                'title' => 'Demo',
                'description' => 'Breakdown',
                'vfx_category' => 'compositing',
                'copyright_ownership' => '1',
                'permission_to_publish' => '1',
                'nda_confidentiality' => '1',
            ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.review_status', 'pending_review');
        }

        $owner = User::factory()->create();
        ProviderProfile::query()->create([
            'user_id' => $owner->id,
            'slug' => 'upload-owner',
            'title' => 'Artist',
        ]);

        $this->actingAs($owner)->post('/api/v1/media', [
            'source_type' => 'rebba_youtube',
            'file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
            'title' => 'Demo',
            'vfx_category' => 'compositing',
            'copyright_ownership' => '1',
            'permission_to_publish' => '1',
            'nda_confidentiality' => '1',
        ], ['Accept' => 'application/json'])->assertStatus(422);

        config(['marketplace.video_max_kb' => 1]);
        $this->actingAs($owner)->post('/api/v1/media', [
            'source_type' => 'rebba_youtube',
            'file' => $this->videoFile(4096),
            'title' => 'Demo',
            'vfx_category' => 'compositing',
            'copyright_ownership' => '1',
            'permission_to_publish' => '1',
            'nda_confidentiality' => '1',
        ], ['Accept' => 'application/json'])->assertStatus(422);
        config(['marketplace.video_max_kb' => 512000]);

        $this->actingAs($owner)->post('/api/v1/media', [
            'source_type' => 'rebba_youtube',
            'file' => $this->videoFile(),
            'title' => 'Demo',
            'vfx_category' => 'compositing',
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $created = $this->actingAs($owner)->post('/api/v1/media', [
            'source_type' => 'rebba_youtube',
            'file' => $this->videoFile(),
            'title' => 'Hero reel',
            'description' => 'Shots',
            'vfx_category' => 'compositing',
            'copyright_ownership' => '1',
            'permission_to_publish' => '1',
            'nda_confidentiality' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $id = $created->json('data.id');
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get('/api/v1/media/'.$id.'/preview')->assertForbidden();
        $this->actingAs($admin)->get('/api/v1/media/'.$id.'/preview')->assertOk();

        $this->actingAs($admin)->postJson('/api/v1/admin/media/'.$id.'/approve')->assertOk();
        $this->getJson('/api/v1/providers/upload-owner/media')->assertJsonCount(0, 'data');

        $this->actingAs($admin)->postJson('/api/v1/admin/media/'.$id.'/publish', [
            'video_id' => 'published01',
            'channel_id' => 'UCofficialrebba',
            'visibility' => 'public',
        ])->assertOk()->assertJsonPath('data.review_status', 'published');

        $this->actingAs($admin)->postJson('/api/v1/admin/media/'.$id.'/publish', [
            'video_id' => 'published02',
            'channel_id' => 'UCofficialrebba',
            'visibility' => 'public',
        ])->assertStatus(409);

        $this->assertSame(1, MediaPublication::query()->where('media_asset_id', $id)->count());

        $this->getJson('/api/v1/providers/upload-owner/media')
            ->assertOk()
            ->assertJsonPath('data.0.external_video_id', 'published01');

        $this->actingAs($owner)->deleteJson('/api/v1/media/'.$id)
            ->assertOk()
            ->assertJsonPath('data.review_status', 'removal_requested');

        $this->actingAs($admin)->postJson('/api/v1/admin/media/'.$id.'/remove')->assertOk()
            ->assertJsonPath('data.review_status', 'removed');

        $this->getJson('/api/v1/providers/upload-owner/media')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('media_publications', [
            'media_asset_id' => $id,
            'status' => 'removed',
        ]);
    }

    public function test_provider_cannot_change_publication_metadata(): void
    {
        $this->fakeYoutube();
        $owner = User::factory()->create();
        $media = MediaAsset::query()->create([
            'owner_user_id' => $owner->id,
            'disk' => 'youtube',
            'path' => 'abcdefghijk',
            'kind' => 'video',
            'size' => 0,
            'source_type' => 'external_youtube',
            'external_id' => 'abcdefghijk',
            'review_status' => 'approved',
            'visibility' => 'public',
        ]);

        $this->actingAs($owner)->putJson('/api/v1/media/'.$media->id, [
            'youtube_url' => 'https://www.youtube.com/watch?v=zzzzzzzzzzz',
            'external_id' => 'published99',
        ])->assertOk();

        $this->assertSame('zzzzzzzzzzz', $media->fresh()->external_id);
        $this->assertSame('pending_review', $media->fresh()->review_status);
    }

    private function videoFile(int $bytes = 128): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'reel');
        file_put_contents($path, "\x00\x00\x00\x18ftypisom".str_repeat('a', max(0, $bytes - 12)));

        return new UploadedFile($path, 'reel.mp4', 'application/octet-stream', null, true);
    }
}
