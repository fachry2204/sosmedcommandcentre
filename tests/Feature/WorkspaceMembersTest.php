<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WorkspaceMembersTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:User,2:User,3:Workspace} owner, admin, member, workspace */
    private function setUpTeam(): array
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'username' => 'owner', 'password' => 'StrongPassword!2026']);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'username' => 'admin', 'password' => 'StrongPassword!2026']);
        $member = User::create(['name' => 'Member', 'email' => 'member@example.test', 'username' => 'member', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Tim', 'slug' => 'tim', 'owner_id' => $owner->id]);
        $workspace->members()->attach($owner->id, ['role' => 'owner']);
        $workspace->members()->attach($admin->id, ['role' => 'admin']);
        $workspace->members()->attach($member->id, ['role' => 'member']);

        return [$owner, $admin, $member, $workspace];
    }

    public function test_owner_adds_new_account_that_can_log_in(): void
    {
        [$owner, , , $workspace] = $this->setUpTeam();

        $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/members", [
            'email' => 'Baru@Example.test', 'name' => 'Pegawai Baru', 'username' => 'pegawai_baru',
            'password' => 'PasswordAwal!2026', 'role' => 'member',
        ])->assertCreated()->assertJsonPath('data.created_account', true);

        $this->assertDatabaseHas('users', ['email' => 'baru@example.test', 'username' => 'pegawai_baru']);
        $this->postJson('/api/v1/auth/login', ['username' => 'pegawai_baru', 'password' => 'PasswordAwal!2026'])->assertOk();

        // Adding an existing user attaches them without a password.
        $other = User::create(['name' => 'Lain', 'email' => 'lain@example.test', 'username' => 'lain', 'password' => 'StrongPassword!2026']);
        $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/members", ['email' => 'lain@example.test', 'role' => 'member'])
            ->assertCreated()->assertJsonPath('data.created_account', false);
        $this->assertTrue($workspace->members()->where('users.id', $other->id)->exists());

        $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/members", ['email' => 'lain@example.test', 'role' => 'member'])->assertUnprocessable();
        $this->actingAs($owner)->postJson("/api/v1/workspaces/{$workspace->id}/members", ['email' => 'nopass@example.test', 'role' => 'member'])->assertUnprocessable();
    }

    public function test_roles_limit_who_can_manage_members(): void
    {
        [$owner, $admin, $member, $workspace] = $this->setUpTeam();
        $base = "/api/v1/workspaces/{$workspace->id}/members";

        // Members can see the team but not change it.
        $this->actingAs($member)->getJson($base)->assertOk()->assertJsonPath('data.can_manage', false);
        $this->actingAs($member)->postJson($base, ['email' => 'x@example.test', 'name' => 'X', 'password' => 'PasswordAwal!2026', 'role' => 'member'])->assertForbidden();

        // Admins add members but cannot grant admin rights or change roles.
        $this->actingAs($admin)->postJson($base, ['email' => 'y@example.test', 'name' => 'Y', 'password' => 'PasswordAwal!2026', 'role' => 'admin'])->assertForbidden();
        $this->actingAs($admin)->postJson($base, ['email' => 'y@example.test', 'name' => 'Y', 'password' => 'PasswordAwal!2026', 'role' => 'member'])->assertCreated();
        $this->actingAs($admin)->patchJson("{$base}/{$member->id}", ['role' => 'admin'])->assertForbidden();

        // Owner changes roles; the owner's own role is fixed.
        $this->actingAs($owner)->patchJson("{$base}/{$member->id}", ['role' => 'admin'])->assertOk();
        $this->assertSame('admin', $workspace->members()->where('users.id', $member->id)->first()->pivot->role);
        $this->actingAs($owner)->patchJson("{$base}/{$owner->id}", ['role' => 'member'])->assertUnprocessable();
    }

    public function test_removals_follow_the_rules(): void
    {
        [$owner, $admin, $member, $workspace] = $this->setUpTeam();
        $base = "/api/v1/workspaces/{$workspace->id}/members";

        // Owner cannot be removed by anyone.
        $this->actingAs($admin)->deleteJson("{$base}/{$owner->id}")->assertUnprocessable();
        // Admin removes a member, but not another admin.
        $this->actingAs($admin)->deleteJson("{$base}/{$member->id}")->assertOk();
        $this->actingAs($owner)->postJson($base, ['email' => 'member@example.test', 'role' => 'member'])->assertCreated();
        $this->actingAs($owner)->deleteJson("{$base}/{$member->id}")->assertOk();
        // Anyone may leave themselves (except the owner).
        $this->actingAs($admin)->deleteJson("{$base}/{$admin->id}")->assertOk()->assertJsonPath('data.left', true);
        $this->assertFalse($workspace->members()->where('users.id', $admin->id)->exists());

        // Outsiders cannot see the workspace team.
        $outsider = User::create(['name' => 'Luar', 'email' => 'luar@example.test', 'username' => 'luar', 'password' => 'StrongPassword!2026']);
        $this->actingAs($outsider)->getJson($base)->assertNotFound();
    }
}
