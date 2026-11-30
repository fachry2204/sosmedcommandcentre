<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Stories disappear after 24 hours, so their metrics are captured while live.
        Schema::create('instagram_story_metrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->constrained()->cascadeOnDelete();
            $table->string('media_id', 64);
            $table->string('media_type', 40)->nullable();
            $table->string('permalink', 500)->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->unsignedBigInteger('reach')->nullable();
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('replies')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->unsignedBigInteger('total_interactions')->nullable();
            $table->unsignedBigInteger('taps_forward')->nullable();
            $table->unsignedBigInteger('taps_back')->nullable();
            $table->unsignedBigInteger('exits')->nullable();
            $table->unsignedBigInteger('swipe_forward')->nullable();
            $table->timestamp('metrics_fetched_at')->nullable();
            $table->timestamps();
            $table->unique(['channel_account_id', 'media_id'], 'ig_story_metrics_account_media_unique');
            $table->index(['workspace_id', 'posted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_story_metrics');
    }
};
