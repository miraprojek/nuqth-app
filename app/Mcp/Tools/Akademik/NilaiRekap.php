<?php

namespace App\Mcp\Tools\Akademik;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Kelas;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;

final class NilaiRekap extends AgentTool
{
    protected string $name = 'nilai_rekap';

    protected string $scope = 'akademik:read';

    /** @var list<string> */
    protected array $izin = ['nilai.view'];

    protected string $description = 'Rekap nilai satu kelas semester aktif per mapel: rata-rata, jumlah santri di bawah KKM, dan status penilaian (draft/final).';

    protected function parameter(JsonSchema $schema): array
    {
        return ['kelas_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $kelas = Kelas::query()->with('tahunAjaran')->findOrFail((int) $request->get('kelas_id'));
        $ta = $kelas->tahunAjaran;
        $semester = $ta->semester_aktif->value;

        $baris = DB::table('mapel_kelas as mk')->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->leftJoin('penilaian as p', fn ($j) => $j->on('p.mapel_kelas_id', '=', 'mk.id')->where('p.tahun_ajaran_id', $ta->id)->where('p.semester', $semester))
            ->where('mk.kelas_id', $kelas->id)
            ->select('mk.id', 'm.nama', 'm.kkm as kkm_mapel', 'p.kkm', 'p.status')->orderBy('m.nama')->get();

        $data = $baris->map(function (object $r) use ($ta, $semester): array {
            $kkm = (int) ($r->kkm ?? $r->kkm_mapel ?? 0);
            $per = DB::table('nilai')->whereNull('deleted_at')->where('mapel_kelas_id', $r->id)->where('tahun_ajaran_id', $ta->id)->where('semester', $semester)
                ->groupBy('santri_id')->selectRaw('santri_id, avg(angka) as rata')->get();

            return ['mapel_kelas_id' => (int) $r->id, 'mapel' => $r->nama, 'kkm' => $kkm, 'status' => $r->status ?? 'belum_dibuat',
                'santri_dinilai' => $per->count(), 'rata_rata' => $per->isEmpty() ? null : round((float) $per->avg('rata'), 1),
                'di_bawah_kkm' => $per->filter(fn (object $n): bool => (float) $n->rata < $kkm)->count()];
        })->all();

        return HasilTool::ok(['kelas' => ['id' => $kelas->id, 'nama' => $kelas->nama], 'semester' => $semester, 'mapel' => $data]);
    }
}
