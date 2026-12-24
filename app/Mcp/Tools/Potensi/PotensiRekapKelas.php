<?php

namespace App\Mcp\Tools\Potensi;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Queries\Potensi\RekapPotensi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class PotensiRekapKelas extends AgentTool
{
    protected string $name = 'potensi_rekap_kelas';

    protected string $scope = 'potensi:read';

    /** @var list<string> */
    protected array $izin = ['potensi.hasil_semua', 'potensi.hasil_kelas'];

    protected string $description = 'SENSITIF (diaudit). Rekap satu sesi per dimensi (rata-rata, sebaran, strategi mengajar) untuk rombel yang boleh dilihat. Hanya angka kelompok; EQ/SQ tanpa persetujuan wali tidak dihitung; penalaran dan IQ tidak tersedia.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['sesi_id' => $schema->integer()->required(), 'kelas_id' => $schema->integer()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        [$sesi, $kelas] = SesiTerjangkau::temukan($konteks, (int) $request->get('sesi_id'));

        if ($sesi->instrumen->jenis_analisis === 'PENALARAN') {
            return HasilTool::ditolak('izin', 'Hasil tes penalaran tidak tersedia untuk AI agent.');
        }

        if ($request->get('kelas_id') !== null) {
            $kelas = array_values(array_intersect($kelas, [(int) $request->get('kelas_id')]));

            if ($kelas === []) {
                throw new AuthorizationException;
            }
        }

        $r = RekapPotensi::sesi($sesi, $kelas);

        return HasilTool::ok(['sesi' => Format::rujukan($sesi), 'jenis' => $sesi->instrumen->jenis_analisis, 'rombel' => array_values(RekapPotensi::pilihanKelas($sesi, $kelas)), 'peserta' => $r['peserta'], 'selesai' => $r['selesai'], 'bertanda_kualitas' => $r['flag'],
            'teratas' => array_column($r['teratas'], 'nama'), 'dimensi' => array_map(fn (array $d): array => array_diff_key($d, ['kode' => 1]), $r['dimensi'])]);
    }
}
