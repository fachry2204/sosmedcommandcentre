<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });
        Schema::create('cache_locks', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });

        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('job_batches', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });
        Schema::create('failed_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('workspaces', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->json('settings')->nullable();
            $table->timestamps();
        });
        Schema::create('workspace_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40)->default('member');
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::create('channel_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('external_account_id');
            $table->string('display_name')->nullable();
            $table->string('username')->nullable();
            $table->text('token_ciphertext');
            $table->timestamp('token_expires_at')->nullable();
            $table->json('scopes')->nullable();
            $table->json('metadata')->nullable();
            $table->string('status', 30)->default('connected');
            $table->timestamps();
            $table->unique(['workspace_id', 'provider', 'external_account_id'], 'channel_accounts_workspace_provider_uid_unique');
            $table->index(['workspace_id', 'provider', 'status']);
        });

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('external_conversation_id');
            $table->string('contact_name')->nullable();
            $table->string('contact_handle')->nullable();
            $table->string('contact_external_id')->nullable();
            $table->string('status', 30)->default('open');
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['channel_account_id', 'external_conversation_id'], 'conversations_account_external_unique');
            $table->index(['workspace_id', 'status', 'last_message_at']);
        });

        Schema::create('interactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('provider_message_id')->nullable();
            $table->string('type', 30);
            $table->string('direction', 20);
            $table->text('body')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->string('reply_to_external_id')->nullable();
            $table->boolean('is_answered')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'occurred_at']);
            $table->index(['type', 'direction', 'is_answered']);
        });

        Schema::create('inbox_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('provider_item_id');
            $table->string('conversation_id')->nullable();
            $table->string('sender_id')->nullable();
            $table->string('sender_username')->nullable();
            $table->string('sender_name')->nullable();
            $table->text('body')->nullable();
            $table->json('context')->nullable();
            $table->json('raw_payload')->nullable();
            $table->string('status', 30)->default('unanswered');
            $table->boolean('is_read')->default(false);
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
            $table->unique(['channel_account_id', 'provider_item_id'], 'inbox_items_account_provider_item_unique');
            $table->index(['workspace_id', 'type', 'status', 'is_read']);
            $table->index(['workspace_id', 'occurred_at']);
        });

        Schema::create('content_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('format', 30)->default('reels');
            $table->string('title');
            $table->text('caption')->nullable();
            $table->json('media')->nullable();
            $table->string('status', 30)->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('reply_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('body');
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::create('workspace_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->json('value');
            $table->timestamps();
            $table->unique(['workspace_id', 'key']);
        });

        Schema::create('provider_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 40);
            $table->string('event_key')->unique();
            $table->json('payload');
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->string('processing_status', 30)->default('received');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['provider_webhook_events', 'workspace_settings', 'reply_templates', 'content_drafts', 'inbox_items', 'interactions', 'conversations', 'channel_accounts', 'workspace_user', 'workspaces', 'personal_access_tokens', 'failed_jobs', 'job_batches', 'jobs', 'cache_locks', 'cache', 'sessions', 'password_reset_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
