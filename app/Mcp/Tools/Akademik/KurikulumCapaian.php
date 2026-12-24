<?php

namespace App\Mcp\Tools\Akademik;

use App\Enums\JalurKurikulum;
use App\Enums\Semester;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\TahunAjaran;
use App\Queries\Kurikulum\CapaianKurikulum;
use App\Support\AksesKelas;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class KurikulumCapaian extends AgentTool
{
    protected string $name = 'kurikulum_capaian';

    protected string $scope = 'kurikulum:read';

    /** @var list<string> */
    protected array $izin = ['capaian_kurikulum.view'];

    protected string $description = 'Capaian silabus dan target pertemuan dari jurnal mengajar, dikelompokkan per jalur, bidang studi, mapel, guru, atau rombel. Pengampu tanpa akses unit hanya melihat mapelnya sendiri.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'tahun_ajaran' => $schema->string()->description('Mis. 2026/2027. Bawaan: tahun ajaran aktif.'),
            'semester' => $schema->integer()->min(1)->max(2),
            'jalur' => $schema->string()->enum(['biasa', 'intensif', 'formal']),
            'rinci' => $schema->string()->enum(['jalur', 'bidang', 'mapel', 'guru', 'rombel']),
            'limit' => $schema->integer()->min(1)->max(50),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $ta = TahunAjaran::query()->when($request->get('tahun_ajaran'), fn ($q, $n) => $q->where('nama', (string) $n), fn ($q) => $q->where('is_aktif', true))->first();

        if ($ta === null) {
            return HasilTool::galat('validasi', 'Tahun ajaran tidak ditemukan. Isi tahun_ajaran, mis. 2026/2027.');
        }

        $actor = $konteks->actor;
        $semester = Semester::tryFrom((int) $request->get('semester')) ?? $ta->semester_aktif;
        $rinci = in_array($request->get('rinci'), ['jalur', 'bidang', 'mapel', 'guru', 'rombel'], true) ? (string) $request->get('rinci') : 'jalur';
        $r = app(CapaianKurikulum::class)->ringkas($ta->nama, $semester, JalurKurikulum::tryFrom((string) $request->get('jalur')),
            $actor->can(AksesKelas::IZIN_UNIT) ? null : ($actor->userId === null ? 0 : AksesKelas::pegawaiId($actor->userId) ?? 0));

        return HasilTool::ok(['tahun_ajaran' => $ta->nama, 'semester' => $semester->value, 'total' => $r['total'], 'mapel_kelas' => $r['mapel_kelas'], 'rencana_disetujui' => $r['rencana_disetujui'],
            'pekan_efektif' => $r['pekan'], 'rinci' => $rinci, 'baris' => array_slice($r[$rinci], 0, $this->batas($request, 25, 50))]);
    }
}
