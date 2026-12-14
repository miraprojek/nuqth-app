<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiranOtomatis;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\HasilPerangkat;
use App\Enums\MetodeAbsen;
use App\Enums\StatusKartuRfid;
use App\Models\KartuRfid;
use App\Models\Pegawai;
use App\Models\PerangkatAbsen;
use App\Models\Santri;
use App\Models\TempelRfid;
use Carbon\CarbonImmutable;

/**
 * Satu tempel kartu RFID di pembaca/kiosk (SPEC §6.4 "Kartu RFID/QR"). R1, hanya aktor perangkat.
 *
 * Setiap tempel — berhasil atau ditolak — dicatat di riwayat tempel (`rfid_taps`). Riwayat itu log tersendiri,
 * jadi tempel tidak menambah baris audit (D-044).
 *
 * Input: uid, waktu? (Y-m-d H:i:s, hari ini; untuk pembaca yang menyangga tempel saat jaringan putus).
 */
final class TempelKartu extends Action
{
    use MencatatKehadiranOtomatis;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tempel kartu RFID';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isPerangkat();
    }

    public function rules(array $input): array
    {
        return [
            'uid' => ['required', 'string', 'max:64'],
            'waktu' => ['nullable', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $perangkat = PerangkatAbsen::query()->withoutGlobalScopes()->findOrFail((int) $actor->perangkatId);
        $mentah = mb_substr(strtoupper(trim((string) $input['uid'])), 0, 32);
        $uid = KartuRfid::normalisasiUid($input['uid']);
        $sekarang = CarbonImmutable::now();
        $waktu = isset($input['waktu']) ? CarbonImmutable::parse((string) $input['waktu']) : $sekarang;
        $kartu = null;
        $orang = null;

        $hasil = match (true) {
            $uid === null => self::hasil(HasilPerangkat::Ditolak, 'Format nomor kartu tidak dikenal.'),
            ! $waktu->isSameDay($sekarang) || $waktu->greaterThan($sekarang->addMinutes(5)) => self::hasil(HasilPerangkat::Ditolak, 'Waktu tempel di luar hari ini; tidak dicatat sebagai kehadiran.'),
            default => null,
        };

        if ($hasil === null) {
            $kartu = KartuRfid::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('uid', $uid)->first();
            $orang = $kartu?->pemilik_type->cari($kartu->pemilik_id);

            $hasil = match (true) {
                $kartu === null => self::hasil(HasilPerangkat::Ditolak, 'Kartu belum terdaftar.'),
                $kartu->status === StatusKartuRfid::Hilang => self::hasil(HasilPerangkat::Ditolak, 'Kartu dilaporkan hilang dan diblokir. Hubungi petugas.'),
                $kartu->status !== StatusKartuRfid::Aktif => self::hasil(HasilPerangkat::Ditolak, 'Kartu tidak aktif.'),
                $orang === null => self::hasil(HasilPerangkat::Ditolak, 'Pemilik kartu tidak ditemukan.'),
                default => $this->ulangan($kartu, $waktu) ?? $this->terapkanMode($perangkat, $orang, MetodeAbsen::Rfid, $waktu, $actor),
            };
        }

        TempelRfid::query()->create([
            'perangkat_id' => $perangkat->id,
            'rfid_card_id' => $kartu?->id,
            'uid' => $uid ?? ($mentah !== '' ? $mentah : '?'),
            'pemilik_type' => $kartu?->pemilik_type,
            'pemilik_id' => $kartu?->pemilik_id,
            'unit_id' => $orang->unit_id ?? $perangkat->unit_id,
            'waktu' => $waktu,
            'hasil' => $hasil['hasil'],
            'alasan' => $hasil['hasil']->berhasil() ? null : mb_substr($hasil['pesan'], 0, 255),
            'ref_type' => $hasil['ref']?->getMorphClass(),
            'ref_id' => $hasil['ref']?->getKey(),
        ]);

        $perangkat->forceFill(['terakhir_aktif' => $sekarang])->saveQuietly();

        return ActionResult::ok(
            data: [
                'hasil' => $hasil['hasil']->value,
                'berhasil' => $hasil['hasil']->berhasil(),
                'pesan' => $hasil['pesan'],
                'nama' => match (true) {
                    $orang instanceof Santri => $orang->nama,
                    $orang instanceof Pegawai => $orang->nama(),
                    default => null,
                },
                'waktu' => $waktu->format('H:i'),
            ],
            before: [],
            after: [],
            message: $hasil['pesan'],
        );
    }

    /**
     * Tempel ganda dalam jeda (`absensi.jeda_tempel_detik`) tidak diproses lagi.
     *
     * @return array{hasil: HasilPerangkat, pesan: string, ref: null}|null
     */
    private function ulangan(KartuRfid $kartu, CarbonImmutable $waktu): ?array
    {
        $jeda = (int) pengaturan('absensi.jeda_tempel_detik', 60);
        $terakhir = TempelRfid::query()->withoutGlobalScopes()->where('rfid_card_id', $kartu->id)
            ->whereNotIn('hasil', [HasilPerangkat::Ditolak->value, HasilPerangkat::TidakDikenali->value])
            ->whereBetween('waktu', [$waktu->subSeconds($jeda), $waktu])
            ->latest('waktu')->first();

        if ($terakhir === null) {
            return null;
        }

        $detik = max(0, $waktu->getTimestamp() - $terakhir->waktu->getTimestamp());

        return ['hasil' => HasilPerangkat::SudahTercatat, 'pesan' => "Kartu sudah ditempel {$detik} detik lalu.", 'ref' => null];
    }
}
