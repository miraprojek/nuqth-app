<?php

namespace App\Integrations\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Google Gemini generateContent (kunci lewat header, bukan query string). */
final class Gemini implements PenyediaAi
{
    public function __construct(private readonly string $kunci, private readonly string $model = 'gemini-2.0-flash', private readonly string $url = 'https://generativelanguage.googleapis.com/v1beta') {}

    public function nama(): string
    {
        return 'gemini:'.$this->model;
    }

    public function jawab(string $sistem, string $pertanyaan): ?string
    {
        try {
            $res = Http::timeout(30)->acceptJson()->withHeaders(['x-goog-api-key' => $this->kunci])
                ->post(rtrim($this->url, '/')."/models/{$this->model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $sistem]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $pertanyaan]]]],
                    'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 600],
                ]);
        } catch (ConnectionException) {
            return null;
        }

        $teks = $res->successful() ? $res->json('candidates.0.content.parts.0.text') : null;

        return is_string($teks) && trim($teks) !== '' ? $teks : null;
    }
}
