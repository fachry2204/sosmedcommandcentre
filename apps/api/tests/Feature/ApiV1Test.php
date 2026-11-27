<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_api_status(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    public function test_user_can_register_and_receive_workspace_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Command Center Admin',
            'email' => 'admin@example.test',
            'password' => 'StrongPassword!2026',
            'password_confirmation' => 'StrongPassword!2026',
            'workspace_name' => 'Dmasiv Workspace',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['user' => ['id', 'email'], 'workspace' => ['id', 'name'], 'token']]);

        $this->assertDatabaseHas('workspace_user', ['user_id' => $response->json('data.user.id'), 'role' => 'owner']);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'unknown@example.test', 'password' => 'wrong-password'])
            ->assertUnprocessable();
    }
}
