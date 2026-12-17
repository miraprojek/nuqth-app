<?php

namespace App\Integrations\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Chat Completions kompatibel OpenAI (OpenAI, Groq, OpenRouter, server lokal) — base URL dapat diganti. */
final class OpenAiKompatibel implements PenyediaAi
{
    public function __construct(
        private readonly string $kunci,
        private readonly string $model = 'gpt-4o-mini',
        private readonly string $url = 'https://api.openai.com/v1',
        private readonly string $kode = 'openai',
    ) {}

    public function kode(): string
    {
        return $this->kode;
    }

    public function nama(): string
    {
        return $this->kode.':'.$this->model;
    }

    public function kirim(string $sistem, array $pesan, int $maksToken, string $fitur = 'umum'): HasilPenyedia
    {
        $riwayat = array_map(fn (array $p): array => ['role' => $p['peran'] === 'asisten' ? 'assistant' : 'user', 'content' => $p['isi']], $pesan);

        try {
            $res = Http::timeout(30)->withToken($this->kunci)->acceptJson()->post(rtrim($this->url, '/').'/chat/completions', [
                'model' => $this->model, 'temperature' => 0.2, 'max_tokens' => $maksToken,
                'messages' => [['role' => 'system', 'content' => $sistem], ...$riwayat],
            ]);
        } catch (ConnectionException) {
            return HasilPenyedia::gagal(HasilPenyedia::JARINGAN);
        }

        if (! $res->successful()) {
            return HasilPenyedia::dariRespons($res);
        }

        $teks = $res->json('choices.0.message.content');

        return is_string($teks) && trim($teks) !== ''
            ? new HasilPenyedia($teks, (int) $res->json('usage.prompt_tokens', 0), (int) $res->json('usage.completion_tokens', 0))
            : HasilPenyedia::gagal(HasilPenyedia::SERVER);
    }
}
