<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Category;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_stats_and_private_records_stay_scoped_to_the_account(): void
    {
        $freelancer = User::factory()->create(['title' => 'Compositor', 'location' => 'Pune']);
        $other = User::factory()->create();

        $this->actingAs($freelancer, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.account_type', 'freelancer')
            ->assertJsonPath('data.profile_complete', true);

        $this->actingAs($other, 'sanctum')
            ->getJson('/api/v1/users/'.$freelancer->id)
            ->assertForbidden();
    }

    public function test_unverified_user_can_open_dashboard_but_cannot_use_marketplace_writes(): void
    {
        $user = User::factory()->unverified()->create(['title' => 'Compositor', 'location' => 'Pune']);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.email_verified', false)
            ->assertJsonPath('data.account_type', 'freelancer');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/projects', ['title' => 'Blocked'])
            ->assertForbidden();
    }

    public function test_provider_can_manage_own_services_and_portfolios(): void
    {
        $provider = User::factory()->create();
        $stranger = User::factory()->create();
        $category = Category::query()->create([
            'name' => 'Compositing',
            'slug' => 'compositing',
            'description' => 'Comp',
            'sort_order' => 1,
        ]);
        $service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Shot finishing',
            'slug' => 'shot-finishing',
            'summary' => 'Finish hero shots.',
            'description' => 'Finish hero shots for delivery.',
            'tools' => ['Nuke'],
            'examples' => ['Beauty comp'],
            'sort_order' => 1,
        ]);

        $created = $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/provider-services', [
                'service_id' => $service->id,
                'title' => 'Hero comp',
                'summary' => 'Beauty and utility passes.',
                'availability' => 'available',
                'price_min' => 20000,
                'price_max' => 40000,
                'currency' => 'INR',
                'is_published' => true,
            ])
            ->assertCreated();

        $listingId = $created->json('data.id');

        $this->actingAs($provider, 'sanctum')
            ->getJson('/api/v1/provider-services')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Hero comp');

        $this->actingAs($stranger, 'sanctum')
            ->patchJson('/api/v1/provider-services/'.$listingId, [
                'service_id' => $service->id,
                'title' => 'Stolen',
            ])
            ->assertForbidden();

        $portfolio = $this->actingAs($provider, 'sanctum')
            ->putJson('/api/v1/portfolios', [
                'title' => 'Glass tower',
                'summary' => 'Destruction beat.',
                'category_id' => $category->id,
            ])
            ->assertCreated();

        $portfolioId = $portfolio->json('data.id');

        $this->actingAs($provider, 'sanctum')
            ->getJson('/api/v1/portfolios')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Glass tower');

        $this->actingAs($stranger, 'sanctum')
            ->deleteJson('/api/v1/portfolios/'.$portfolioId)
            ->assertForbidden();

        $this->actingAs($provider, 'sanctum')
            ->patchJson('/api/v1/portfolios/'.$portfolioId, [
                'title' => 'Glass tower v2',
                'is_published' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_published', false);

        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/portfolios/'.$portfolioId)->assertForbidden();

        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/v1/portfolios/'.$portfolioId)
            ->assertForbidden();

        $this->actingAs($provider, 'sanctum')
            ->getJson('/api/v1/portfolios/'.$portfolioId)
            ->assertOk()
            ->assertJsonPath('data.is_published', false);
    }

    public function test_team_members_cannot_manage_unauthorized_organization_operations(): void
    {
        $owner = User::factory()->create(['account_type' => 'independent_team', 'can_provide_services' => true]);
        $member = User::factory()->create(['account_type' => 'independent_team']);
        $organization = Organization::query()->create([
            'name' => 'North Crew',
            'slug' => 'north-crew',
            'type' => 'independent_team',
        ]);
        OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $owner->id,
            'role' => OrganizationRole::Owner,
            'is_primary' => true,
        ]);
        $membership = OrganizationMember::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => OrganizationRole::Member,
            'is_primary' => true,
        ]);

        $this->actingAs($member, 'sanctum')
            ->getJson('/api/v1/organizations/'.$organization->id.'/members')
            ->assertForbidden();

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/v1/organizations/'.$organization->id.'/invitations', [
                'email' => 'new@example.com',
                'role' => 'member',
            ])
            ->assertForbidden();

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/organizations/'.$organization->id.'/members')
            ->assertOk()
            ->assertJsonPath('data.0.role', 'owner');

        $this->actingAs($owner, 'sanctum')
            ->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$membership->id)
            ->assertOk();

        $ownerMemberId = OrganizationMember::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $owner->id)
            ->value('id');

        $this->actingAs($owner, 'sanctum')
            ->deleteJson('/api/v1/organizations/'.$organization->id.'/members/'.$ownerMemberId)
            ->assertUnprocessable();
    }

    public function test_platform_admin_cannot_list_payments_and_notifications_can_be_marked_read(): void
    {
        $admin = User::factory()->create(['account_type' => 'admin']);
        $user = User::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/payments')
            ->assertForbidden();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 0);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_owner_can_list_draft_projects_and_reopen_a_closed_project(): void
    {
        $owner = User::factory()->create([
            'account_type' => 'production_company',
            'can_hire' => true,
            'can_provide_services' => false,
        ]);
        $category = Category::query()->create([
            'name' => 'Compositing',
            'slug' => 'compositing-owner',
            'description' => 'Comp',
            'sort_order' => 1,
        ]);

        $created = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/projects', [
                'title' => 'Night exterior cleanup',
                'summary' => 'Cleanup and integration for a night exterior sequence.',
                'overview' => 'The production needs a compositor for a night exterior sequence with practical rain.',
                'requirements' => 'Deliver beauty, utility, and matte passes.',
                'category_id' => $category->id,
                'project_type' => 'feature',
                'status' => 'draft',
                'budget_min' => 20000,
                'budget_max' => 40000,
                'currency' => 'INR',
                'deadline' => now()->addMonth()->toDateString(),
                'shot_count' => 12,
            ])
            ->assertCreated();

        $slug = $created->json('data.slug');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/projects?mine=1')
            ->assertOk()
            ->assertJsonPath('data.0.slug', $slug);

        $this->actingAs($owner, 'sanctum')
            ->patchJson('/api/v1/projects/'.$slug, [
                'title' => 'Night exterior cleanup v2',
                'summary' => 'Cleanup and integration for a night exterior sequence.',
            ])
            ->assertOk()
            ->assertJsonPath('data.slug', $slug)
            ->assertJsonPath('data.title', 'Night exterior cleanup v2');

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/projects/'.$slug)
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/close')
            ->assertOk();

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/projects/'.$slug.'/reopen')
            ->assertOk()
            ->assertJsonPath('data.status', 'draft');
    }

    public function test_conversation_attachments_stay_private_to_participants(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $stranger = User::factory()->create();

        $conversation = $this->actingAs($sender, 'sanctum')
            ->postJson('/api/v1/conversations', [
                'participant_ids' => [$recipient->id],
                'subject' => 'Shot notes',
            ])
            ->assertCreated()
            ->json('data.id');

        $message = $this->actingAs($sender, 'sanctum')
            ->post('/api/v1/conversations/'.$conversation.'/messages', [
                'body' => 'Please review the attached plate.',
                'file' => \Illuminate\Http\UploadedFile::fake()->create('plate.txt', 12, 'text/plain'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $messageId = $message->json('data.id');

        $this->actingAs($recipient, 'sanctum')
            ->get('/api/v1/messages/'.$messageId.'/attachment')
            ->assertOk();

        $this->actingAs($stranger, 'sanctum')
            ->get('/api/v1/messages/'.$messageId.'/attachment')
            ->assertForbidden();
    }

    public function test_in_app_notification_is_stored_when_mail_delivery_fails(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.timeout' => 1,
        ]);

        $recipient = User::factory()->create();
        $recipient->notifyNow(new \App\Notifications\ProposalReceived(
            new \App\Models\Proposal([
                'role_title' => 'Compositor',
                'project_id' => 1,
                'user_id' => $recipient->id,
            ])
        ));

        $this->assertSame(1, $recipient->notifications()->count());
        $this->assertSame('A new proposal was submitted.', $recipient->notifications()->first()?->data['message'] ?? null);
    }
}
