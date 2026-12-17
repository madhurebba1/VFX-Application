<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_type')->default('freelancer')->index();
            $table->boolean('can_hire')->default(false);
            $table->boolean('can_provide_services')->default(false);
            $table->string('status')->default('active')->index();
            $table->string('title')->nullable();
            $table->string('location')->nullable();
            $table->softDeletes();
        });

        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->index();
            $table->string('location')->nullable();
            $table->string('website')->nullable();
            $table->text('about')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('organization_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['organization_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('organization_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->string('email');
            $table->string('role');
            $table->string('token', 80)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index('email');
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('summary');
            $table->text('description');
            $table->json('tools');
            $table->json('examples');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('provider_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('discipline')->nullable();
            $table->string('location')->nullable();
            $table->text('bio')->nullable();
            $table->string('short_description')->nullable();
            $table->unsignedInteger('years_experience')->nullable();
            $table->string('availability')->default('available');
            $table->unsignedInteger('hourly_rate_min')->nullable();
            $table->unsignedInteger('hourly_rate_max')->nullable();
            $table->json('skills')->nullable();
            $table->json('software')->nullable();
            $table->string('showreel_title')->nullable();
            $table->string('showreel_video_id')->nullable();
            $table->timestamps();
        });

        Schema::create('provider_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->text('summary')->nullable();
            $table->unsignedInteger('price_min')->nullable();
            $table->unsignedInteger('price_max')->nullable();
            $table->char('currency', 3)->default('USD');
            $table->timestamps();

            $table->unique(['user_id', 'service_id']);
        });

        Schema::create('studio_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('headline')->nullable();
            $table->text('about')->nullable();
            $table->unsignedInteger('team_size')->nullable();
            $table->string('size_category')->nullable();
            $table->string('founded')->nullable();
            $table->string('location')->nullable();
            $table->json('specializations')->nullable();
            $table->json('services')->nullable();
            $table->string('showreel_title')->nullable();
            $table->string('showreel_video_id')->nullable();
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('summary');
            $table->text('overview');
            $table->text('requirements');
            $table->string('project_type');
            $table->string('status')->index();
            $table->unsignedInteger('budget_min');
            $table->unsignedInteger('budget_max');
            $table->char('currency', 3)->default('USD');
            $table->date('deadline')->nullable()->index();
            $table->unsignedInteger('shot_count')->nullable();
            $table->string('timeline')->nullable();
            $table->boolean('nda_required')->default(false);
            $table->json('skills')->nullable();
            $table->json('software')->nullable();
            $table->json('deliverables')->nullable();
            $table->text('experience_preference')->nullable();
            $table->text('production_details')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('category_id');
            $table->index('organization_id');
            $table->index('owner_user_id');
        });

        Schema::create('project_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('disk');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size');
            $table->timestamps();

            $table->index('project_id');
        });

        Schema::create('portfolios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->timestamps();
        });

        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status')->index();
            $table->string('role_title');
            $table->text('letter');
            $table->string('rate')->nullable();
            $table->unsignedInteger('estimated_cost')->nullable();
            $table->unsignedInteger('estimated_days')->nullable();
            $table->string('availability');
            $table->timestamps();

            $table->index(['project_id', 'user_id', 'status']);
        });

        Schema::create('proposal_portfolio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portfolio_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['proposal_id', 'portfolio_id']);
        });

        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('proposal_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('assignee_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status');
            $table->unsignedInteger('agreed_budget');
            $table->char('currency', 3)->default('USD');
            $table->date('deadline')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index('assignee_user_id');
        });

        Schema::create('deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->index();
            $table->string('disk')->nullable();
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index('assignment_id');
            $table->unique(['assignment_id', 'version']);
        });

        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('portfolio_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->string('disk');
            $table->string('path');
            $table->string('kind');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size');
            $table->string('external_id')->nullable();
            $table->string('title')->nullable();
            $table->timestamps();

            $table->index('portfolio_id');
            $table->index('owner_user_id');
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('subject_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('body');
            $table->timestamps();

            $table->index('subject_user_id');
            $table->index('subject_organization_id');
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('subject')->nullable();
            $table->timestamps();

            $table->index('project_id');
        });

        Schema::create('conversation_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'user_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('subject');
            $table->text('message');
            $table->timestamps();
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE portfolios ADD CONSTRAINT portfolios_one_owner CHECK ((user_id IS NOT NULL AND organization_id IS NULL) OR (user_id IS NULL AND organization_id IS NOT NULL))');
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_one_subject CHECK ((subject_user_id IS NOT NULL AND subject_organization_id IS NULL) OR (subject_user_id IS NULL AND subject_organization_id IS NOT NULL))');
        }

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_user');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('deliverables');
        Schema::dropIfExists('assignments');
        Schema::dropIfExists('proposal_portfolio');
        Schema::dropIfExists('proposals');
        Schema::dropIfExists('portfolios');
        Schema::dropIfExists('project_attachments');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('studio_profiles');
        Schema::dropIfExists('provider_services');
        Schema::dropIfExists('provider_profiles');
        Schema::dropIfExists('services');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('organization_invitations');
        Schema::dropIfExists('organization_members');
        Schema::dropIfExists('organizations');

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'account_type',
                'can_hire',
                'can_provide_services',
                'status',
                'title',
                'location',
            ]);
        });
    }
};
