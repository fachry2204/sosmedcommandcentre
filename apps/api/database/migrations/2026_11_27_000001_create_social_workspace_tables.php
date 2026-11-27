<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('workspace_user', function (Blueprint $table): void {
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 32)->default('agent');
            $table->timestamps();
            $table->primary(['workspace_id', 'user_id']);
        });

        Schema::create('channel_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('external_account_id');
            $table->string('display_name')->nullable();
            $table->string('username')->nullable();
            $table->string('status', 32)->default('pending');
            $table->longText('token_ciphertext')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_account_id']);
            $table->index(['workspace_id', 'provider', 'status']);
        });

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $table->string('external_conversation_id');
            $table->string('contact_name')->nullable();
            $table->string('contact_handle')->nullable();
            $table->string('contact_external_id')->nullable();
            $table->string('status', 32)->default('open');
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['channel_account_id', 'external_conversation_id']);
            $table->index(['workspace_id', 'status', 'last_message_at']);
        });

        Schema::create('interactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('type', 32);
            $table->string('direction', 16);
            $table->longText('body')->nullable();
            $table->timestamp('occurred_at');
            $table->string('reply_to_external_id')->nullable();
            $table->boolean('is_answered')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'occurred_at']);
            $table->index(['type', 'direction', 'is_answered']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interactions');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('channel_accounts');
        Schema::dropIfExists('workspace_user');
        Schema::dropIfExists('workspaces');
    }
};
