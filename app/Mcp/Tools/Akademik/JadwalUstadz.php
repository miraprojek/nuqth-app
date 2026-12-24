<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Enums\Hari;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Jadwal;
use App\Models\Pegawai;
use App\Support\AksesKelas;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class JadwalUstadz extends AgentTool
{
    protected string $name = 'jadwal_ustadz';

    protected string $scope = 'akademik:read';

    /** @var list<string> */
    protected array $izin = ['jadwal.view'];

    protected string $description = 'Jadwal mengajar satu ustadz pada tahun ajaran aktif, rombel Pondok dan Formal sekaligus, urut hari lalu jam. Tanpa pegawai_id = penanggung jawab token.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'pegawai_id' => $schema->integer(),
            'hari' => $schema->string()->description('Nama hari, mis. senin.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $id = $request->get('pegawai_id') ?? ($konteks->actor->userId === null ? null : AksesKelas::pegawaiId($konteks->actor->userId));

        if ($id === null) {
            return HasilTool::galat('validasi', 'Penanggung jawab token bukan pegawai; isi pegawai_id.');
        }

        $pegawai = Pegawai::query()->with('user')->findOrFail((int) $id);
        $jadwal = Jadwal::query()->with(['kelas', 'mapelKelas.mapel', 'jamPelajaran', 'ruang'])
            ->whereHas('mapelKelas', fn ($q) => $q->where('pegawai_id', $pegawai->id))
            ->whereHas('kelas.tahunAjaran', fn ($q) => $q->where('is_aktif', true))
            ->when($request->get('hari'), fn ($q, $h) => $q->where('hari', Hari::dariNama((string) $h)->value ?? 0))
            ->get()->sortBy(fn (Jadwal $j): string => $j->hari->value.$j->jamPelajaran->mulai)->values();

        return HasilTool::ok(['pegawai' => ['id' => $pegawai->id, 'nama' => $pegawai->nama()], 'jadwal' => $jadwal->map(fn (Jadwal $j): array => Format::jadwal($j))->all()]);
    }
}
