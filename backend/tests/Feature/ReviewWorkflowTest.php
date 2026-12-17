<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Category;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_reviews_the_owner_when_the_project_has_no_organization(): void
    {
        $owner = User::factory()->studio()->create();
        $provider = User::factory()->create();
        $stranger = User::factory()->create();
        $category = Category::query()->create([
            'name' => 'Compositing',
            'slug' => 'vfx-compositing',
            'description' => 'Shot finishing.',
            'sort_order' => 5,
        ]);
        $project = Project::query()->create([
            'owner_user_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Owner Only Sequence',
            'slug' => 'owner-only-sequence',
            'summary' => 'A sequence posted by the hiring user without an organization.',
            'overview' => 'Overview',
            'requirements' => 'Requirements',
            'project_type' => 'short',
            'status' => 'assigned',
            'budget_min' => 400000,
            'budget_max' => 600000,
            'currency' => 'USD',
            'shot_count' => 3,
            'published_at' => now(),
        ]);
        $assignment = Assignment::query()->create([
            'project_id' => $project->id,
            'assignee_user_id' => $provider->id,
            'status' => 'active',
            'agreed_budget' => 400000,
            'currency' => 'USD',
            'started_at' => now(),
        ]);

        $payload = [
            'assignment_id' => $assignment->id,
            'subject_user_id' => $owner->id,
            'rating' => 5,
            'body' => 'Clear notes and the plates were ready on time.',
        ];

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/reviews', $payload)
            ->assertStatus(409);

        $assignment->update(['status' => 'completed', 'completed_at' => now()]);

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/reviews', $payload)
            ->assertStatus(409);

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/reviews', $payload)
            ->assertCreated()
            ->assertJsonPath('data.subject_user_id', $owner->id)
            ->assertJsonPath('data.subject_organization_id', null);

        $this->actingAs($provider, 'sanctum')
            ->postJson('/api/v1/reviews', $payload)
            ->assertStatus(409);

        $this->assertDatabaseCount('reviews', 1);
    }
}
