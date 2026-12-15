<?php

namespace App\Integrations\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Chat Completions kompatibel OpenAI (OpenAI, Groq, OpenRouter, server lokal) — base URL dapat diganti. */
final class OpenAiKompatibel implements PenyediaAi
{
    public function __construct(private readonly string $kunci, private readonly string $model = 'gpt-4o-mini', private readonly string $url = 'https://api.openai.com/v1') {}

    public function nama(): string
    {
        return 'openai:'.$this->model;
    }

    public function jawab(string $sistem, string $pertanyaan): ?string
    {
        try {
            $res = Http::timeout(30)->withToken($this->kunci)->acceptJson()->post(rtrim($this->url, '/').'/chat/completions', [
                'model' => $this->model, 'temperature' => 0.2, 'max_tokens' => 600,
                'messages' => [['role' => 'system', 'content' => $sistem], ['role' => 'user', 'content' => $pertanyaan]],
            ]);
        } catch (ConnectionException) {
            return null;
        }

        $teks = $res->successful() ? $res->json('choices.0.message.content') : null;

        return is_string($teks) && trim($teks) !== '' ? $teks : null;
    }
}
