<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // One row per Instagram account per calendar day (app timezone). Values
        // are stored exactly as Meta returned them; null means "not available",
        // never zero-filled.
        Schema::create('instagram_account_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->constrained()->cascadeOnDelete();
            $table->date('snapshot_date');
            $table->unsignedBigInteger('followers_count')->nullable();
            $table->unsignedBigInteger('follows_count')->nullable();
            $table->unsignedBigInteger('media_count')->nullable();
            $table->integer('new_followers')->nullable();
            $table->unsignedBigInteger('reach')->nullable();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('profile_views')->nullable();
            $table->unsignedBigInteger('accounts_engaged')->nullable();
            $table->unsignedBigInteger('total_interactions')->nullable();
            $table->unsignedBigInteger('website_clicks')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
            $table->unique(['channel_account_id', 'snapshot_date'], 'ig_account_snapshots_account_date_unique');
            $table->index(['workspace_id', 'snapshot_date']);
        });

        // Latest known metrics for each media item.
        Schema::create('instagram_media_metrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->constrained()->cascadeOnDelete();
            $table->string('media_id', 64);
            $table->string('media_type', 40)->nullable();
            $table->string('media_product_type', 40)->nullable();
            $table->text('caption')->nullable();
            $table->string('permalink', 500)->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->unsignedBigInteger('like_count')->nullable();
            $table->unsignedBigInteger('comments_count')->nullable();
            $table->unsignedBigInteger('reach')->nullable();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('saved')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->unsignedBigInteger('total_interactions')->nullable();
            $table->timestamp('metrics_fetched_at')->nullable();
            $table->timestamps();
            $table->unique(['channel_account_id', 'media_id'], 'ig_media_metrics_account_media_unique');
            $table->index(['workspace_id', 'posted_at']);
        });

        Schema::create('competitors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40)->default('instagram');
            $table->string('username', 60);
            $table->string('display_name')->nullable();
            $table->text('profile_picture_url')->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'provider', 'username']);
        });

        Schema::create('competitor_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('competitor_id')->constrained()->cascadeOnDelete();
            $table->date('snapshot_date');
            $table->unsignedBigInteger('followers_count')->nullable();
            $table->unsignedBigInteger('follows_count')->nullable();
            $table->unsignedBigInteger('media_count')->nullable();
            $table->decimal('avg_likes', 14, 2)->nullable();
            $table->decimal('avg_comments', 14, 2)->nullable();
            $table->decimal('engagement_rate', 8, 4)->nullable();
            $table->decimal('posts_per_week', 8, 2)->nullable();
            $table->json('recent_media')->nullable();
            $table->timestamps();
            $table->unique(['competitor_id', 'snapshot_date']);
        });

        Schema::create('ai_insight_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('model', 80);
            $table->longText('summary');
            $table->json('usage')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['ai_insight_reports', 'competitor_snapshots', 'competitors', 'instagram_media_metrics', 'instagram_account_snapshots'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
