<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('metric', 40);
            $table->decimal('target_value', 16, 4);
            $table->decimal('start_value', 16, 4)->nullable();
            $table->date('start_date');
            $table->date('deadline');
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'channel_account_id']);
        });

        Schema::create('analytics_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('severity', 20)->default('info');
            $table->string('title', 200);
            $table->text('body');
            $table->string('action_section', 60)->nullable();
            $table->string('dedupe_key', 191);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'dedupe_key']);
            $table->index(['workspace_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_alerts');
        Schema::dropIfExists('analytics_goals');
    }
};
