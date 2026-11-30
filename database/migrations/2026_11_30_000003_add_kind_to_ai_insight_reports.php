<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ai_insight_reports', function (Blueprint $table): void {
            $table->string('kind', 30)->default('summary')->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_insight_reports', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
