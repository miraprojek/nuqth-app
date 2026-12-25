<?php

namespace App\Mcp\Tools\Akademik;

use App\Actions\Cbt\SimpanSoalBank;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\BankSoal;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Bank soal tidak punya penanda "perlu ditinjau", jadi soal buatan agent menunggu di antrean R2 (D-236). */
final class SoalBuatDraf extends AgentTool
{
    protected string $name = 'soal_buat_draf';

    protected string $scope = 'soal:draft';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN satu soal ke bank soal CBT. Selalu R2 → masuk bank setelah ditinjau manusia. Kunci jawaban hanya diterima, tidak pernah dikembalikan.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'bank_soal_id' => $schema->integer()->required(),
            'jenis' => $schema->string()->enum(['pg', 'pg_kompleks', 'bs', 'esai'])->required(),
            'pertanyaan' => $schema->string()->max(20000)->required(),
            'opsi' => $schema->array()->items($schema->string())->description('pg/pg_kompleks: 2–6 opsi; bs: 1–20 pernyataan; esai: kosongkan.'),
            'kunci_json' => $schema->array()->items($schema->string())->description('pg/pg_kompleks: huruf opsi yang benar, mis. ["B"]; bs: B atau S per pernyataan, berurutan; esai: teks rubrik.')->required(),
            'level_kognitif' => $schema->string()->enum(['C1', 'C2', 'C3', 'C4', 'C5', 'C6']),
            'arah_teks' => $schema->string()->enum(['auto', 'rtl', 'ltr']),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $bank = BankSoal::query()->with('mapel')->findOrFail((int) $request->get('bank_soal_id'));
        $jenis = (string) $request->get('jenis');
        $opsi = array_values(array_map(strval(...), (array) $request->get('opsi')));
        $kunci = array_values(array_map(strval(...), (array) $request->get('kunci_json')));
        $konteks->ringkasan = "Tambah soal {$jenis} ke bank {$bank->nama} ({$bank->mapel->nama})";

        return $this->jalankan($request, SimpanSoalBank::class, [
            ...$this->ambil($request, ['bank_soal_id', 'jenis', 'pertanyaan', 'level_kognitif', 'arah_teks']),
            'opsi_json' => $jenis === 'esai' ? null : array_map(fn (string $t, int $i): array => ['k' => $jenis === 'bs' ? (string) ($i + 1) : chr(65 + $i), 't' => $t], $opsi, array_keys($opsi)),
            'kunci_json' => match ($jenis) {
                'esai' => ['rubrik' => implode("\n", $kunci), 'kata_kunci' => []],
                'bs' => $kunci === [] ? [] : array_combine(range(1, count($kunci)), $kunci),
                default => $kunci,
            },
        ], Risk::R2);
    }
}
