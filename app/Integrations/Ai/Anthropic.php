<?php

namespace App\Integrations\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Claude lewat Messages API. */
final class Anthropic implements PenyediaAi
{
    public function __construct(private readonly string $kunci, private readonly string $model = 'claude-haiku-5-5', private readonly string $url = 'https://api.anthropic.com') {}

    public function nama(): string
    {
        return 'anthropic:'.$this->model;
    }

    public function jawab(string $sistem, string $pertanyaan): ?string
    {
        try {
            $res = Http::timeout(30)->acceptJson()->withHeaders(['x-api-key' => $this->kunci, 'anthropic-version' => '2023-06-01'])
                ->post(rtrim($this->url, '/').'/v1/messages', [
                    'model' => $this->model, 'max_tokens' => 600, 'system' => $sistem,
                    'messages' => [['role' => 'user', 'content' => $pertanyaan]],
                ]);
        } catch (ConnectionException) {
            return null;
        }

        $teks = $res->successful() ? $res->json('content.0.text') : null;

        return is_string($teks) && trim($teks) !== '' ? $teks : null;
    }
}
