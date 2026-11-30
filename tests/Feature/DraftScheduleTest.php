<?php

namespace Tests\Feature;

use App\Models\ContentDraft;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DraftScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduled_time_sent_in_utc_keeps_the_same_instant(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        date_default_timezone_set('Asia/Jakarta');
        $user = User::create(['name' => 'A', 'email' => 'a@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'W', 'slug' => 'w', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $draft = ContentDraft::create(['workspace_id' => $workspace->id, 'format' => 'reels', 'title' => 'T', 'status' => 'draft']);

        // Browser sends 13:00 WIB as 06:00Z.
        $this->actingAs($user)->patchJson("/api/v1/drafts/{$draft->id}", ['status' => 'scheduled', 'scheduled_at' => '2026-12-01T06:00:00.000Z'])->assertOk();

        $this->assertSame('2026-12-01T06:00:00+00:00', $draft->fresh()->scheduled_at->utc()->toIso8601String());
    }
}
