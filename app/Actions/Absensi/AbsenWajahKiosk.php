<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\MencatatKehadiranOtomatis;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\HasilPerangkat;
use App\Enums\JenisOrang;
use App\Enums\JenisPerangkat;
use App\Enums\JenisPersetujuanData;
use App\Enums\MetodeAbsen;
use App\Enums\ModePerangkat;
use App\Enums\StatusPersetujuanAbsen;
use App\Enums\TujuanAbsenWajah;
use App\Models\AbsensiPegawai;
use App\Models\AbsensiWajah;
use App\Models\Pegawai;
use App\Models\PerangkatAbsen;
use App\Models\Santri;
use App\Queries\PersetujuanBerlaku;
use App\Support\Wajah\Pencocok;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Wajah dikenali di tablet kiosk (SPEC §6.4 "Mode Kiosk"). R1, hanya aktor perangkat berjenis kiosk.
 * Pencocokan 1:N di unit perangkat; santri hanya yang persetujuan wajahnya berlaku (D-041).
 * Riwayat = `absensi_wajah` (log sendiri, tanpa baris audit — D-044).
 *
 * Input: embedding (128 angka dari face-api di browser kiosk). Foto TIDAK dikirim.
 */
final class AbsenWajahKiosk extends Action
{
    use MencatatKehadiranOtomatis;

    public function __construct(
        private readonly Pencocok $pencocok,
        private readonly PersetujuanBerlaku $persetujuan,
    ) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Absen wajah di kiosk';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isPerangkat();
    }

    public function rules(array $input): array
    {
        return Pencocok::aturan('embedding');
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $perangkat = PerangkatAbsen::query()->withoutGlobalScopes()->findOrFail((int) $actor->perangkatId);

        if ($perangkat->jenis !== JenisPerangkat::Kiosk) {
            throw ValidationException::withMessages(['embedding' => 'Perangkat ini bukan kiosk wajah.']);
        }

        $vektor = Pencocok::normalisasi((array) $input['embedding']);
        $jenis = $perangkat->mode->jenisOrang();
        $kandidat = $jenis === JenisOrang::Santri ? $this->persetujuan->idsBoleh(JenisPersetujuanData::Wajah) : null;
        $cocok = Pencocok::bermakna($vektor) ? $this->pencocok->cari($jenis, $jenis === JenisOrang::Santri ? $perangkat->unit_id : null, $vektor, $kandidat) : null;
        $sekarang = CarbonImmutable::now();
        $perangkat->forceFill(['terakhir_aktif' => $sekarang])->saveQuietly();

        if ($cocok === null || $cocok['ragu']) {
            return $this->jawab(
                $cocok === null ? 'Wajah tidak dikenali. Coba lagi atau tempel kartu.' : 'Wajah mirip lebih dari satu orang. Silakan tempel kartu.',
                HasilPerangkat::TidakDikenali,
            );
        }

        /** @var Santri|Pegawai|null $orang */
        $orang = $jenis->cari($cocok['id']);

        if ($orang === null) {
            return $this->jawab('Wajah tidak dikenali. Coba lagi atau tempel kartu.', HasilPerangkat::TidakDikenali);
        }

        $nama = $orang instanceof Santri ? $orang->nama : $orang->nama();
        $jeda = (int) pengaturan('absensi.jeda_tempel_detik', 60);
        $baruSaja = AbsensiWajah::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('person_type', $jenis->value)->where('person_id', $orang->id)->where('perangkat_id', $perangkat->id)
            ->where('waktu', '>=', $sekarang->subSeconds($jeda))->exists();

        if ($baruSaja) {
            return $this->jawab("{$nama} sudah tercatat.", HasilPerangkat::SudahTercatat, $nama);
        }

        $hasil = $this->terapkanMode($perangkat, $orang, MetodeAbsen::Wajah, $sekarang, $actor);

        AbsensiWajah::query()->create([
            'person_type' => $jenis,
            'person_id' => $orang->id,
            'unit_id' => $orang->unit_id ?? $perangkat->unit_id,
            'perangkat_id' => $perangkat->id,
            'waktu' => $sekarang,
            'tujuan' => match (true) {
                $perangkat->mode === ModePerangkat::Kedatangan => TujuanAbsenWajah::Kedatangan,
                $perangkat->mode === ModePerangkat::Harian => TujuanAbsenWajah::Harian,
                $hasil['hasil'] === HasilPerangkat::PegawaiPulang => TujuanAbsenWajah::Pulang,
                default => TujuanAbsenWajah::Masuk,
            },
            'skor_kemiripan' => round($cocok['jarak'], 4),
            'status_persetujuan' => StatusPersetujuanAbsen::Otomatis,
            'keterangan' => $hasil['hasil']->berhasil() ? null : mb_substr($hasil['pesan'], 0, 255),
            'absensi_pegawai_id' => $hasil['ref'] instanceof AbsensiPegawai ? $hasil['ref']->id : null,
            'kanal' => $actor->channel->value,
        ]);

        return $this->jawab($hasil['pesan'], $hasil['hasil'], $nama);
    }

    private function jawab(string $pesan, HasilPerangkat $hasil, ?string $nama = null): ActionResult
    {
        return ActionResult::ok(
            data: ['hasil' => $hasil->value, 'berhasil' => $hasil->berhasil(), 'pesan' => $pesan, 'nama' => $nama, 'waktu' => now()->format('H:i')],
            before: [],
            after: [],
            message: $pesan,
        );
    }
}
