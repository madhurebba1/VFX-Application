<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Models\Category;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_login_and_auth_middleware(): void
    {
        Notification::fake();

        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Asha Reed',
            'email' => 'asha@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'freelancer',
            'title' => 'Compositor',
        ]);

        $register->assertCreated()
            ->assertJsonPath('data.user.account_type', 'freelancer')
            ->assertJsonPath('data.user.can_provide_services', true)
            ->assertJsonPath('data.user.can_hire', false)
            ->assertJsonMissingPath('data.user.password');

        $token = $register->json('data.token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/user')
            ->assertOk()
            ->assertJsonPath('data.email', 'asha@example.com');

        $this->guest();
        $this->getJson('/api/v1/users/me')->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->guest();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/user')
            ->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'asha@example.com',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('data.user.email', 'asha@example.com')
            ->assertJsonPath('data.user.email_verified', false);

        $this->get('/api/v1/users/me')->assertUnauthorized();
    }

    public function test_spa_origin_login_uses_bearer_tokens_without_csrf_cookie(): void
    {
        config(['sanctum.stateful' => ['127.0.0.1:5174', 'localhost:5174', '127.0.0.1', 'localhost']]);

        $user = User::factory()->create([
            'email' => 'csrf-login@example.com',
        ]);

        $login = $this->withHeaders([
            'Origin' => 'http://127.0.0.1:5174',
            'Referer' => 'http://127.0.0.1:5174/login',
        ])->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $login->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'csrf-login@example.com');

        $this->withToken($login->json('data.token'))
            ->withHeaders([
                'Origin' => 'http://127.0.0.1:5174',
                'Referer' => 'http://127.0.0.1:5174/dashboard',
            ])
            ->getJson('/api/v1/auth/user')
            ->assertOk()
            ->assertJsonPath('data.email', 'csrf-login@example.com');
    }

    public function test_capabilities_block_hiring_and_allow_a_studio_to_publish(): void
    {
        $category = $this->category();
        $freelancer = User::factory()->create();
        $studio = User::factory()->studio()->create();

        $payload = $this->projectPayload($category);

        $this->actingAs($freelancer, 'sanctum')
            ->postJson('/api/v1/projects', $payload)
            ->assertForbidden();

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.budget_min', 8000)
            ->assertJsonPath('data.currency', 'INR')
            ->assertJsonPath('data.shot_count', 8);

        $this->actingAs($studio, 'sanctum')
            ->putJson('/api/v1/users/me', ['location' => 'Mumbai'])
            ->assertOk()
            ->assertJsonPath('data.location', 'Mumbai');
    }

    public function test_draft_projects_stay_private_and_invalid_budgets_do_not_publish(): void
    {
        $category = $this->category();
        $studio = User::factory()->studio()->create();

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category, [
                'budget_min' => 12000,
                'budget_max' => 8000,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['budget_max']);

        $this->assertDatabaseCount('projects', 0);

        $draft = $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category, [
                'status' => 'draft',
                'title' => 'Hidden Sequence',
            ]))
            ->assertCreated()
            ->json('data.slug');

        $this->guest();

        $this->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonMissing(['slug' => $draft]);

        $this->getJson('/api/v1/projects/'.$draft)->assertForbidden();

        $this->actingAs($studio, 'sanctum')
            ->getJson('/api/v1/projects/'.$draft)
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $assigned = $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category, [
                'title' => 'Assigned Sequence',
            ]))
            ->assertCreated()
            ->json('data.slug');

        Project::query()->where('slug', $assigned)->update(['status' => 'assigned']);

        $this->guest();

        $this->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonMissing(['slug' => $assigned]);

        $this->getJson('/api/v1/projects/'.$assigned)
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned');
    }

    public function test_proposal_acceptance_creates_one_assignment_and_blocks_duplicates(): void
    {
        Notification::fake();
        $category = $this->category();
        $studio = User::factory()->studio()->create();
        $provider = User::factory()->create();
        $other = User::factory()->create();

        $slug = $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category))
            ->assertCreated()
            ->json('data.slug');

        $proposal = $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload())
            ->assertCreated();

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload())
            ->assertStatus(409);

        $this->actingAs($other, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload())
            ->assertCreated();

        $accepted = $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposal->json('data.id').'/status', [
                'status' => 'accepted',
            ])
            ->assertOk()
            ->assertJsonPath('data.assignment.status', 'active')
            ->assertJsonPath('data.assignment.agreed_budget', 6400)
            ->assertJsonPath('data.assignment.currency', 'INR');

        $this->assertDatabaseCount('assignments', 1);
        $this->assertDatabaseHas('projects', ['slug' => $slug, 'status' => 'assigned']);
        $this->assertDatabaseHas('proposals', [
            'user_id' => $other->id,
            'status' => 'declined',
        ]);

        $assignmentId = $accepted->json('data.assignment.id');

        Storage::fake('local');
        config(['marketplace.media_disk' => 'local']);

        $deliverable = $this->actingAs($provider, 'sanctum')
            ->post('/api/v1/assignments/'.$assignmentId.'/deliverables', [
                'title' => 'Comp v1',
                'notes' => 'Hero shot, first version.',
                'file' => UploadedFile::fake()->create('comp.zip', 20, 'application/zip'),
            ], ['Accept' => 'application/json']);

        $deliverable->assertCreated()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.version', 1)
            ->assertJsonMissingPath('data.path');

        $deliverableId = $deliverable->json('data.id');

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/deliverables/'.$deliverableId, [
                'status' => 'accepted',
                'review_notes' => 'Approved for picture.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignmentId, ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/reviews', [
                'assignment_id' => $assignmentId,
                'subject_user_id' => $provider->id,
                'rating' => 5,
                'body' => 'Clean edges and the grain matched the plate.',
            ])
            ->assertCreated();

        $this->actingAs($provider, 'sanctum')
            ->getJson('/api/v1/deliverables/'.$deliverableId.'/download')
            ->assertOk();
    }

    public function test_admin_panel_is_limited_to_administrators(): void
    {
        $admin = User::factory()->admin()->create();
        $freelancer = User::factory()->create();

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($freelancer)->get('/admin')->assertForbidden();
        $this->guest();
        $this->get('/admin/login')->assertOk();
    }

    public function test_a_production_company_can_optionally_provide_services(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Northline Pictures',
            'email' => 'northline@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'account_type' => 'production',
            'organization_name' => 'Northline Pictures',
            'can_provide_services' => true,
        ])->assertCreated()
            ->assertJsonPath('data.user.account_type', AccountType::ProductionCompany->value)
            ->assertJsonPath('data.user.can_hire', true)
            ->assertJsonPath('data.user.can_provide_services', true);
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
    }

    private function category(): Category
    {
        return Category::query()->create([
            'name' => 'FX Simulation',
            'slug' => 'fx-simulation',
            'description' => 'Fire, water, and destruction.',
            'sort_order' => 1,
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
            'timeline' => '6 weeks',
            'nda_required' => true,
            'skills' => ['FX Simulation'],
            'software' => ['Houdini'],
            'deliverables' => ['Simulation render'],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function proposalPayload(): array
    {
        return [
            'role_title' => 'FX artist',
            'letter' => 'I can build the glass and fire interaction and deliver a comp-ready render.',
            'rate' => '800/day',
            'estimated_cost' => 6400,
            'currency' => 'INR',
            'estimated_days' => 10,
            'availability' => 'available',
        ];
    }
}
