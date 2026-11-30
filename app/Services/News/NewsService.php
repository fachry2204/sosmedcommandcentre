<?php

namespace App\Services\News;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Indonesian news from public RSS feeds. The same story reported by several
 * outlets is grouped into one item; "popular" means reported by many outlets,
 * "latest" means most recent. Nothing is stored in the database.
 */
final class NewsService
{
    private const CACHE_KEY = 'news-digest-v1';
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
        foreach ((array) config('news.feeds', []) as $feed) {
            try {
                $response = Http::timeout(15)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; CommandCenter/1.0)'])->get($feed['url']);
                if (!$response->successful()) {
                    $failed[] = $feed['key'];
                    continue;
                }
                array_push($items, ...$this->parse($response->body(), $feed));
            } catch (\Throwable) {
                $failed[] = $feed['key'];
            }
        }

        $now = now()->toIso8601String();
        if ($items === []) {
            return ['status' => 'error', 'reason' => 'news_unavailable', 'updated_at' => $now, 'failed_feeds' => $failed,
                'latest' => [], 'popular' => [], 'categories' => []];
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

        $latest = collect($stories)->sortByDesc(fn ($s) => $s['at']?->timestamp ?? 0)->take(20)->map($serialize)->values()->all();
        $popular = collect($stories)->sortByDesc(fn ($s) => [count($s['outlets']), $s['at']?->timestamp ?? 0])->take(10)->map($serialize)->values()->all();
        $categories = collect($stories)->groupBy('category_key')->map(fn ($group) => [
            'key' => $group->first()['category_key'],
            'label' => $group->first()['category'],
            'count' => $group->count(),
        ])->sortByDesc('count')->values()->all();

        return ['status' => 'ok', 'reason' => null, 'updated_at' => $now, 'failed_feeds' => $failed,
            'latest' => $latest, 'popular' => $popular, 'categories' => $categories];
    }

    /**
     * @param array{key:string,label:string,url:string} $feed
     * @return list<array<string,mixed>>
     */
    public function parse(string $xml, array $feed): array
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

            $source = trim((string) $item->source);
            // Google News appends " - Outlet" to the title; remove it from the headline.
            if ($source === '' && preg_match('/^(.*)\s+-\s+([^-]+)$/u', $raw, $m)) {
                $raw = trim($m[1]);
                $source = trim($m[2]);
            }
            $title = $source !== '' ? (string) preg_replace('/\s+[-–|]\s+'.preg_quote($source, '/').'$/u', '', $raw) : $raw;

            $pub = trim((string) $item->pubDate);
            $out[] = [
                'title' => $title,
                'link' => $link,
                'source' => $source !== '' ? $source : 'Berita',
                'at' => $pub !== '' ? CarbonImmutable::parse($pub)->setTimezone($tz) : null,
                'category' => $feed['label'],
                'category_key' => $feed['key'],
                'tokens' => $this->tokens($title),
            ];
        }

        return $out;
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
