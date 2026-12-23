<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\OrganizationRole;
use App\Enums\UserStatus;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\OrganizationInvitationNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Services\AssignmentService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

class VerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_account_type_can_register_and_use_a_sanctum_token(): void
    {
        Notification::fake();

        $cases = [
            ['freelancer', 'freelancer', false, true, null],
            ['team', 'independent_team', false, true, 'Glass Team'],
            ['studio', 'vfx_studio', true, true, 'Northline'],
            ['production', 'production_company', true, false, 'Harbor Pictures'],
        ];

        foreach ($cases as [$input, $stored, $hire, $provide, $organization]) {
            $email = $input.'@example.com';
            $response = $this->postJson('/api/v1/auth/register', array_filter([
                'name' => ucfirst($input).' User',
                'email' => $email,
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'account_type' => $input,
                'organization_name' => $organization,
                'can_provide_services' => $input === 'production' ? false : null,
            ], fn ($value) => $value !== null));

            $response->assertCreated()
                ->assertJsonPath('data.user.account_type', $stored)
                ->assertJsonPath('data.user.can_hire', $hire)
                ->assertJsonPath('data.user.can_provide_services', $provide)
                ->assertJsonMissingPath('data.user.password');

            $this->withHeader('Authorization', 'Bearer '.$response->json('data.token'))
                ->getJson('/api/v1/auth/user')
                ->assertOk()
                ->assertJsonPath('data.email', $email);

            $this->flushHeaders();
            $this->app['auth']->forgetGuards();
        }

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'admin',
        ])->assertUnprocessable();
    }

    public function test_password_reset_email_verification_and_suspended_login(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'reset@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.com'])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'reset@example.com',
            'password' => 'newpassword1',
            'password_confirmation' => 'newpassword1',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'reset@example.com',
            'password' => 'newpassword1',
        ])->assertOk();

        $studio = User::factory()->studio()->unverified()->create([
            'email' => 'studio-verify@example.com',
        ]);
        $category = $this->category();

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category))
            ->assertForbidden();

        $signed = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $studio->id,
            'hash' => sha1($studio->email),
        ]);
        $this->getJson($signed)->assertOk()->assertJsonPath('data.verified', true);

        $this->actingAs($studio->fresh(), 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category))
            ->assertCreated();

        $suspended = User::factory()->create([
            'email' => 'suspended@example.com',
            'status' => UserStatus::Suspended,
        ]);
        $this->postJson('/api/v1/auth/login', [
            'email' => $suspended->email,
            'password' => 'password',
        ])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/v1/auth/user')->assertUnauthorized();
    }

    public function test_organization_workflow_authorization_revisions_and_reviews(): void
    {
        Notification::fake();
        Storage::fake('local');
        config(['marketplace.media_disk' => 'local']);

        $category = $this->category();
        $owner = User::factory()->studio()->create();
        $manager = User::factory()->studio()->create();
        $provider = User::factory()->create();
        $stranger = User::factory()->create();

        $organization = Organization::query()->create([
            'name' => 'Northline',
            'slug' => 'northline',
            'type' => 'vfx_studio',
            'location' => 'Vancouver',
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => OrganizationRole::Owner,
            'is_primary' => true,
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $manager->id,
            'role' => OrganizationRole::Admin,
            'is_primary' => true,
        ]);

        $created = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category, [
                'organization_id' => $organization->id,
                'title' => 'Ashfall Plates',
            ]))
            ->assertCreated();

        $slug = $created->json('data.slug');

        $this->actingAs($provider, 'sanctum')
            ->getJson('/api/v1/projects?category=fx-simulation&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.0.slug', $slug)
            ->assertJsonPath('meta.per_page', 1);

        $proposal = $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', [
                'role_title' => 'FX artist',
                'letter' => 'I can deliver the ash and glass interaction for these plates.',
                'estimated_cost' => 6400,
                'estimated_days' => 12,
                'availability' => 'available',
            ])
            ->assertCreated();

        $proposalId = $proposal->json('data.id');

        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/proposals/'.$proposalId)
            ->assertForbidden();

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/v1/proposals')
            ->assertOk()
            ->assertJsonPath('data.0.id', $proposalId);

        $this->actingAs($manager, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'shortlisted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'shortlisted');

        $accepted = $this->actingAs($manager, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertOk();

        $assignmentId = $accepted->json('data.assignment.id');
        $this->assertNotNull($assignmentId);
        $this->assertDatabaseHas('projects', ['slug' => $slug, 'status' => 'assigned', 'organization_id' => $organization->id]);

        $file = UploadedFile::fake()->create('comp.zip', 20, 'application/zip');
        $delivery = $this->actingAs($provider, 'sanctum')
            ->post('/api/v1/assignments/'.$assignmentId.'/deliverables', [
                'title' => 'Comp v1',
                'notes' => 'First pass.',
                'file' => $file,
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/deliverables/'.$delivery->json('data.id').'/download')
            ->assertForbidden();

        $this->actingAs($manager, 'sanctum')
            ->patchJson('/api/v1/deliverables/'.$delivery->json('data.id'), [
                'status' => 'revision_requested',
                'review_notes' => 'The edge on shot 4 needs another pass.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'revision_requested');

        $this->assertDatabaseHas('assignments', ['id' => $assignmentId, 'status' => 'active']);

        $this->actingAs($provider, 'sanctum')
            ->post('/api/v1/assignments/'.$assignmentId.'/deliverables', [
                'title' => 'Comp v2',
                'notes' => 'Edge cleanup.',
                'file' => UploadedFile::fake()->create('comp-v2.zip', 20, 'application/zip'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.version', 2);

        $secondId = \App\Models\Deliverable::query()->where('assignment_id', $assignmentId)->where('version', 2)->value('id');

        $this->actingAs($manager, 'sanctum')
            ->patchJson('/api/v1/deliverables/'.$secondId, ['status' => 'accepted'])
            ->assertOk();

        $this->actingAs($stranger, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignmentId, ['status' => 'completed'])
            ->assertForbidden();

        $this->actingAs($manager, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignmentId, ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/reviews', [
                'assignment_id' => $assignmentId,
                'subject_user_id' => $provider->id,
                'rating' => 5,
                'body' => 'The second pass held up in the grade.',
            ])
            ->assertCreated();

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/reviews', [
                'assignment_id' => $assignmentId,
                'subject_organization_id' => $organization->id,
                'rating' => 4,
                'body' => 'Clear notes and the plates arrived on time.',
            ])
            ->assertCreated();

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/reviews', [
                'assignment_id' => $assignmentId,
                'subject_user_id' => $provider->id,
                'rating' => 1,
                'body' => 'This person was not part of the assignment.',
            ])
            ->assertStatus(409);

        $this->actingAs($owner, 'sanctum')
            ->putJson('/api/v1/users/me', [
                'name' => 'Updated Owner',
                'account_type' => AccountType::Admin->value,
                'email_verified_at' => null,
                'can_hire' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Owner')
            ->assertJsonPath('data.account_type', AccountType::VfxStudio->value)
            ->assertJsonPath('data.can_hire', true);
    }

    public function test_accepting_a_proposal_rolls_back_when_assignment_creation_fails(): void
    {
        $category = $this->category();
        $studio = User::factory()->studio()->create();
        $provider = User::factory()->create();
        $project = Project::query()->create([
            'owner_user_id' => $studio->id,
            'category_id' => $category->id,
            'title' => 'Rollback Shot',
            'slug' => 'rollback-shot',
            'summary' => 'A feature sequence used to prove the acceptance transaction.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'feature',
            'status' => 'open',
            'budget_min' => 800000,
            'budget_max' => 1200000,
            'currency' => 'INR',
            'shot_count' => 4,
            'deadline' => now()->addMonth()->toDateString(),
            'published_at' => now(),
        ]);
        $proposal = Proposal::query()->create([
            'project_id' => $project->id,
            'user_id' => $provider->id,
            'status' => 'submitted',
            'role_title' => 'Compositor',
            'letter' => 'I can finish the sequence with consistent grain.',
            'estimated_cost' => 500000,
            'currency' => 'INR',
            'payee_type' => 'freelancer',
            'availability' => 'available',
        ]);

        Assignment::created(function (): void {
            throw new RuntimeException('assignment failed');
        });

        try {
            app(AssignmentService::class)->accept($proposal, $studio);
            $this->fail('The assignment failure should leave the transaction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('assignment failed', $exception->getMessage());
        }

        $this->assertDatabaseCount('assignments', 0);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'submitted']);
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'status' => 'open']);
    }

    public function test_private_attachments_and_unknown_invitations(): void
    {
        Notification::fake();
        Storage::fake('local');
        config(['marketplace.media_disk' => 'local']);

        $category = $this->category();
        $studio = User::factory()->studio()->create();
        $stranger = User::factory()->create();
        $project = $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category))
            ->assertCreated();

        $uploaded = $this->actingAs($studio, 'sanctum')
            ->post('/api/v1/projects/'.$project->json('data.slug').'/attachments', [
                'file' => UploadedFile::fake()->create('brief.pdf', 12, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonMissingPath('data.path');

        $this->actingAs($stranger, 'sanctum')
            ->get('/api/v1/projects/'.$project->json('data.slug').'/attachments/'.$uploaded->json('data.id').'/download')
            ->assertForbidden();

        $this->actingAs($studio, 'sanctum')
            ->get('/api/v1/projects/'.$project->json('data.slug').'/attachments/'.$uploaded->json('data.id').'/download')
            ->assertOk();

        $organization = Organization::query()->create([
            'name' => 'Invite Studio',
            'slug' => 'invite-studio',
            'type' => 'vfx_studio',
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $studio->id,
            'role' => OrganizationRole::Owner,
            'is_primary' => false,
        ]);

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/organizations/'.$organization->slug.'/invitations', [
                'email' => 'new-artist@example.com',
                'role' => 'member',
            ])
            ->assertCreated();

        Notification::assertSentOnDemand(OrganizationInvitationNotification::class);
    }

    public function test_verification_email_resend_expiry_and_invalid_links(): void
    {
        Notification::fake();

        $registered = $this->postJson('/api/v1/auth/register', [
            'name' => 'Ivy Chen',
            'email' => 'ivy.chen@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'freelancer',
            'can_hire' => false,
            'can_provide_services' => true,
        ])->assertCreated();

        $user = User::query()->where('email', 'ivy.chen@example.com')->firstOrFail();
        $this->assertInstanceOf(ShouldQueue::class, new VerifyEmailNotification);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertNull($user->email_verified_at);

        $this->withHeader('Authorization', 'Bearer '.$registered->json('data.token'))
            ->postJson('/api/v1/auth/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('data.verified', false);

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 2);

        $valid = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
        $this->get($valid)->assertRedirect(rtrim((string) config('app.frontend_url'), '/').'/verify-email?status=verified');
        $this->assertNotNull($user->fresh()->email_verified_at);

        $expiredUser = User::factory()->unverified()->create(['email' => 'expired-link@example.com']);
        $expired = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $expiredUser->id,
            'hash' => sha1($expiredUser->email),
        ]);
        $this->getJson($expired)
            ->assertForbidden()
            ->assertJsonPath('message', 'This verification link has expired.');
        $this->get($expired)->assertRedirect(rtrim((string) config('app.frontend_url'), '/').'/verify-email?status=expired');
        $this->assertNull($expiredUser->fresh()->email_verified_at);

        $invalid = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $expiredUser->id,
            'hash' => sha1('someone-else@example.com'),
        ]);
        $this->getJson($invalid)
            ->assertForbidden()
            ->assertJsonPath('message', 'Invalid verification link.');
        $this->assertNull($expiredUser->fresh()->email_verified_at);
    }

    public function test_verification_links_are_not_blocked_by_the_login_rate_limit(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'rate-limit-verify@example.com']);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'missing-rate-limit@example.com',
                'password' => 'wrong-password',
            ]);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'missing-rate-limit@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);

        $signed = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->getJson($signed)
            ->assertOk()
            ->assertJsonPath('data.verified', true);
    }

    public function test_authenticated_session_lookup_is_not_blocked_by_the_login_rate_limit(): void
    {
        $user = User::factory()->create(['email' => 'rate-limit-session@example.com']);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'missing-rate-limit@example.com',
                'password' => 'wrong-password',
            ]);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'missing-rate-limit@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/auth/user')
            ->assertOk()
            ->assertJsonPath('data.email', 'rate-limit-session@example.com');
    }

    private function category(): Category
    {
        return Category::query()->create([
            'name' => 'FX Simulation',
            'slug' => 'fx-simulation',
            'description' => 'Fire, water, and destruction.',
            'sort_order' => 8,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function projectPayload(Category $category, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Glass Meridian',
            'summary' => 'A feature sequence with glass, fire, and a moving camera.',
            'overview' => 'The production needs simulation and integration for the glass tower collapse.',
            'requirements' => 'Houdini simulation, camera track, and a comp-ready render.',
            'category_id' => $category->id,
            'project_type' => 'feature',
            'status' => 'open',
            'budget_min' => 8000,
            'budget_max' => 12000,
            'shot_count' => 8,
            'deadline' => now()->addMonth()->toDateString(),
        ], $overrides);
    }
}
