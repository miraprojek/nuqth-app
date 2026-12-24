<?php

namespace App\Mcp\Tools\Potensi;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PenyusunProfil;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Bagian penalaran dan IQ (termasuk ringkasan psikolog) tidak pernah keluar ke agent, juga bila penanggung jawabnya BK (D-196). */
final class PotensiProfilSantri extends AgentTool
{
    private const DILARANG = ['iq' => 1, 'penalaran' => 1];

    protected string $name = 'potensi_profil_santri';

    protected string $scope = 'potensi:read';

    /** @var list<string> */
    protected array $izin = ['potensi.hasil_semua', 'potensi.hasil_kelas', 'potensi.hasil_kamar'];

    protected string $description = 'SENSITIF (diaudit). Profil potensi terpadu terbaru satu santri: kecerdasan dominan, gaya belajar, kekuatan EQ/SQ, narasi, dan rekomendasi. Angka IQ dan penalaran tidak pernah tersedia. Wali kelas dan musyrif hanya melihat profil yang sudah disetujui BK.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['santri_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $p = AksesPotensi::profil($konteks->actor)->with(['santri', 'tahunAjaran'])->where('santri_id', (int) $request->get('santri_id'))->latest('tahun_ajaran_id')->latest('semester')->firstOrFail();
        $isi = PenyusunProfil::untukPembaca($p, $konteks->actor);
        $r = array_diff_key($isi['ringkasan'], self::DILARANG);
        $nama = PenyusunProfil::namaDimensi($p);
        $label = fn (string $j, array $kode): array => array_map(fn (string $k): string => $nama[$j][$k] ?? $k, array_values($kode));
        $data = ['santri' => Format::rujukan($p->santri), 'tahun_ajaran' => $p->tahunAjaran->nama, 'semester' => $p->semester->value, 'status' => $p->status->value];

        if (isset($r['km'])) {
            $data['km'] = ['dominan' => $label('km', $r['km']['dominan']), 'label_profil' => $r['km']['label_profil'], 'gaya_belajar' => $r['km']['gaya_belajar'], 'tanda_kualitas' => $r['km']['flag']];
        }

        foreach (['eq', 'sq'] as $j) {
            if (isset($r[$j]) && PersetujuanPotensi::aktif($p->santri_id, strtoupper($j))) {
                $data[$j] = ['kategori' => $r[$j]['kategori_total'], 'kekuatan' => $label($j, $r[$j]['kekuatan']), 'area_kembang' => $label($j, $r[$j]['area_kembang']), 'tanda_kualitas' => $r[$j]['flag']];
            } else {
                unset($isi['narasi'][$j]);
            }
        }

        return HasilTool::ok($data + ['narasi' => array_diff_key($isi['narasi'], self::DILARANG + ['silang' => 1]), 'rekomendasi' => $r['rekomendasi'] ?? []],
            warnings: $p->disetujui() ? [] : ['Profil masih DRAF: belum disetujui BK, jangan disampaikan ke wali.']);
    }
}
