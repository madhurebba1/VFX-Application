<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\OrganizationRole;
use App\Exceptions\ConflictException;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Services\AssignmentService;
use App\Support\CommercialBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CommercialTermsTest extends TestCase
{
    use RefreshDatabase;

    public function test_proposal_submission_requires_a_negotiated_amount(): void
    {
        Notification::fake();
        [$studio, $provider, $slug] = $this->openProject();

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload([
                'estimated_cost' => null,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['estimated_cost']);

        $this->assertDatabaseCount('proposals', 0);
        $this->assertDatabaseHas('projects', ['slug' => $slug, 'budget_max' => 1200000]);
    }

    public function test_new_proposal_currency_is_inr(): void
    {
        Notification::fake();
        [, $provider, $slug] = $this->openProject();

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload([
                'currency' => 'inr',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.currency', 'INR')
            ->assertJsonPath('data.estimated_cost', 6400);

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload())
            ->assertStatus(409);

        $second = User::factory()->create();
        $this->actingAs($second, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', collect($this->proposalPayload())->except('currency')->all())
            ->assertCreated()
            ->assertJsonPath('data.currency', 'INR');

        $this->assertDatabaseMissing('proposals', ['currency' => 'USD']);
    }

    public function test_zero_and_negative_amounts_are_rejected(): void
    {
        Notification::fake();
        [, $provider, $slug] = $this->openProject();

        foreach ([0, -1] as $amount) {
            $this->actingAs($provider, 'sanctum')
                ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload([
                    'estimated_cost' => $amount,
                ]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['estimated_cost']);
        }

        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_invalid_currency_is_rejected(): void
    {
        Notification::fake();
        [, $provider, $slug] = $this->openProject();

        foreach (['USD', 'EUR', 'XXX'] as $currency) {
            $this->actingAs($provider, 'sanctum')
                ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload([
                    'currency' => $currency,
                ]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['currency']);
        }

        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_project_budget_is_not_substituted_for_the_proposal_amount(): void
    {
        Notification::fake();
        [$studio, $provider, $slug, $project] = $this->openProject();
        $proposal = $this->legacyProposal($project, $provider, [
            'estimated_cost' => null,
            'currency' => 'INR',
        ]);

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposal->id.'/status', [
                'status' => 'accepted',
                'agreed_budget' => 12000,
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('assignments', 0);
        $this->assertSame(1200000, $project->fresh()->budget_max);
    }

    public function test_authorized_acceptance_creates_one_assignment_with_payer_payee_and_amount(): void
    {
        Notification::fake();
        [$studio, $provider, $slug, $project, $organization] = $this->openProject(withOrganization: true);
        $proposalId = $this->submitProposal($provider, $slug);

        $accepted = $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', [
                'status' => 'accepted',
                'estimated_cost' => 1,
                'agreed_budget' => 1,
                'currency' => 'USD',
            ])
            ->assertOk()
            ->assertJsonPath('data.assignment.agreed_budget', 6400)
            ->assertJsonPath('data.assignment.currency', 'INR')
            ->assertJsonPath('data.assignment.snapshot_version', 1)
            ->assertJsonPath('data.assignment.payer.user_id', $studio->id)
            ->assertJsonPath('data.assignment.payer.organization_id', $organization->id)
            ->assertJsonPath('data.assignment.payee.user_id', $provider->id)
            ->assertJsonPath('data.assignment.payee.type', 'freelancer')
            ->assertJsonPath('data.assignment.terms.role_title', 'FX artist');

        $this->assertDatabaseCount('assignments', 1);
        $this->assertDatabaseHas('assignments', [
            'project_id' => $project->id,
            'proposal_id' => $proposalId,
            'payer_user_id' => $studio->id,
            'assignee_user_id' => $provider->id,
            'organization_id' => $organization->id,
            'agreed_budget' => 640000,
            'currency' => 'INR',
            'snapshot_version' => 1,
        ]);
        $this->assertNotNull($accepted->json('data.assignment.accepted_at'));
    }

    public function test_snapshot_survives_budget_proposal_and_profile_changes(): void
    {
        Notification::fake();
        [$studio, $provider, $slug, $project, $organization] = $this->openProject(withOrganization: true);
        $proposalId = $this->submitProposal($provider, $slug);
        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertOk();

        $assignment = Assignment::query()->firstOrFail();
        $originalTerms = $assignment->commercial_terms;
        $originalAmount = $assignment->agreed_budget;

        $this->actingAs($studio, 'sanctum')
            ->putJson('/api/v1/projects/'.$slug, [
                'budget_min' => 1000,
                'budget_max' => 2000,
            ])
            ->assertOk()
            ->assertJsonPath('data.budget_max', 2000)
            ->assertJsonPath('data.currency', 'INR');

        $proposal = Proposal::query()->findOrFail($proposalId);
        try {
            $proposal->update([
                'estimated_cost' => 100,
                'letter' => 'Changed after acceptance.',
                'currency' => 'USD',
            ]);
            $this->fail('Accepted proposal terms should stay locked.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('cannot be changed', $exception->getMessage());
        }

        DB::table('proposals')->where('id', $proposalId)->update([
            'estimated_cost' => 100,
            'letter' => 'Changed directly in the database.',
        ]);
        $studio->update(['name' => 'Renamed Payer']);
        $provider->update(['name' => 'Renamed Payee']);
        $organization->update(['name' => 'Renamed Organization']);

        $assignment->refresh();
        $this->assertSame($originalAmount, $assignment->agreed_budget);
        $this->assertSame('INR', $assignment->currency);
        $this->assertSame($originalTerms, $assignment->commercial_terms);
        $this->assertSame(200000, $project->fresh()->budget_max);
        $this->assertSame(100, Proposal::query()->findOrFail($proposalId)->estimated_cost);
    }

    public function test_duplicate_and_repeated_acceptance_do_not_create_another_assignment(): void
    {
        Notification::fake();
        [$studio, $provider, $slug] = $this->openProject();
        $other = User::factory()->create();
        $proposalId = $this->submitProposal($provider, $slug);
        $this->actingAs($other, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload())
            ->assertCreated();

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertOk();

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertStatus(409);

        DB::table('proposals')->where('id', $proposalId)->update(['status' => 'submitted']);

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertStatus(409);

        $this->assertDatabaseCount('assignments', 1);
    }

    public function test_unauthorized_users_cannot_accept_or_read_private_terms(): void
    {
        Notification::fake();
        [$studio, $provider, $slug] = $this->openProject();
        $stranger = User::factory()->create();
        $proposalId = $this->submitProposal($provider, $slug);

        $this->actingAs($provider, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertForbidden();

        $this->actingAs($stranger, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertForbidden();

        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/proposals/'.$proposalId)
            ->assertForbidden();

        $this->assertDatabaseCount('assignments', 0);

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertOk();

        $assignmentId = Assignment::query()->value('id');

        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/assignments/'.$assignmentId)
            ->assertForbidden();

        $this->actingAs($provider, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignmentId, [
                'status' => 'cancelled',
                'agreed_budget' => 1,
                'currency' => 'USD',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('assignments', [
            'id' => $assignmentId,
            'agreed_budget' => 640000,
            'currency' => 'INR',
        ]);
    }

    public function test_direct_assignment_updates_cannot_replace_the_accepted_amount(): void
    {
        Notification::fake();
        [$studio, $provider, $slug] = $this->openProject();
        $proposalId = $this->submitProposal($provider, $slug);
        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertOk();

        $assignment = Assignment::query()->firstOrFail();

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignment->id, [
                'status' => 'cancelled',
                'agreed_budget' => 1,
                'currency' => 'USD',
            ])
            ->assertOk()
            ->assertJsonPath('data.agreed_budget', 6400)
            ->assertJsonPath('data.currency', 'INR');

        try {
            $assignment->update([
                'agreed_budget' => 100,
                'currency' => 'USD',
            ]);
            $this->fail('Commercial terms should stay locked.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('cannot be changed', $exception->getMessage());
        }

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'agreed_budget' => 640000,
            'currency' => 'INR',
            'status' => 'cancelled',
        ]);
    }

    public function test_historical_usd_records_keep_their_currency_and_amount(): void
    {
        $category = $this->category();
        $studio = User::factory()->studio()->create(['name' => 'Historical Studio']);
        $provider = User::factory()->create();
        $project = Project::query()->create([
            'owner_user_id' => $studio->id,
            'category_id' => $category->id,
            'title' => 'Legacy Dollar Package',
            'slug' => 'legacy-dollar-package',
            'summary' => 'A historical project whose budget was stored in US dollars.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'feature',
            'status' => 'open',
            'budget_min' => 800000,
            'budget_max' => 1200000,
            'currency' => 'USD',
            'shot_count' => 4,
            'deadline' => now()->addMonth()->toDateString(),
            'published_at' => now(),
        ]);
        $proposal = $this->legacyProposal($project, $provider, [
            'estimated_cost' => 500000,
            'currency' => null,
        ]);

        CommercialBackfill::copyProposalCurrencyFromProject();
        $proposal->refresh();

        $this->assertSame('USD', $proposal->currency);
        $this->assertSame(500000, $proposal->estimated_cost);
        $this->assertSame('USD', $project->fresh()->currency);
        $this->assertSame(1200000, $project->fresh()->budget_max);

        try {
            app(AssignmentService::class)->accept($proposal->fresh(), $studio);
            $this->fail('A historical USD proposal must not create a new assignment.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('INR', $exception->getMessage());
        }

        $this->assertDatabaseMissing('assignments', ['proposal_id' => $proposal->id]);
        $this->assertSame('USD', $proposal->fresh()->currency);
        $this->assertSame(500000, $proposal->fresh()->estimated_cost);
        $this->assertSame(1200000, $project->fresh()->budget_max);
        $this->assertSame('USD', $project->fresh()->currency);

        $preserved = Assignment::query()->create([
            'project_id' => Project::query()->create([
                'owner_user_id' => $studio->id,
                'category_id' => $category->id,
                'title' => 'Older Assignment',
                'slug' => 'older-assignment',
                'summary' => 'An assignment recorded before the commercial snapshot.',
                'overview' => 'Overview',
                'requirements' => 'Requirements',
                'project_type' => 'feature',
                'status' => 'assigned',
                'budget_min' => 100000,
                'budget_max' => 200000,
                'currency' => 'USD',
            ])->id,
            'assignee_user_id' => $provider->id,
            'status' => 'active',
            'agreed_budget' => 250000,
            'currency' => 'USD',
        ]);

        CommercialBackfill::fillAssignmentSnapshots();
        $preserved->refresh();

        $this->assertSame(250000, $preserved->agreed_budget);
        $this->assertSame('USD', $preserved->currency);
        $this->assertSame($studio->id, $preserved->payer_user_id);
        $this->assertSame('freelancer', $preserved->payee_type?->value);
    }

    public function test_a_team_representative_is_snapshotted_as_the_payee(): void
    {
        Notification::fake();
        [$studio, , $slug] = $this->openProject();
        $lead = User::factory()->create([
            'name' => 'Team Lead',
            'account_type' => AccountType::IndependentTeam,
            'can_hire' => false,
            'can_provide_services' => true,
        ]);
        $team = Organization::query()->create([
            'name' => 'Glass Unit',
            'slug' => 'glass-unit',
            'type' => 'independent_team',
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $team->id,
            'user_id' => $lead->id,
            'role' => OrganizationRole::Owner,
            'is_primary' => true,
        ]);

        $proposalId = $this->actingAs($lead, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload([
                'organization_id' => $team->id,
                'estimated_cost' => 9000,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.payee_type', 'team')
            ->json('data.id');

        $this->actingAs($studio, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposalId.'/status', ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.assignment.payee.type', 'team')
            ->assertJsonPath('data.assignment.payee.organization_id', $team->id)
            ->assertJsonPath('data.assignment.payee.organization_name', 'Glass Unit')
            ->assertJsonPath('data.assignment.agreed_budget', 9000)
            ->assertJsonPath('data.assignment.currency', 'INR');

        $team->update(['name' => 'Renamed Unit']);
        $assignment = Assignment::query()->firstOrFail();
        $this->assertSame('Glass Unit', $assignment->commercial_terms['payee_organization_name']);
        $this->assertSame($team->id, $assignment->payee_organization_id);
    }

    public function test_new_projects_are_inr_and_reject_other_currencies(): void
    {
        $category = $this->category();
        $studio = User::factory()->studio()->create();

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category, [
                'currency' => 'USD',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['currency']);

        $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category))
            ->assertCreated()
            ->assertJsonPath('data.currency', 'INR');
    }

    /**
     * @return array{0: User, 1: User, 2: string, 3: Project, 4: Organization|null}
     */
    private function openProject(bool $withOrganization = false): array
    {
        $category = $this->category();
        $studio = User::factory()->studio()->create(['name' => 'Harbour Studio']);
        $provider = User::factory()->create(['name' => 'Asha Reed']);
        $organization = null;
        $overrides = [];

        if ($withOrganization) {
            $organization = Organization::query()->create([
                'name' => 'Harbour Pictures',
                'slug' => 'harbour-pictures',
                'type' => 'vfx_studio',
            ]);
            OrganizationMember::query()->create([
                'organization_id' => $organization->id,
                'user_id' => $studio->id,
                'role' => OrganizationRole::Owner,
                'is_primary' => true,
            ]);
            $overrides['organization_id'] = $organization->id;
        }

        $created = $this->actingAs($studio, 'sanctum')
            ->postJson('/api/v1/projects', $this->projectPayload($category, $overrides))
            ->assertCreated();

        $project = Project::query()->where('slug', $created->json('data.slug'))->firstOrFail();

        return [$studio, $provider, $project->slug, $project, $organization];
    }

    private function submitProposal(User $provider, string $slug): int
    {
        return (int) $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/proposals', $this->proposalPayload())
            ->assertCreated()
            ->json('data.id');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function legacyProposal(Project $project, User $provider, array $overrides = []): Proposal
    {
        return Proposal::query()->create(array_merge([
            'project_id' => $project->id,
            'user_id' => $provider->id,
            'status' => 'submitted',
            'role_title' => 'Compositor',
            'letter' => 'I can finish the sequence with consistent grain.',
            'availability' => 'available',
            'estimated_cost' => 500000,
            'currency' => 'USD',
        ], $overrides));
    }

    private function category(): Category
    {
        return Category::query()->firstOrCreate([
            'slug' => 'fx-simulation',
        ], [
            'name' => 'FX Simulation',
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
            'skills' => ['FX Simulation'],
            'software' => ['Houdini'],
            'deliverables' => ['Simulation render'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function proposalPayload(array $overrides = []): array
    {
        return array_merge([
            'role_title' => 'FX artist',
            'letter' => 'I can build the glass and fire interaction and deliver a comp-ready render.',
            'estimated_cost' => 6400,
            'currency' => 'INR',
            'estimated_days' => 10,
            'availability' => 'available',
        ], $overrides);
    }
}
