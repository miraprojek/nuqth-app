<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Jurnal pembalik (void, SPEC §9 butir 2): setiap baris jurnal asal dibalik sisinya.
 */
final class Pembalik
{
    /**
     * @param  list<array{akun_id: int, debit: int, kredit: int, dana: Dana, keterangan?: string|null, santri_id?: int|null}>  $barisAsal
     */
    public static function entri(int $jurnalAsalId, string $nomorAsal, string $tanggal, ?int $unitId, array $barisAsal, string $alasan, ?string $sumberType, ?int $sumberId): DraftJurnal
    {
        $baris = array_map(fn (array $b): BarisJurnal => (new BarisJurnal(
            akunId: $b['akun_id'],
            debit: $b['debit'],
            kredit: $b['kredit'],
            dana: $b['dana'],
            keterangan: $b['keterangan'] ?? null,
            santriId: $b['santri_id'] ?? null,
        ))->dibalik(), $barisAsal);

        return new DraftJurnal($tanggal, "Pembatalan {$nomorAsal}: {$alasan}", SumberJurnal::Pembatalan, $baris, $unitId, $sumberType, $sumberId, $jurnalAsalId);
    }
}
