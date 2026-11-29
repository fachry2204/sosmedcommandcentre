<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inbox_items', function (Blueprint $table): void {
            $table->foreignId('assigned_to')->nullable()->after('channel_account_id')->constrained('users')->nullOnDelete();
            $table->string('priority', 20)->default('normal')->after('status');
            $table->string('workflow_status', 20)->default('open')->after('priority');
            $table->index(['workspace_id', 'workflow_status', 'priority']);
            $table->index(['workspace_id', 'assigned_to', 'workflow_status']);
        });

        Schema::create('inbox_internal_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inbox_item_id')->constrained('inbox_items')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['inbox_item_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_internal_notes');
        Schema::table('inbox_items', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'workflow_status', 'priority']);
            $table->dropIndex(['workspace_id', 'assigned_to', 'workflow_status']);
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn(['priority', 'workflow_status']);
        });
    }
};
