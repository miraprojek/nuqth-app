<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Jurnal umum (manual) dari baris isian bendahara. Keseimbangan diperiksa DraftJurnal::galat().
 */
final class JurnalUmum
{
    /**
     * @param  list<array{akun_id: int, debit?: int|null, kredit?: int|null, dana?: string|null, keterangan?: string|null}>  $baris
     */
    public static function entri(string $tanggal, ?int $unitId, string $keterangan, array $baris, ?string $sumberType = null, ?int $sumberId = null): DraftJurnal
    {
        $hasil = [];

        foreach ($baris as $b) {
            $hasil[] = new BarisJurnal(
                akunId: (int) $b['akun_id'],
                debit: (int) ($b['debit'] ?? 0),
                kredit: (int) ($b['kredit'] ?? 0),
                dana: Dana::tryFrom((string) ($b['dana'] ?? '')) ?? Dana::TanpaPembatasan,
                keterangan: isset($b['keterangan']) && $b['keterangan'] !== '' ? (string) $b['keterangan'] : null,
            );
        }

        return new DraftJurnal($tanggal, $keterangan, SumberJurnal::Manual, $hasil, $unitId, $sumberType, $sumberId);
    }
}
