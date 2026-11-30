<?php

namespace Tests\Feature;

use App\Mail\WeeklyDigestMail;
use App\Models\ChannelAccount;
use App\Models\InstagramAccountSnapshot;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class DigestTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:Workspace,2:ChannelAccount} */
    private function setUpAccount(string $slug = 'digest', string $username = 'brand'): array
    {
        $user = User::create(['name' => 'Admin', 'email' => $slug.'@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Tim <Sosmed>', 'slug' => $slug, 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-'.$slug,
            'username' => $username, 'status' => 'connected', 'token_ciphertext' => 'test-token']);
        for ($i = 1; $i <= 14; $i++) {
            InstagramAccountSnapshot::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id,
                'snapshot_date' => now(config('app.timezone'))->subDays($i)->toDateString(), 'reach' => $i <= 7 ? 1200 : 1000, 'followers_count' => $i === 1 ? 8000 : null]);
        }

        return [$user, $workspace, $account];
    }

    public function test_settings_are_validated_and_saved(): void
    {
        [$user, $workspace] = $this->setUpAccount();

        $this->actingAs($user)->putJson('/api/v1/digest', ['workspace_id' => $workspace->id, 'enabled' => true, 'emails' => ['not-an-email']])
            ->assertUnprocessable();
        $this->actingAs($user)->putJson('/api/v1/digest', ['workspace_id' => $workspace->id, 'enabled' => true, 'telegram_chat_id' => 'drop table'])
            ->assertUnprocessable();

        $this->actingAs($user)->putJson('/api/v1/digest', ['workspace_id' => $workspace->id, 'enabled' => true, 'emails' => ['Boss@Example.test'], 'telegram_chat_id' => '-100123456'])
            ->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.emails.0', 'boss@example.test')
            ->assertJsonPath('data.telegram_chat_id', '-100123456');
    }

    public function test_test_send_delivers_email_and_telegram_with_escaped_content(): void
    {
        config(['services.telegram.bot_token' => 'bot-test-token']);
        Mail::fake();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        [$user, $workspace] = $this->setUpAccount();

        $this->actingAs($user)->putJson('/api/v1/digest', ['workspace_id' => $workspace->id, 'enabled' => false, 'emails' => ['boss@example.test'], 'telegram_chat_id' => '12345'])->assertOk();
        $this->actingAs($user)->postJson('/api/v1/digest/test', ['workspace_id' => $workspace->id])
            ->assertOk()->assertJsonPath('data.email', true)->assertJsonPath('data.telegram', true);

        Mail::assertSent(WeeklyDigestMail::class, fn ($mail) => $mail->hasTo('boss@example.test') && $mail->sections[0]['username'] === 'brand');
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'botbot-test-token/sendMessage')
                && $request['chat_id'] === '12345'
                && str_contains($request['text'], 'Tim &lt;Sosmed&gt;')
                && str_contains($request['text'], '@brand');
        });
    }

    public function test_scheduled_digest_only_goes_to_enabled_workspaces(): void
    {
        Mail::fake();
        [$user, $enabled] = $this->setUpAccount('on', 'brand_on');
        [, $disabled] = $this->setUpAccount('off', 'brand_off');
        $this->actingAs($user)->putJson('/api/v1/digest', ['workspace_id' => $enabled->id, 'enabled' => true, 'emails' => ['on@example.test']])->assertOk();
        app(\App\Services\Reports\WeeklyDigestService::class)->saveSettings($disabled->id, ['enabled' => false, 'emails' => ['off@example.test'], 'telegram_chat_id' => null]);

        $this->artisan('analytics:weekly-digest')->assertSuccessful();

        Mail::assertSent(WeeklyDigestMail::class, 1);
        Mail::assertSent(WeeklyDigestMail::class, fn ($mail) => $mail->hasTo('on@example.test'));
    }

    public function test_email_view_renders(): void
    {
        [, $workspace] = $this->setUpAccount();
        $sections = app(\App\Services\Reports\WeeklyDigestService::class)->build($workspace);
        $html = (new WeeklyDigestMail($workspace->name, $sections, 'https://app.example.test'))->render();

        $this->assertStringContainsString('@brand', $html);
        $this->assertStringContainsString('Tim &lt;Sosmed&gt;', $html);
        $this->assertStringContainsString('Jangkauan', $html);
    }
}
