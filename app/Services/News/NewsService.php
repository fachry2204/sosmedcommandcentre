<?php

namespace App\Services\News;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Indonesian news from several public sources (RSS feeds and the GDELT article list).
 * The same story reported by several outlets is grouped into one item; "popular" means
 * reported by many outlets, "latest" means most recent. Nothing is stored in the database.
 */
final class NewsService
{
    private const CACHE_KEY = 'news-digest-v3';
    private const STOPWORDS = ['yang', 'untuk', 'dengan', 'dari', 'dalam', 'akan', 'juga', 'saja', 'atau', 'sudah', 'belum', 'tidak', 'ini', 'itu', 'ada', 'pada', 'oleh', 'kata', 'the', 'and', 'for', 'dan', 'di', 'ke'];

    /** @return array<string,mixed> */
    public function digest(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) return $cached;

        $fresh = $this->build();
        if ($fresh['status'] === 'ok') {
            Cache::put(self::CACHE_KEY, $fresh, now()->addMinutes((int) config('news.cache_minutes', 15)));
        }

        return $fresh;
    }

    /** @return array<string,mixed> */
    public function build(): array
    {
        $items = [];
        $failed = [];
        foreach ((array) config('news.sources', []) as $source) {
            try {
                $response = Http::timeout(15)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; CommandCenter/1.0)'])->get($source['url']);
                if (!$response->successful()) {
                    $failed[] = $source['key'];
                    continue;
                }
                $parsed = ($source['type'] ?? 'rss') === 'gdelt'
                    ? $this->parseGdelt($response->body(), $source)
                    : $this->parseRss($response->body(), $source);
                array_push($items, ...$parsed);
            } catch (\Throwable) {
                $failed[] = $source['key'];
            }
        }

        $now = now()->toIso8601String();
        if ($items === []) {
            return ['status' => 'error', 'reason' => 'news_unavailable', 'updated_at' => $now, 'failed_feeds' => $failed,
                'sources' => [], 'items' => [], 'latest' => [], 'popular' => [], 'categories' => []];
        }

        $stories = $this->cluster($items);
        $serialize = fn (array $s) => [
            'title' => $s['title'],
            'link' => $s['link'],
            'source' => $s['source'],
            'outlets' => array_slice($s['outlets'], 0, 5),
            'coverage' => count($s['outlets']),
            'category' => $s['category'],
            'category_key' => $s['category_key'],
            'published_at' => $s['at']?->toIso8601String(),
        ];

        // Every story is sent (newest first) so the client can filter by category and sort by date or popularity.
        $items = collect($stories)->sortByDesc(fn ($s) => $s['at']?->timestamp ?? 0)->take(300)->map($serialize)->values()->all();
        $latest = array_slice($items, 0, 20);
        $popular = collect($items)->sortByDesc(fn ($s) => [$s['coverage'], $s['published_at'] ?? ''])->take(10)->values()->all();
        $categories = collect($stories)->groupBy('category_key')->map(fn ($group) => [
            'key' => $group->first()['category_key'],
            'label' => $group->first()['category'],
            'count' => $group->count(),
        ])->sortByDesc('count')->values()->all();

        return [
            'status' => 'ok', 'reason' => null, 'updated_at' => $now, 'failed_feeds' => $failed,
            'sources' => collect((array) config('news.sources', []))->pluck('outlet')->unique()->values()->all(),
            'items' => $items, 'latest' => $latest, 'popular' => $popular, 'categories' => $categories,
        ];
    }

    /**
     * @param array<string,mixed> $source
     * @return list<array<string,mixed>>
     */
    public function parseRss(string $xml, array $source): array
    {
        if (!function_exists('simplexml_load_string')) throw new \RuntimeException('xml_unavailable');
        libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        if ($doc === false || !isset($doc->channel)) return [];

        $tz = config('app.timezone', 'UTC');
        $out = [];
        foreach ($doc->channel->item as $item) {
            $raw = trim((string) $item->title);
            $link = trim((string) $item->link);
            if ($raw === '' || $link === '') continue;

            $source_name = trim((string) $item->source);
            // Google News appends " - Outlet" to the title; remove it from the headline.
            if ($source_name === '' && preg_match('/^(.*)\s+-\s+([^-]+)$/u', $raw, $m)) {
                $raw = trim($m[1]);
                $source_name = trim($m[2]);
            }
            $title = $source_name !== '' ? (string) preg_replace('/\s+[-–|]\s+'.preg_quote($source_name, '/').'$/u', '', $raw) : $raw;
            $pub = trim((string) $item->pubDate);

            $out[] = $this->item($title, $link, $source_name !== '' ? $source_name : (string) ($source['outlet'] ?? 'Berita'), $pub !== '' ? $this->parseDate($pub, $tz) : null, $source);
        }

        return $out;
    }

    /**
     * GDELT artlist JSON: {"articles":[{"url","title","seendate":"20261130T080000Z","domain"}]}
     *
     * @param array<string,mixed> $source
     * @return list<array<string,mixed>>
     */
    public function parseGdelt(string $json, array $source): array
    {
        $tz = config('app.timezone', 'UTC');
        $out = [];
        foreach ((array) json_decode($json, true)['articles'] ?? [] as $article) {
            $title = trim((string) ($article['title'] ?? ''));
            $link = trim((string) ($article['url'] ?? ''));
            if ($title === '' || $link === '') continue;
            $at = isset($article['seendate']) ? CarbonImmutable::createFromFormat('Ymd\THis\Z', (string) $article['seendate'], 'UTC')->setTimezone($tz) : null;
            $out[] = $this->item($title, $link, (string) ($article['domain'] ?? $source['outlet'] ?? 'Berita'), $at, $source);
        }

        return $out;
    }

    /** @param array<string,mixed> $source @return array<string,mixed> */
    private function item(string $title, string $link, string $outlet, ?CarbonImmutable $at, array $source): array
    {
        $category = $source['label'] ?? $this->classify($title);

        return [
            'title' => $title,
            'link' => $link,
            'source' => $outlet,
            'at' => $at,
            'category' => $category,
            'category_key' => Str::slug($category),
            'tokens' => $this->tokens($title),
        ];
    }

    private function parseDate(string $value, string $tz): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($value)->setTimezone($tz);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Guesses a category from the headline; 'Umum' when no keyword matches. */
    public function classify(string $title): string
    {
        $text = mb_strtolower($title);
        foreach ((array) config('news.keywords', []) as $category => $words) {
            foreach ($words as $word) {
                // Whole words only: 'ai' must not match inside 'mulai'.
                if (preg_match('/(?<!\p{L})'.preg_quote($word, '/').'(?!\p{L})/u', $text) === 1) return (string) $category;
            }
        }

        return 'Umum';
    }

    /**
     * Groups articles about the same story (Jaccard similarity of headline words).
     *
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    private function cluster(array $items): array
    {
        usort($items, fn ($a, $b) => ($b['at']?->timestamp ?? 0) <=> ($a['at']?->timestamp ?? 0));
        $stories = [];
        foreach ($items as $item) {
            $match = null;
            foreach ($stories as $i => $story) {
                if ($this->similarity($story['tokens'], $item['tokens']) >= 0.6) { $match = $i; break; }
            }
            if ($match === null) {
                $stories[] = $item + ['outlets' => [$item['source']]];
                continue;
            }
            if (!in_array($item['source'], $stories[$match]['outlets'], true)) {
                $stories[$match]['outlets'][] = $item['source'];
            }
        }

        return $stories;
    }

    /** @return list<string> */
    private function tokens(string $title): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title)) ?: [];

        return array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) >= 3 && !in_array($w, self::STOPWORDS, true))));
    }

    /** @param list<string> $a @param list<string> $b */
    private function similarity(array $a, array $b): float
    {
        if ($a === [] || $b === []) return 0.0;
        $shared = count(array_intersect($a, $b));

        return $shared / count(array_unique(array_merge($a, $b)));
    }
}
