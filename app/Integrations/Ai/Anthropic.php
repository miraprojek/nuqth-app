<?php

namespace App\Integrations\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Claude lewat Messages API. */
final class Anthropic implements PenyediaAi
{
    public function __construct(private readonly string $kunci, private readonly string $model = 'claude-haiku-5-5', private readonly string $url = 'https://api.anthropic.com') {}

    public function kode(): string
    {
        return 'anthropic';
    }

    public function nama(): string
    {
        return 'anthropic:'.$this->model;
    }

    public function kirim(string $sistem, array $pesan, int $maksToken, string $fitur = 'umum'): HasilPenyedia
    {
        $riwayat = array_map(fn (array $p): array => ['role' => $p['peran'] === 'asisten' ? 'assistant' : 'user', 'content' => $p['isi']], $pesan);

        try {
            $res = Http::timeout(30)->acceptJson()->withHeaders(['x-api-key' => $this->kunci, 'anthropic-version' => '2023-06-01'])
                ->post(rtrim($this->url, '/').'/v1/messages', [
                    'model' => $this->model, 'max_tokens' => $maksToken, 'system' => $sistem, 'messages' => $riwayat,
                ]);
        } catch (ConnectionException) {
            return HasilPenyedia::gagal(HasilPenyedia::JARINGAN);
        }

        if (! $res->successful()) {
            return HasilPenyedia::dariRespons($res);
        }

        $teks = $res->json('content.0.text');

        return is_string($teks) && trim($teks) !== ''
            ? new HasilPenyedia($teks, (int) $res->json('usage.input_tokens', 0), (int) $res->json('usage.output_tokens', 0))
            : HasilPenyedia::gagal(HasilPenyedia::SERVER);
    }
}
