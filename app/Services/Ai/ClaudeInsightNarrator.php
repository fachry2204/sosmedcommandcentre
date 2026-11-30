<?php

namespace App\Services\Ai;

use Anthropic\Client;

/**
 * Turns computed analytics into a narrative summary with recommendations
 * using the Claude API. Only aggregated metrics are sent — never tokens,
 * user names of commenters, or message bodies.
 */
class ClaudeInsightNarrator
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
Anda adalah analis media sosial senior untuk tim yang mengelola akun Instagram.
Anda menerima data analitik agregat (JSON) yang dihitung dari Instagram Graph API.

Tulis laporan insight dalam Bahasa Indonesia dengan format Markdown dan struktur berikut:
## Ringkasan
2–4 kalimat tentang kondisi akun pada periode ini dibanding periode sebelumnya.
## Yang Berjalan Baik
Poin-poin berbasis angka.
## Yang Perlu Diperhatikan
Poin-poin berbasis angka.
## Rekomendasi Aksi (7–14 hari ke depan)
3–6 aksi konkret, masing-masing dengan alasan dari data dan cara mengukurnya.
## Ide Konten
3–5 ide konten spesifik berdasarkan format, topik, dan waktu terbaik dari data.

Aturan:
- Gunakan hanya angka yang ada di data. Jika sebuah metrik bernilai null atau data kurang, katakan bahwa data belum tersedia; jangan mengarang angka.
- Sebutkan persentase perubahan jika tersedia.
- Bila ada data kompetitor, bandingkan secara singkat dan objektif.
- Tulis ringkas dan langsung dapat ditindaklanjuti; hindari jargon yang tidak perlu.
PROMPT;

    public function configured(): bool
    {
        return filled(config('services.anthropic.api_key'));
    }

    public function model(): string
    {
        return (string) config('services.anthropic.model', 'claude-opus-5-5');
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{summary:string, usage:array<string,mixed>, model:string}
     */
    public function summarize(array $payload): array
    {
        $client = new Client(apiKey: (string) config('services.anthropic.api_key'));

        $message = $client->beta->messages->create(
            model: $this->model(),
            maxTokens: 16000,
            system: [['type' => 'text', 'text' => self::SYSTEM_PROMPT, 'cacheControl' => ['type' => 'ephemeral']]],
            messages: [[
                'role' => 'user',
                'content' => "Berikut data analitik akun (JSON):\n\n".json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            ]],
            outputConfig: ['effort' => (string) config('services.anthropic.effort', 'medium')],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        if ($message->stopReason === 'refusal') {
            throw new \RuntimeException('ai_refused');
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') $text .= $block->text;
        }
        if (trim($text) === '') {
            throw new \RuntimeException('ai_empty_response');
        }

        return [
            'summary' => trim($text),
            'model' => (string) $message->model,
            'usage' => [
                'input_tokens' => $message->usage->inputTokens ?? null,
                'output_tokens' => $message->usage->outputTokens ?? null,
            ],
        ];
    }
}
