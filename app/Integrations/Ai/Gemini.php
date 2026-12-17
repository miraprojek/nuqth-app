<?php

namespace App\Integrations\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Google Gemini generateContent (kunci lewat header, bukan query string). */
final class Gemini implements PenyediaAi
{
    public function __construct(private readonly string $kunci, private readonly string $model = 'gemini-2.0-flash', private readonly string $url = 'https://generativelanguage.googleapis.com/v1beta') {}

    public function kode(): string
    {
        return 'gemini';
    }

    public function nama(): string
    {
        return 'gemini:'.$this->model;
    }

    public function kirim(string $sistem, array $pesan, int $maksToken, string $fitur = 'umum'): HasilPenyedia
    {
        $isi = array_map(fn (array $p): array => ['role' => $p['peran'] === 'asisten' ? 'model' : 'user', 'parts' => [['text' => $p['isi']]]], $pesan);

        try {
            $res = Http::timeout(30)->acceptJson()->withHeaders(['x-goog-api-key' => $this->kunci])
                ->post(rtrim($this->url, '/')."/models/{$this->model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $sistem]]],
                    'contents' => $isi,
                    'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => $maksToken],
                ]);
        } catch (ConnectionException) {
            return HasilPenyedia::gagal(HasilPenyedia::JARINGAN);
        }

        if (! $res->successful()) {
            return HasilPenyedia::dariRespons($res);
        }

        $teks = $res->json('candidates.0.content.parts.0.text');

        return is_string($teks) && trim($teks) !== ''
            ? new HasilPenyedia($teks, (int) $res->json('usageMetadata.promptTokenCount', 0), (int) $res->json('usageMetadata.candidatesTokenCount', 0))
            : HasilPenyedia::gagal(HasilPenyedia::SERVER);
    }
}
