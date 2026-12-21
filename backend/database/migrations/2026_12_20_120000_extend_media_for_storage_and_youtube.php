<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_assets', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('owner_user_id')->constrained()->nullOnDelete();
            $table->string('owner_type')->default('user')->after('organization_id');
            $table->string('source_type')->nullable()->after('kind');
            $table->string('category')->nullable()->after('source_type');
            $table->text('description')->nullable()->after('title');
            $table->string('vfx_category')->nullable()->after('description');
            $table->string('original_filename')->nullable()->after('path');
            $table->string('storage_provider')->nullable()->after('disk');
            $table->string('external_channel_id')->nullable()->after('external_id');
            $table->string('review_status')->nullable()->after('external_channel_id');
            $table->string('visibility')->default('private')->after('review_status');
            $table->string('upload_status')->default('stored')->after('visibility');
            $table->boolean('is_primary')->default(false)->after('upload_status');
            $table->unsignedInteger('display_order')->default(0)->after('is_primary');
            $table->string('content_hash')->nullable()->after('display_order');
            $table->timestamp('submitted_at')->nullable()->after('content_hash');
            $table->timestamp('approved_at')->nullable()->after('submitted_at');
            $table->timestamp('published_at')->nullable()->after('approved_at');

            $table->index(['owner_user_id', 'category']);
            $table->index(['review_status', 'source_type']);
            $table->index(['organization_id', 'visibility']);
            $table->index('content_hash');
        });

        Schema::create('media_review_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $table->string('decision');
            $table->text('notes')->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();

            $table->index(['media_asset_id', 'decided_at']);
        });

        Schema::create('media_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->string('provider')->default('youtube');
            $table->string('channel_id');
            $table->string('video_id');
            $table->string('visibility')->default('public');
            $table->string('status');
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('unpublished_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->unique(['media_asset_id', 'video_id']);
            $table->index(['media_asset_id', 'status']);
        });

        Schema::create('media_consent_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('copyright_ownership');
            $table->boolean('permission_to_publish');
            $table->boolean('nda_confidentiality');
            $table->string('terms_version');
            $table->timestamp('consented_at');
            $table->timestamps();

            $table->unique('media_asset_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_consent_records');
        Schema::dropIfExists('media_publications');
        Schema::dropIfExists('media_review_logs');

        Schema::table('media_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropIndex(['owner_user_id', 'category']);
            $table->dropIndex(['review_status', 'source_type']);
            $table->dropIndex(['organization_id', 'visibility']);
            $table->dropIndex(['content_hash']);
            $table->dropColumn([
                'owner_type',
                'source_type',
                'category',
                'description',
                'vfx_category',
                'original_filename',
                'storage_provider',
                'external_channel_id',
                'review_status',
                'visibility',
                'upload_status',
                'is_primary',
                'display_order',
                'content_hash',
                'submitted_at',
                'approved_at',
                'published_at',
            ]);
        });
    }
};
