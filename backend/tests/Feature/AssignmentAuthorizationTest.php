<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\OrganizationRole;
use App\Exceptions\ConflictException;
use App\Filament\Resources\AssignmentResource;
use App\Filament\Resources\AssignmentResource\Pages\ListAssignments;
use App\Models\Assignment;
use App\Models\Category;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Services\AssignmentService;
use App\Support\AssignmentSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class AssignmentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_null_payee_type_is_rejected(): void
    {
        [$studio, $proposal] = $this->submittedProposal(['payee_type' => null]);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('no payee type');

        app(AssignmentService::class)->accept($proposal, $studio);
    }

    public function test_unknown_payee_type_is_rejected(): void
    {
        [$studio, $proposal] = $this->submittedProposal(['payee_type' => 'collective']);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('unknown payee type');

        app(AssignmentService::class)->accept($proposal, $studio);
    }

    public function test_usd_proposal_is_rejected_and_the_row_is_preserved(): void
    {
        [$studio, $proposal] = $this->submittedProposal([
            'currency' => 'USD',
            'payee_type' => 'freelancer',
        ]);

        try {
            app(AssignmentService::class)->accept($proposal, $studio);
            $this->fail('USD proposals must not be accepted.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('INR', $exception->getMessage());
        }

        $this->assertSame('USD', $proposal->fresh()->currency);
        $this->assertSame(640000, $proposal->fresh()->estimated_cost);
        $this->assertDatabaseCount('assignments', 0);
    }

    public function test_valid_inr_acceptance_matches_the_snapshot(): void
    {
        [$studio, $proposal] = $this->submittedProposal([
            'currency' => 'INR',
            'payee_type' => 'freelancer',
            'estimated_cost' => 9500000,
        ]);

        $assignment = app(AssignmentService::class)->accept($proposal, $studio);

        $this->assertTrue(AssignmentSnapshot::matches($assignment->fresh(['proposal'])));
        $this->assertSame('INR', $assignment->currency);
        $this->assertSame(9500000, $assignment->agreed_budget);
        $this->assertSame('freelancer', $assignment->payee_type?->value);
        $this->assertDatabaseHas('assignment_audit_logs', [
            'assignment_id' => $assignment->id,
            'action' => 'accepted',
            'source' => 'api',
        ]);
    }

    public function test_snapshot_mismatch_is_rejected(): void
    {
        [$studio, $proposal] = $this->submittedProposal([
            'currency' => 'INR',
            'payee_type' => 'freelancer',
        ]);
        $assignment = app(AssignmentService::class)->accept($proposal, $studio);
        $assignment->forceFill(['agreed_budget' => 100])->saveQuietly();

        $this->assertFalse(AssignmentSnapshot::matches($assignment->fresh(['proposal'])));
        $this->assertSame(640000, $proposal->fresh()->estimated_cost);
    }

    public function test_acceptance_rejects_a_snapshot_that_does_not_match_the_proposal(): void
    {
        [$studio, $proposal] = $this->submittedProposal([
            'currency' => 'INR',
            'payee_type' => 'freelancer',
        ]);

        $tamper = true;
        Assignment::created(function (Assignment $assignment) use (&$tamper): void {
            if (! $tamper) {
                return;
            }

            $tamper = false;
            DB::table('assignments')->where('id', $assignment->id)->update(['agreed_budget' => 100]);
        });

        try {
            app(AssignmentService::class)->accept($proposal, $studio);
            $this->fail('Acceptance must reject a snapshot that does not match the proposal.');
        } catch (ConflictException $exception) {
            $this->assertStringContainsString('snapshot', $exception->getMessage());
        }

        $this->assertDatabaseCount('assignments', 0);
        $this->assertSame('submitted', $proposal->fresh()->status->value);
    }

    public function test_an_amount_that_is_not_whole_rupees_is_rejected(): void
    {
        [$studio, $proposal] = $this->submittedProposal([
            'currency' => 'INR',
            'payee_type' => 'freelancer',
            'estimated_cost' => 150,
        ]);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('negotiated amount');

        app(AssignmentService::class)->accept($proposal, $studio);
    }

    public function test_team_manager_can_read_only_their_team_assignment(): void
    {
        [$studio, $provider, $project, $organization] = $this->teamAssignment();
        $manager = $this->member($organization, OrganizationRole::Admin, 'manager@example.com');
        $strangerOrg = Organization::query()->create([
            'name' => 'Other Team',
            'slug' => 'other-team',
            'type' => 'independent_team',
        ]);
        $stranger = $this->member($strangerOrg, OrganizationRole::Owner, 'stranger-manager@example.com');
        $member = $this->member($organization, OrganizationRole::Member, 'member@example.com');

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/v1/assignments')
            ->assertOk()
            ->assertJsonFragment(['project_id' => $project->id]);

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/v1/assignments/'.$this->assignmentId($project))
            ->assertOk();

        $this->actingAs($manager, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$this->assignmentId($project), ['status' => 'cancelled'])
            ->assertForbidden();

        OrganizationMember::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $manager->id)
            ->delete();

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/v1/assignments/'.$this->assignmentId($project))
            ->assertForbidden();

        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/assignments/'.$this->assignmentId($project))
            ->assertForbidden();

        $this->actingAs($member, 'sanctum')
            ->getJson('/api/v1/assignments/'.$this->assignmentId($project))
            ->assertForbidden();

        $this->actingAs($provider, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$this->assignmentId($project), ['status' => 'cancelled'])
            ->assertForbidden();

        $this->actingAs($studio, 'sanctum')
            ->getJson('/api/v1/assignments/'.$this->assignmentId($project))
            ->assertOk();
    }

    public function test_freelancer_assignee_can_read_but_cannot_manage_the_assignment(): void
    {
        [$studio, $proposal] = $this->submittedProposal([
            'currency' => 'INR',
            'payee_type' => 'freelancer',
        ]);
        $assignee = $proposal->user;
        $stranger = User::factory()->create();
        $assignment = app(AssignmentService::class)->accept($proposal, $studio);

        $this->actingAs($assignee, 'sanctum')
            ->getJson('/api/v1/assignments/'.$assignment->id)
            ->assertOk();

        $this->actingAs($assignee, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignment->id, ['status' => 'cancelled'])
            ->assertForbidden();

        $this->actingAs($assignee, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposal->id.'/status', ['status' => 'accepted'])
            ->assertForbidden();

        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/assignments/'.$assignment->id)
            ->assertForbidden();
    }

    public function test_hiring_organization_manager_can_read_and_cancel_the_assignment(): void
    {
        $category = Category::query()->firstOrCreate(['slug' => 'fx-simulation'], [
            'name' => 'FX Simulation',
            'description' => 'Fire, water, and destruction.',
            'sort_order' => 1,
        ]);
        $owner = User::factory()->studio()->create();
        $hiringManager = User::factory()->studio()->create();
        $provider = User::factory()->create();
        $organization = Organization::query()->create([
            'name' => 'Hiring Studio',
            'slug' => 'hiring-studio',
            'type' => 'vfx_studio',
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => OrganizationRole::Owner,
            'is_primary' => true,
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $hiringManager->id,
            'role' => OrganizationRole::Admin,
            'is_primary' => false,
        ]);
        $project = Project::query()->create([
            'owner_user_id' => $owner->id,
            'organization_id' => $organization->id,
            'category_id' => $category->id,
            'title' => 'Hiring Organization Shot',
            'slug' => 'hiring-organization-shot',
            'summary' => 'A project used to prove hiring organization access.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'feature',
            'status' => 'open',
            'budget_min' => 800000,
            'budget_max' => 1200000,
            'currency' => 'INR',
            'published_at' => now(),
        ]);
        $proposal = Proposal::query()->create([
            'project_id' => $project->id,
            'user_id' => $provider->id,
            'status' => 'submitted',
            'role_title' => 'Compositor',
            'letter' => 'I can finish the sequence.',
            'estimated_cost' => 640000,
            'currency' => 'INR',
            'payee_type' => 'freelancer',
            'availability' => 'available',
        ]);
        $assignment = app(AssignmentService::class)->accept($proposal, $hiringManager);

        $this->actingAs($hiringManager, 'sanctum')
            ->getJson('/api/v1/assignments/'.$assignment->id)
            ->assertOk();

        $this->actingAs($hiringManager, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignment->id, ['status' => 'cancelled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('assignment_audit_logs', [
            'assignment_id' => $assignment->id,
            'action' => 'cancelled',
            'source' => 'api',
        ]);
    }

    public function test_admin_and_finance_roles_do_not_manage_projects(): void
    {
        [$studio, $proposal] = $this->submittedProposal([
            'currency' => 'INR',
            'payee_type' => 'freelancer',
        ]);
        $admin = User::factory()->admin()->create();
        $finance = User::factory()->admin()->create();
        $finance->forceFill(['finance_admin' => true])->save();

        $this->assertFalse(Gate::forUser($admin)->allows('finance-admin'));
        $this->assertTrue(Gate::forUser($finance)->allows('finance-admin'));
        $this->assertFalse($admin->managesProject($proposal->project));
        $this->assertFalse($finance->managesProject($proposal->project));

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposal->id.'/status', ['status' => 'accepted'])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposal->id.'/status', ['status' => 'shortlisted'])
            ->assertForbidden();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/projects', [
                'title' => 'Admin Project',
                'summary' => 'An administrator should not publish a project without hiring capability.',
                'overview' => 'Overview',
                'requirements' => 'Requirements',
                'project_type' => 'feature',
                'category_id' => $proposal->project->category_id,
                'status' => 'open',
                'budget_min' => 8000,
                'budget_max' => 12000,
                'currency' => 'INR',
            ])
            ->assertForbidden();

        $this->actingAs($finance, 'sanctum')
            ->patchJson('/api/v1/proposals/'.$proposal->id.'/status', ['status' => 'accepted'])
            ->assertForbidden();

        $assignment = app(AssignmentService::class)->accept($proposal->fresh(), $studio);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/assignments/'.$assignment->id)
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignment->id, ['status' => 'cancelled'])
            ->assertForbidden();

        $this->actingAs($finance, 'sanctum')
            ->patchJson('/api/v1/assignments/'.$assignment->id, ['status' => 'cancelled'])
            ->assertForbidden();
    }

    public function test_filament_cannot_change_status_or_delete_an_assignment(): void
    {
        [, $proposal] = $this->submittedProposal([
            'currency' => 'INR',
            'payee_type' => 'freelancer',
        ]);
        $studio = $proposal->project->owner;
        $assignment = app(AssignmentService::class)->accept($proposal, $studio);
        $admin = User::factory()->admin()->create();

        $this->assertFalse(AssignmentResource::canDelete($assignment));
        $this->assertFalse(AssignmentResource::canDeleteAny());
        $this->assertFalse(AssignmentResource::canEdit($assignment));
        $this->assertFalse(AssignmentResource::canCreate());

        $this->actingAs($admin)->get('/admin/assignments/'.$assignment->id.'/edit')->assertNotFound();

        Livewire::actingAs($admin)
            ->test(ListAssignments::class)
            ->assertTableActionHidden('complete', $assignment)
            ->assertTableActionHidden('cancel', $assignment);

        $this->assertSame('active', $assignment->fresh()->status->value);
        $this->assertDatabaseHas('assignments', ['id' => $assignment->id]);
    }

    public function test_repeated_acceptance_does_not_create_a_second_assignment(): void
    {
        [$studio, $proposal] = $this->submittedProposal([
            'currency' => 'INR',
            'payee_type' => 'freelancer',
        ]);
        $service = app(AssignmentService::class);
        $service->accept($proposal, $studio);
        $proposal->refresh()->update(['status' => 'submitted']);

        try {
            $service->accept($proposal->fresh(), $studio);
            $this->fail('A second acceptance must not create another assignment.');
        } catch (ConflictException) {
            $this->assertSame(1, Assignment::query()->where('proposal_id', $proposal->id)->count());
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: User, 1: Proposal}
     */
    private function submittedProposal(array $overrides): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'fx-simulation'], [
            'name' => 'FX Simulation',
            'description' => 'Fire, water, and destruction.',
            'sort_order' => 1,
        ]);
        $studio = User::factory()->studio()->create();
        $provider = User::factory()->create();
        $project = Project::query()->create([
            'owner_user_id' => $studio->id,
            'category_id' => $category->id,
            'title' => 'Authorization Shot',
            'slug' => 'authorization-shot-'.fake()->unique()->numerify('###'),
            'summary' => 'A feature sequence used to prove assignment authorization.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'feature',
            'status' => 'open',
            'budget_min' => 800000,
            'budget_max' => 1200000,
            'currency' => 'INR',
            'published_at' => now(),
        ]);
        $proposal = Proposal::query()->create(array_merge([
            'project_id' => $project->id,
            'user_id' => $provider->id,
            'status' => 'submitted',
            'role_title' => 'Compositor',
            'letter' => 'I can finish the sequence.',
            'estimated_cost' => 640000,
            'currency' => 'INR',
            'availability' => 'available',
        ], $overrides));

        return [$studio, $proposal];
    }

    /**
     * @return array{0: User, 1: User, 2: Project, 3: Organization}
     */
    private function teamAssignment(): array
    {
        $category = Category::query()->firstOrCreate(['slug' => 'compositing'], [
            'name' => 'Compositing',
            'description' => 'Final image integration.',
            'sort_order' => 2,
        ]);
        $studio = User::factory()->studio()->create();
        $provider = User::factory()->create(['account_type' => AccountType::IndependentTeam]);
        $organization = Organization::query()->create([
            'name' => 'Managed Team',
            'slug' => 'managed-team',
            'type' => 'independent_team',
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $provider->id,
            'role' => OrganizationRole::Owner,
            'is_primary' => true,
        ]);
        $project = Project::query()->create([
            'owner_user_id' => $studio->id,
            'category_id' => $category->id,
            'title' => 'Team Assignment',
            'slug' => 'team-assignment-access',
            'summary' => 'A team assignment used to prove manager access.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'feature',
            'status' => 'assigned',
            'budget_min' => 800000,
            'budget_max' => 1200000,
            'currency' => 'INR',
            'published_at' => now(),
        ]);
        $proposal = Proposal::query()->create([
            'project_id' => $project->id,
            'user_id' => $provider->id,
            'status' => 'accepted',
            'role_title' => 'Team lead',
            'letter' => 'The team can deliver the sequence.',
            'estimated_cost' => 640000,
            'currency' => 'INR',
            'payee_type' => 'team',
            'payee_organization_id' => $organization->id,
            'availability' => 'available',
        ]);
        Assignment::query()->create([
            'project_id' => $project->id,
            'proposal_id' => $proposal->id,
            'payer_user_id' => $studio->id,
            'assignee_user_id' => $provider->id,
            'payee_organization_id' => $organization->id,
            'payee_type' => 'team',
            'status' => 'active',
            'agreed_budget' => 640000,
            'currency' => 'INR',
            'snapshot_version' => 1,
            'accepted_at' => now(),
        ]);

        return [$studio, $provider, $project, $organization];
    }

    private function member(Organization $organization, OrganizationRole $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => $role,
            'is_primary' => false,
        ]);

        return $user;
    }

    private function assignmentId(Project $project): int
    {
        return (int) Assignment::query()->where('project_id', $project->id)->value('id');
    }
}
