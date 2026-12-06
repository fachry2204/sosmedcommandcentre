<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NewsTest extends TestCase
{
    use RefreshDatabase;

    private const NATION = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"><channel><title>Nasional</title>
<item><title>Harga BBM naik mulai besok - Kompas.com</title><link>https://news.google.com/a</link><pubDate>Mon, 30 Nov 2026 08:00:00 GMT</pubDate><source url="https://kompas.com">Kompas.com</source></item>
<item><title>Harga BBM naik mulai besok - Detik.com</title><link>https://news.google.com/b</link><pubDate>Mon, 30 Nov 2026 09:00:00 GMT</pubDate><source url="https://detik.com">Detik.com</source></item>
</channel></rss>
XML;

    private const ENTERTAINMENT = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"><channel><title>Hiburan</title>
<item><title>Konser musik festival digelar akhir pekan - Antara</title><link>https://news.google.com/c</link><pubDate>Mon, 30 Nov 2026 07:00:00 GMT</pubDate></item>
</channel></rss>
XML;

    private function userWithWorkspace(): array
    {
        $user = User::create(['name' => 'N', 'email' => 'news@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'W', 'slug' => 'w', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);

        return [$user, $workspace];
    }

    public function test_same_story_from_several_outlets_is_grouped_and_ranked(): void
    {
        Cache::flush();
        [$user, $workspace] = $this->userWithWorkspace();
        config(['news.sources' => [
            ['key' => 'gn-nasional', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Nasional', 'url' => 'https://feeds.test/nation'],
            ['key' => 'gn-hiburan', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Hiburan', 'url' => 'https://feeds.test/entertainment'],
        ]]);
        Http::fake([
            'feeds.test/nation' => Http::response(self::NATION),
            'feeds.test/entertainment' => Http::response(self::ENTERTAINMENT),
        ]);

        $data = $this->actingAs($user)->getJson('/api/v1/news?workspace_id='.$workspace->id)->assertOk()->json('data');

        $this->assertSame('ok', $data['status']);
        $bbm = collect($data['popular'])->first();
        $this->assertSame('Harga BBM naik mulai besok', $bbm['title']);
        $this->assertSame(2, $bbm['coverage']);
        $this->assertSame(['Detik.com', 'Kompas.com'], collect($bbm['outlets'])->sort()->values()->all());
        $this->assertSame('Nasional', $bbm['category']);

        // Latest first: the 09:00 story before the 07:00 one.
        $this->assertSame('Harga BBM naik mulai besok', $data['latest'][0]['title']);
        $this->assertSame('Konser musik festival digelar akhir pekan', $data['latest'][1]['title']);
        $this->assertSame('Antara', $data['latest'][1]['source']);
        $this->assertSame(['Hiburan', 'Nasional'], collect($data['categories'])->pluck('label')->sort()->values()->all());
        $this->assertCount(2, $data['categories']);
        // The full list (used for category filters) includes every story, not just the top lists.
        $this->assertCount(2, $data['items']);
        $this->assertSame(['Hiburan', 'Nasional'], collect($data['items'])->pluck('category')->sort()->values()->all());
    }

    public function test_news_outage_is_reported_and_not_cached(): void
    {
        Cache::flush();
        [$user, $workspace] = $this->userWithWorkspace();
        config(['news.sources' => [['key' => 'gn-nasional', 'outlet' => 'Google News', 'type' => 'rss', 'label' => 'Nasional', 'url' => 'https://feeds.test/down']]]);
        Http::fake(['feeds.test/*' => Http::response('', 500)]);

        $this->actingAs($user)->getJson('/api/v1/news?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'error')
            ->assertJsonPath('data.reason', 'news_unavailable')
            ->assertJsonPath('data.failed_feeds.0', 'gn-nasional');

        $this->assertNull(Cache::get('news-digest-v2'));
    }

    public function test_news_requires_workspace_access(): void
    {
        [, $workspace] = $this->userWithWorkspace();
        $outsider = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'StrongPassword!2026']);

        $this->actingAs($outsider)->getJson('/api/v1/news?workspace_id='.$workspace->id)->assertForbidden();
    }
    public function test_publisher_and_gdelt_items_get_outlet_and_guessed_category(): void
    {
        Cache::flush();
        [$user, $workspace] = $this->userWithWorkspace();
        config(['news.sources' => [
            ['key' => 'bbc-id', 'outlet' => 'BBC News Indonesia', 'type' => 'rss', 'label' => null, 'url' => 'https://feeds.test/bbc'],
            ['key' => 'gdelt-id', 'outlet' => 'GDELT', 'type' => 'gdelt', 'label' => null, 'url' => 'https://feeds.test/gdelt'],
        ]]);
        Http::fake([
            'feeds.test/bbc' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><item><title>Timnas Indonesia menang di kualifikasi</title><link>https://www.bbc.com/indonesia/1</link><pubDate>Mon, 30 Nov 2026 10:00:00 GMT</pubDate></item></channel></rss>'),
            'feeds.test/gdelt' => Http::response(json_encode(['articles' => [
                ['url' => 'https://www.detik.com/x', 'title' => 'Harga BBM naik mulai besok', 'seendate' => '20261130T110000Z', 'domain' => 'detik.com'],
            ]])),
        ]);

        $data = $this->actingAs($user)->getJson('/api/v1/news?workspace_id='.$workspace->id)->assertOk()->json('data');

        $byTitle = collect($data['latest'])->keyBy('title');
        $this->assertSame('BBC News Indonesia', $byTitle['Timnas Indonesia menang di kualifikasi']['source']);
        $this->assertSame('Olahraga', $byTitle['Timnas Indonesia menang di kualifikasi']['category']);
        $this->assertSame('detik.com', $byTitle['Harga BBM naik mulai besok']['source']);
        $this->assertSame('Bisnis', $byTitle['Harga BBM naik mulai besok']['category']);
        $this->assertSame('Harga BBM naik mulai besok', $data['latest'][0]['title']);
        $this->assertSame(['BBC News Indonesia', 'GDELT'], $data['sources']);
    }
}
