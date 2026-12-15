<?php

namespace App\Actions\Bk\Concerns;

use App\Enums\StatusSuratPanggilan;
use App\Models\AmbangPoin;
use App\Models\Santri;
use App\Models\SuratPanggilan;
use App\Models\TindakanSantri;
use App\Support\Pembinaan\PoinDisiplin;

/**
 * Pemicu ambang poin (SPEC §6.7): setiap ambang yang terlampaui memunculkan satu tindakan disiplin per
 * santri per tahun ajaran; ambang "surat panggilan"/"skorsing" otomatis menerbitkan Surat Panggilan Wali
 * bernomor beserta PDF-nya (D-067). Dipanggil di dalam transaksi Action pencatat poin.
 */
trait MemicuAmbang
{
    use MenerbitkanSurat;

    /**
     * @return array{tindakan: list<TindakanSantri>, surat: list<SuratPanggilan>, bersih: int}
     */
    protected function picuAmbang(Santri $santri, int $tahunAjaranId, ?int $userId): array
    {
        $bersih = PoinDisiplin::santri($santri->id, $tahunAjaranId)['bersih'];
        $tindakan = [];
        $surat = [];

        /** @var AmbangPoin $ambang */
        foreach (PoinDisiplin::ambangUntuk($santri->unit_id) as $ambang) {
            if ($bersih < $ambang->poin_minimal) {
                break;
            }

            $sudah = TindakanSantri::query()->withoutGlobalScopes(['unit', 'kelas'])
                ->where('santri_id', $santri->id)
                ->where('tahun_ajaran_id', $tahunAjaranId)
                ->where('ambang_poin_id', $ambang->id)
                ->lockForUpdate()
                ->exists();

            if ($sudah) {
                continue;
            }

            $s = null;

            if ($ambang->tindakan->butuhSurat()) {
                $s = SuratPanggilan::query()->create([
                    'unit_id' => $santri->unit_id,
                    'tahun_ajaran_id' => $tahunAjaranId,
                    'santri_id' => $santri->id,
                    'perihal' => 'Panggilan '.istilah('wali').' — '.$ambang->tindakan->getLabel(),
                    'alasan' => "Poin pelanggaran bersih {$santri->nama} mencapai {$bersih} (ambang {$ambang->poin_minimal}: {$ambang->label}).",
                    'poin' => $bersih,
                    'jadwal_panggil' => $this->jadwalBawaan(),
                    'tempat' => (string) pengaturan('bk.tempat_panggilan', 'Ruang Bimbingan Konseling'),
                    'status' => StatusSuratPanggilan::Draf,
                    'otomatis' => true,
                ]);
                $this->terbitkan($s, $userId);
                $surat[] = $s;
            }

            $tindakan[] = TindakanSantri::query()->create([
                'unit_id' => $santri->unit_id,
                'tahun_ajaran_id' => $tahunAjaranId,
                'santri_id' => $santri->id,
                'ambang_poin_id' => $ambang->id,
                'tindakan' => $ambang->tindakan,
                'poin_saat_itu' => $bersih,
                'tanggal' => today(),
                'surat_panggilan_id' => $s?->id,
                'status' => 'perlu_tindak',
            ]);
        }

        return ['tindakan' => $tindakan, 'surat' => $surat, 'bersih' => $bersih];
    }
}
