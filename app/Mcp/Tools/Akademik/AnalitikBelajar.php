<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Kelas;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Queries\Analitik\AnalitikHasilBelajar;
use App\Support\Akademik\AksesNilai;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AnalitikBelajar extends AgentTool
{
    protected string $name = 'analitik_hasil_belajar';

    protected string $scope = 'kurikulum:read';

    /** @var list<string> */
    protected array $izin = ['analitik.view'];

    protected string $description = 'Analitik hasil belajar satu rombel atau satu unit pada tahun ajaran aktif: KPI, ketuntasan per mapel, tren semester, dan santri yang perlu perhatian. Wali kelas hanya kelas perwaliannya.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'kelas_id' => $schema->integer(),
            'unit_id' => $schema->integer()->description('Laporan satu unit; butuh akses nilai seluruh unit.'),
            'jalur' => $schema->string()->enum(['pondok_tmi', 'formal'])->description('Untuk unit_id. Bawaan: menurut jenjang unit.'),
            'semester' => $schema->integer()->min(1)->max(2),
            'limit' => $schema->integer()->min(1)->max(25),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $boleh = AksesNilai::kelasRaporIds($konteks->actor);
        $kelas = $request->get('kelas_id') === null ? null : Kelas::query()->with('tahunAjaran')->when($boleh !== null, fn ($q) => $q->whereIn('id', (array) $boleh))->findOrFail((int) $request->get('kelas_id'));

        if ($kelas === null && $request->get('unit_id') === null) {
            return HasilTool::galat('validasi', 'Isi kelas_id atau unit_id.');
        }

        if ($kelas === null && $boleh !== null) {
            throw new AuthorizationException;
        }

        $unit = Unit::query()->findOrFail($kelas->unit_id ?? (int) $request->get('unit_id'));
        $ta = $kelas->tahunAjaran ?? TahunAjaran::query()->where('unit_id', $unit->id)->where('is_aktif', true)->firstOrFail();
        $jalur = $kelas->tipe_rombel ?? TipeRombel::tryFrom((string) $request->get('jalur')) ?? TipeRombel::bawaan($unit->jenjang);
        $semester = Semester::tryFrom((int) $request->get('semester')) ?? $ta->semester_aktif;
        $r = app(AnalitikHasilBelajar::class)->hitung($jalur, $unit->id, $ta->id, $semester, $kelas?->id);

        return HasilTool::ok(['unit' => Format::rujukan($unit), 'jalur' => $jalur->value, 'semester' => $semester->value, 'sementara' => $r['sementara'], 'rombel' => $r['rombel'], 'kpi' => $r['kpi'], 'kkm' => $r['kkm'],
            'tren' => $r['tren'], 'rumpun' => $r['rumpun'], 'mapel' => $r['mapel'], 'perlu_perhatian' => array_slice($r['ews'], 0, $this->batas($request))]);
    }
}
