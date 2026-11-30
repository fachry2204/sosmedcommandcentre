<?php

namespace Tests\Feature;

use Tests\TestCase;

final class FrontendShellTest extends TestCase
{
    public function test_spa_shell_is_never_cached_by_browsers(): void
    {
        if (!is_file(public_path('frontend/index.html'))) {
            $this->markTestSkipped('Frontend not built.');
        }

        $response = $this->get('/inbox');
        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('must-revalidate', (string) $response->headers->get('Cache-Control'));
    }
}
