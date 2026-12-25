<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Enums\Semester;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Queries\Akademik\LembarNilai;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class NilaiKetuntasan extends AgentTool
{
    protected string $name = 'nilai_ketuntasan';

    protected string $scope = 'akademik:read';

    /** @var list<string> */
    protected array $izin = ['nilai.view'];

    protected string $description = 'Ketuntasan KKM satu kelas per mapel (dinilai, tuntas, belum tuntas, remedial). Dengan mapel_kelas_id: ditambah daftar santri yang belum tuntas.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'kelas_id' => $schema->integer(),
            'mapel_kelas_id' => $schema->integer()->description('Dari nilai_rekap.'),
            'semester' => $schema->integer()->min(1)->max(2)->description('Bawaan: semester aktif.'),
            'limit' => $schema->integer()->min(1)->max(50),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $satu = $request->get('mapel_kelas_id');

        if ($satu === null && $request->get('kelas_id') === null) {
            return HasilTool::galat('validasi', 'Isi kelas_id atau mapel_kelas_id.');
        }

        $kelas = Kelas::query()->with('tahunAjaran')->findOrFail($satu === null ? (int) $request->get('kelas_id') : (int) MapelKelas::query()->findOrFail((int) $satu)->kelas_id);
        $semester = Semester::tryFrom((int) $request->get('semester')) ?? $kelas->tahunAjaran->semester_aktif;
        $lembar = app(LembarNilai::class);
        $mapel = [];
        $belum = [];

        foreach (MapelKelas::query()->where('kelas_id', $kelas->id)->when($satu !== null, fn ($q) => $q->whereKey((int) $satu))->get() as $mk) {
            $l = $lembar->untuk($mk, $semester);
            $dinilai = array_filter($l['baris'], fn (array $b): bool => $b['rapor'] !== null);
            $gagal = array_filter($dinilai, fn (array $b): bool => $b['tuntas'] === false);
            $mapel[] = ['mapel_kelas_id' => $mk->id, 'mapel' => $l['mapel']->nama, 'kkm' => $l['kkm'], 'final' => $l['final'], 'santri' => count($l['baris']), 'dinilai' => count($dinilai),
                'tuntas' => count($dinilai) - count($gagal), 'belum_tuntas' => count($gagal), 'remedial' => count(array_filter($l['baris'], fn (array $b): bool => $b['remedial'] !== null))];

            if ($satu !== null) {
                $belum = array_map(fn (array $b): array => ['santri_id' => $b['santri_id'], 'nama' => $b['nama'], 'nilai' => $b['rapor'], 'remedial' => $b['remedial']], array_slice(array_values($gagal), 0, $this->batas($request, 25, 50)));
            }
        }

        return HasilTool::ok(['kelas' => Format::rujukan($kelas), 'semester' => $semester->value, 'mapel' => $mapel] + ($satu === null ? [] : ['belum_tuntas' => $belum]));
    }
}
