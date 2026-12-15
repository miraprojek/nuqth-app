<?php

namespace App\Accounting;

use App\Accounting\PostingRules\Pembalik;
use App\Agent\ActorContext;
use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\JurnalBaris;
use App\Models\PeriodeAkuntansi;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya jalan menyimpan jurnal (SPEC §9). Menegakkan aturan keras:
 * seimbang (total & per dana), minimal 2 baris, akun posting aktif, periode belum ditutup.
 * Dipanggil oleh Action keuangan di dalam transaksi DB ActionRunner.
 */
final class JurnalPoster
{
    /**
     * @throws ValidationException
     */
    public function posting(DraftJurnal $draft): Jurnal
    {
        $galat = $draft->galat();

        if ($galat !== []) {
            throw ValidationException::withMessages(['jurnal' => $galat]);
        }

        $this->pastikanAkun($draft);
        $this->pastikanPeriodeTerbuka($draft->tanggal);

        $tanggal = Carbon::parse($draft->tanggal);
        $actor = ActorContext::current();

        $jurnal = Jurnal::query()->create([
            'nomor' => Penomoran::berikut('jurnal', $draft->sumber->awalan().'-'.$tanggal->format('Ym').'-'),
            'tanggal' => $draft->tanggal,
            'keterangan' => mb_substr($draft->keterangan, 0, 255),
            'sumber' => $draft->sumber,
            'sumber_type' => $draft->sumberType,
            'sumber_id' => $draft->sumberId,
            'unit_id' => $draft->unitId,
            'status' => Jurnal::POSTED,
            'void_of_id' => $draft->voidOfId,
            'total' => $draft->totalDebit(),
            'dibuat_oleh' => $actor?->userId,
            'kanal' => $actor?->channel->value ?? 'system',
        ]);

        $baris = [];

        foreach ($draft->baris as $i => $b) {
            $baris[] = [
                'jurnal_id' => $jurnal->id,
                'akun_id' => $b->akunId,
                'debit' => $b->debit,
                'kredit' => $b->kredit,
                'unit_id' => $draft->unitId,
                'dana' => $b->dana->value,
                'keterangan' => $b->keterangan !== null ? mb_substr($b->keterangan, 0, 255) : null,
                'santri_id' => $b->santriId,
                'urutan' => $i + 1,
            ];
        }

        foreach (array_chunk($baris, 500) as $potongan) {
            JurnalBaris::query()->insert($potongan);
        }

        return $jurnal;
    }

    /**
     * Buat jurnal pembalik untuk jurnal terposting lalu tandai jurnal asal `void` (SPEC §9 butir 2).
     * Tanggal pembalik = tanggal asal bila periodenya masih terbuka; bila sudah ditutup → hari ini.
     *
     * @throws ValidationException
     */
    public function balik(Jurnal $asal, string $alasan, ?string $tanggal = null): Jurnal
    {
        $asal = Jurnal::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail($asal->id);

        if ($asal->isVoid() || $asal->dibalik_oleh_id !== null) {
            throw ValidationException::withMessages(['jurnal' => "Jurnal {$asal->nomor} sudah dibatalkan."]);
        }

        $tanggal ??= $this->periodeTerbuka($asal->tanggal->toDateString())
            ? $asal->tanggal->toDateString()
            : Carbon::today()->toDateString();

        $barisAsal = $asal->baris()->get()->map(fn (JurnalBaris $b): array => [
            'akun_id' => $b->akun_id,
            'debit' => $b->debit,
            'kredit' => $b->kredit,
            'dana' => $b->dana,
            'keterangan' => $b->keterangan,
            'santri_id' => $b->santri_id,
        ])->values()->all();

        $pembalik = $this->posting(Pembalik::entri($asal->id, $asal->nomor, $tanggal, $asal->unit_id, $barisAsal, $alasan, $asal->sumber_type, $asal->sumber_id));

        $asal->forceFill(['status' => Jurnal::VOID, 'dibalik_oleh_id' => $pembalik->id])->save();

        return $pembalik;
    }

    public function periodeTerbuka(string $tanggal): bool
    {
        $t = Carbon::parse($tanggal);

        return ! PeriodeAkuntansi::query()
            ->where('tahun', $t->year)->where('bulan', $t->month)
            ->where('status', PeriodeAkuntansi::DITUTUP)
            ->exists();
    }

    /**
     * @throws ValidationException
     */
    private function pastikanPeriodeTerbuka(string $tanggal): void
    {
        $t = Carbon::parse($tanggal);

        $periode = PeriodeAkuntansi::query()->firstOrCreate(
            ['tahun' => $t->year, 'bulan' => $t->month],
            ['status' => PeriodeAkuntansi::TERBUKA],
        );

        if ($periode->ditutup()) {
            throw ValidationException::withMessages([
                'jurnal' => "Periode {$periode->label()} sudah ditutup; tidak dapat menerima posting baru.",
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function pastikanAkun(DraftJurnal $draft): void
    {
        $ids = array_values(array_unique(array_map(fn (BarisJurnal $b): int => $b->akunId, $draft->baris)));
        $akun = Akun::query()->whereIn('id', $ids)->get(['id', 'kode', 'nama', 'is_header', 'is_aktif'])->keyBy('id');

        foreach ($ids as $id) {
            $a = $akun->get($id);

            if ($a === null) {
                throw ValidationException::withMessages(['jurnal' => 'Akun tidak ditemukan di bagan akun.']);
            }

            if ($a->is_header) {
                throw ValidationException::withMessages(['jurnal' => "Akun {$a->label()} adalah akun header dan tidak dapat diposting."]);
            }

            if (! $a->is_aktif) {
                throw ValidationException::withMessages(['jurnal' => "Akun {$a->label()} nonaktif."]);
            }
        }
    }
}
